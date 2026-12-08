<?php

return [
    'frontend' => [
        // Die Ajax-Endpunkte (ajax/*) brauchen kein TypoScript und laufen deshalb vor dessen Aufbereitung:
        // ab TYPO3 v13 bricht diese mit "No page configured for type=..." ab, weil die Bestandsübersicht
        // den Parameter "type" (collection/classification) verwendet, den TYPO3 als Seitentyp auswertet.
        'Dla/dla_opac_ng/proof-of-work' => [
            'target' => \Dla\DlaOpacNg\Middleware\ProofOfWorkMiddleware::class,
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
            'after' => [
                'typo3/cms-frontend/site-resolver',
            ],
        ],
        // Nutzungsstatistik: innerhalb der PoW (abgewiesene Requests zählen nicht), vor den Fragmenten der Instant
        // Search (aus dem Cache gelieferte Facetten des Startzustands sind keine Suche) und vor den AJAX-Endpunkten,
        // damit auch deren Aufrufe gezählt werden.
        'Dla/dla_opac_ng/statistics' => [
            'target' => \Dla\DlaOpacNg\Middleware\StatisticsMiddleware::class,
            'after' => [
                'typo3/cms-frontend/page-resolver',
                'Dla/dla_opac_ng/proof-of-work',
            ],
            'before' => [
                'Dla/dla_opac_ng/instant-fragment',
                'Dla/dla_opac_ng/ajax/completion',
                'Dla/dla_opac_ng/ajax/getentities',
                'Dla/dla_opac_ng/ajax/watchlistexportcsv',
                'Dla/dla_opac_ng/ajax/decisiontree',
                'Dla/dla_opac_ng/ajax/collection',
            ],
        ],
        // Fragmente der Instant Search: Seitentyp aus den Query-Argumenten für Links entfernen
        'Dla/dla_opac_ng/instant-fragment' => [
            'target' => \Dla\DlaOpacNg\Middleware\InstantFragmentMiddleware::class,
            'after' => [
                'typo3/cms-frontend/page-argument-validator',
            ],
            'before' => [
                'typo3/cms-frontend/tsfe',
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
        'Dla/dla_opac_ng/ajax/completion' => [
            'target' => \Dla\DlaOpacNg\Ajax\Completion::class,
            'after' => [
                'typo3/cms-frontend/page-argument-validator',
            ],
            'before' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
        'Dla/dla_opac_ng/ajax/getentities' => [
            'target' => \Dla\DlaOpacNg\Ajax\GetEntities::class,
            'after' => [
                'typo3/cms-frontend/page-argument-validator',
            ],
            'before' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
        'Dla/dla_opac_ng/ajax/watchlistexportcsv' => [
            'target' => \Dla\DlaOpacNg\Ajax\ExportController::class,
            'after' => [
                'typo3/cms-frontend/page-argument-validator',
            ],
            'before' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
        'Dla/dla_opac_ng/ajax/decisiontree' => [
            'target' => \Dla\DlaOpacNg\Ajax\Decisiontree::class,
            'after' => [
                'typo3/cms-frontend/page-argument-validator',
            ],
            'before' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
        'Dla/dla_opac_ng/ajax/collection' => [
            'target' => \Dla\DlaOpacNg\Ajax\Collection::class,
            'after' => [
                'typo3/cms-frontend/page-argument-validator',
            ],
            'before' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ]
    ],
];