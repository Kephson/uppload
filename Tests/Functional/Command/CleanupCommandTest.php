<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Tests\Functional\Command;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Command\CleanupCommand;
use EHAERER\Uppload\Domain\Repository\UploadRepository;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Command uppload:cleanup with tracked uploads (tx_uppload_upload), Powermail mails and FAL storage "1:" (fileadmin/).
 */
final class CleanupCommandTest extends FunctionalTestCase
{
    private const DAY = 86400;

    protected array $testExtensionsToLoad = [
        'in2code/powermail',
        'ehaerer/uppload',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'uppload' => [
                'upload_path' => '1:form_uploads',
            ],
        ],
    ];

    private ResourceStorage $storage;

    private Folder $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file_storage.csv');
        // base path of the not public storage 2
        GeneralUtility::mkdir($this->instancePath . '/protected');
        // the instance (and fileadmin/) is shared by the tests of this class
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/form_uploads', true);
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/kept', true);
        $this->storage = $this->get(ResourceFactory::class)->getStorageObject(1);
        $this->folder = $this->storage->createFolder('form_uploads');
        $mails = $this->getConnectionPool()->getConnectionForTable('tx_powermail_domain_model_mail');
        $mails->insert('tx_powermail_domain_model_mail', ['uid' => 1, 'pid' => 1]);
        $mails->insert('tx_powermail_domain_model_mail', ['uid' => 2, 'pid' => 1, 'hidden' => 1]);
        $mails->insert('tx_powermail_domain_model_mail', ['uid' => 3, 'pid' => 1, 'deleted' => 1]);
    }

    #[Test]
    public function uploadsThatWereNotSubmittedAreDeletedAfterTheMinimumAge(): void
    {
        $old = $this->addUpload('old.png', 3);
        $recent = $this->addUpload('recent.png', 1);
        $submitted = $this->addUpload('submitted.png', 3, mail: 1);
        $mailOnly = $this->addUpload('mail-only.png', 3, mail: 0);

        $tester = $this->runCommand([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileDoesNotExist($this->getPath($old));
        self::assertFileExists($this->getPath($recent));
        self::assertFileExists($this->getPath($submitted));
        // forms that only send mails: the mail links to the image
        self::assertFileExists($this->getPath($mailOnly));
        self::assertSame(['mail-only.png', 'recent.png', 'submitted.png'], $this->getTrackedFileNames());
        // index record removed by FAL
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable('sys_file')->count('*', 'sys_file', ['name' => 'old.png']));
    }

    #[Test]
    public function submittedUploadsWithoutStoredMailAreDeletedWithOptionWithoutMail(): void
    {
        $stored = $this->addUpload('stored.png', 3, mail: 1);
        $notConfirmed = $this->addUpload('hidden-mail.png', 3, mail: 2);
        $deletedMail = $this->addUpload('deleted-mail.png', 3, mail: 3);
        $mailOnly = $this->addUpload('mail-only.png', 3, mail: 0);
        $missingMail = $this->addUpload('missing-mail.png', 3, mail: 99);
        $recent = $this->addUpload('recent.png', 1, mail: 0);

        $tester = $this->runCommand(['--without-mail' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileExists($this->getPath($stored));
        // double opt-in not confirmed yet
        self::assertFileExists($this->getPath($notConfirmed));
        self::assertFileDoesNotExist($this->getPath($deletedMail));
        self::assertFileDoesNotExist($this->getPath($mailOnly));
        self::assertFileDoesNotExist($this->getPath($missingMail));
        self::assertFileExists($this->getPath($recent));
    }

    #[Test]
    public function allUploadsOlderThanTheMaximumAgeAreDeleted(): void
    {
        $expired = $this->addUpload('expired.png', 31, mail: 1);
        $kept = $this->addUpload('kept.png', 29, mail: 1);

        $tester = $this->runCommand(['--max-age' => '30']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileDoesNotExist($this->getPath($expired));
        self::assertFileExists($this->getPath($kept));
        self::assertStringContainsString('1 files deleted', $tester->getDisplay());
    }

    #[Test]
    public function dryRunDeletesNothing(): void
    {
        $old = $this->addUpload('old.png', 3);

        $tester = $this->runCommand(['--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileExists($this->getPath($old));
        self::assertSame(['old.png'], $this->getTrackedFileNames());
        self::assertStringContainsString('1:/form_uploads/old.png (not submitted', $tester->getDisplay());
    }

    #[Test]
    public function filesMovedOutOfTheUploadFolderAreNeverDeleted(): void
    {
        $file = $this->addUpload('moved.png', 3);
        $file = $file->moveTo($this->storage->createFolder('kept'));

        $tester = $this->runCommand([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileExists($this->getPath($file));
        // no longer tracked
        self::assertSame([], $this->getTrackedFileNames());
    }

    #[Test]
    public function recordsOfFilesDeletedInTheMeantimeAreRemoved(): void
    {
        $file = $this->addUpload('deleted.png', 3, mail: 1);
        $this->addUpload('kept.png', 3, mail: 1);
        $this->storage->deleteFile($file);

        $this->runCommand([]);

        self::assertSame(1, $this->getConnectionPool()->getConnectionForTable(UploadRepository::TABLE)->count('*', UploadRepository::TABLE, []));
        self::assertSame(['kept.png'], $this->getTrackedFileNames());
    }

    #[Test]
    public function untrackedFilesWithoutReferenceAreOnlyDeletedWithOptionUntracked(): void
    {
        $untracked = $this->addFile('untracked.png', 3);
        $referenced = $this->addFile('referenced.png', 3);
        $this->getConnectionPool()->getConnectionForTable('tx_powermail_domain_model_answer')->insert(
            'tx_powermail_domain_model_answer',
            ['pid' => 1, 'mail' => 1, 'value' => 'https://example.com/fileadmin/form_uploads/referenced.png']
        );
        $tracked = $this->addUpload('tracked.png', 3, mail: 0);

        $this->runCommand([]);
        self::assertFileExists($this->getPath($untracked));

        $tester = $this->runCommand(['--untracked' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileDoesNotExist($this->getPath($untracked));
        self::assertFileExists($this->getPath($referenced));
        // tracked uploads follow the rules of the tracking (submitted without stored mail: kept by default)
        self::assertFileExists($this->getPath($tracked));
    }

    #[Test]
    public function untrackedFilesInNotPublicStorageAreKeptIfReferencedBySignedLink(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['uppload']['upload_path'] = '2:form_uploads';
        GeneralUtility::rmdir($this->instancePath . '/protected/form_uploads', true);
        $this->storage = $this->get(ResourceFactory::class)->getStorageObject(2);
        $this->folder = $this->storage->createFolder('form_uploads');
        $referenced = $this->addFile('referenced.png', 3);
        $untracked = $this->addFile('untracked.png', 3);
        $url = (string)$referenced->getPublicUrl();
        self::assertStringContainsString('eID=dumpFile', $url);
        $this->getConnectionPool()->getConnectionForTable('tx_powermail_domain_model_answer')->insert(
            'tx_powermail_domain_model_answer',
            ['pid' => 1, 'mail' => 1, 'value' => $url]
        );

        $tester = $this->runCommand(['--untracked' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileExists($this->getPath($referenced));
        self::assertFileDoesNotExist($this->getPath($untracked));
    }

    #[Test]
    public function emptySubFoldersAreDeleted(): void
    {
        $subFolder = $this->folder->createFolder('abcdefghij0123456789');
        $this->addUpload('old.png', 3, $subFolder);

        $this->runCommand([]);

        self::assertDirectoryDoesNotExist($this->instancePath . '/fileadmin/form_uploads/abcdefghij0123456789');
        self::assertDirectoryExists($this->instancePath . '/fileadmin/form_uploads');
    }

    #[Test]
    public function invalidAgeIsRejected(): void
    {
        self::assertSame(Command::INVALID, $this->runCommand(['--max-age' => '-1'])->getStatusCode());
        self::assertSame(Command::INVALID, $this->runCommand(['--min-age' => 'abc'])->getStatusCode());
    }

    /**
     * @param array<string, string|bool> $options
     */
    private function runCommand(array $options): CommandTester
    {
        $tester = new CommandTester($this->get(CleanupCommand::class));
        $tester->execute($options);

        return $tester;
    }

    /**
     * Uploaded and tracked file, $days old. $mail: null = not submitted, 0 = submitted without stored mail.
     */
    private function addUpload(string $name, int $days, ?Folder $folder = null, ?int $mail = null): File
    {
        $file = $this->addFile($name, $days, $folder);
        $created = time() - $days * self::DAY;
        $url = 'https://example.com/' . ltrim((string)$file->getPublicUrl(), '/');
        $repository = $this->get(UploadRepository::class);
        $repository->add($file->getUid(), '1:/form_uploads/', $url, $created);
        if ($mail !== null) {
            $repository->markSubmitted([$url], $mail, $created);
        }

        return $file;
    }

    private function addFile(string $name, int $days, ?Folder $folder = null): File
    {
        $temporaryFile = $this->instancePath . '/typo3temp/' . $name;
        $image = imagecreatetruecolor(2, 2);
        imagepng($image, $temporaryFile);
        $file = $this->storage->addFile($temporaryFile, $folder ?? $this->folder, $name);
        touch($this->getPath($file), time() - $days * self::DAY);

        return $file;
    }

    private function getPath(File $file): string
    {
        return $this->instancePath . '/' . ($file->getStorage()->getUid() === 1 ? 'fileadmin' : 'protected') . $file->getIdentifier();
    }

    /**
     * @return list<string>
     */
    private function getTrackedFileNames(): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable(UploadRepository::TABLE);

        return $queryBuilder
            ->select('file.name')
            ->from(UploadRepository::TABLE, 'upload')
            ->join('upload', 'sys_file', 'file', $queryBuilder->expr()->eq('file.uid', $queryBuilder->quoteIdentifier('upload.file')))
            ->orderBy('file.name')
            ->executeQuery()
            ->fetchFirstColumn();
    }
}
