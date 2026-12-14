<?php

declare(strict_types=1);

namespace EHAERER\Uppload\EventListener;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Session\UploadSession;
use EHAERER\Uppload\Utility\ExtensionSettings;
use In2code\Powermail\Domain\Model\Answer;
use In2code\Powermail\Domain\Model\Mail;
use In2code\Powermail\Exception\DeprecatedException;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Shared helpers for the Powermail event listeners handling image upload fields.
 */
/**
 * Requires a property $extensionSettings (ExtensionSettings) in the using class.
 */
trait ImageUploadFieldTrait
{
    /**
     * Answers of all image upload fields with a non-empty value.
     *
     * @return Answer[]
     * @throws DeprecatedException
     */
    protected function getImageUploadAnswers(Mail $mail): array
    {
        $answers = [];
        foreach ($mail->getAnswers() as $answer) {
            if ($answer instanceof Answer
                && $answer->getField()?->getType() === ExtensionSettings::POWERMAIL_FIELD_TYPE
                && is_string($answer->getValue())
                && $answer->getValue() !== ''
            ) {
                $answers[] = $answer;
            }
        }

        return $answers;
    }

    /**
     * The upload session, or null if uploaded files are not stored in the session (setting "save_session" disabled)
     * or there is no frontend user authentication in the request.
     */
    protected function getUploadSession(?ServerRequestInterface $request): ?UploadSession
    {
        if (!$this->extensionSettings->isSaveSessionEnabled()) {
            return null;
        }
        $request ??= $GLOBALS['TYPO3_REQUEST'] ?? null;
        $frontendUser = $request?->getAttribute('frontend.user');

        return $frontendUser instanceof FrontendUserAuthentication ? new UploadSession($frontendUser) : null;
    }
}
