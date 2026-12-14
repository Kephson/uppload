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
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Returns the upload limits of the extension settings for the upload dialog (0 = no limit):
 * maxFileSize (bytes), maxWidth and maxHeight (pixels).
 *
 * Usage:
 *   {namespace uppload=EHAERER\Uppload\ViewHelpers}
 *   <f:variable name="limits" value="{uppload:uploadLimits()}" />
 *   <div data-max-file-size="{limits.maxFileSize}" data-maxwidth="{limits.maxWidth}" data-maxheight="{limits.maxHeight}">
 */
final class UploadLimitsViewHelper extends AbstractViewHelper
{
    public function __construct(private readonly ExtensionSettings $extensionSettings)
    {
    }

    /**
     * @return array{maxFileSize: int, maxWidth: int, maxHeight: int}
     */
    public function render(): array
    {
        return [
            'maxFileSize' => $this->extensionSettings->getMaxFileSize(),
            'maxWidth' => $this->extensionSettings->getMaxImageWidth(),
            'maxHeight' => $this->extensionSettings->getMaxImageHeight(),
        ];
    }
}
