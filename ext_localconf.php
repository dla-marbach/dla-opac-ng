<?php
defined('TYPO3') or die();

// Die Plugins sind eigene Inhaltselemente (CType = Plugin-Signatur), weil TYPO3 v14 den CType "list" mit
// list_type nicht mehr kennt.

// Such-Plugin aus der ehemaligen Extension dla/find. Extension- und Plugin-Name "Find" bleiben
// erhalten, damit Plugin-Signatur (find_find), URL-Parameter (tx_find_find) und TypoScript
// (plugin.tx_find) unverändert funktionieren.
\TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin(
    'Find',
    'Find',
    [
        \Dla\Find\Controller\SearchController::class => 'index, detail',
    ],
    [
        \Dla\Find\Controller\SearchController::class => 'index, detail',
    ],
    \TYPO3\CMS\Extbase\Utility\ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin(
    'DlaOpacNg',
    'DlaStart',
    [
        \Dla\DlaOpacNg\Controller\StartController::class => 'start',
    ],
    [
        \Dla\DlaOpacNg\Controller\StartController::class => 'start',
    ],
    \TYPO3\CMS\Extbase\Utility\ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin(
    'DlaOpacNg',
    'DlaCollection',
    [
        \Dla\DlaOpacNg\Controller\CollectionController::class => 'index',
    ],
    [
        \Dla\DlaOpacNg\Controller\CollectionController::class => 'index',
    ],
    \TYPO3\CMS\Extbase\Utility\ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT
);

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin(
    'DlaOpacNg',
    'DlaClassification',
    [
        \Dla\DlaOpacNg\Controller\ClassificationController::class => 'index',
    ],
    [
        \Dla\DlaOpacNg\Controller\ClassificationController::class => 'index',
    ],
    \TYPO3\CMS\Extbase\Utility\ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT
);

// Alle tx_find_find Parameter von der cHash Generierung ausschließen, um unnötige page level locks zu vermeiden.
// Extension ist oben als USER_INT definiert, daher werden die Inhalte der Extension ohnehin nicht gecached.
$GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'] = array_merge(
    $GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'] ?? [],
    [
        '^tx_find_find', // alle Parameter, die mit tx_find_find beginnen
        '^tx_dlaopacng', // alle Parameter, die mit tx_dlaopacng beginnen
        '^tx_web2pdf', // alle Parameter, die mit tx_web2pdf beginnen (PDF-Link auf Detailseiten)
    ]
);

// Facetten des Startzustands der Instant Search (ein Eintrag je Katalogseite und Sprache, siehe
// \Dla\DlaOpacNg\Middleware\InstantFragmentMiddleware): Dateien in var/cache, keine Datenbanktabelle nötig.
// Gruppe pages: wird mit dem Frontend-Cache geleert (z.B. nach einem neuen Solr-Index).
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations'][\Dla\DlaOpacNg\Middleware\InstantFragmentMiddleware::CACHE] ??= [
    'frontend' => \TYPO3\CMS\Core\Cache\Frontend\VariableFrontend::class,
    'backend' => \TYPO3\CMS\Core\Cache\Backend\FileBackend::class,
    'groups' => ['pages'],
    'options' => ['defaultLifetime' => 3600],
];
