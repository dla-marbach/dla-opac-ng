<?php

namespace Dla\Find\Controller;

/* * *************************************************************
 *  Copyright notice
 *
 *  (c) 2013
 *      Ingo Pfennigstorf <pfennigstorf@sub-goettingen.de>
 *      Sven-S. Porst
 *      Göttingen State and University Library
 *
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 * ************************************************************* */

use Dla\DlaOpacNg\Utility\FacetSelectionUtility;
use Dla\DlaOpacNg\Utility\PageRecordUtility;
use Dla\DlaOpacNg\ViewHelpers\FeaturedNormdataViewHelper;
use Dla\DlaOpacNg\Statistics\StatisticsCollector;
use Psr\Http\Message\ResponseInterface;
use Dla\Find\Service\ServiceProviderInterface;
use Dla\Find\Service\SolrServiceProvider;
use Dla\Find\Utility\ArrayUtility;
use Dla\Find\Utility\FrontendUtility;
use Dla\Find\Utility\SearchLimitUtility;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Log\LogManagerInterface;
use TYPO3\CMS\Core\MetaTag\MetaTagManagerRegistry;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\ArrayUtility as CoreArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Http\ForwardResponse;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

class SearchController extends ActionController
{
    protected array $requestArguments = [];

    protected ?object $searchProvider = null;

    private \Psr\Log\LoggerInterface $logger;

    public function __construct(LogManagerInterface $logManager)
    {
        $this->logger = $logManager->getLogger('find');
    }

    /**
     * @throws \TYPO3\CMS\Extbase\Mvc\Exception\NoSuchArgumentException
     * @throws \TYPO3\CMS\Extbase\Mvc\Exception\StopActionException
     */
    public function detailAction(string $id): ResponseInterface
    {
        $arguments = $this->searchProvider->getRequestArguments();
        $detail = $this->searchProvider->getDocumentById($id);

        GeneralUtility::makeInstance(StatisticsCollector::class)->recordDetail(
            $id,
            isset($detail['document']),
            isset($this->requestArguments['underlyingQuery']),
            isset($this->request->getQueryParams()['tx_web2pdf'])
        );

        if (isset($this->requestArguments['underlyingQuery']) && is_array($this->requestArguments['underlyingQuery'])) {
            $underlyingQueryInfo = $this->requestArguments['underlyingQuery'];
            $assetCollector = GeneralUtility::makeInstance(\TYPO3\CMS\Core\Page\AssetCollector::class);
            $assetCollector->addInlineJavaScript(
                'my_identifier',
                FrontendUtility::addQueryInformationAsJavaScript(
                    $underlyingQueryInfo['q'] ?? [],
                    $this->settings,
                    (int) $underlyingQueryInfo['position'],
                    $arguments
                ),
                [],
                ['priority' => true]
            );
//            $this->response->addAdditionalHeaderData(
//                FrontendUtility::addQueryInformationAsJavaScript(
//                    $underlyingQueryInfo['q'],
//                    $this->settings,
//                    (int) $underlyingQueryInfo['position'],
//                    $arguments
//                )
//            );
        }

        $this->addStandardAssignments();

        $this->view->assignMultiple($detail);
        $this->view->assignMultiple([
            'arguments' => $arguments,
            'config' => $this->searchProvider->getConfiguration(),
        ]);

        // Solr nicht erreichbar: Status 503 statt einer leeren Detailseite mit 200
        if (self::isSolrUnavailable($detail)) {
            return $this->htmlResponse()->withStatus(503);
        }

        return $this->htmlResponse();
    }

    /**
     * Index Action.
     */
    public function indexAction(): ResponseInterface
    {
        $startPageRedirect = $this->redirectToStartPage() ?? $this->redirectEntityTokens() ?? $this->redirectFacetQueryFields();
        if (null !== $startPageRedirect) {
            return $startPageRedirect;
        }

        if (array_key_exists('id', $this->requestArguments)) {
            return $this->redirect('detail', NULL, NULL, $this->requestArguments);
        } else {
            $this->searchProvider->setCounter();

            if ([] !== ($this->requestArguments['facet'] ?? [])
                || SearchLimitUtility::getOffset($this->requestArguments, $this->settings) > 0
            ) {
                // Gefilterte Trefferlisten und Folgeseiten nicht indexieren und deren Links nicht folgen.
                GeneralUtility::makeInstance(MetaTagManagerRegistry::class)
                    ->getManagerForProperty('robots')
                    ->addProperty('robots', 'noindex, nofollow', [], true);
            }

            $assetCollector = GeneralUtility::makeInstance(\TYPO3\CMS\Core\Page\AssetCollector::class);
            $assetCollector->addInlineJavaScript(
                'my_identifier',
                FrontendUtility::addQueryInformationAsJavaScript(
                    $this->searchProvider->getRequestArguments()['q'] ?? [],
                    $this->settings,
                    null,
                    $this->searchProvider->getRequestArguments()
                ),
                [],
                ['priority' => true]
            );

            $this->addStandardAssignments();
            $defaultQuery = $this->searchProvider->getDefaultQuery();
            $defaultResultSet = $defaultQuery['results'] ?? null;

            $this->recordSearchStatistics($defaultResultSet?->getNumFound());

            // redirect to detail if only one item found and search is configured to redirect
            // (nicht in den Fragmenten der Instant Search: dort bleibt der einzelne Treffer in der Liste)
            if ($defaultResultSet !== null && $defaultResultSet->getNumFound() === 1
                && '' === (string)($this->settings['fragment'] ?? '')
            ) {
                $firstDocId = $defaultResultSet->getData()['response']['docs'][0]['id'] ?? null;
                $redirectQueries = [];
                if ($this->settings['redirectAllOneHitToDetail']) {
                    if ($firstDocId !== null) {
                        return $this->redirect('detail', NULL, NULL, ['id' => $firstDocId]);
                    }
                } else {
                    foreach ($this->settings['queryFields'] as $querySettings) {
                        if ($querySettings['redirectToDetail']) {
                            $redirectQueries[$querySettings['id']] = 1;
                        }
                    }

                    foreach (($this->requestArguments['q'] ?? []) as $queryId => $queryTerm) {
                        if ($firstDocId !== null && array_key_exists($queryId, $redirectQueries)) {
                            return $this->redirect('detail', NULL, NULL, ['id' => $firstDocId]);
                        }
                    }
                }
            }

            $viewValues = [
                'arguments' => $this->searchProvider->getRequestArguments(),
                'config' => $this->searchProvider->getConfiguration(),
            ];

            CoreArrayUtility::mergeRecursiveWithOverrule($viewValues, $defaultQuery);
            $this->view->assignMultiple($viewValues);

            // Solr nicht erreichbar: Trefferliste mit Fehlermeldung, aber Status 503 (Monitoring, Suchmaschinen).
            // Eine ungültige Suchanfrage bleibt bei 200, die Meldung dazu steht in Form/QueryError.html.
            if (self::isSolrUnavailable($defaultQuery)) {
                return $this->htmlResponse()->withStatus(503);
            }
        }
        return $this->htmlResponse();
    }

    /**
     * Nutzungsstatistik: Das Facetten-Fragment der Instant Search gehört zur selben Suche wie das Treffer-Fragment
     * und zählt nicht noch einmal.
     */
    protected function recordSearchStatistics(?int $numFound): void
    {
        $fragment = (string)($this->settings['fragment'] ?? '');
        if (SolrServiceProvider::FRAGMENT_FACETS === $fragment) {
            return;
        }

        $trigger = StatisticsCollector::TRIGGER_PAGE;
        if ('' !== $fragment) {
            $trigger = '' !== $this->request->getHeaderLine('X-Instant-Typing')
                ? StatisticsCollector::TRIGGER_TYPING
                : StatisticsCollector::TRIGGER_INSTANT;
        }

        GeneralUtility::makeInstance(StatisticsCollector::class)
            ->recordSearch($this->requestArguments, $this->settings, $numFound, $trigger);
    }

    /**
     * Namen und Werke als Token im Suchschlitz (searchEntity_id_mv:<ID>, frühere Auswahl über jquery.tokeninput.js,
     * z.B. in Lesezeichen): dauerhafte Weiterleitung auf denselben Filter als Facette Normdatum (Filter-Chip), der
     * übrige Suchtext bleibt im Suchschlitz.
     */
    protected function redirectEntityTokens(): ?ResponseInterface
    {
        $mainField = (string)($this->settings['queryFields'][0]['id'] ?? 'default');
        $text = $this->requestArguments['q'][$mainField] ?? null;
        if (!is_string($text)) {
            return null;
        }
        [$searchText, $entityIDs] = SolrServiceProvider::splitSearchText($text);
        if ([] === $entityIDs) {
            return null;
        }

        $query = $this->request->getQueryParams();
        unset($query['cHash']);
        if ('' === $searchText) {
            unset($query['tx_find_find']['q'][$mainField]);
        } else {
            $query['tx_find_find']['q'][$mainField] = $searchText;
        }
        foreach ($entityIDs as $entityID) {
            $query['tx_find_find']['facet'][FeaturedNormdataViewHelper::FILTER_FACET][$entityID] = 1;
        }
        $uri = $this->request->getUri()
            ->withQuery(http_build_query($query, '', '&', PHP_QUERY_RFC3986))
            ->withFragment('');

        return new RedirectResponse((string)$uri, 301);
    }

    /**
     * Suchfelder, die als Auswahl von Facettenwerten definiert sind (queryFields.<n>.facets, frühere Verknüpfungen
     * der Normdaten-Detailseiten wie tx_find_find[q][detail_von_gedrucktes], z.B. in Lesezeichen): dauerhafte
     * Weiterleitung auf dieselbe Suche mit den Facetten (Filter-Chips), siehe FacetSelectionUtility::fromQueryField().
     * Ohne Weiterleitung bleibt das Suchfeld, wenn ein Wert fehlt, sich nicht als Facette übertragen lässt oder eine
     * der Facetten schon gewählt ist.
     */
    protected function redirectFacetQueryFields(): ?ResponseInterface
    {
        $queryFields = [];
        foreach ((array)($this->settings['queryFields'] ?? []) as $queryField) {
            if (is_array($queryField) && isset($queryField['id'])) {
                $queryFields[(string)$queryField['id']] = $queryField;
            }
        }

        $query = $this->request->getQueryParams();
        $redirect = false;
        foreach (($this->requestArguments['q'] ?? []) as $field => $value) {
            $selection = isset($queryFields[(string)$field])
                ? FacetSelectionUtility::fromQueryField($queryFields[(string)$field], $value)
                : null;
            // Nur ohne Verlust: Werte mit "]" überstehen die URL als Facette nicht, und eine bereits gewählte
            // Zielfacette würde die Verknüpfung der Werte ändern (z.B. oder-verknüpfte Mehrfachauswahl, "nicht")
            if (null === $selection
                || !FacetSelectionUtility::isTransportable($selection)
                || [] !== array_intersect_key($selection, (array)($query['tx_find_find']['facet'] ?? []))
            ) {
                continue;
            }
            unset($query['tx_find_find']['q'][$field]);
            $query['tx_find_find'] = array_replace_recursive(
                (array)($query['tx_find_find'] ?? []),
                FacetSelectionUtility::linkArguments($selection)
            );
            $redirect = true;
        }
        if (!$redirect) {
            return null;
        }

        unset($query['cHash']);
        if ([] === ($query['tx_find_find']['q'] ?? null)) {
            unset($query['tx_find_find']['q']);
        }
        $uri = $this->request->getUri()
            ->withQuery(http_build_query($query, '', '&', PHP_QUERY_RFC3986))
            ->withFragment('');

        return new RedirectResponse((string)$uri, 301);
    }

    /**
     * Trefferliste ohne Parameter des Such-Plugins: Weiterleitung auf die Startseite des Katalogs (mainPageUid mit
     * dem Plugin DlaStart; indexiert, mit redaktionellen Inhalten). Nicht in den Fragmenten der Instant Search (sie
     * laden ohne Parameter die Facetten des Startzustands), nicht mit searchOnly und nicht auf der Startseite selbst.
     */
    protected function redirectToStartPage(): ?ResponseInterface
    {
        $startPageUid = (int)($this->settings['mainPageUid'] ?? 0);
        if ($startPageUid <= 0
            || '' !== (string)($this->settings['fragment'] ?? '')
            || !empty($this->settings['searchOnly'])
            || [] !== array_diff_key($this->requestArguments, ['controller' => true, 'action' => true])
            || $startPageUid === (int)(PageRecordUtility::fromRequest($this->request)['uid'] ?? 0)
        ) {
            return null;
        }

        $uri = $this->uriBuilder->reset()
            ->setTargetPageUid($startPageUid)
            ->setCreateAbsoluteUri(true)
            ->build();

        return new RedirectResponse($uri, 302);
    }

    /**
     * Initialisation and setup.
     */
    protected function initializeAction(): void
    {
        // Nicht unterstützte Ausgabeformate abweisen, bevor Argumente ausgewertet oder Solr angefragt wird.
        $this->rejectUnsupportedFormat();

        ksort($this->settings['queryFields']);

        $this->requestArguments = $this->request->getArguments();
        $this->requestArguments = ArrayUtility::cleanArgumentsArray($this->requestArguments);

        // Limits prüfen, bevor eine Verbindung zu Solr aufgebaut wird: zu tiefes Blättern und zu viele
        // Filter werden ohne Solr-Anfrage abgewiesen.
        $this->enforceSearchLimits();

        $this->initializeConnection($this->settings['activeConnection']);

        $this->searchProvider->setRequestArguments($this->requestArguments);
        $this->searchProvider->setAction($this->request->getControllerActionName());
        $this->searchProvider->setControllerExtensionKey($this->request->getControllerExtensionKey());
    }

    /**
     * Lässt nur das Ausgabeformat »html« zu, für das Templates existieren. Andere Formate (z. B. das frühere
     * »format=data« der Trefferliste/Detailseite und der Autovervollständigung) werden mit HTTP 404
     * beantwortet statt mit einem Fehler beim Template-Laden.
     *
     * @throws PropagateResponseException
     */
    protected function rejectUnsupportedFormat(): void
    {
        if ('html' === $this->request->getFormat()) {
            return;
        }

        throw new PropagateResponseException(
            new HtmlResponse('Not Found', 404, ['X-Robots-Tag' => 'noindex, nofollow']),
            1791590400
        );
    }

    /**
     * Weist Trefferlisten-Anfragen jenseits der Limits (siehe SearchLimitUtility) mit HTTP 400 ab.
     * Auf Detailseiten wird eine zu tiefe »underlyingQuery« (Blättern von Treffer zu Treffer) verworfen,
     * die Detailseite selbst aber normal angezeigt.
     *
     * @throws PropagateResponseException
     */
    protected function enforceSearchLimits(): void
    {
        $action = $this->request->getControllerActionName();

        if ('detail' === $action) {
            $underlyingQuery = $this->requestArguments['underlyingQuery'] ?? null;
            if (null !== $underlyingQuery
                && (!is_array($underlyingQuery)
                    || null !== SearchLimitUtility::getUnderlyingQueryViolation($underlyingQuery, $this->settings))
            ) {
                unset($this->requestArguments['underlyingQuery']);
            }

            return;
        }

        if ('index' !== $action || array_key_exists('id', $this->requestArguments)) {
            return;
        }

        $violation = SearchLimitUtility::getViolation($this->requestArguments, $this->settings);
        if (null === $violation) {
            return;
        }

        $this->logger->info('Search request rejected: search limit exceeded.', [
            'violation' => $violation,
            'offset' => SearchLimitUtility::getOffset($this->requestArguments, $this->settings),
            'count' => SearchLimitUtility::getCount($this->requestArguments, $this->settings),
            'activeFilters' => SearchLimitUtility::countActiveFilters($this->requestArguments),
        ]);

        throw new PropagateResponseException($this->buildSearchLimitResponse($violation), 1791331200);
    }

    /**
     * Schlanke Fehlerseite (HTTP 400) für überschrittene Limits.
     *
     * HTTP 400 statt 404: Die Suchseite existiert, nur die Parameter (Seite/Offset, Anzahl Filter) liegen
     * außerhalb des erlaubten Bereichs. 404 würde fälschlich »Ressource nicht vorhanden« signalisieren.
     */
    protected function buildSearchLimitResponse(string $violation): \Psr\Http\Message\ResponseInterface
    {
        $status = 400;
        $headers = ['X-Robots-Tag' => 'noindex, nofollow'];

        if (SearchLimitUtility::VIOLATION_ACTIVE_FILTERS === $violation) {
            $limit = SearchLimitUtility::getMaxActiveFilters($this->settings);
            $messageKey = 'searchLimit.activeFilters';
        } else {
            $limit = SearchLimitUtility::getMaxResultWindow($this->requestArguments, $this->settings);
            $messageKey = SearchLimitUtility::isEmptyQuery($this->requestArguments, $this->settings)
                ? 'searchLimit.resultWindowEmptyQuery'
                : 'searchLimit.resultWindow';
        }

        $title = $this->translate('searchLimit.title');
        $message = $this->translate($messageKey, [$limit]);

        $siteLanguage = $this->request->getAttribute('language');
        $languageCode = $siteLanguage instanceof SiteLanguage
            ? strtolower($siteLanguage->getLocale()->getLanguageCode())
            : 'de';

        $template = (string)file_get_contents(
            dirname(__DIR__, 3) . '/Resources/Private/Templates/Middleware/SearchLimit.html'
        );
        $html = str_replace(
            ['__LANG__', '__TITLE__', '__MESSAGE__'],
            [
                htmlspecialchars($languageCode, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($title, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($message, ENT_QUOTES, 'UTF-8'),
            ],
            $template
        );

        return new HtmlResponse($html, $status, $headers);
    }

    protected function translate(string $key, ?array $arguments = null): string
    {
        return LocalizationUtility::translate($key, 'dla_opac_ng', $arguments) ?? $key;
    }

    /**
     * Assigns standard variables to the view.
     */
    protected function addStandardAssignments()
    {
        $this->searchProvider->setConfigurationValue(
            'uid',
            $this->request->getAttribute('currentContentObject')->data['uid']
        );
        $this->searchProvider->setConfigurationValue('prefixID', 'tx_find_find');
        $this->searchProvider->setConfigurationValue('pageTitle', PageRecordUtility::fromRequest($this->request)['title'] ?? '');
    }

    /**
     * @param string $activeConnection
     */
    protected function initializeConnection($activeConnection)
    {
        $connectionConfiguration = $this->settings['connections'][$activeConnection];

        /* @var ServiceProviderInterface $searchProvider */
        $this->searchProvider = GeneralUtility::makeInstance($connectionConfiguration['provider'], $activeConnection,
            $this->settings);
        $this->searchProvider->connect();
    }

    /**
     * Fehler im Ergebnis von getDefaultQuery()/getDocumentById(), weil Solr nicht erreichbar ist (nicht wegen
     * einer ungültigen Suchanfrage)?
     */
    private static function isSolrUnavailable(array $result): bool
    {
        $exception = $result['error']['solr'] ?? null;

        return $exception instanceof \Throwable && SolrServiceProvider::isUnavailableError($exception);
    }
}
