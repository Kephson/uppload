<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Service;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Domain\Repository\UploadRepository;
use EHAERER\Uppload\Exception\AuthenticationException;
use EHAERER\Uppload\Exception\AuthorizationException;
use EHAERER\Uppload\Exception\InvalidArgument;
use EHAERER\Uppload\Exception\InvalidArgumentException;
use EHAERER\Uppload\RateLimiter\CacheStorage;
use EHAERER\Uppload\Security\UploadToken;
use EHAERER\Uppload\Utility\ExtensionSettings;
use EHAERER\Uppload\Utility\Filesystem;
use EHAERER\Uppload\Utility\FileValidation;
use EHAERER\Uppload\Utility\UploadFolder;
use Psr\Http\Message\UploadedFileInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Resource\Exception\IllegalFileExtensionException;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderAccessPermissionsException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Validation\ResultException;

/**
 * Handles uploads: checks the request, validates the file and adds it to the upload folder via FAL.
 *
 * Stateless; every problem is reported with an exception of EHAERER\Uppload\Exception (see Middleware\Upload for
 * the HTTP status codes).
 */
final class UploadService
{
    public function __construct(
        private readonly ExtensionSettings $extensionSettings,
        private readonly UploadFolder $uploadFolder,
        private readonly FileValidation $fileValidation,
        private readonly UploadToken $uploadToken,
        private readonly CacheStorage $rateLimiterStorage,
        private readonly ImageReencoder $imageReencoder,
        private readonly UploadRepository $uploadRepository,
    ) {}

    /**
     * New upload token for the frontend user of the request.
     *
     * @throws AuthenticationException|AuthorizationException if the user may not upload
     */
    public function createToken(UploadRequest $request): string
    {
        $this->assertFrontendUser($request);

        return $this->uploadToken->create($request->getFrontendUserId());
    }

    /**
     * Upload the file of the request and return its public URL.
     *
     * @throws InvalidArgumentException|AuthenticationException|AuthorizationException
     * @throws InsufficientFolderAccessPermissionsException
     */
    public function upload(UploadRequest $request): string
    {
        // Only requests with a token from a rendered upload form (bound to the frontend user) are accepted
        if (!$this->uploadToken->isValid($request->token, $request->getFrontendUserId())) {
            throw new InvalidArgument\InvalidRequestTokenException('Upload token is missing, invalid or expired.', 5523907141);
        }
        $this->consumeRateLimit($request);

        $this->assertFrontendUser($request);
        $uploadFolder = $this->getUploadFolder();

        $uploadedFile = $this->getUploadedFile($request);
        $this->fileValidation->checkFileExtension($request->fileName, $this->extensionSettings->getFileExtensions());

        // Check the content while the file is still in the (non-public) temporary location, then add it via FAL
        [$temporaryPath, $isCopy] = $this->getTemporaryFilePath($uploadedFile);
        $reencodedPath = null;
        try {
            $this->validateFile($temporaryPath, $request->fileName);
            $reencodedPath = $this->reencodeImage($temporaryPath);
            $file = $this->addFile($reencodedPath ?? $temporaryPath, $this->getTargetFolder($uploadFolder), $request);
        } finally {
            // FAL moves the added file; copies that were not added (validation failed) are removed here
            foreach ([$isCopy ? $temporaryPath : null, $reencodedPath] as $path) {
                if ($path !== null && is_file($path)) {
                    @unlink($path);
                }
            }
        }

        $fileUrl = $this->getFileUrl($file, $request);
        // Tracked for the command uppload:cleanup (submitted with a form? stored mail?)
        $this->uploadRepository->add($file->getUid(), $uploadFolder->getCombinedIdentifier(), $fileUrl, time());

        if ($this->extensionSettings->isSaveSessionEnabled()) {
            // Checked on form submit (see EventListener\ValidateImageUploadFields)
            $request->getUploadSession()?->addUploadedFileUrl($fileUrl);
        }

        return $fileUrl;
    }

    /**
     * The user may upload: logged in if required, member of an allowed group if groups are configured.
     *
     * @throws AuthenticationException if a login is required and nobody is logged in
     * @throws AuthorizationException if the logged-in user is not member of an allowed group
     */
    private function assertFrontendUser(UploadRequest $request): void
    {
        if ($this->extensionSettings->isUploadAllowed($request->isFrontendUserLoggedIn(), $request->getFrontendUserGroupIds())) {
            return;
        }
        if (!$request->isFrontendUserLoggedIn()) {
            throw new AuthenticationException('TYPO3 user session invalid.', 2275184029);
        }

        throw new AuthorizationException('Frontend user is not member of a group that may upload.', 2275184030);
    }

    /**
     * Count the request against the rate limit of the frontend user (not logged in: the IP address).
     *
     * @throws InvalidArgument\RateLimitExceededException
     */
    private function consumeRateLimit(UploadRequest $request): void
    {
        $limit = $this->extensionSettings->getRateLimit();
        if ($limit <= 0) {
            return;
        }

        $frontendUserId = $request->getFrontendUserId();
        $key = $frontendUserId > 0 ? 'user-' . $frontendUserId : 'ip-' . $request->remoteAddress;
        $factory = new RateLimiterFactory(
            [
                'id' => 'uppload-upload',
                'policy' => 'sliding_window',
                'limit' => $limit,
                'interval' => '1 hour',
            ],
            $this->rateLimiterStorage
        );

        $rateLimit = $factory->create($key)->consume();
        if (!$rateLimit->isAccepted()) {
            throw new InvalidArgument\RateLimitExceededException(
                'Too many uploads, please try again later.',
                5523907142,
                max(1, $rateLimit->getRetryAfter()->getTimestamp() - time())
            );
        }
    }

    /**
     * The configured upload folder (created if missing); it must be public and inside the allowed paths.
     *
     * @throws InvalidArgument\InvalidConfigurationException|InvalidArgument\InvalidUploadDirectoryException|InsufficientFolderAccessPermissionsException
     */
    private function getUploadFolder(): Folder
    {
        $folder = $this->uploadFolder->get($this->extensionSettings->getUploadPath());
        // Files of not public storages get signed links of TYPO3 (eID "dumpFile") instead of a URL of the web server
        if ($folder->getStorage()->isPublic() && (string)$folder->getPublicUrl() === '') {
            throw new InvalidArgument\InvalidUploadDirectoryException('Upload folder is not publicly accessible.', 4810257391);
        }
        if (!Filesystem::isPathValid(Filesystem::getAbsoluteFolderPath($folder))) {
            throw new InvalidArgument\InvalidUploadDirectoryException('Upload directory not valid.', 9682925034);
        }

        return $folder;
    }

    /**
     * The uploaded file of the request; a single file without PHP upload error is required.
     *
     * @throws InvalidArgumentException|InvalidArgument\InvalidFileSizeException
     */
    private function getUploadedFile(UploadRequest $request): UploadedFileInterface
    {
        $uploadedFile = $request->uploadedFile;
        if ($uploadedFile === null) {
            throw new InvalidArgumentException('No file uploaded.', 3861047215);
        }
        if (in_array($uploadedFile->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new InvalidArgument\InvalidFileSizeException('File exceeds the maximum upload size of PHP.', 3861047221);
        }
        if ($uploadedFile->getError() !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('File upload failed (error ' . $uploadedFile->getError() . ').', 3861047216);
        }

        return $uploadedFile;
    }

    /**
     * Get a local, non-public file with the content of the upload for validation.
     *
     * Normally this is the PHP upload temp file. If the uploaded file only provides a stream, its content is copied
     * into a temporary file in var/transient/ (moved by FAL, or deleted if the upload is rejected).
     *
     * @return array{0: string, 1: bool} Path of the temporary file and whether it is a copy
     */
    private function getTemporaryFilePath(UploadedFileInterface $uploadedFile): array
    {
        $stream = $uploadedFile->getStream();
        $uri = $stream->getMetadata('uri');
        if (is_string($uri) && is_uploaded_file($uri)) {
            return [$uri, false];
        }

        $temporaryPath = GeneralUtility::tempnam('uppload_');
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $handle = fopen($temporaryPath, 'wb');
        if ($handle === false) {
            throw new InvalidArgument\InvalidUploadDirectoryException('Failed to create temporary file.', 3861047220);
        }
        while (!$stream->eof()) {
            fwrite($handle, $stream->read(8192));
        }
        fclose($handle);
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        return [$temporaryPath, true];
    }

    /**
     * Validate the file (size, MIME type, image dimensions) before it is added to the public upload folder.
     *
     * @param string $temporaryPath Local, non-public file with the content of the upload
     * @param string $fileName Sanitized client file name (the temporary file has no extension)
     * @throws InvalidArgument\InvalidMimeTypeException
     * @throws InvalidArgument\InvalidFileSizeException
     * @throws InvalidArgument\InvalidImageDimensionsException
     * @throws InvalidArgument\InvalidConfigurationException
     */
    private function validateFile(string $temporaryPath, string $fileName): void
    {
        $checkMime = $this->extensionSettings->isMimeCheckEnabled();
        // An allowed extension without MIME type mapping is a configuration error (fail closed, logged as server error)
        if ($checkMime && !$this->fileValidation->hasMimeTypeMapping($fileName)) {
            throw new InvalidArgument\InvalidConfigurationException(
                'No MIME type known for the file extension of "' . $fileName
                . '". Remove the extension from "file_extensions" or add it to MimeTypes::$mimeTypes.',
                2244399628
            );
        }

        $fileSize = (int)filesize($temporaryPath);
        $maxFileSize = $this->extensionSettings->getMaxFileSize();
        if ($maxFileSize > 0 && $fileSize > $maxFileSize) {
            throw new InvalidArgument\InvalidFileSizeException(
                'File exceeds the maximum file size of ' . $maxFileSize . ' bytes.',
                3861047222
            );
        }
        // Same limit as TYPO3's UploadedFile::moveTo() and ResourceStorage::addUploadedFile()
        $maxUploadFileSize = GeneralUtility::getMaxUploadFileSize() * 1024;
        if ($maxUploadFileSize > 0 && $fileSize >= $maxUploadFileSize) {
            throw new InvalidArgument\InvalidFileSizeException('File exceeds the maximum upload size of TYPO3.', 3861047217);
        }

        if ($checkMime && !$this->fileValidation->checkMimeType($temporaryPath, $fileName)) {
            throw new InvalidArgument\InvalidMimeTypeException('File mime type is not allowed.', 2244399627);
        }

        $this->validateImageDimensions($temporaryPath);
    }

    /**
     * Reject raster images larger than the configured maximum width / height (0 = no limit).
     *
     * Only applies to files detected as raster image (not SVG); their dimensions must be readable.
     *
     * @throws InvalidArgument\InvalidImageDimensionsException
     */
    private function validateImageDimensions(string $temporaryPath): void
    {
        $maxWidth = $this->extensionSettings->getMaxImageWidth();
        $maxHeight = $this->extensionSettings->getMaxImageHeight();
        if ($maxWidth === 0 && $maxHeight === 0) {
            return;
        }

        $mimeType = strtolower(trim(explode(';', $this->fileValidation->getMimeType($temporaryPath))[0]));
        if (!str_starts_with($mimeType, 'image/') || $mimeType === 'image/svg+xml') {
            return;
        }

        $size = @getimagesize($temporaryPath);
        if ($size === false) {
            throw new InvalidArgument\InvalidImageDimensionsException('Image dimensions could not be determined.', 3861047223);
        }
        [$width, $height] = $size;
        if (($maxWidth > 0 && $width > $maxWidth) || ($maxHeight > 0 && $height > $maxHeight)) {
            throw new InvalidArgument\InvalidImageDimensionsException(
                sprintf(
                    'Image is %d x %d pixels, the maximum is %s x %s pixels.',
                    $width,
                    $height,
                    $maxWidth > 0 ? (string)$maxWidth : 'any',
                    $maxHeight > 0 ? (string)$maxHeight : 'any'
                ),
                3861047224
            );
        }
    }

    /**
     * Re-encode raster images (setting "reencode_images") to remove metadata and hidden data.
     *
     * @return string|null Path of the re-encoded temporary file, null if the file is not re-encoded
     * @throws InvalidArgument\InvalidConfigurationException|InvalidArgument\InvalidMimeTypeException
     */
    private function reencodeImage(string $temporaryPath): ?string
    {
        if (!$this->extensionSettings->isReencodeImagesEnabled()) {
            return null;
        }
        $mimeType = strtolower(trim(explode(';', $this->fileValidation->getMimeType($temporaryPath))[0]));

        return $this->imageReencoder->supports($mimeType) ? $this->imageReencoder->reencode($temporaryPath, $mimeType) : null;
    }

    /**
     * The folder for this upload: the upload folder or, with "obscure_dir", a new random subfolder.
     *
     * @throws InvalidArgument\InvalidUploadDirectoryException if the subfolder can not be created
     */
    private function getTargetFolder(Folder $uploadFolder): Folder
    {
        if (!$this->extensionSettings->isObscureDirEnabled()) {
            return $uploadFolder;
        }

        try {
            return $uploadFolder->createFolder(Filesystem::getRandomDirName(20));
        } catch (\Throwable $exception) {
            throw new InvalidArgument\InvalidUploadDirectoryException('Failed to create upload directory.', 3861047225, $exception);
        }
    }

    /**
     * Add the validated file to the folder via FAL (file is indexed, FAL events are dispatched).
     *
     * The file gets a random name (setting "random_file_name") or the sanitized client file name; an existing file name
     * gets a number appended (FAL DuplicationBehavior::RENAME).
     *
     * @param string $temporaryPath Local file with the validated content (moved into the storage)
     */
    private function addFile(string $temporaryPath, Folder $targetFolder, UploadRequest $request): File
    {
        try {
            $file = $targetFolder->getStorage()->addFile(
                $temporaryPath,
                $targetFolder,
                $this->extensionSettings->isRandomFileNameEnabled()
                    ? Filesystem::getRandomFileName($request->fileName)
                    : $request->fileName,
                DuplicationBehavior::RENAME
            );
        } catch (ResultException $exception) {
            // TYPO3 resource consistency check (file extension / MIME type)
            throw new InvalidArgument\InvalidMimeTypeException('File mime type is not allowed.', 2244399629, $exception);
        } catch (IllegalFileExtensionException $exception) {
            throw new InvalidArgument\InvalidFileExtensionException('File extension is not allowed.', 3861047226, $exception);
        } catch (\Throwable $exception) {
            throw new InvalidArgument\InvalidUploadDirectoryException('Failed to add uploaded file.', 3861047218, $exception);
        }

        return $file;
    }

    /**
     * Absolute URL of the added file (value of the form field): URL in the public storage, or the signed link of TYPO3
     * (index.php?eID=dumpFile&…&token=…) for not public storages.
     */
    private function getFileUrl(File $file, UploadRequest $request): string
    {
        $publicUrl = (string)$file->getPublicUrl();
        if ($publicUrl === '') {
            throw new InvalidArgument\InvalidUploadDirectoryException('Uploaded file has no public URL.', 3861047219);
        }
        if (!$file->getStorage()->isPublic()) {
            // Signed link of TYPO3 ("…/index.php?eID=dumpFile&t=f&f=<uid>&token=<hmac>"): keep the signed parameters,
            // scheme, host and path of index.php come from the site URL like for public files
            // not parse_url(): the URL of the core can be invalid without host (e.g. "http:///index.php?…" in CLI)
            $query = (string)strstr(explode('#', $publicUrl, 2)[0], '?');
            $query = substr($query, 1);
            if ($query === '') {
                throw new InvalidArgument\InvalidUploadDirectoryException('Uploaded file has no signed link.', 3861047220);
            }
            return $request->getAbsoluteUrl('index.php?' . $query);
        }

        return $request->getAbsoluteUrl($publicUrl);
    }
}
