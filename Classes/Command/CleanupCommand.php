<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Command;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Domain\Repository\UploadRepository;
use EHAERER\Uppload\Exception\InvalidArgument\InvalidUploadDirectoryException;
use EHAERER\Uppload\Service\OrphanedUploadFinder;
use EHAERER\Uppload\Utility\ExtensionSettings;
use EHAERER\Uppload\Utility\UploadFolder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\ResourceFactory;

/**
 * Deletes uploaded images that are no longer needed (see the options).
 *
 * Can be run as scheduler task "Execute console commands".
 */
#[AsCommand(
    name: 'uppload:cleanup',
    description: 'Delete uploaded images that were not submitted with a form, have no stored mail or are too old.'
)]
final class CleanupCommand extends Command
{
    public const DEFAULT_MIN_AGE_DAYS = 2;

    public function __construct(
        private readonly UploadRepository $uploadRepository,
        private readonly ResourceFactory $resourceFactory,
        private readonly OrphanedUploadFinder $orphanedUploadFinder,
        private readonly UploadFolder $uploadFolder,
        private readonly ExtensionSettings $extensionSettings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'min-age',
                'a',
                InputOption::VALUE_REQUIRED,
                'Only delete uploads older than this number of days (protects uploads of forms that are filled in at the moment)',
                (string)self::DEFAULT_MIN_AGE_DAYS
            )
            ->addOption(
                'without-mail',
                'm',
                InputOption::VALUE_NONE,
                'Also delete submitted uploads that are not referenced by a stored (not deleted) Powermail mail, e.g. of forms'
                . ' that only send mails or of mails deleted in the backend'
            )
            ->addOption(
                'max-age',
                'x',
                InputOption::VALUE_REQUIRED,
                'Delete every upload older than this number of days, also submitted ones (retention period); 0 = never',
                '0'
            )
            ->addOption(
                'untracked',
                'u',
                InputOption::VALUE_NONE,
                'Also delete files in the upload folder that are not tracked (e.g. uploaded before the tracking existed) and'
                . ' not referenced by an answer of a stored mail'
            )
            ->addOption('dry-run', 'd', InputOption::VALUE_NONE, 'Only list the files, do not delete anything')
            ->setHelp(
                'Every upload is tracked (table tx_uppload_upload). By default, uploads that were never submitted with a'
                . ' form are deleted after --min-age days. Images of submitted forms are kept, also if Powermail only sends'
                . ' mails (the mail links to the image).' . "\n\n"
                . '--without-mail deletes submitted images without a stored mail as well, --max-age every image older than'
                . ' the given number of days (links in sent mails break then). Empty subfolders of the upload folder are'
                . ' deleted, files moved out of the upload folder are never deleted.'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $minAge = $this->getDays($input, 'min-age');
        $maxAge = $this->getDays($input, 'max-age');
        if ($minAge === null || $maxAge === null) {
            $io->error('Options --min-age and --max-age must be a number of days >= 0.');
            return Command::INVALID;
        }
        $dryRun = (bool)$input->getOption('dry-run');
        $now = time();

        if (!$dryRun) {
            $removed = $this->uploadRepository->removeRecordsOfDeletedFiles();
            $io->writeln(sprintf('Removed %d records of files deleted in the meantime', $removed), OutputInterface::VERBOSITY_VERBOSE);
        }
        $uploads = $this->uploadRepository->findDeletable($minAge * 86400, (bool)$input->getOption('without-mail'), $maxAge * 86400, $now);
        $io->title(sprintf('%s uploads that are no longer needed', $dryRun ? 'Listing' : 'Deleting'));

        $deleted = 0;
        $errors = 0;
        foreach ($uploads as $upload) {
            $file = $this->getFile($upload['file']);
            $line = sprintf('%s (%s, uploaded %s)', $file?->getCombinedIdentifier() ?? $upload['url'], $upload['reason'], date('Y-m-d H:i', $upload['crdate']));
            if ($file === null || !$this->isInFolder($file, $upload['folder'])) {
                // Deleted or moved out of the upload folder in the meantime: no longer tracked, never deleted
                $io->writeln(($file === null ? 'Already deleted: ' : 'Moved, no longer tracked: ') . $line, OutputInterface::VERBOSITY_VERBOSE);
                if (!$dryRun) {
                    $this->uploadRepository->remove($upload['uid']);
                }
                continue;
            }
            if ($dryRun) {
                $io->writeln($line);
                $deleted++;
                continue;
            }
            try {
                $file->getStorage()->deleteFile($file);
                $this->uploadRepository->remove($upload['uid']);
                $deleted++;
                $io->writeln('Deleted ' . $line, OutputInterface::VERBOSITY_VERBOSE);
            } catch (\Throwable $exception) {
                $errors++;
                $io->warning('Could not delete ' . $line . ': ' . $exception->getMessage());
            }
        }

        $folder = $this->getUploadFolder($io);
        if ($folder !== null && (bool)$input->getOption('untracked')) {
            [$untrackedDeleted, $untrackedErrors] = $this->deleteUntrackedFiles($folder, $minAge, $dryRun, $io);
            $deleted += $untrackedDeleted;
            $errors += $untrackedErrors;
        }
        if ($folder !== null && !$dryRun) {
            $this->deleteEmptySubFolders($folder, $io);
        }

        if ($dryRun) {
            $io->success(sprintf('%d files would be deleted (dry run).', $deleted));
        } elseif ($errors > 0) {
            $io->error(sprintf('%d files deleted, %d could not be deleted.', $deleted, $errors));
            return Command::FAILURE;
        } else {
            $io->success(sprintf('%d files deleted.', $deleted));
        }

        return Command::SUCCESS;
    }

    private function getDays(InputInterface $input, string $option): ?int
    {
        $value = $input->getOption($option);

        return is_numeric($value) && (int)$value >= 0 ? (int)$value : null;
    }

    private function getFile(int $uid): ?File
    {
        try {
            $file = $this->resourceFactory->getFileObject($uid);
        } catch (\Throwable) {
            return null;
        }

        return !$file->isDeleted() && $file->exists() ? $file : null;
    }

    /**
     * Whether the file is still in the upload folder it was uploaded to (combined identifier, e.g. "1:/form_uploads/").
     */
    private function isInFolder(File $file, string $folder): bool
    {
        [$storageUid, $identifier] = array_pad(explode(':', $folder, 2), 2, '');
        $identifier = '/' . trim($identifier, '/') . '/';

        return $identifier !== '//'
            && (int)$storageUid === $file->getStorage()->getUid()
            && str_starts_with($file->getIdentifier(), $identifier);
    }

    /**
     * The configured upload folder, null if it does not exist (nothing to clean up there).
     */
    private function getUploadFolder(SymfonyStyle $io): ?Folder
    {
        try {
            return $this->uploadFolder->get($this->extensionSettings->getUploadPath(), false);
        } catch (InvalidUploadDirectoryException $exception) {
            $io->writeln('Upload folder skipped: ' . $exception->getMessage(), OutputInterface::VERBOSITY_VERBOSE);
            return null;
        }
    }

    /**
     * Files in the upload folder that are not tracked and not referenced by an answer of a stored mail.
     *
     * @return array{0: int, 1: int} Number of deleted files and errors
     */
    private function deleteUntrackedFiles(Folder $folder, int $minAge, bool $dryRun, SymfonyStyle $io): array
    {
        $tracked = array_fill_keys($this->uploadRepository->getTrackedFileIdentifiers($folder->getStorage()->getUid()), true);
        $deleted = 0;
        $errors = 0;
        foreach ($this->orphanedUploadFinder->findOrphanedFiles($folder, $minAge * 86400) as $file) {
            if (isset($tracked[$file['identifier']])) {
                continue;
            }
            $line = sprintf('%s (untracked, modified %s)', $folder->getStorage()->getUid() . ':' . $file['identifier'], date('Y-m-d H:i', $file['modified']));
            if ($dryRun) {
                $io->writeln($line);
                $deleted++;
                continue;
            }
            try {
                $storage = $folder->getStorage();
                $storage->deleteFile($storage->getFile($file['identifier']));
                $deleted++;
                $io->writeln('Deleted ' . $line, OutputInterface::VERBOSITY_VERBOSE);
            } catch (\Throwable $exception) {
                $errors++;
                $io->warning('Could not delete ' . $line . ': ' . $exception->getMessage());
            }
        }

        return [$deleted, $errors];
    }

    private function deleteEmptySubFolders(Folder $folder, SymfonyStyle $io): void
    {
        $storage = $folder->getStorage();
        foreach ($this->orphanedUploadFinder->findEmptySubFolders($folder) as $identifier) {
            try {
                $storage->deleteFolder($storage->getFolder($identifier));
                $io->writeln('Deleted empty folder ' . $identifier, OutputInterface::VERBOSITY_VERBOSE);
            } catch (\Throwable $exception) {
                $io->warning('Could not delete empty folder ' . $identifier . ': ' . $exception->getMessage());
            }
        }
    }
}
