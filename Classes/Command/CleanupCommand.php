<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Command;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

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
use Throwable;
use TYPO3\CMS\Core\Resource\Folder;

/**
 * Deletes uploaded images that are not referenced by a stored Powermail mail.
 *
 * Can be run as scheduler task "Execute console commands".
 */
#[AsCommand(
    name: 'uppload:cleanup',
    description: 'Delete uploaded images that are not referenced by any stored Powermail mail.'
)]
final class CleanupCommand extends Command
{
    public const DEFAULT_MIN_AGE_DAYS = 2;

    public function __construct(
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
                'Only delete files older than this number of days (protects uploads of forms that are not submitted yet)',
                (string)self::DEFAULT_MIN_AGE_DAYS
            )
            ->addOption('dry-run', 'd', InputOption::VALUE_NONE, 'Only list the files, do not delete anything')
            ->setHelp(
                'Deletes files in the upload folder (extension setting "upload_path") that are not referenced by an answer'
                . ' of a stored (not deleted) Powermail mail, and empty subfolders.' . "\n\n"
                . 'Important: only use it if Powermail stores the mails in the database. Files of forms that only send'
                . ' mails are not referenced anywhere and would be deleted, so the links in the sent mails break.'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $minAge = $input->getOption('min-age');
        if (!is_numeric($minAge) || (int)$minAge < 0) {
            $io->error('Option --min-age must be a number of days >= 0.');
            return Command::INVALID;
        }
        $dryRun = (bool)$input->getOption('dry-run');

        try {
            $folder = $this->uploadFolder->get($this->extensionSettings->getUploadPath(), false);
        } catch (InvalidUploadDirectoryException $exception) {
            $io->success('Nothing to do: ' . $exception->getMessage());
            return Command::SUCCESS;
        }

        $files = $this->orphanedUploadFinder->findOrphanedFiles($folder, (int)$minAge * 86400);
        $io->title(sprintf(
            '%s unreferenced files older than %d days in "%s"',
            $dryRun ? 'Listing' : 'Deleting',
            (int)$minAge,
            $folder->getCombinedIdentifier()
        ));

        $errors = 0;
        $deleted = 0;
        foreach ($files as $file) {
            $line = sprintf('%s (%s, %s)', $file['relativePath'], $this->formatSize($file['size']), date('Y-m-d H:i', $file['modified']));
            if ($dryRun) {
                $io->writeln($line);
                continue;
            }
            try {
                $storage = $folder->getStorage();
                $storage->deleteFile($storage->getFile($file['identifier']));
                $deleted++;
                $io->writeln('Deleted ' . $line, OutputInterface::VERBOSITY_VERBOSE);
            } catch (Throwable $exception) {
                $errors++;
                $io->warning('Could not delete ' . $file['relativePath'] . ': ' . $exception->getMessage());
            }
        }

        if (!$dryRun) {
            $this->deleteEmptySubFolders($folder, $io);
        }

        if ($dryRun) {
            $io->success(sprintf('%d files would be deleted (dry run).', count($files)));
        } elseif ($errors > 0) {
            $io->error(sprintf('%d files deleted, %d could not be deleted.', $deleted, $errors));
            return Command::FAILURE;
        } else {
            $io->success(sprintf('%d files deleted.', $deleted));
        }

        return Command::SUCCESS;
    }

    private function deleteEmptySubFolders(Folder $folder, SymfonyStyle $io): void
    {
        $storage = $folder->getStorage();
        foreach ($this->orphanedUploadFinder->findEmptySubFolders($folder) as $identifier) {
            try {
                $storage->deleteFolder($storage->getFolder($identifier));
                $io->writeln('Deleted empty folder ' . $identifier, OutputInterface::VERBOSITY_VERBOSE);
            } catch (Throwable $exception) {
                $io->warning('Could not delete empty folder ' . $identifier . ': ' . $exception->getMessage());
            }
        }
    }

    private function formatSize(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : round($bytes / 1024, 1) . ' KB';
    }
}
