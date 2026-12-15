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
     * @param string $siteUrl URL of the TYPO3 installation (scheme, host and site path) of the request, e.g.
     *                        "https://example.com/" or "https://example.com/subdirectory/" ("" if unknown)
     */
    public function __construct(
        public readonly ?FrontendUserAuthentication $frontendUser,
        public readonly ?UploadedFileInterface $uploadedFile,
        public readonly string $fileName,
        public readonly string $token,
        public readonly string $remoteAddress,
        public readonly string $siteUrl,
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
            $normalizedParams instanceof NormalizedParams ? $normalizedParams->getSiteUrl() : '',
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
     * Absolute URL (with scheme and host) of a public file URL, usable outside the website, e.g. in mails:
     * "fileadmin/a.png" (site-relative) and "/fileadmin/a.png" get the scheme and host of the request (the first also
     * the site path), "//cdn.example.com/a.png" the scheme; "https://..." is kept.
     * Without site URL (no normalized params) a path absolute to the web root is returned.
     */
    public function getAbsoluteUrl(string $publicUrl): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $publicUrl)) {
            return $publicUrl;
        }
        if (!preg_match('#^([a-z][a-z0-9+.-]*:)//[^/]+#i', $this->siteUrl, $matches)) {
            return str_starts_with($publicUrl, '/') ? $publicUrl : '/' . $publicUrl;
        }
        [$origin, $scheme] = $matches;
        if (str_starts_with($publicUrl, '//')) {
            return $scheme . $publicUrl;
        }
        if (str_starts_with($publicUrl, '/')) {
            return $origin . $publicUrl;
        }

        return rtrim($this->siteUrl, '/') . '/' . $publicUrl;
    }

    /**
     * Uid of the logged-in frontend user, 0 if nobody is logged in.
     */
    public function getFrontendUserId(): int
    {
        return (int)($this->frontendUser?->user['uid'] ?? 0);
    }

    /**
     * Uids of the frontend user groups of the logged-in user (empty if nobody is logged in).
     *
     * @return int[]
     */
    public function getFrontendUserGroupIds(): array
    {
        if (!$this->isFrontendUserLoggedIn()) {
            return [];
        }

        return array_map('intval', array_keys($this->frontendUser->userGroups ?? []));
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
