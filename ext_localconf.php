<?php

declare(strict_types=1);

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Cache\Backend\FileBackend;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;

defined('TYPO3') or die();

// Cache for the upload rate limiter (EHAERER\Uppload\RateLimiter\CacheStorage)
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['uppload_ratelimiter'] ??= [
    'frontend' => VariableFrontend::class,
    'backend' => FileBackend::class,
    'groups' => ['system'],
];

// Powermail translates validation errors with its own language file ("validationerror_<label>").
// TYPO3 13 reads SYS/locallangXMLOverride, TYPO3 14 reads LANG/resourceOverrides (same structure).
foreach (['SYS' => 'locallangXMLOverride', 'LANG' => 'resourceOverrides'] as $section => $option) {
    $GLOBALS['TYPO3_CONF_VARS'][$section][$option]['EXT:powermail/Resources/Private/Language/locallang.xlf'][]
        = 'EXT:uppload/Resources/Private/Language/Overrides/powermail_locallang.xlf';
    $GLOBALS['TYPO3_CONF_VARS'][$section][$option]['de']['EXT:powermail/Resources/Private/Language/locallang.xlf'][]
        = 'EXT:uppload/Resources/Private/Language/Overrides/de.powermail_locallang.xlf';
}
