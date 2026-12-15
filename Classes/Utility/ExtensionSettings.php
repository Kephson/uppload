<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Utility;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Access to the extension settings shared by the upload middleware and the frontend.
 */
final class ExtensionSettings
{
    public const EXTKEY = 'uppload';

    /**
     * Powermail field type of the image upload field (see Configuration/TsConfig/Page/Page.tsconfig)
     */
    public const POWERMAIL_FIELD_TYPE = 'imageUpload';

    public function __construct(
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly Context $context,
    ) {}

    /**
     * Get all extension settings.
     *
     * @return array<string, mixed>
     */
    public function getAll(): array
    {
        return (array)$this->extensionConfiguration->get(self::EXTKEY);
    }

    /**
     * Upload folder as combined identifier "<storage uid>:<folder>" (default "1:form_uploads").
     */
    public function getUploadPath(): string
    {
        $settings = $this->getAll();

        return trim((string)($settings['upload_path'] ?? '')) ?: '1:form_uploads';
    }

    /**
     * Whether uploads require a logged-in frontend user. Defaults to true if the setting is missing.
     */
    public function isFrontendUserRequired(): bool
    {
        $settings = $this->getAll();

        return (bool)($settings['frontend_user_required'] ?? true);
    }

    /**
     * Whether uploaded file URLs are stored in the frontend user session. Defaults to true if the
     * setting is missing. Required to validate image upload fields on form submit.
     */
    /**
     * Uids of the frontend user groups that may upload (setting "frontend_user_groups"); empty = no restriction.
     *
     * @return int[]
     */
    public function getFrontendUserGroups(): array
    {
        $settings = $this->getAll();
        $groups = GeneralUtility::intExplode(',', (string)($settings['frontend_user_groups'] ?? ''), true);

        return array_values(array_unique(array_filter($groups, static fn(int $uid): bool => $uid > 0)));
    }

    public function isSaveSessionEnabled(): bool
    {
        $settings = $this->getAll();

        return (bool)($settings['save_session'] ?? true);
    }

    /**
     * Allowed file extensions (CSV, default "jpg,png,jpeg").
     */
    public function getFileExtensions(): string
    {
        $settings = $this->getAll();

        return trim((string)($settings['file_extensions'] ?? '')) ?: 'jpg,png,jpeg';
    }

    /**
     * Whether the MIME type of the file content must match the file extension. Defaults to true if the setting is missing.
     */
    public function isMimeCheckEnabled(): bool
    {
        $settings = $this->getAll();

        return (bool)($settings['check_mime'] ?? true);
    }

    /**
     * Whether every upload is stored in a new random subfolder. Defaults to false.
     */
    /**
     * Whether raster images are re-encoded before they are stored (default), removing metadata and hidden data.
     */
    public function isReencodeImagesEnabled(): bool
    {
        $settings = $this->getAll();

        return (bool)($settings['reencode_images'] ?? true);
    }

    public function isObscureDirEnabled(): bool
    {
        $settings = $this->getAll();

        return (bool)($settings['obscure_dir'] ?? false);
    }

    /**
     * Maximum file size in bytes (setting "max_file_size" in KB). 0 = no own limit.
     */
    /**
     * Whether uploaded files get a random name (default) instead of the sanitized client file name.
     */
    public function isRandomFileNameEnabled(): bool
    {
        $settings = $this->getAll();

        return (bool)($settings['random_file_name'] ?? true);
    }

    public function getMaxFileSize(): int
    {
        $settings = $this->getAll();

        return max(0, (int)($settings['max_file_size'] ?? 10240)) * 1024;
    }

    /**
     * Maximum image width in pixels. 0 = no limit.
     */
    public function getMaxImageWidth(): int
    {
        $settings = $this->getAll();

        return max(0, (int)($settings['max_image_width'] ?? 2000));
    }

    /**
     * Maximum image height in pixels. 0 = no limit.
     */
    public function getMaxImageHeight(): int
    {
        $settings = $this->getAll();

        return max(0, (int)($settings['max_image_height'] ?? 2000));
    }

    /**
     * Maximum number of upload requests per hour and frontend user (visitors who are not logged in: per IP address).
     * 0 = no limit.
     */
    public function getRateLimit(): int
    {
        $settings = $this->getAll();

        return max(0, (int)($settings['rate_limit'] ?? 60));
    }

    /**
     * Whether the current visitor may upload files (login not required or frontend user logged in).
     * @throws AspectNotFoundException
     */
    public function isUploadAllowedForCurrentUser(): bool
    {
        $groupIds = $this->context->getPropertyFromAspect('frontend.user', 'groupIds', []);

        return $this->isUploadAllowed(
            (bool)$this->context->getPropertyFromAspect('frontend.user', 'isLoggedIn', false),
            is_array($groupIds) ? array_map('intval', $groupIds) : []
        );
    }

    /**
     * Whether a frontend user may upload: with configured groups only logged-in members of one of them, otherwise
     * every logged-in user and, if no login is required, also visitors.
     *
     * @param int[] $groupIds Uids of the frontend user groups of the user
     */
    public function isUploadAllowed(bool $isLoggedIn, array $groupIds): bool
    {
        $allowedGroups = $this->getFrontendUserGroups();
        if ($allowedGroups !== []) {
            return $isLoggedIn && array_intersect($allowedGroups, $groupIds) !== [];
        }

        return $isLoggedIn || !$this->isFrontendUserRequired();
    }
}
