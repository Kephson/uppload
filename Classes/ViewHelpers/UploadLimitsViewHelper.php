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
use EHAERER\Uppload\Utility\FileValidation;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Returns the upload limits of the extension settings for the upload dialog:
 * maxFileSize (bytes), maxWidth and maxHeight (pixels), 0 = no limit;
 * mimeTypes (CSV of the image types that can be selected, from "file_extensions");
 * outputMimeType (format the dialog converts images to before the upload, empty if no suitable extension is allowed).
 *
 * Usage:
 *   {namespace uppload=EHAERER\Uppload\ViewHelpers}
 *   <f:variable name="limits" value="{uppload:uploadLimits()}" />
 *   <div data-max-file-size="{limits.maxFileSize}" data-maxwidth="{limits.maxWidth}" data-maxheight="{limits.maxHeight}"
 *        data-mime-types="{limits.mimeTypes}" data-output-mime-type="{limits.outputMimeType}">
 */
final class UploadLimitsViewHelper extends AbstractViewHelper
{
    public function __construct(
        private readonly ExtensionSettings $extensionSettings,
        private readonly FileValidation $fileValidation,
    ) {
    }

    /**
     * @return array{maxFileSize: int, maxWidth: int, maxHeight: int, mimeTypes: string, outputMimeType: string}
     */
    public function render(): array
    {
        $fileExtensions = $this->extensionSettings->getFileExtensions();

        return [
            'maxFileSize' => $this->extensionSettings->getMaxFileSize(),
            'maxWidth' => $this->extensionSettings->getMaxImageWidth(),
            'maxHeight' => $this->extensionSettings->getMaxImageHeight(),
            'mimeTypes' => implode(',', $this->fileValidation->getSelectableMimeTypes($fileExtensions)),
            'outputMimeType' => $this->fileValidation->getOutputMimeType($fileExtensions),
        ];
    }
}
