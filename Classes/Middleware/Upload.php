<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Middleware;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Exception\AuthenticationException;
use EHAERER\Uppload\Exception\InvalidArgument;
use EHAERER\Uppload\Exception\InvalidArgumentException;
use EHAERER\Uppload\Service\UploadRequest;
use EHAERER\Uppload\Service\UploadService;
use EHAERER\Uppload\Utility\ExtensionSettings;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Upload endpoint: routes "?uppload=1" (POST, upload) and "?uppload=token" (GET, new upload token) to the
 * UploadService and answers with JSON. All other requests are passed on.
 */
final class Upload implements MiddlewareInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * Request parameter (query or body) that marks a request as upload request: "?uppload=1"
     */
    public const REQUEST_PARAMETER = 'uppload';

    /**
     * Value of the request parameter for an upload: "POST ?uppload=1"
     */
    public const UPLOAD_REQUEST_VALUE = '1';

    /**
     * Value of the request parameter for a new upload token: "GET ?uppload=token" (never cached)
     */
    public const TOKEN_REQUEST_VALUE = 'token';

    public function __construct(
        private readonly UploadService $uploadService,
        private readonly ExtensionSettings $extensionSettings,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $parsedBody = $request->getParsedBody();
        $action = (is_array($parsedBody) ? $parsedBody[self::REQUEST_PARAMETER] ?? null : null)
            ?? $request->getQueryParams()[self::REQUEST_PARAMETER] ?? null;

        if ($action === self::TOKEN_REQUEST_VALUE) {
            return $this->handleTokenRequest($request);
        }
        if (is_scalar($action) && (string)$action === self::UPLOAD_REQUEST_VALUE) {
            return $this->handleUploadRequest($request);
        }

        return $handler->handle($request);
    }

    /**
     * "POST ?uppload=1": upload the file of the field "file" and answer with its URL.
     */
    private function handleUploadRequest(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() !== 'POST') {
            // Answer with JSON like all other upload errors instead of throwing (TYPO3 error page)
            return $this->getMethodNotAllowedResponse('POST', 7886729332);
        }

        $uploadRequest = UploadRequest::fromServerRequest($request);
        try {
            return $this->getResponse([
                'status' => 'ok',
                'url' => $this->uploadService->upload($uploadRequest),
            ]);
        } catch (\Throwable $exception) {
            return $this->getErrorResponse($exception, $uploadRequest);
        }
    }

    /**
     * "GET ?uppload=token": answer with a new upload token for the current frontend user.
     *
     * The JavaScript requests it if an upload is rejected because of the token from the rendered form, e.g. if the
     * form is cached (Powermail "enableCaching") and the token expired or belongs to another frontend user.
     * Browsers do not allow other websites to read the response (same-origin policy), so it can not be used for CSRF.
     */
    private function handleTokenRequest(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() !== 'GET') {
            return $this->getMethodNotAllowedResponse('GET', 7886729333);
        }

        $uploadRequest = UploadRequest::fromServerRequest($request);
        try {
            return $this->getResponse([
                'status' => 'ok',
                'token' => $this->uploadService->createToken($uploadRequest),
            ]);
        } catch (\Throwable $exception) {
            return $this->getErrorResponse($exception, $uploadRequest, false);
        }
    }

    private function getMethodNotAllowedResponse(string $allowedMethod, int $code): ResponseInterface
    {
        $exception = new InvalidArgumentException('Only ' . $allowedMethod . ' requests are allowed.', $code);

        return $this->getResponse($this->getErrorPayload($exception, null), 405)->withHeader('Allow', $allowedMethod);
    }

    /**
     * Error response with the status code of the exception; server errors are logged, messages optionally stored in
     * the session.
     */
    private function getErrorResponse(\Throwable $exception, UploadRequest $uploadRequest, bool $storeInSession = true): ResponseInterface
    {
        $status = $this->getStatusCode($exception);
        if ($status >= 500) {
            $this->logger?->error('Upload failed: ' . $exception->getMessage(), ['exception' => $exception]);
        }

        $payload = $this->getErrorPayload($exception, $uploadRequest);
        if ($storeInSession && $this->extensionSettings->isSaveSessionEnabled()) {
            $message = $payload['error'];
            unset($message['code']);
            $uploadRequest->getUploadSession()?->addMessage($message);
        }

        $response = $this->getResponse($payload, $status);
        if ($exception instanceof InvalidArgument\RateLimitExceededException && $exception->retryAfter > 0) {
            $response = $response->withHeader('Retry-After', (string)$exception->retryAfter);
        }

        return $response;
    }

    /**
     * Map an exception to the HTTP status code of the error response.
     */
    private function getStatusCode(\Throwable $exception): int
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
     * JSON payload of an error response. The message key is derived from the exception class name
     * (e.g. InvalidMimeTypeException → "invalid_mime_type") and translated in the frontend.
     */
    /**
     * @return array<string, mixed>
     */
    private function getErrorPayload(\Throwable $exception, ?UploadRequest $uploadRequest): array
    {
        if ($exception instanceof InvalidArgumentException || $exception instanceof AuthenticationException) {
            $className = str_replace('Exception', '', get_class($exception));
            $key = GeneralUtility::camelCaseToLowerCaseUnderscored(substr($className, strrpos($className, '\\') + 1));
            $message = $exception->getMessage();
            $code = $exception->getCode();
        } else {
            // Do not expose details of foreign exceptions (paths, internals) to the client; they are logged instead
            $key = 'internal_error';
            $message = 'Internal error during upload.';
            $code = 0;
        }

        return [
            'error' => [
                'message' => $message,
                'messageKey' => $key,
                'messageArguments' => [
                    'filename' => $uploadRequest?->uploadedFile === null ? null : $uploadRequest->fileName,
                ],
                'code' => $code,
            ],
            'id' => '',
        ];
    }

    /**
     * JSON-RPC style response that is never cached.
     */
    /**
     * @param array<string, mixed> $payload
     */
    private function getResponse(array $payload, int $status = 200): ResponseInterface
    {
        $response = new JsonResponse([], $status, [
            'Expires' => 'Mon, 26 Jul 1997 05:00:00 GMT',
            'Last-Modified' => gmdate('D, d M Y H:i:s') . ' GMT',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
        ]);

        return $response->setPayload(array_merge(['jsonrpc' => '2.0'], $payload));
    }
}
