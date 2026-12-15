<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Service;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Exception\InvalidArgument\InvalidConfigurationException;
use EHAERER\Uppload\Exception\InvalidArgument\InvalidMimeTypeException;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Re-encodes raster images with GD in their own format (setting "reencode_images").
 *
 * Only the pixels are kept: metadata (EXIF incl. GPS position, comments) and data appended to or hidden in the file
 * (e.g. HTML in a "polyglot" image) are removed. The EXIF orientation of JPEG images is applied before, so photos keep
 * their visible orientation. Animated GIFs keep only their first frame.
 */
final class ImageReencoder
{
    /**
     * Quality of re-encoded JPEG and WebP images (0-100)
     */
    public const QUALITY = 90;

    /**
     * MIME types that are re-encoded, with the GD functions to read and write them
     */
    private const FORMATS = [
        'image/jpeg' => ['imagecreatefromjpeg', 'imagejpeg'],
        'image/png' => ['imagecreatefrompng', 'imagepng'],
        'image/gif' => ['imagecreatefromgif', 'imagegif'],
        'image/webp' => ['imagecreatefromwebp', 'imagewebp'],
        'image/bmp' => ['imagecreatefrombmp', 'imagebmp'],
        'image/x-ms-bmp' => ['imagecreatefrombmp', 'imagebmp'],
    ];

    public function supports(string $mimeType): bool
    {
        return isset(self::FORMATS[$mimeType]);
    }

    /**
     * Re-encode the image into a new temporary file (var/transient/) and return its path; the caller deletes it.
     *
     * @param string $mimeType Detected MIME type of the file content (see supports())
     * @throws InvalidConfigurationException if GD can not process the format on this server
     * @throws InvalidMimeTypeException if the file is no readable image of this type
     */
    public function reencode(string $filePath, string $mimeType): string
    {
        [$read, $write] = self::FORMATS[$mimeType] ?? [null, null];
        if ($read === null || $write === null || !function_exists($read) || !function_exists($write)) {
            throw new InvalidConfigurationException(
                'Images of the type "' . $mimeType . '" can not be re-encoded: PHP extension GD with support for this'
                . ' format is missing. Install it or disable the setting "reencode_images".',
                6182736450
            );
        }

        $image = @$read($filePath);
        if (!$image instanceof \GdImage) {
            throw new InvalidMimeTypeException('The image could not be read.', 6182736451);
        }

        try {
            if ($mimeType === 'image/jpeg') {
                $image = $this->applyExifOrientation($image, $filePath);
            }
            if (in_array($mimeType, ['image/png', 'image/webp'], true)) {
                imagealphablending($image, false);
                imagesavealpha($image, true);
            }

            $targetPath = GeneralUtility::tempnam('uppload_');
            $written = match ($mimeType) {
                'image/jpeg' => imagejpeg($image, $targetPath, self::QUALITY),
                'image/webp' => imagewebp($image, $targetPath, self::QUALITY),
                default => $write($image, $targetPath),
            };
        } finally {
            unset($image);
        }

        if (!$written || !is_file($targetPath) || (int)filesize($targetPath) === 0) {
            @unlink($targetPath);
            throw new InvalidMimeTypeException('The image could not be re-encoded.', 6182736452);
        }

        return $targetPath;
    }

    /**
     * Rotate / flip the image according to its EXIF orientation (requires ext-exif, otherwise unchanged).
     */
    private function applyExifOrientation(\GdImage $image, string $filePath): \GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($filePath);
        $orientation = is_array($exif) ? (int)($exif['Orientation'] ?? 1) : 1;

        // Orientation 2-8: mirror horizontally (2, 7) or vertically (4, 5), then rotate (GD rotates counterclockwise:
        // 270 = 90 degrees clockwise)
        if (in_array($orientation, [2, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif (in_array($orientation, [4, 5], true)) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }
        $angle = match ($orientation) {
            3 => 180,
            5, 6, 7 => 270,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof \GdImage ? $rotated : $image;
    }
}
