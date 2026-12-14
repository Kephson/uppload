<?php

declare(strict_types=1);

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

defined('TYPO3') || die();

(static function (): void {
    $table = 'tx_powermail_domain_model_field';
    if (!isset($GLOBALS['TCA'][$table]['types']['0'])) {
        return;
    }

    // Own record type for the Powermail field type "imageUpload" (see Configuration/TsConfig/Page/Page.tsconfig):
    // same form as Powermail's default type, plus a hint below the field type selector for editors
    $GLOBALS['TCA'][$table]['types']['imageUpload'] = [
        'showitem' => $GLOBALS['TCA'][$table]['types']['0']['showitem'],
        'columnsOverrides' => [
            'type' => [
                'description' => 'LLL:EXT:uppload/Resources/Private/Language/locallang_db.xlf:tx_powermail_domain_model_field.type.imageUpload.description',
            ],
        ],
    ];
})();
