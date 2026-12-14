<?php

declare(strict_types=1);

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
final class FileValidation
{
    /**
     * File extensions that are never allowed, independent of the configuration: browsers execute scripts in these files
     * when they are opened from the public upload folder (stored XSS). The upload dialog never creates such files
     * (canvas output is PNG, JPEG or WebP).
     */
    public const ALWAYS_DENIED_EXTENSIONS = [
        'svg', 'svgz',
        'html', 'htm', 'xhtml', 'xht', 'shtml',
        'xml', 'xsl', 'xslt',
        'js', 'mjs',
    ];

    public function __construct(private readonly FileNameValidator $fileNameValidator)
    {
    }

    /**
     * Checks file extension.
     *
     * @param string $fileName Filename to check
     * @param string $allowedExtensions CSV list of allowed file extensions
     */
    public function checkFileExtension(string $fileName, string $allowedExtensions): void
    {
        $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $extensions = array_map('strtolower', GeneralUtility::trimExplode(',', $allowedExtensions, true));

        // never allow file types with active content, even if configured
        if (in_array($fileExtension, self::ALWAYS_DENIED_EXTENSIONS, true)) {
            throw new InvalidFileExtensionException('File type can contain active content and is never allowed.', 8599316583);
        }

        // check if file extension is allowed (configuration record)
        if (!in_array($fileExtension, $extensions, true)) {
            throw new InvalidFileExtensionException('File extension is not allowed.', 8599316582);
        }

        // check if file extension is allowed on this TYPO3 installation
        if (!$this->fileNameValidator->isValid($fileName)) {
            throw new InvalidFileExtensionException('File extension is not allowed on this TYPO3 installation.', 9155181056);
        }
    }

    /**
     * Detects the MIME type of the file content with ext-fileinfo (required by composer.json).
     *
     * Returns an empty string if it can not be detected, so the MIME check fails. Never falls back to the MIME type
     * sent by the client or to shell commands.
     *
     * @return string MIME type incl. optional parameters, e.g. "image/png; charset=binary"
     */
    public function getMimeType(string $filePath): string
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return '';
        }

        $mimeType = (new \finfo(FILEINFO_MIME))->file($filePath);

        return is_string($mimeType) ? $mimeType : '';
    }

    /**
     * Whether allowed MIME types are known for the extension of the given file name (see MimeTypes::$mimeTypes).
     */
    public function hasMimeTypeMapping(string $fileName): bool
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
    public function checkMimeType(string $filePath, ?string $fileName = null): bool
    {
        $extension = strtolower(pathinfo($fileName ?? $filePath, PATHINFO_EXTENSION));
        if (!array_key_exists($extension, MimeTypes::$mimeTypes)) {
            return false;
        }

        $mimeType = strtolower(trim(explode(';', $this->getMimeType($filePath))[0]));

        return in_array($mimeType, MimeTypes::$mimeTypes[$extension], true);
    }
}
