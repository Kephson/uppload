<?php

namespace EHAERER\Uppload\Middleware;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Exception\InvalidArgument\InvalidMimeTypeException;
use Exception;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\StorageInterface;
use Throwable;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Resource\Exception\IllegalFileExtensionException;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderAccessPermissionsException;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Validation\ResultException;
use EHAERER\Uppload\Exception\AuthenticationException;
use EHAERER\Uppload\Exception\InvalidArgumentException;
use EHAERER\Uppload\Exception\InvalidArgument;
use EHAERER\Uppload\RateLimiter\CacheStorage;
use EHAERER\Uppload\Security\UploadToken;
use EHAERER\Uppload\Utility\ExtensionSettings;
use EHAERER\Uppload\Utility\Filesystem;
use EHAERER\Uppload\Utility\FileValidation;
use EHAERER\Uppload\Utility\UploadFolder;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * This class uploads files.
 */
class Upload implements MiddlewareInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * the extension key
     */
    const EXTKEY = 'uppload';

    /**
     * Request parameter (query or body) that marks a request as upload request: "?uppload=1"
     */
    public const REQUEST_PARAMETER = 'uppload';

    /**
     * Value of the request parameter for a new upload token: "GET ?uppload=token" (never cached, see TODO-052)
     */
    public const TOKEN_REQUEST_VALUE = 'token';

    /**
     * @var string
     */
    public const SESSION_KEY_PREFIX = 'uppload_';

    /**
     * Session key (with prefix: "uppload_files") of the list of uploaded file URLs (same value as returned to the client)
     */
    public const SESSION_KEY_FILES = 'files';

    /**
     * Session key (with prefix: "uppload_messages") of the list of error messages
     */
    public const SESSION_KEY_MESSAGES = 'messages';

    /**
     * Maximum number of entries kept per session list (oldest entries are dropped)
     */
    public const SESSION_MAX_ENTRIES = 50;

    private ?FrontendUserAuthentication $feUserObj = null;

    /**
     * Upload token sent by the client in the header "X-Uppload-Token"
     */
    private string $requestToken = '';

    private ?array $config = [
        'upload_path' => '1:form_uploads',
        'feuser_required' => true,
        'save_session' => true,
        'obscure_dir' => false,
        'check_mime' => true,
        'extensions' => 'jpg,png,jpeg',
        'max_file_size' => 10485760,
        'max_image_width' => 2000,
        'max_image_height' => 2000,
        'rate_limit' => 60,
    ];


    /**
     * Remote IP address of the client (rate limit key for visitors who are not logged in)
     */
    private string $remoteAddress = '';

    /**
     * Configured upload folder (FAL)
     */
    private ?Folder $uploadFolder = null;

    /**
     * Public URL of the uploaded file
     */
    private string $fileUrl = '';

    /**
     * Site path of the current request (e.g. "/" or "/subdirectory/")
     */
    private string $sitePath = '/';

    /**
     * File of the request field "file" (multipart/form-data)
     */
    private ?UploadedFileInterface $uploadedFile = null;

    public function __construct(
        private readonly ExtensionSettings $extensionSettings,
        private readonly UploadFolder $uploadFolderResolver,
        private readonly FileValidation $fileValidation,
        private readonly UploadToken $uploadToken,
        private readonly CacheStorage $rateLimiterStorage,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $parsedBody = $request->getParsedBody();
        $action = (is_array($parsedBody) ? $parsedBody[self::REQUEST_PARAMETER] ?? null : null)
            ?? $request->getQueryParams()[self::REQUEST_PARAMETER] ?? null;

        if ($action === self::TOKEN_REQUEST_VALUE) {
            return $this->handleTokenRequest($request);
        }
        if (!is_scalar($action) || (int)$action !== 1) {
            return $handler->handle($request);
        }
        if ($request->getMethod() !== 'POST') {
            // Answer with JSON like all other upload errors instead of throwing (TYPO3 error page)
            $exception = new InvalidArgumentException('Only POST requests are allowed.', 7886729332);
            return $this->getResponse($this->getErrorResponseContent($exception, false), 405)
                ->withHeader('Allow', 'POST');
        }
        try {
            $this->config = $this->getUploadConfig();
            $this->feUserObj = $request->getAttribute('frontend.user');
            $normalizedParams = $request->getAttribute('normalizedParams');
            $this->sitePath = $normalizedParams instanceof NormalizedParams ? $normalizedParams->getSitePath() : '/';
            $this->remoteAddress = $normalizedParams instanceof NormalizedParams ? $normalizedParams->getRemoteAddress() : '';
            $this->requestToken = $request->getHeaderLine(UploadToken::HEADER);
            $uploadedFile = $request->getUploadedFiles()['file'] ?? null;
            $this->uploadedFile = $uploadedFile instanceof UploadedFileInterface ? $uploadedFile : null;

            $this->handleUpload();

            // Return JSON-RPC response if upload process is successfully finished
            return $this->getResponse([
                'status' => 'ok',
                'url' => $this->fileUrl,
            ]);
        } catch (Throwable $exception) {
            if (!$this->isClientError($exception)) {
                $this->logger?->error('Upload failed: ' . $exception->getMessage(), ['exception' => $exception]);
            }
            $response = $this->getResponse($this->getErrorResponseContent($exception), $this->getStatusCode($exception));
            if ($exception instanceof InvalidArgument\RateLimitExceededException && $exception->retryAfter > 0) {
                $response = $response->withHeader('Retry-After', (string)$exception->retryAfter);
            }

            return $response;
        }
    }

    /**
     * Answer "GET ?uppload=token" with a new upload token for the current frontend user.
     *
     * The JavaScript requests it if an upload is rejected because of the token from the rendered form, e.g. if the
     * form is cached (Powermail "enableCaching") and the token expired or belongs to another frontend user.
     * Browsers do not allow other websites to read the response (same-origin policy), so it can not be used for CSRF.
     */
    protected function handleTokenRequest(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() !== 'GET') {
            $exception = new InvalidArgumentException('Only GET requests are allowed.', 7886729333);
            return $this->getResponse($this->getErrorResponseContent($exception, false), 405)
                ->withHeader('Allow', 'GET');
        }

        $this->feUserObj = $request->getAttribute('frontend.user');
        if ($this->extensionSettings->isFrontendUserRequired() && $this->getFrontendUserId() === 0) {
            $exception = new AuthenticationException('TYPO3 user session invalid.', 2275184030);
            return $this->getResponse($this->getErrorResponseContent($exception, false), 403);
        }

        return $this->getResponse([
            'status' => 'ok',
            'token' => $this->uploadToken->create($this->getFrontendUserId()),
        ]);
    }

    /**
     * Map an exception to the HTTP status code of the error response.
     */
    protected function getStatusCode(Throwable $exception): int
    {
        return match (true) {
            $exception instanceof AuthenticationException,
            $exception instanceof InvalidArgument\InvalidRequestTokenException => 403,
            $exception instanceof InvalidArgument\RateLimitExceededException => 429,
            $exception instanceof InvalidArgument\InvalidFileExtensionException,
            $exception instanceof InvalidArgument\InvalidMimeTypeException => 415,
            $exception instanceof InvalidArgument\InvalidFileSizeException => 413,
            $exception instanceof InvalidArgument\InvalidImageDimensionsException => 422,
            $exception instanceof InvalidArgument\InvalidConfigurationException,
            $exception instanceof InvalidArgument\InvalidUploadDirectoryException => 500,
            $exception instanceof InvalidArgumentException => 400,
            default => 500,
        };
    }

    /**
     * Client errors are expected (invalid upload, missing login); everything else is a server error.
     */
    protected function isClientError(Throwable $exception): bool
    {
        return $this->getStatusCode($exception) < 500;
    }

    /**
     * Get JSON payload for error responses and optionally add message to session.
     */
    protected function getErrorResponseContent(Throwable $exception, bool $storeInSession = true): array
    {
        $isOwnException = $exception instanceof InvalidArgumentException || $exception instanceof AuthenticationException;
        if ($isOwnException) {
            $className = str_replace('Exception', '', get_class($exception));
            $classNameShort = substr($className, strrpos($className, '\\') + 1);
            $key = GeneralUtility::camelCaseToLowerCaseUnderscored($classNameShort);
            $message = $exception->getMessage();
            $code = $exception->getCode();
        } else {
            // Do not expose details of foreign exceptions (paths, internals) to the client; they are logged instead
            $key = 'internal_error';
            $message = 'Internal error during upload.';
            $code = 0;
        }

        $data = [
            'message' => $message,
            'messageKey' => $key,
            'messageArguments' => [
                'filename' => $this->uploadedFile === null ? null : $this->getFileName(),
            ],
        ];

        if ($storeInSession && $this->config['save_session'] && $this->getFeUser() !== null) {
            $this->updateDataInSession($data, self::SESSION_KEY_MESSAGES);
        }

        return [
            'error' => array_merge($data, [
                'code' => $code,
            ]),
            'id' => '',
        ];
    }

    /**
     * Get JSON response for uppload
     */
    protected function getResponse(array $payload, int $status = 200): ResponseInterface
    {
        $response = new JsonResponse([], $status, [
            'Expires' => 'Mon, 26 Jul 1997 05:00:00 GMT',
            'Last-Modified' => gmdate('D, d M Y H:i:s') . ' GMT',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
        ]);

        $response->setPayload(array_merge([
            'jsonrpc' => '2.0',
        ], $payload));

        return $response;
    }

    /**
     * Handles incoming upload requests.
     * @throws Exception
     */
    public function handleUpload(): void
    {
        if (!count($this->config)) {
            throw new InvalidArgument\InvalidConfigurationException('Configuration record not found or invalid.', 7981491775);
        }

        // Only requests from a rendered upload form (signed token, bound to the frontend user) are accepted
        if (!$this->uploadToken->isValid($this->requestToken, $this->getFrontendUserId())) {
            throw new InvalidArgument\InvalidRequestTokenException('Upload token is missing, invalid or expired.', 5523907141);
        }

        $this->consumeRateLimit();

        $this->processConfig();
        $this->checkUploadConfig();

        // Check for valid FE user
        if ($this->config['feuser_required'] && empty($this->getFeUser()->user['username'])) {
            throw new AuthenticationException('TYPO3 user session invalid.', 2275184029);
        }

        // A single file in the field "file" is required
        if ($this->uploadedFile === null) {
            throw new InvalidArgumentException('No file uploaded.', 3861047215);
        }
        if (in_array($this->uploadedFile->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new InvalidArgument\InvalidFileSizeException('File exceeds the maximum upload size of PHP.', 3861047221);
        }
        if ($this->uploadedFile->getError() !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('File upload failed (error ' . $this->uploadedFile->getError() . ').', 3861047216);
        }

        // Check file extension
        $this->fileValidation->checkFileExtension($this->getFileName(), $this->config['extensions']);

        // Check the content while the file is still in the (non-public) temporary location, then add it via FAL
        [$temporaryPath, $isCopy] = $this->getTemporaryFilePath();
        try {
            $this->validateUploadedFile($temporaryPath);
            $this->uploadFile($temporaryPath, $this->getTargetFolder());
        } finally {
            // FAL moves the file; a copy that was not added (validation failed) is removed here
            if ($isCopy && is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    /**
     * Uid of the logged-in frontend user, 0 if nobody is logged in.
     */
    protected function getFrontendUserId(): int
    {
        return (int)($this->getFeUser()?->user['uid'] ?? 0);
    }

    /**
     * Count the request against the rate limit of the frontend user (not logged in: the IP address).
     *
     * @throws InvalidArgument\RateLimitExceededException
     */
    protected function consumeRateLimit(): void
    {
        $limit = (int)$this->config['rate_limit'];
        if ($limit <= 0) {
            return;
        }

        $frontendUserId = $this->getFrontendUserId();
        $key = $frontendUserId > 0 ? 'user-' . $frontendUserId : 'ip-' . $this->remoteAddress;
        $factory = new RateLimiterFactory(
            [
                'id' => 'uppload-upload',
                'policy' => 'sliding_window',
                'limit' => $limit,
                'interval' => '1 hour',
            ],
            $this->getRateLimiterStorage()
        );

        $rateLimit = $factory->create($key)->consume();
        if (!$rateLimit->isAccepted()) {
            $exception = new InvalidArgument\RateLimitExceededException('Too many uploads, please try again later.', 5523907142);
            $exception->retryAfter = max(1, $rateLimit->getRetryAfter()->getTimestamp() - time());
            throw $exception;
        }
    }

    protected function getRateLimiterStorage(): StorageInterface
    {
        return $this->rateLimiterStorage;
    }

    protected function getFeUser(): ?FrontendUserAuthentication
    {
        return $this->feUserObj;
    }

    protected function checkUploadConfig(): void
    {
        if ((string)$this->config['extensions'] === '') {
            throw new InvalidArgument\InvalidConfigurationException('Missing allowed file extension configuration.', 4166663264);
        }

        if (!Filesystem::isPathValid($this->config['upload_dir'])) {
            throw new InvalidArgument\InvalidUploadDirectoryException('Upload directory not valid.', 9682925034);
        }
    }

    /**
     * Gets the plugin configuration.
     */
    protected function getUploadConfig(): array
    {
        $extSettings = $this->extensionSettings->getAll();
        return [
            'upload_path' => $this->extensionSettings->getUploadPath(),
            'feuser_required' => $this->extensionSettings->isFrontendUserRequired(),
            'save_session' => $this->extensionSettings->isSaveSessionEnabled(),
            'obscure_dir' => (bool)$extSettings['obscure_dir'],
            'check_mime' => (bool)$extSettings['check_mime'],
            'extensions' => $extSettings['file_extensions'] ?: 'jpg,png,jpeg',
            'max_file_size' => $this->extensionSettings->getMaxFileSize(),
            'max_image_width' => $this->extensionSettings->getMaxImageWidth(),
            'max_image_height' => $this->extensionSettings->getMaxImageHeight(),
            'rate_limit' => $this->extensionSettings->getRateLimit(),
        ];
    }

    /**
     * Process the configuration: resolve the FAL folder (combined identifier) and its absolute path.
     */
    protected function processConfig(): void
    {
        $folder = $this->getUploadFolder();
        $publicUrl = $folder->getPublicUrl();
        if ($publicUrl === null || $publicUrl === '') {
            throw new InvalidArgument\InvalidUploadDirectoryException('Upload folder is not publicly accessible.', 4810257391);
        }

        $this->uploadFolder = $folder;
        $this->config['upload_dir'] = Filesystem::getAbsoluteFolderPath($folder);
    }

    /**
     * Get the configured upload folder (FAL combined identifier, e.g. "1:form_uploads"); a missing folder is created.
     *
     * @throws InvalidArgument\InvalidConfigurationException if the upload path is not a combined identifier
     * @throws InvalidArgument\InvalidUploadDirectoryException|InsufficientFolderAccessPermissionsException if the storage is missing, not public / local or the folder can not be created
     */
    protected function getUploadFolder(): Folder
    {
        return $this->uploadFolderResolver->get((string)$this->config['upload_path']);
    }

    /**
     * Make a public URL usable from any page: site-relative URLs (e.g. "fileadmin/...") get the site path as prefix,
     * absolute paths and URLs (e.g. "/fileadmin/...", "https://cdn...", "//cdn...") are kept.
     */
    protected function getWebAbsoluteUrl(string $publicUrl): string
    {
        if (str_starts_with($publicUrl, '/') || preg_match('#^[a-z][a-z0-9+.-]*://#i', $publicUrl)) {
            return $publicUrl;
        }

        return rtrim($this->sitePath, '/') . '/' . $publicUrl;
    }

    /**
     * Gets the sanitized client file name of the uploaded file.
     */
    protected function getFileName(): string
    {
        $filename = (string)$this->uploadedFile?->getClientFilename();
        if ($filename === '') {
            $filename = uniqid('file_', true);
        }

        return preg_replace('#[^\w._]+#', '_', $filename);
    }

    /**
     * Get the folder for this upload: the configured upload folder or, with "obscure_dir", a new random subfolder.
     *
     * @throws InvalidArgument\InvalidUploadDirectoryException if the subfolder can not be created
     */
    protected function getTargetFolder(): Folder
    {
        if (!$this->config['obscure_dir']) {
            return $this->uploadFolder;
        }

        try {
            return $this->uploadFolder->createFolder(Filesystem::getRandomDirName(20));
        } catch (Throwable $exception) {
            throw new InvalidArgument\InvalidUploadDirectoryException('Failed to create upload directory.', 3861047225, $exception);
        }
    }

    /**
     * Validate the uploaded file (size, MIME type, image dimensions) before it is added to the public upload folder.
     *
     * @param string $temporaryPath Local, non-public file with the content of the upload
     * @throws InvalidMimeTypeException
     * @throws InvalidArgument\InvalidFileSizeException
     * @throws InvalidArgument\InvalidImageDimensionsException
     * @throws InvalidArgument\InvalidConfigurationException
     */
    protected function validateUploadedFile(string $temporaryPath): void
    {
        // An allowed extension without MIME type mapping is a configuration error (fail closed, logged as server error)
        if ($this->config['check_mime'] && !$this->fileValidation->hasMimeTypeMapping($this->getFileName())) {
            throw new InvalidArgument\InvalidConfigurationException(
                'No MIME type known for the file extension of "' . $this->getFileName()
                . '". Remove the extension from "file_extensions" or add it to MimeTypes::$mimeTypes.',
                2244399628
            );
        }

        $fileSize = (int)filesize($temporaryPath);
        $maxFileSize = (int)$this->config['max_file_size'];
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

        // The temporary file has no file extension, so the extension is taken from the client file name
        if ($this->config['check_mime'] && !$this->fileValidation->checkMimeType($temporaryPath, $this->getFileName())) {
            throw new InvalidMimeTypeException('File mime type is not allowed.', 2244399627);
        }

        $this->validateImageDimensions($temporaryPath);
    }

    /**
     * Reject raster images larger than the configured maximum width / height (0 = no limit).
     *
     * Only applies to files detected as raster image (not SVG); their dimensions must be readable.
     */
    protected function validateImageDimensions(string $temporaryPath): void
    {
        $maxWidth = (int)$this->config['max_image_width'];
        $maxHeight = (int)$this->config['max_image_height'];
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
     * Get a local, non-public file with the content of the upload for validation.
     *
     * Normally this is the PHP upload temp file. If the uploaded file only provides a stream, its content is copied
     * into a temporary file in var/transient/ (moved by FAL, or deleted if the upload is rejected).
     *
     * @return array{0: string, 1: bool} Path of the temporary file and whether it is a copy
     */
    protected function getTemporaryFilePath(): array
    {
        $stream = $this->uploadedFile->getStream();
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
     * Add the validated file to the upload folder via FAL (file is indexed, FAL events are dispatched).
     *
     * An existing file name gets a number appended (FAL DuplicationBehavior::RENAME).
     *
     * @param string $temporaryPath Local file with the validated content (moved into the storage)
     * @throws Exception
     */
    protected function uploadFile(string $temporaryPath, Folder $targetFolder): void
    {
        try {
            $file = $targetFolder->getStorage()->addFile(
                $temporaryPath,
                $targetFolder,
                $this->getFileName(),
                DuplicationBehavior::RENAME
            );
        } catch (ResultException $exception) {
            // TYPO3 resource consistency check (file extension / MIME type)
            throw new InvalidMimeTypeException('File mime type is not allowed.', 2244399629, $exception);
        } catch (IllegalFileExtensionException $exception) {
            throw new InvalidArgument\InvalidFileExtensionException('File extension is not allowed.', 3861047226, $exception);
        } catch (Throwable $exception) {
            throw new InvalidArgument\InvalidUploadDirectoryException('Failed to add uploaded file.', 3861047218, $exception);
        }

        $publicUrl = (string)$file->getPublicUrl();
        if ($publicUrl === '') {
            throw new InvalidArgument\InvalidUploadDirectoryException('Uploaded file has no public URL.', 3861047219);
        }

        $this->processFile($this->getWebAbsoluteUrl($publicUrl));
    }

    /**
     * Remember the URL of the uploaded file (response, optionally session for the submit check).
     *
     * @param string $fileUrl Public URL of the uploaded file
     */
    protected function processFile(string $fileUrl): void
    {
        // File extension and MIME type were validated before the file was added (see validateUploadedFile())
        if ($this->config['save_session']) {
            $this->updateDataInSession($fileUrl, self::SESSION_KEY_FILES);
        }
        $this->fileUrl = $fileUrl;
    }

    /**
     * Append an entry to a session list, keeping only the last SESSION_MAX_ENTRIES entries.
     */
    protected function updateDataInSession(mixed $data, string $key = self::SESSION_KEY_FILES): void
    {
        $currentData = $this->getSessionData($key);

        if (!is_array($currentData)) {
            $currentData = [];
        }

        $currentData[] = $data;

        $this->saveDataInSession(array_slice($currentData, -self::SESSION_MAX_ENTRIES), $key);
    }

    /**
     * Store session data.
     *
     * @param mixed $data
     * @param string $key
     */
    protected function saveDataInSession(mixed $data, string $key = 'data'): void
    {
        $this->getFeUser()->setAndSaveSessionData(self::SESSION_KEY_PREFIX . $key, $data);
    }

    /**
     * Get session data.
     *
     * @param string $key
     *
     * @return mixed
     */
    protected function getSessionData(string $key = 'data'): mixed
    {
        return $this->getFeUser()->getSessionData(self::SESSION_KEY_PREFIX . $key);
    }
}
