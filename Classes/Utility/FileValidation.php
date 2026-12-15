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
use EHAERER\Uppload\Statics\MimeTypes;
use TYPO3\CMS\Core\Resource\Security\FileNameValidator;
use TYPO3\CMS\Core\Utility\GeneralUtility;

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
        'html', 'htm', 'xhtml', 'xht', 'shtml', 'mht', 'mhtml',
        'xml', 'xsl', 'xslt',
        'js', 'mjs',
    ];

    /**
     * Image types the upload dialog can read in the browser (canvas): only these are offered for selection.
     */
    public const SELECTABLE_MIME_TYPES = [
        'image/jpeg', 'image/pjpeg', 'image/x-citrix-jpeg',
        'image/png', 'image/x-png', 'image/x-citrix-png', 'image/vnd.mozilla.apng',
        'image/gif', 'image/webp', 'image/bmp',
    ];

    /**
     * Formats the upload dialog can write (canvas output) with their file extensions, in order of preference.
     */
    public const OUTPUT_MIME_TYPES = [
        'image/jpeg' => ['jpg', 'jpeg', 'jpe'],
        'image/webp' => ['webp'],
        'image/png' => ['png'],
    ];

    public function __construct(private readonly FileNameValidator $fileNameValidator) {}

    /**
     * MIME types the upload dialog offers for selection: image types of the allowed file extensions
     * that the browser can read. Extensions that are never allowed or blocked by TYPO3 are left out.
     *
     * @param string $allowedExtensions CSV list of allowed file extensions
     * @return string[]
     */
    public function getSelectableMimeTypes(string $allowedExtensions): array
    {
        $mimeTypes = [];
        foreach ($this->getUsableExtensions($allowedExtensions) as $extension) {
            foreach (MimeTypes::$mimeTypes[$extension] ?? [] as $mimeType) {
                if (in_array($mimeType, self::SELECTABLE_MIME_TYPES, true)) {
                    $mimeTypes[$mimeType] = $mimeType;
                }
            }
        }

        return array_values($mimeTypes);
    }

    /**
     * MIME type the upload dialog converts images to before the upload: the first of JPEG, WebP and PNG whose file
     * extension is allowed, or an empty string if none is (uploads are rejected then). With JPEG, images with
     * transparency are still uploaded as PNG.
     *
     * @param string $allowedExtensions CSV list of allowed file extensions
     */
    public function getOutputMimeType(string $allowedExtensions): string
    {
        $extensions = $this->getUsableExtensions($allowedExtensions);
        foreach (self::OUTPUT_MIME_TYPES as $mimeType => $outputExtensions) {
            if (array_intersect($outputExtensions, $extensions) !== []) {
                return $mimeType;
            }
        }

        return '';
    }

    /**
     * Allowed file extensions (lower case) that pass the same checks as an upload in checkFileExtension().
     *
     * @return string[]
     */
    private function getUsableExtensions(string $allowedExtensions): array
    {
        $extensions = array_unique(array_map('strtolower', GeneralUtility::trimExplode(',', $allowedExtensions, true)));

        return array_values(array_filter(
            $extensions,
            fn(string $extension): bool => !in_array($extension, self::ALWAYS_DENIED_EXTENSIONS, true)
                && $this->fileNameValidator->isValid('image.' . $extension)
        ));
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
