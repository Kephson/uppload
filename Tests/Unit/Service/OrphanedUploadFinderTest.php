<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Tests\Unit\Service;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Service\OrphanedUploadFinder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class OrphanedUploadFinderTest extends UnitTestCase
{
    /**
     * @return array<string, array{string, int|null}>
     */
    public static function signedLinksDataProvider(): array
    {
        return [
            'absolute signed link' => ['https://example.com/index.php?eID=dumpFile&t=f&f=12&token=abc', 12],
            'URL without host' => ['http:///index.php?eID=dumpFile&t=f&f=5&token=abc', 5],
            'in a subdirectory' => ['/cms/index.php?eID=dumpFile&t=f&f=7&token=abc', 7],
            'HTML encoded' => ['/index.php?eID=dumpFile&amp;t=f&amp;f=3&amp;token=abc', 3],
            'processed file' => ['/index.php?eID=dumpFile&t=p&p=12&token=abc', null],
            'other eID' => ['/index.php?eID=other&t=f&f=12', null],
            'no number' => ['/index.php?eID=dumpFile&t=f&f=1a&token=abc', null],
            'public URL' => ['https://example.com/fileadmin/form_uploads/a.png', null],
        ];
    }

    #[Test]
    #[DataProvider('signedLinksDataProvider')]
    public function getFileUidOfSignedLinkReturnsTheFileUid(string $url, ?int $expected): void
    {
        self::assertSame($expected, OrphanedUploadFinder::getFileUidOfSignedLink($url));
    }
}
