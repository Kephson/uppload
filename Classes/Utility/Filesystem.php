<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Utility;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Exception\InvalidArgument\InvalidUploadDirectoryException;
use Exception;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;

/**
 * Filesystem.
 */
final class Filesystem
{
    /**
     * Check if an absolute path is allowed (inside the public path, var path or lockRootPath).
     */
    public static function isPathValid(string $absolutePath): bool
    {
        return $absolutePath !== '' && GeneralUtility::isAllowedAbsPath($absolutePath);
    }

    /**
     * Get the absolute filesystem path (without trailing slash) of a folder in a local FAL storage.
     */
    public static function getAbsoluteFolderPath(Folder $folder): string
    {
        $storage = $folder->getStorage();
        if ($storage->getDriverType() !== 'Local') {
            throw new InvalidUploadDirectoryException('Upload folder must be in a local storage.', 4810257392);
        }

        // Same calculation as LocalDriver::calculateBasePath()
        $configuration = $storage->getConfiguration();
        $basePath = trim((string)($configuration['basePath'] ?? ''));
        if ($basePath === '') {
            // LocalDriver rejects this as well; never fall back to the web root
            throw new InvalidUploadDirectoryException('Storage of the upload folder has no base path.', 4810257397);
        }
        if (($configuration['pathType'] ?? 'relative') === 'relative') {
            $basePath = Environment::getPublicPath() . '/' . $basePath;
        }

        return rtrim(PathUtility::getCanonicalPath(rtrim($basePath, '/') . '/' . ltrim($folder->getIdentifier(), '/')), '/');
    }

    /**
     * Generate a random string of letters and digits (e.g. a folder name).
     *
     * @throws Exception if no source of randomness is available
     */
    public static function getRandomDirName(int $length = 10): string
    {
        $set = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIKLMNPQRSTUVWXYZ0123456789';
        $string = '';

        for ($i = 1; $i <= $length; ++$i) {
            $string .= $set[random_int(0, (strlen($set) - 1))];
        }

        return $string;
    }
}
