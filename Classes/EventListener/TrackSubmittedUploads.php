<?php

declare(strict_types=1);

namespace EHAERER\Uppload\EventListener;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Domain\Repository\UploadRepository;
use EHAERER\Uppload\Utility\ExtensionSettings;
use In2code\Powermail\Events\FormControllerCreateActionAfterSubmitViewEvent;
use In2code\Powermail\Exception\DeprecatedException;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * After a successful submit, the uploads of the form are marked as submitted, with the uid of the Powermail mail if
 * it was stored in the database (see command uppload:cleanup). Also for forms that only send mails.
 */
#[AsEventListener(identifier: 'uppload/track-submitted-uploads')]
final class TrackSubmittedUploads
{
    use ImageUploadFieldTrait;

    public function __construct(
        private readonly ExtensionSettings $extensionSettings,
        private readonly UploadRepository $uploadRepository,
    ) {}

    /**
     * @throws DeprecatedException
     */
    public function __invoke(FormControllerCreateActionAfterSubmitViewEvent $event): void
    {
        // Forwarded after double opt-in confirmation (with hash): already tracked on the first submit
        if ($event->getHash() !== '') {
            return;
        }

        $mail = $event->getMail();
        $urls = array_map(/**
         * @throws DeprecatedException
         */ static fn($answer): string => $answer->getValue(), $this->getImageUploadAnswers($mail));
        // Powermail stores the mail before this event (setting "db.enable"); not stored: no uid
        $this->uploadRepository->markSubmitted($urls, (int)$mail->getUid(), time());
    }
}
