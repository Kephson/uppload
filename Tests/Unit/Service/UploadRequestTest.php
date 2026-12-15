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

    #[Test]
    public function sanitizeFileNameGeneratesANameIfNothingIsLeft(): void
    {
        self::assertMatchesRegularExpression('/^file_[\w]+$/', UploadRequest::sanitizeFileName(''));
        self::assertMatchesRegularExpression('/^file_[\w]+$/', UploadRequest::sanitizeFileName('...'));
    }
}
