<?php

declare(strict_types=1);

namespace EHAERER\Uppload\ViewHelpers;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Security\UploadToken;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Returns a signed upload token for the current frontend user, sent by the JavaScript in the header "X-Uppload-Token".
 *
 * Usage:
 *   {namespace uppload=EHAERER\Uppload\ViewHelpers}
 *   <div data-token="{uppload:uploadToken()}">
 */
final class UploadTokenViewHelper extends AbstractViewHelper
{
    public function __construct(
        private readonly UploadToken $uploadToken,
        private readonly Context $context,
    ) {
    }

    /**
     * @throws AspectNotFoundException
     */
    public function render(): string
    {
        $frontendUserId = (int)$this->context->getPropertyFromAspect('frontend.user', 'id', 0);

        return $this->uploadToken->create($frontendUserId);
    }
}
