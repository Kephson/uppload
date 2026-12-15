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
use EHAERER\Uppload\Utility\UploadFolder;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Resource\Event\ModifyFileDumpEvent;
use TYPO3\CMS\Core\Resource\File;

/**
 * Delivery of uploaded images from a not public storage.
 *
 * TYPO3 creates signed links (index.php?eID=dumpFile&t=f&f=<uid>&token=<hmac>) for files of not public storages and
 * delivers them with a Content-Security-Policy. For files in the upload folder, this listener streams the file itself
 * with stricter headers: no MIME sniffing, sandbox, not indexed, no referrer, and only images inline (other files as
 * download).
 */
#[AsEventListener(identifier: 'uppload/protected-upload-delivery')]
final class ProtectedUploadDelivery
{
    /**
     * Image types that are shown in the browser; everything else is delivered as download.
     */
    private const INLINE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/x-ms-bmp'];

    public function __construct(private readonly ExtensionSettings $extensionSettings) {}

    public function __invoke(ModifyFileDumpEvent $event): void
    {
        $file = $event->getFile();
        $queryParams = $event->getRequest()->getQueryParams();
        // Only original files of the upload folder; processed variants (parameters "s", "cv") are left to TYPO3
        if ($event->isPropagationStopped()
            || !$file instanceof File
            || isset($queryParams['s']) || isset($queryParams['cv'])
            || !UploadFolder::containsFile($this->extensionSettings->getUploadPath(), $file)
        ) {
            return;
        }

        $inline = in_array($file->getMimeType(), self::INLINE_MIME_TYPES, true);
        $response = $file->getStorage()->streamFile($file, !$inline, null, $inline ? null : 'application/octet-stream')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox")
            ->withHeader('X-Robots-Tag', 'noindex, nofollow')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('Cache-Control', 'private, max-age=3600');
        // TYPO3 adds its own Content-Security-Policy as well; browsers enforce both
        $event->setResponse($response);
    }
}
