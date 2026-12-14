<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Session;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Middleware\Upload;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Read and clean up the upload data the middleware stores in the frontend user session.
 */
final class UploadSession
{
    public function __construct(private readonly FrontendUserAuthentication $frontendUser)
    {
    }

    /**
     * URLs of the files uploaded in this session (same values as written to the hidden form field).
     *
     * @return string[]
     */
    public function getUploadedFileUrls(): array
    {
        $files = $this->frontendUser->getSessionData(Upload::SESSION_KEY_PREFIX . Upload::SESSION_KEY_FILES);

        return is_array($files) ? array_values(array_filter($files, 'is_string')) : [];
    }

    public function isUploadedFileUrl(string $url): bool
    {
        return in_array($url, $this->getUploadedFileUrls(), true);
    }

    /**
     * Remove the given URLs from the list of uploaded files (e.g. after the form was submitted).
     *
     * @param string[] $urls
     */
    public function removeUploadedFileUrls(array $urls): void
    {
        $files = $this->getUploadedFileUrls();
        $remaining = array_values(array_diff($files, $urls));
        if ($remaining !== $files) {
            $this->frontendUser->setAndSaveSessionData(
                Upload::SESSION_KEY_PREFIX . Upload::SESSION_KEY_FILES,
                $remaining === [] ? null : $remaining
            );
        }
    }

    public function clearMessages(): void
    {
        $key = Upload::SESSION_KEY_PREFIX . Upload::SESSION_KEY_MESSAGES;
        if ($this->frontendUser->getSessionData($key) !== null) {
            $this->frontendUser->setAndSaveSessionData($key, null);
        }
    }
}
