<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Service;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Security\UploadToken;
use EHAERER\Uppload\Session\UploadSession;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Data of an upload request, taken from the PSR-7 request by the middleware.
 */
final class UploadRequest
{
    /**
     * Request field with the file (multipart/form-data)
     */
    public const FILE_FIELD = 'file';

    /**
     * @param string $fileName Sanitized client file name of the uploaded file ("" without file)
     * @param string $token Upload token sent in the header "X-Uppload-Token"
     * @param string $remoteAddress IP address of the client (rate limit key for visitors who are not logged in)
     * @param string $sitePath Site path of the request, e.g. "/" or "/subdirectory/"
     */
    public function __construct(
        public readonly ?FrontendUserAuthentication $frontendUser,
        public readonly ?UploadedFileInterface $uploadedFile,
        public readonly string $fileName,
        public readonly string $token,
        public readonly string $remoteAddress,
        public readonly string $sitePath,
    ) {}

    public static function fromServerRequest(ServerRequestInterface $request): self
    {
        $frontendUser = $request->getAttribute('frontend.user');
        $normalizedParams = $request->getAttribute('normalizedParams');
        $uploadedFile = $request->getUploadedFiles()[self::FILE_FIELD] ?? null;
        $uploadedFile = $uploadedFile instanceof UploadedFileInterface ? $uploadedFile : null;

        return new self(
            $frontendUser instanceof FrontendUserAuthentication ? $frontendUser : null,
            $uploadedFile,
            $uploadedFile === null ? '' : self::sanitizeFileName((string)$uploadedFile->getClientFilename()),
            $request->getHeaderLine(UploadToken::HEADER),
            $normalizedParams instanceof NormalizedParams ? $normalizedParams->getRemoteAddress() : '',
            $normalizedParams instanceof NormalizedParams ? $normalizedParams->getSitePath() : '/',
        );
    }

    /**
     * File name with only the characters [a-zA-Z0-9_.] and without leading dots (web servers deny access to dot files);
     * a generated name if nothing is left.
     */
    public static function sanitizeFileName(string $fileName): string
    {
        $fileName = ltrim((string)preg_replace('#[^\w._]+#', '_', $fileName), '.');

        return $fileName !== '' ? $fileName : str_replace('.', '_', uniqid('file_', true));
    }

    /**
     * Uid of the logged-in frontend user, 0 if nobody is logged in.
     */
    public function getFrontendUserId(): int
    {
        return (int)($this->frontendUser?->user['uid'] ?? 0);
    }

    public function isFrontendUserLoggedIn(): bool
    {
        return $this->getFrontendUserId() > 0;
    }

    /**
     * The upload session of the frontend user authentication (also for visitors who are not logged in), if any.
     */
    public function getUploadSession(): ?UploadSession
    {
        return $this->frontendUser === null ? null : new UploadSession($this->frontendUser);
    }
}
