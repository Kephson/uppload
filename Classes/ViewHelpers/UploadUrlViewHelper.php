<?php

declare(strict_types=1);

namespace EHAERER\Uppload\ViewHelpers;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Middleware\Upload;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Returns the URL of the upload endpoint (handled by the upload middleware), e.g. "/?uppload=1".
 *
 * The URL starts with the site path of the TYPO3 installation, so it also works if TYPO3 is installed in a
 * subdirectory (e.g. "/cms/?uppload=1").
 *
 * Usage:
 *   {namespace uppload=EHAERER\Uppload\ViewHelpers}
 *   <div data-endpoint="{uppload:uploadUrl()}">
 */
final class UploadUrlViewHelper extends AbstractViewHelper
{
    public function render(): string
    {
        $request = null;
        if ($this->renderingContext->hasAttribute(ServerRequestInterface::class)) {
            $request = $this->renderingContext->getAttribute(ServerRequestInterface::class);
        }
        $request ??= $GLOBALS['TYPO3_REQUEST'] ?? null;

        $normalizedParams = $request instanceof ServerRequestInterface ? $request->getAttribute('normalizedParams') : null;
        $sitePath = $normalizedParams instanceof NormalizedParams ? $normalizedParams->getSitePath() : '/';

        return rtrim($sitePath, '/') . '/?' . Upload::REQUEST_PARAMETER . '=1';
    }
}
