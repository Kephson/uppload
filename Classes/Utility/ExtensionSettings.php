<?php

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
class ExtensionSettings
{
    public const EXTKEY = 'uppload';

    /**
     * Powermail field type of the image upload field (see Configuration/TsConfig/Page/Page.tsconfig)
     */
    public const POWERMAIL_FIELD_TYPE = 'imageUpload';

    /**
     * Get all extension settings.
     */
    public static function getAll(): array
    {
        return (array)GeneralUtility::makeInstance(ExtensionConfiguration::class)->get(self::EXTKEY);
    }

    /**
     * Upload folder as combined identifier "<storage uid>:<folder>" (default "1:form_uploads").
     */
    public static function getUploadPath(?array $settings = null): string
    {
        $settings ??= self::getAll();

        return trim((string)($settings['upload_path'] ?? '')) ?: '1:form_uploads';
    }

    /**
     * Whether uploads require a logged-in frontend user. Defaults to true if the setting is missing.
     */
    public static function isFrontendUserRequired(?array $settings = null): bool
    {
        $settings ??= self::getAll();

        return (bool)($settings['frontend_user_required'] ?? true);
    }

    /**
     * Whether uploaded file URLs and error messages are stored in the frontend user session. Defaults to true if the
     * setting is missing. Required to validate image upload fields on form submit.
     */
    public static function isSaveSessionEnabled(?array $settings = null): bool
    {
        $settings ??= self::getAll();

        return (bool)($settings['save_session'] ?? true);
    }

    /**
     * Maximum file size in bytes (setting "max_file_size" in KB). 0 = no own limit.
     */
    public static function getMaxFileSize(?array $settings = null): int
    {
        $settings ??= self::getAll();

        return max(0, (int)($settings['max_file_size'] ?? 10240)) * 1024;
    }

    /**
     * Maximum image width in pixels. 0 = no limit.
     */
    public static function getMaxImageWidth(?array $settings = null): int
    {
        $settings ??= self::getAll();

        return max(0, (int)($settings['max_image_width'] ?? 2000));
    }

    /**
     * Maximum image height in pixels. 0 = no limit.
     */
    public static function getMaxImageHeight(?array $settings = null): int
    {
        $settings ??= self::getAll();

        return max(0, (int)($settings['max_image_height'] ?? 2000));
    }

    /**
     * Maximum number of upload requests per hour and frontend user (visitors who are not logged in: per IP address).
     * 0 = no limit.
     */
    public static function getRateLimit(?array $settings = null): int
    {
        $settings ??= self::getAll();

        return max(0, (int)($settings['rate_limit'] ?? 60));
    }

    /**
     * Whether the current visitor may upload files (login not required or frontend user logged in).
     * @throws AspectNotFoundException
     */
    public static function isUploadAllowedForCurrentUser(): bool
    {
        if (!self::isFrontendUserRequired()) {
            return true;
        }

        return (bool)GeneralUtility::makeInstance(Context::class)->getPropertyFromAspect('frontend.user', 'isLoggedIn', false);
    }
}
