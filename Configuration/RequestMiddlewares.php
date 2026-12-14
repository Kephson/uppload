<?php

declare(strict_types=1);

return [
    'frontend' => [
        // Needs the frontend user (and runs after the site resolver); answers upload requests before redirects apply
        'ehaerer/uppload/upload' => [
            'target' => \EHAERER\Uppload\Middleware\Upload::class,
            'after' => [
                'typo3/cms-frontend/authentication',
            ],
            'before' => [
                'typo3/cms-frontend/base-redirect-resolver',
                'typo3/cms-redirects/redirecthandler',
            ],
        ],
    ],
];
