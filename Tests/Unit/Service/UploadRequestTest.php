<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Tests\Unit\Service;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Service\UploadRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class UploadRequestTest extends UnitTestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function fileNamesDataProvider(): array
    {
        return [
            'allowed characters are kept' => ['image_01.png', 'image_01.png'],
            'spaces and special characters are replaced' => ['my photo (1).png', 'my_photo_1_.png'],
            'non-ASCII characters are replaced' => ['Äpfel.jpg', '_pfel.jpg'],
            'path separators are replaced' => ['../../evil.png', '_.._evil.png'],
            'leading dots are removed' => ['.hidden.png', 'hidden.png'],
            'only dots before the extension' => ['..png', 'png'],
        ];
    }

    #[Test]
    #[DataProvider('fileNamesDataProvider')]
    public function sanitizeFileNameKeepsOnlySafeCharacters(string $fileName, string $expected): void
    {
        self::assertSame($expected, UploadRequest::sanitizeFileName($fileName));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function publicUrlsDataProvider(): array
    {
        return [
            'path absolute to the web root' => ['https://example.com/', '/fileadmin/a.png', 'https://example.com/fileadmin/a.png'],
            'path absolute, installation in a subdirectory' => ['https://example.com/cms/', '/cms/fileadmin/a.png', 'https://example.com/cms/fileadmin/a.png'],
            'site-relative path' => ['https://example.com/cms/', 'fileadmin/a.png', 'https://example.com/cms/fileadmin/a.png'],
            'port is kept' => ['http://localhost:8080/', '/fileadmin/a.png', 'http://localhost:8080/fileadmin/a.png'],
            'absolute URL is kept' => ['https://example.com/', 'https://cdn.example.org/a.png', 'https://cdn.example.org/a.png'],
            'protocol-relative URL gets the scheme' => ['https://example.com/', '//cdn.example.org/a.png', 'https://cdn.example.org/a.png'],
            'without site URL: path absolute to the web root' => ['', 'fileadmin/a.png', '/fileadmin/a.png'],
        ];
    }

    #[Test]
    #[DataProvider('publicUrlsDataProvider')]
    public function getAbsoluteUrlAddsSchemeAndHostOfTheSite(string $siteUrl, string $publicUrl, string $expected): void
    {
        $request = new UploadRequest(null, null, '', '', '', $siteUrl);

        self::assertSame($expected, $request->getAbsoluteUrl($publicUrl));
    }

    #[Test]
    public function sanitizeFileNameGeneratesANameIfNothingIsLeft(): void
    {
        self::assertMatchesRegularExpression('/^file_[\w]+$/', UploadRequest::sanitizeFileName(''));
        self::assertMatchesRegularExpression('/^file_[\w]+$/', UploadRequest::sanitizeFileName('...'));
    }
}
