<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Session;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Upload data in the frontend user session: URLs of uploaded files (checked on form submit) and error messages.
 */
final class UploadSession
{
    /**
     * Session key of the list of uploaded file URLs (same values as returned to the client)
     */
    public const KEY_FILES = 'uppload_files';

    /**
     * Session key of the list of error messages
     */
    public const KEY_MESSAGES = 'uppload_messages';

    /**
     * Maximum number of entries kept per session list (oldest entries are dropped)
     */
    public const MAX_ENTRIES = 50;

    public function __construct(private readonly FrontendUserAuthentication $frontendUser) {}

    public function addUploadedFileUrl(string $url): void
    {
        $this->append(self::KEY_FILES, $url);
    }

    /**
     * @param array{message: string, messageKey: string, messageArguments: array<string, mixed>} $message
     */
    public function addMessage(array $message): void
    {
        $this->append(self::KEY_MESSAGES, $message);
    }

    /**
     * URLs of the files uploaded in this session (same values as written to the hidden form field).
     *
     * @return string[]
     */
    public function getUploadedFileUrls(): array
    {
        $files = $this->frontendUser->getSessionData(self::KEY_FILES);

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
                self::KEY_FILES,
                $remaining === [] ? null : $remaining
            );
        }
    }

    public function clearMessages(): void
    {
        if ($this->frontendUser->getSessionData(self::KEY_MESSAGES) !== null) {
            $this->frontendUser->setAndSaveSessionData(self::KEY_MESSAGES, null);
        }
    }

    /**
     * Append an entry to a session list, keeping only the last MAX_ENTRIES entries.
     */
    private function append(string $key, mixed $entry): void
    {
        $entries = $this->frontendUser->getSessionData($key);
        if (!is_array($entries)) {
            $entries = [];
        }
        $entries[] = $entry;

        $this->frontendUser->setAndSaveSessionData($key, array_slice($entries, -self::MAX_ENTRIES));
    }
}
