<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Tests\Unit\Utility;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Utility\ExtensionSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ExtensionSettingsTest extends UnitTestCase
{
    #[Test]
    public function getFrontendUserGroupsReturnsPositiveUniqueUids(): void
    {
        self::assertSame([3, 5], $this->createSettings(['frontend_user_groups' => ' 3, 5,0, -1, 3, abc'])->getFrontendUserGroups());
        self::assertSame([], $this->createSettings([])->getFrontendUserGroups());
    }

    /**
     * @return array<string, array{array<string, string>, bool, list<int>, bool}>
     */
    public static function uploadPermissionsDataProvider(): array
    {
        return [
            'login required, logged in' => [['frontend_user_required' => '1'], true, [1], true],
            'login required, visitor' => [['frontend_user_required' => '1'], false, [], false],
            'no login required, visitor' => [['frontend_user_required' => '0'], false, [], true],
            'groups, member' => [['frontend_user_groups' => '2,3'], true, [1, 3], true],
            'groups, not a member' => [['frontend_user_groups' => '2,3'], true, [1], false],
            'groups, visitor' => [['frontend_user_groups' => '2,3'], false, [], false],
            'groups also require a login without "frontend_user_required"' => [['frontend_user_required' => '0', 'frontend_user_groups' => '2'], false, [], false],
        ];
    }

    /**
     * @param array<string, string> $settings
     * @param list<int> $groupIds
     */
    #[Test]
    #[DataProvider('uploadPermissionsDataProvider')]
    public function isUploadAllowedChecksLoginAndGroups(array $settings, bool $isLoggedIn, array $groupIds, bool $expected): void
    {
        self::assertSame($expected, $this->createSettings($settings)->isUploadAllowed($isLoggedIn, $groupIds));
    }

    /**
     * @param array<string, string> $settings
     */
    private function createSettings(array $settings): ExtensionSettings
    {
        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturn($settings);

        return new ExtensionSettings($extensionConfiguration, new Context());
    }
}
