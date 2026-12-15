<?php

declare(strict_types=1);

use a9f\Fractor\Configuration\FractorConfiguration;
use a9f\Fractor\ValueObject\Indent;
use a9f\FractorXliff\Configuration\XliffProcessorOption;
use a9f\FractorXml\Configuration\XmlProcessorOption;
use a9f\Typo3Fractor\Set\Typo3LevelSetList;

return FractorConfiguration::configure()
    ->withPaths([
        __DIR__ . '/',
    ])
    ->withSets([
        Typo3LevelSetList::UP_TO_TYPO3_13,
    ])
    ->withRules([
    ])
    ->withSkip([
        // generated files (TYPO3 caches, build tools, rendered documentation)
        __DIR__ . '/.Build',
        __DIR__ . '/var',
        __DIR__ . '/node_modules',
        __DIR__ . '/Documentation-GENERATED-temp',
        // local test site (ddev setup-test-site): settings.php and site configuration
        __DIR__ . '/config',
        // IDE settings; guides.xml and the PHPUnit configurations would only be reformatted
        __DIR__ . '/.idea',
        __DIR__ . '/Documentation',
        __DIR__ . '/Build/phpunit',
    ])
    ->withOptions([
        XmlProcessorOption::INDENT_CHARACTER => Indent::STYLE_SPACE,
        XmlProcessorOption::INDENT_SIZE => 4,
        // XLF files are indented with tabs (.editorconfig)
        XliffProcessorOption::INDENT_CHARACTER => Indent::STYLE_TAB,
        XliffProcessorOption::INDENT_SIZE => 1,
    ]);
