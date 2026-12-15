<?php

declare(strict_types=1);

/**
 * PHP coding guidelines of the TYPO3 Core (typo3/coding-standards).
 *
 * Check: .Build/bin/php-cs-fixer fix --dry-run --diff
 * Fix:   .Build/bin/php-cs-fixer fix
 */
$config = \TYPO3\CodingStandards\CsFixerConfig::create();
$config->setCacheFile(__DIR__ . '/.Build/.php-cs-fixer.cache');
$config->getFinder()
    ->in([
        __DIR__ . '/Classes',
        __DIR__ . '/Configuration',
        __DIR__ . '/Tests',
    ])
    ->append([
        __DIR__ . '/ext_emconf.php',
        __DIR__ . '/ext_localconf.php',
        __DIR__ . '/rector.php',
        __DIR__ . '/fractor.php',
        __FILE__,
    ]);

return $config;
