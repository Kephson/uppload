<?php

declare(strict_types=1);

namespace EHAERER\Uppload\EventListener;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Utility\ExtensionSettings;
use In2code\Powermail\Events\CustomValidatorEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Only accept values of image upload fields that were uploaded in the current session.
 *
 * The value of the field is a hidden input, so without this check any string (external URL, files of other users)
 * could be submitted and stored or sent with the mail.
 */
#[AsEventListener(identifier: 'uppload/validate-image-upload-fields')]
final class ValidateImageUploadFields
{
    use ImageUploadFieldTrait;

    /**
     * Error label; translated by Powermail as "validationerror_uppload_invalid_file" (see ext_localconf.php)
     */
    public const ERROR_LABEL = 'uppload_invalid_file';

    public function __construct(private readonly ExtensionSettings $extensionSettings) {}

    public function __invoke(CustomValidatorEvent $event): void
    {
        $mail = $event->getMail();
        // Persisted mails (e.g. forwarded after double opt-in confirmation) were validated on the first submit
        if ($mail->getUid() !== null) {
            return;
        }

        $answers = $this->getImageUploadAnswers($mail);
        if ($answers === []) {
            return;
        }

        $validator = $event->getCustomValidator();
        $uploadSession = $this->getUploadSession($validator->getRequest());
        if ($uploadSession === null) {
            return;
        }

        foreach ($answers as $answer) {
            $field = $answer->getField();
            if ($field !== null && !$uploadSession->isUploadedFileUrl($answer->getValue())) {
                $validator->setErrorAndMessage($field, self::ERROR_LABEL);
            }
        }
    }
}
