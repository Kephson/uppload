<?php

namespace EHAERER\Uppload\Utility;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Exception\InvalidArgument\InvalidFileExtensionException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Resource\Security\FileNameValidator;
use EHAERER\Uppload\Statics\MimeTypes;

/**
 * FileValidation.
 */
class FileValidation
{
    /**
     * Checks file extension.
     *
     * @param string $fileName Filename to check
     * @param string $allowedExtensions CSV list of allowed file extensions
     */
    public static function checkFileExtension(string $fileName, string $allowedExtensions): void
    {
        $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $extensions = GeneralUtility::trimExplode(',', $allowedExtensions, true);

        // check if file extension is allowed (configuration record)
        if (!in_array($fileExtension, $extensions)) {
            throw new InvalidFileExtensionException('File extension is not allowed.', 8599316582);
        }

        // check if file extension is allowed on this TYPO3 installation
        if (!GeneralUtility::makeInstance(FileNameValidator::class)->isValid($fileName)) {
            throw new InvalidFileExtensionException('File extension is not allowed on this TYPO3 installation.', 9155181056);
        }
    }

    /**
     * Retrieves MIME type from given file.
     *
     * @param string $filePath
     *
     * @return string
     */
    public static function getMimeType(string $filePath): string
    {
        if (function_exists('finfo_open')) {
            $info = @finfo_open(FILEINFO_MIME);
            if ($info) {
                $tempMime = @finfo_file($info, $filePath);
                finfo_close($info);
                if ($tempMime) {
                    return $tempMime;
                }
            }
        }

        if (function_exists('mime_content_type')) {
            return mime_content_type($filePath);
        }

        if (function_exists('exec') && function_exists('escapeshellarg')
			&& ($tempMime = trim(@exec('file -bi '.@escapeshellarg($filePath))))
		) {
            return $tempMime;
        }

        if (function_exists('pathinfo') && ($pathinfo = @pathinfo($filePath))
			&& (in_array($pathinfo['extension'], MimeTypes::$imageTypes) && $size = getimagesize($filePath))
		) {
            return $size['mime'];
        }

        // Fallback default which is totally insecure
        return $_FILES['file']['type'];
    }

    /**
     * Whether allowed MIME types are known for the extension of the given file name (see MimeTypes::$mimeTypes).
     */
    public static function hasMimeTypeMapping(string $fileName): bool
    {
        return array_key_exists(strtolower(pathinfo($fileName, PATHINFO_EXTENSION)), MimeTypes::$mimeTypes);
    }

    /**
     * Checks that the MIME type of the file content matches the file extension.
     *
     * Fails closed: files with an extension without MIME type mapping are never valid.
     *
     * @param string $filePath Path of the file to check (e.g. the PHP upload temp file)
     * @param string|null $fileName File name to take the extension from (defaults to $filePath)
     */
    public static function checkMimeType(string $filePath, ?string $fileName = null): bool
    {
        $extension = strtolower(pathinfo($fileName ?? $filePath, PATHINFO_EXTENSION));
        if (!array_key_exists($extension, MimeTypes::$mimeTypes)) {
            return false;
        }

        $mimeType = strtolower(trim(explode(';', self::getMimeType($filePath))[0]));

        return in_array($mimeType, MimeTypes::$mimeTypes[$extension], true);
    }
}
