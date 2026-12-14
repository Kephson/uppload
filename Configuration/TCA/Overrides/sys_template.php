<?php

declare(strict_types=1);

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') || die();

// Static TypoScript template for installations not using site sets
ExtensionManagementUtility::addStaticFile(
    'uppload',
    'Configuration/TypoScript',
    'Uppload image upload for Powermail'
);
