<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Tests\Unit\Utility;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Exception\InvalidArgument\InvalidFileExtensionException;
use EHAERER\Uppload\Utility\FileValidation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\Security\FileNameValidator;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FileValidationTest extends UnitTestCase
{
    private FileValidation $subject;

    private string $temporaryDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        // Default deny pattern of TYPO3 (PHP files, .htaccess)
        $this->subject = new FileValidation(new FileNameValidator(FileNameValidator::DEFAULT_FILE_DENY_PATTERN));
        $this->temporaryDirectory = sys_get_temp_dir() . '/uppload-test-' . bin2hex(random_bytes(6));
        mkdir($this->temporaryDirectory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->temporaryDirectory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->temporaryDirectory);
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allowedFileNamesDataProvider(): array
    {
        return [
            'lower case' => ['photo.jpg'],
            'upper case extension' => ['photo.JPG'],
            'other allowed extension' => ['image.png'],
        ];
    }

    #[Test]
    #[DataProvider('allowedFileNamesDataProvider')]
    public function checkFileExtensionAcceptsAllowedExtensions(string $fileName): void
    {
        $this->expectNotToPerformAssertions();
        $this->subject->checkFileExtension($fileName, 'jpg, PNG');
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function rejectedFileNamesDataProvider(): array
    {
        return [
            'not configured' => ['document.pdf', 'jpg,png', 8599316582],
            'no extension' => ['photo', 'jpg,png', 8599316582],
            'svg even if configured' => ['image.svg', 'jpg,svg', 8599316583],
            'html even if configured' => ['page.HTML', 'html', 8599316583],
            'javascript even if configured' => ['script.js', 'js', 8599316583],
            'html archive even if configured' => ['page.mhtml', 'mhtml,mht', 8599316583],
            'php blocked by TYPO3' => ['shell.php', 'php', 9155181056],
            'double extension blocked by TYPO3' => ['shell.php.jpg', 'jpg', 9155181056],
        ];
    }

    #[Test]
    #[DataProvider('rejectedFileNamesDataProvider')]
    public function checkFileExtensionRejectsForbiddenExtensions(string $fileName, string $allowedExtensions, int $expectedCode): void
    {
        $this->expectException(InvalidFileExtensionException::class);
        $this->expectExceptionCode($expectedCode);
        $this->subject->checkFileExtension($fileName, $allowedExtensions);
    }

    #[Test]
    public function hasMimeTypeMappingIsCaseInsensitive(): void
    {
        self::assertTrue($this->subject->hasMimeTypeMapping('photo.JPEG'));
        self::assertFalse($this->subject->hasMimeTypeMapping('file.unknown'));
        self::assertFalse($this->subject->hasMimeTypeMapping('no-extension'));
    }

    #[Test]
    public function checkMimeTypeAcceptsMatchingContent(): void
    {
        $png = $this->createImage('image.png', 'png');
        $jpeg = $this->createImage('photo.jpg', 'jpeg');

        self::assertTrue($this->subject->checkMimeType($png));
        self::assertTrue($this->subject->checkMimeType($jpeg));
        // the extension can come from a separate file name (PHP upload temp files have none)
        self::assertTrue($this->subject->checkMimeType($jpeg, 'upload.JPEG'));
    }

    #[Test]
    public function checkMimeTypeRejectsContentNotMatchingTheExtension(): void
    {
        $png = $this->createImage('image.png', 'png');
        $text = $this->temporaryDirectory . '/fake.jpg';
        file_put_contents($text, '<?php echo "not an image";');

        self::assertFalse($this->subject->checkMimeType($png, 'photo.jpg'));
        self::assertFalse($this->subject->checkMimeType($text));
    }

    #[Test]
    public function checkMimeTypeFailsClosed(): void
    {
        $png = $this->createImage('image.png', 'png');

        // no MIME mapping for the extension
        self::assertFalse($this->subject->checkMimeType($png, 'image.unknown'));
        // file does not exist
        self::assertFalse($this->subject->checkMimeType($this->temporaryDirectory . '/missing.png'));
        self::assertSame('', $this->subject->getMimeType($this->temporaryDirectory . '/missing.png'));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function selectableMimeTypesDataProvider(): array
    {
        return [
            'default setting' => [
                'jpg,png,jpeg',
                ['image/jpeg', 'image/pjpeg', 'image/x-citrix-jpeg', 'image/png', 'image/x-citrix-png', 'image/x-png', 'image/vnd.mozilla.apng'],
            ],
            'case and spaces' => [' PNG , gif ', ['image/png', 'image/x-citrix-png', 'image/x-png', 'image/vnd.mozilla.apng', 'image/gif']],
            'not readable by browsers' => ['tif,ico,pdf', []],
            'always denied' => ['svg', []],
            'blocked by TYPO3' => ['php', []],
            'empty' => ['', []],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('selectableMimeTypesDataProvider')]
    public function getSelectableMimeTypesReturnsBrowserReadableImageTypes(string $allowedExtensions, array $expected): void
    {
        self::assertSame($expected, $this->subject->getSelectableMimeTypes($allowedExtensions));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function outputMimeTypeDataProvider(): array
    {
        return [
            'jpeg preferred' => ['png,webp,jpg', 'image/jpeg'],
            'jpe is jpeg' => ['jpe', 'image/jpeg'],
            'webp before png' => ['png,webp', 'image/webp'],
            'png only' => ['PNG', 'image/png'],
            'no output format allowed' => ['gif,bmp', ''],
            'empty' => ['', ''],
        ];
    }

    #[Test]
    #[DataProvider('outputMimeTypeDataProvider')]
    public function getOutputMimeTypeReturnsFirstAllowedOutputFormat(string $allowedExtensions, string $expected): void
    {
        self::assertSame($expected, $this->subject->getOutputMimeType($allowedExtensions));
    }

    /**
     * Create a 2x2 image with GD and return its path.
     */
    private function createImage(string $fileName, string $type): string
    {
        $path = $this->temporaryDirectory . '/' . $fileName;
        $image = imagecreatetruecolor(2, 2);
        $type === 'png' ? imagepng($image, $path) : imagejpeg($image, $path);

        return $path;
    }
}
