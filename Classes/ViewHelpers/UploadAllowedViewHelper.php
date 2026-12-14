<?php

declare(strict_types=1);

namespace EHAERER\Uppload\ViewHelpers;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Utility\ExtensionSettings;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Returns whether the current visitor may upload files.
 *
 * False if the extension setting "frontend_user_required" is active and no frontend user is logged in.
 *
 * Usage:
 *   {namespace uppload=EHAERER\Uppload\ViewHelpers}
 *   <f:if condition="{uppload:uploadAllowed()}">...</f:if>
 */
final class UploadAllowedViewHelper extends AbstractViewHelper
{
    public function __construct(private readonly ExtensionSettings $extensionSettings)
    {
    }

    /**
     * @throws AspectNotFoundException
     */
    public function render(): bool
    {
        return $this->extensionSettings->isUploadAllowedForCurrentUser();
    }
}
