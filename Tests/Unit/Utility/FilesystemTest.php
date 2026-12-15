<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Tests\Unit\Utility;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Exception\InvalidArgument\InvalidUploadDirectoryException;
use EHAERER\Uppload\Utility\Filesystem;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FilesystemTest extends UnitTestCase
{
    #[Test]
    public function isPathValidAcceptsPathsInsideThePublicPath(): void
    {
        self::assertTrue(Filesystem::isPathValid(Environment::getPublicPath() . '/fileadmin/form_uploads'));
    }

    #[Test]
    public function isPathValidRejectsEmptyRelativeAndOutsidePaths(): void
    {
        self::assertFalse(Filesystem::isPathValid(''));
        self::assertFalse(Filesystem::isPathValid('fileadmin/form_uploads'));
        self::assertFalse(Filesystem::isPathValid('/etc'));
        self::assertFalse(Filesystem::isPathValid(Environment::getPublicPath() . '/../../outside'));
    }

    #[Test]
    public function getAbsoluteFolderPathOfRelativeStorage(): void
    {
        $folder = $this->createFolder('Local', ['basePath' => 'fileadmin/', 'pathType' => 'relative'], '/form_uploads/');

        self::assertSame(Environment::getPublicPath() . '/fileadmin/form_uploads', Filesystem::getAbsoluteFolderPath($folder));
    }

    #[Test]
    public function getAbsoluteFolderPathOfAbsoluteStorage(): void
    {
        $folder = $this->createFolder('Local', ['basePath' => '/data/storage/', 'pathType' => 'absolute'], '/a/b/');

        self::assertSame('/data/storage/a/b', Filesystem::getAbsoluteFolderPath($folder));
    }

    #[Test]
    public function getAbsoluteFolderPathRejectsNonLocalStorages(): void
    {
        $this->expectException(InvalidUploadDirectoryException::class);
        $this->expectExceptionCode(4810257392);
        Filesystem::getAbsoluteFolderPath($this->createFolder('S3', ['basePath' => 'bucket/'], '/'));
    }

    #[Test]
    public function getAbsoluteFolderPathNeverFallsBackToTheWebRoot(): void
    {
        $this->expectException(InvalidUploadDirectoryException::class);
        $this->expectExceptionCode(4810257397);
        Filesystem::getAbsoluteFolderPath($this->createFolder('Local', ['basePath' => ' ', 'pathType' => 'relative'], '/'));
    }

    #[Test]
    public function getRandomFileNameKeepsTheLowerCaseExtension(): void
    {
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.png$/', Filesystem::getRandomFileName('My_Photo.PNG'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', Filesystem::getRandomFileName('no_extension'));
        self::assertNotSame(Filesystem::getRandomFileName('a.jpg'), Filesystem::getRandomFileName('a.jpg'));
    }

    #[Test]
    public function getRandomDirNameReturnsLettersAndDigitsOfTheRequestedLength(): void
    {
        $first = Filesystem::getRandomDirName(20);

        self::assertMatchesRegularExpression('/^[a-zA-Z0-9]{20}$/', $first);
        self::assertSame(10, strlen(Filesystem::getRandomDirName()));
        self::assertNotSame($first, Filesystem::getRandomDirName(20));
    }

    /**
     * @param array<string, string> $configuration
     */
    private function createFolder(string $driverType, array $configuration, string $identifier): Folder
    {
        $storage = self::createStub(ResourceStorage::class);
        $storage->method('getDriverType')->willReturn($driverType);
        $storage->method('getConfiguration')->willReturn($configuration);

        return new Folder($storage, $identifier, basename($identifier));
    }
}
