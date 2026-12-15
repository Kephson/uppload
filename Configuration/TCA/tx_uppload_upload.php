<?php

declare(strict_types=1);

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

/**
 * Tracked uploads (EHAERER\Uppload\Domain\Repository\UploadRepository), used by the command uppload:cleanup.
 *
 * The database fields are generated from this TCA; ext_tables.sql only adds the indexes. Records are written by the
 * extension (pid 0) and are neither shown nor editable in the backend.
 */
return [
    'ctrl' => [
        'title' => 'LLL:EXT:uppload/Resources/Private/Language/locallang_db.xlf:tx_uppload_upload',
        'label' => 'url',
        'crdate' => 'crdate',
        'default_sortby' => 'crdate DESC',
        'rootLevel' => 1,
        'hideTable' => true,
        'readOnly' => true,
        'adminOnly' => true,
        'typeicon_classes' => [
            'default' => 'mimetypes-media-image',
        ],
    ],
    'columns' => [
        'file' => [
            'label' => 'LLL:EXT:uppload/Resources/Private/Language/locallang_db.xlf:tx_uppload_upload.file',
            'config' => [
                'type' => 'number',
                'readOnly' => true,
            ],
        ],
        'folder' => [
            'label' => 'LLL:EXT:uppload/Resources/Private/Language/locallang_db.xlf:tx_uppload_upload.folder',
            'config' => [
                'type' => 'input',
                'max' => 255,
                'readOnly' => true,
            ],
        ],
        'url' => [
            'label' => 'LLL:EXT:uppload/Resources/Private/Language/locallang_db.xlf:tx_uppload_upload.url',
            'config' => [
                'type' => 'input',
                'max' => 2048,
                'readOnly' => true,
            ],
        ],
        'url_hash' => [
            'label' => 'LLL:EXT:uppload/Resources/Private/Language/locallang_db.xlf:tx_uppload_upload.url_hash',
            'config' => [
                'type' => 'input',
                'max' => 40,
                'readOnly' => true,
            ],
        ],
        'submitted' => [
            'label' => 'LLL:EXT:uppload/Resources/Private/Language/locallang_db.xlf:tx_uppload_upload.submitted',
            'config' => [
                'type' => 'datetime',
                'readOnly' => true,
            ],
        ],
        'mail' => [
            'label' => 'LLL:EXT:uppload/Resources/Private/Language/locallang_db.xlf:tx_uppload_upload.mail',
            'config' => [
                'type' => 'number',
                'readOnly' => true,
            ],
        ],
    ],
    'types' => [
        '0' => ['showitem' => 'url, file, folder, url_hash, submitted, mail'],
    ],
];
