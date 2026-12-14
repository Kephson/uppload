<?php

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

defined('TYPO3') or die();

// Powermail translates validation errors with its own language file ("validationerror_<label>")
$GLOBALS['TYPO3_CONF_VARS']['SYS']['locallangXMLOverride']['EXT:powermail/Resources/Private/Language/locallang.xlf'][]
    = 'EXT:uppload/Resources/Private/Language/Overrides/powermail_locallang.xlf';
$GLOBALS['TYPO3_CONF_VARS']['SYS']['locallangXMLOverride']['de']['EXT:powermail/Resources/Private/Language/locallang.xlf'][]
    = 'EXT:uppload/Resources/Private/Language/Overrides/de.powermail_locallang.xlf';
