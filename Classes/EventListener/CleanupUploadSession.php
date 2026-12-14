<?php

declare(strict_types=1);

namespace EHAERER\Uppload\EventListener;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use In2code\Powermail\Events\FormControllerCreateActionAfterSubmitViewEvent;
use EHAERER\Uppload\Utility\ExtensionSettings;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * After a successful submit, the submitted image URLs can not be used again and stored error messages are cleared.
 */
#[AsEventListener(identifier: 'uppload/cleanup-upload-session')]
final class CleanupUploadSession
{
    use ImageUploadFieldTrait;

    public function __construct(private readonly ExtensionSettings $extensionSettings)
    {
    }

    public function __invoke(FormControllerCreateActionAfterSubmitViewEvent $event): void
    {
        // Forwarded after double opt-in confirmation (with hash): already handled on the first submit
        if ($event->getHash() !== '') {
            return;
        }

        $uploadSession = $this->getUploadSession(null);
        if ($uploadSession === null) {
            return;
        }

        $urls = array_map(static fn($answer): string => $answer->getValue(), $this->getImageUploadAnswers($event->getMail()));
        $uploadSession->removeUploadedFileUrls($urls);
        $uploadSession->clearMessages();
    }
}
