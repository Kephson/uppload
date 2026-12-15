<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Tests\Unit\Service;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Exception\InvalidArgument\InvalidConfigurationException;
use EHAERER\Uppload\Service\ImageReencoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[RequiresPhpExtension('gd')]
final class ImageReencoderTest extends UnitTestCase
{
    /**
     * @var list<string>
     */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        @mkdir(Environment::getVarPath() . '/transient', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    #[Test]
    public function dataAppendedToAnImageIsRemoved(): void
    {
        $image = imagecreatetruecolor(4, 3);
        ob_start();
        imagepng($image);
        $polyglot = $this->createFile((string)ob_get_clean() . '<html><script>alert(1)</script></html>');

        $result = $this->reencode($polyglot, 'image/png');

        self::assertStringNotContainsString('<script>', (string)file_get_contents($result));
        self::assertSame([4, 3, IMAGETYPE_PNG], array_slice((array)getimagesize($result), 0, 3));
    }

    #[Test]
    public function exifMetadataIsRemoved(): void
    {
        $file = $this->createJpegWithExif(imagecreatetruecolor(4, 3), 1);
        self::assertStringContainsString('Exif', (string)file_get_contents($file));

        $result = $this->reencode($file, 'image/jpeg');

        self::assertStringNotContainsString('Exif', (string)file_get_contents($result));
        self::assertSame([4, 3, IMAGETYPE_JPEG], array_slice((array)getimagesize($result), 0, 3));
    }

    /**
     * @return array<string, array{int, int, int, string}>
     */
    public static function orientationsDataProvider(): array
    {
        // stored image 40 x 20 with a red square in the top left corner; expected size and corner of the square
        return [
            '1 normal' => [1, 40, 20, 'top left'],
            '2 mirrored horizontally' => [2, 40, 20, 'top right'],
            '3 rotated 180' => [3, 40, 20, 'bottom right'],
            '4 mirrored vertically' => [4, 40, 20, 'bottom left'],
            '5 transposed' => [5, 20, 40, 'top left'],
            '6 rotated 90 clockwise' => [6, 20, 40, 'top right'],
            '7 transversed' => [7, 20, 40, 'bottom right'],
            '8 rotated 90 counterclockwise' => [8, 20, 40, 'bottom left'],
        ];
    }

    #[Test]
    #[DataProvider('orientationsDataProvider')]
    #[RequiresPhpExtension('exif')]
    public function exifOrientationIsApplied(int $orientation, int $width, int $height, string $corner): void
    {
        $image = imagecreatetruecolor(40, 20);
        imagefilledrectangle($image, 0, 0, 9, 9, (int)imagecolorallocate($image, 255, 0, 0));
        $file = $this->createJpegWithExif($image, $orientation);

        $result = $this->reencode($file, 'image/jpeg');

        $reencoded = imagecreatefromjpeg($result);
        self::assertInstanceOf(\GdImage::class, $reencoded);
        self::assertSame([$width, $height], [imagesx($reencoded), imagesy($reencoded)]);
        [$x, $y] = match ($corner) {
            'top left' => [3, 3],
            'top right' => [$width - 4, 3],
            'bottom right' => [$width - 4, $height - 4],
            default => [3, $height - 4],
        };
        $red = (imagecolorat($reencoded, $x, $y) >> 16) & 0xFF;
        self::assertGreaterThan(200, $red, 'red square expected ' . $corner);
    }

    #[Test]
    public function unsupportedTypesAreRejected(): void
    {
        $reencoder = new ImageReencoder();
        self::assertFalse($reencoder->supports('image/svg+xml'));

        $this->expectException(InvalidConfigurationException::class);
        $reencoder->reencode($this->createFile('x'), 'image/svg+xml');
    }

    private function reencode(string $file, string $mimeType): string
    {
        $result = (new ImageReencoder())->reencode($file, $mimeType);
        $this->files[] = $result;

        return $result;
    }

    private function createFile(string $content): string
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'uppload_test_');
        file_put_contents($file, $content);
        $this->files[] = $file;

        return $file;
    }

    /**
     * JPEG with an EXIF segment (APP1) containing only the orientation.
     */
    private function createJpegWithExif(\GdImage $image, int $orientation): string
    {
        ob_start();
        imagejpeg($image, null, 100);
        $jpeg = (string)ob_get_clean();
        // TIFF header (little endian), one IFD entry: tag 0x0112 (orientation), type SHORT, count 1
        $tiff = 'II*' . "\0" . pack('V', 8) . pack('v', 1) . pack('vvV', 0x0112, 3, 1) . pack('vv', $orientation, 0) . pack('V', 0);
        $app1 = 'Exif' . "\0\0" . $tiff;

        return $this->createFile(substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2));
    }
}
