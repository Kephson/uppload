<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Utility;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Exception\InvalidArgument\InvalidConfigurationException;
use EHAERER\Uppload\Exception\InvalidArgument\InvalidUploadDirectoryException;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderAccessPermissionsException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Resolves the configured upload folder (FAL combined identifier, e.g. "1:form_uploads").
 *
 * Shared by the upload middleware and the cleanup command.
 */
final class UploadFolder implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public function __construct(private readonly StorageRepository $storageRepository) {}

    /**
     * @param string $uploadPath Combined identifier "<storage uid>:<folder>"
     * @param bool $create Create a missing folder (incl. parent folders)
     *
     * @throws InvalidConfigurationException if the upload path is not a combined identifier
     * @throws InvalidUploadDirectoryException|InsufficientFolderAccessPermissionsException if the storage is missing, not local, or the folder is missing
     *                                         and can not (or must not) be created
     */
    /**
     * Whether the file is inside the folder with the combined identifier, e.g. "1:/form_uploads/" or "1:form_uploads"
     * (incl. subfolders).
     */
    public static function containsFile(string $folder, File $file): bool
    {
        [$storageUid, $identifier] = array_pad(explode(':', $folder, 2), 2, '');
        $identifier = '/' . trim($identifier, '/') . '/';

        return $identifier !== '//'
            && MathUtility::canBeInterpretedAsInteger($storageUid)
            && (int)$storageUid === $file->getStorage()->getUid()
            && str_starts_with($file->getIdentifier(), $identifier);
    }

    /**
     * @throws InsufficientFolderAccessPermissionsException
     */
    public function get(string $uploadPath, bool $create = true): Folder
    {
        [$storageUid, $folderIdentifier] = array_pad(explode(':', $uploadPath, 2), 2, '');
        $folderIdentifier = trim($folderIdentifier, '/');
        if (!MathUtility::canBeInterpretedAsInteger($storageUid) || (int)$storageUid < 1 || $folderIdentifier === '') {
            throw new InvalidConfigurationException(
                'Upload path must be a folder in a storage, e.g. "1:form_uploads".',
                4810257393
            );
        }

        $storage = $this->storageRepository->findByUid((int)$storageUid);
        if ($storage === null) {
            throw new InvalidUploadDirectoryException('Storage of the upload folder does not exist.', 4810257394);
        }
        // Checked here as well, so no folder is created in a storage that can not be used. Not public storages are
        // allowed: TYPO3 delivers their files with signed links (eID "dumpFile"), see ProtectedUploadDelivery
        if ($storage->getDriverType() !== 'Local') {
            throw new InvalidUploadDirectoryException('Upload folder must be in a local storage.', 4810257395);
        }
        // Files are added (and deleted by the cleanup command) via FAL, which requires a writable storage
        if (!$storage->isWritable()) {
            throw new InvalidUploadDirectoryException('Storage of the upload folder is not writable.', 4810257399);
        }

        if ($storage->hasFolder('/' . $folderIdentifier . '/')) {
            return $storage->getFolder('/' . $folderIdentifier . '/');
        }
        if (!$create) {
            throw new InvalidUploadDirectoryException('Upload folder does not exist.', 4810257398);
        }

        // Create a missing upload folder (incl. parent folders) on the first upload
        try {
            $folder = $storage->createFolder($folderIdentifier);
        } catch (\Throwable $exception) {
            throw new InvalidUploadDirectoryException(
                'Upload folder does not exist and could not be created.',
                4810257396,
                $exception
            );
        }
        $this->logger?->notice('Created missing upload folder "' . $storageUid . ':' . $folder->getIdentifier() . '".');

        return $folder;
    }
}
