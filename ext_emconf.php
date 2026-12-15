<?php

/** @noinspection PhpUndefinedVariableInspection */

/**
 * Extension metadata for the Extension Manager and the TYPO3 Extension Repository (classic mode).
 * Keep "constraints" in sync with "require" in composer.json.
 */
$EM_CONF[$_EXTKEY] = [
    'title' => 'Uppload.js file upload',
    'description' => 'Brings uppload.js.org to Powermail within TYPO3',
    'category' => 'fe',
    'version' => '2.0.0',
    'constraints' => [
        'depends' => [
            'php' => '8.2.0-8.4.99',
            'typo3' => '13.4.0-13.4.99',
            'powermail' => '13.0.0-13.99.99',
        ],
        'conflicts' => [],
        'suggests' => [
            'felogin' => '13.4.0-13.4.99',
        ],
    ],
    'state' => 'stable',
    'author' => 'Ephraim Härer',
    'author_email' => 'mail@ephra.im',
    'author_company' => 'private',
    'autoload' => [
        'psr-4' => [
            'EHAERER\\Uppload\\' => 'Classes',
        ],
    ],
];
