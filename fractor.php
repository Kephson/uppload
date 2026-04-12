<?php

declare(strict_types=1);

use a9f\Fractor\Configuration\FractorConfiguration;
use a9f\Fractor\ValueObject\Indent;
use a9f\FractorXml\Configuration\XmlProcessorOption;
use a9f\Typo3Fractor\Set\Typo3LevelSetList;

return FractorConfiguration::configure()
    ->withPaths([
        __DIR__ . '/',
    ])
    ->withSets([
        Typo3LevelSetList::UP_TO_TYPO3_13
    ])
    ->withRules([
    ])
    ->withSkip([
        // You might want to skip node_modules or any other folder or fractor rule here
        //__DIR__ . '/node_modules',
    ])
    ->withOptions([
        XmlProcessorOption::INDENT_CHARACTER => Indent::STYLE_SPACE,
        XmlProcessorOption::INDENT_SIZE => 4,
    ]);
