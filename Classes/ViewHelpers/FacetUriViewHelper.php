<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\ViewHelpers;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContextInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * URL zum Hinzufügen, Ausschließen oder Entfernen eines Facettenwerts in der Trefferliste.
 *
 * Ergebnis wie f:link.action mit addQueryString="untrusted" und s:find.facetLinkArguments, aber deutlich
 * schneller: Seitenpfad und aktuelle Parameter werden nur einmal pro Anfrage ermittelt, je Facettenwert wird
 * nur noch die Query zusammengesetzt (bei großen Treffermengen mehrere hundert Links pro Seite).
 *
 * Parameter anderer Extensions in der aktuellen URL werden wie bei typolink einmal durch den Router der Site
 * geleitet (Route-Enhancer, cHash). Die Parameter des Such-Plugins kommen danach hinzu; sie sind von der
 * cHash-Berechnung ausgeschlossen (ext_localconf.php), der cHash bleibt deshalb gültig.
 *
 * Beispiele:
 *   {dla:facetUri(facetID:'Sprache', facetTerm:'Deutsch', section:settings.jumpToID)}
 *   {dla:facetUri(facetID:'Sprache', facetTerm:'Deutsch', modifier:'not')}
 *   {dla:facetUri(facetID:'Sprache', facetTerm:'Deutsch', activeFacets:config.activeFacets, mode:'remove')}
 */
class FacetUriViewHelper extends AbstractViewHelper
{
    private const PREFIX = 'tx_find_find';

    /** @var array<string, array{path: string, query: array}> Seitenpfad und Parameter je Anfrage (Cache) */
    private static array $baseCache = [];

    public function initializeArguments(): void
    {
        $this->registerArgument('facetID', 'string', 'ID der Facette', true);
        $this->registerArgument('facetTerm', 'string', 'Facettenwert', false, null);
        $this->registerArgument('activeFacets', 'array', 'Aktive Facetten (für mode="remove")', false, []);
        $this->registerArgument('mode', 'string', 'add|remove', false, 'add');
        $this->registerArgument('modifier', 'string', 'Modifikator beim Hinzufügen, z.B. "not"', false, '');
        $this->registerArgument('section', 'string', 'Anker', false, '');
    }

    public function render(): string
    {
        $base = self::baseFromContext($this->renderingContext);
        if ($base === null) {
            return '';
        }

        return self::buildUri($base['path'], $base['query'], $this->arguments);
    }

    /**
     * Setzt die URL aus Seitenpfad und aktuellen Parametern zusammen.
     *
     * @param array $query Parameter der aktuellen Anfrage; ein cHash muss zu den Parametern anderer Extensions
     *                     passen (siehe getBase()) und wird ans Ende gestellt
     * @param array $arguments Argumente des ViewHelpers (facetID, facetTerm, activeFacets, mode, modifier, section)
     */
    public static function buildUri(string $path, array $query, array $arguments): string
    {
        $facetID = (string)$arguments['facetID'];
        $facetTerm = (string)($arguments['facetTerm'] ?? '');
        // wie s:find.facetLinkArguments: zurück auf Seite 1, ohne Controller und Action (finishUri)

        if ('remove' === ($arguments['mode'] ?? 'add')) {
            $activeFacets = (array)($arguments['activeFacets'] ?? []);
            if (array_key_exists($facetID, $activeFacets)) {
                if (array_key_exists($facetTerm, $activeFacets[$facetID])) {
                    unset($query[self::PREFIX]['facet'][$facetID][$facetTerm]);
                } else {
                    unset($query[self::PREFIX]['facet'][$facetID]);
                }
            }
        } else {
            $modifier = (string)($arguments['modifier'] ?? '');
            $query[self::PREFIX]['facet'][$facetID][$facetTerm] = $modifier !== '' ? $modifier : 1;
        }

        return self::finishUri($path, $query, (string)($arguments['section'] ?? ''));
    }

    /**
     * URL aus Seitenpfad und fertig geänderten Parametern (z.B. mehrere Facettenwerte auf einmal, siehe
     * FacetTilesViewHelper): ohne Controller und Action, leere Facetten entfernt, Parameter sortiert,
     * ein cHash bleibt am Ende.
     */
    public static function finishUri(string $path, array $query, string $section = ''): string
    {
        $cHash = (string)($query['cHash'] ?? '');
        // Controller und Action entfallen: Extbase setzt ohne sie Search::index (wie beim Absenden des Suchformulars)
        unset($query['cHash'], $query[self::PREFIX]['page'], $query[self::PREFIX]['action'], $query[self::PREFIX]['controller']);
        $query = self::clean($query);
        self::sortRecursive($query);
        if ('' !== $cHash) {
            $query['cHash'] = $cHash;
        }

        $queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $uri = $queryString !== '' ? $path . '?' . $queryString : $path;

        return $section !== '' ? $uri . '#' . $section : $uri;
    }

    /**
     * Seitenpfad und Parameter der aktuellen Anfrage (siehe getBase()), null außerhalb einer Frontend-Anfrage.
     *
     * @return array{path: string, query: array}|null
     */
    public static function baseFromContext(RenderingContextInterface $context): ?array
    {
        $request = self::requestFromContext($context);

        return $request !== null ? self::getBase($request) : null;
    }

    /**
     * Seitenpfad und Parameter der aktuellen Anfrage, wie sie typolink mit addQueryString="untrusted" verwendet.
     *
     * Die Parameter anderer Extensions werden durch den Router der Site geleitet: Route-Enhancer greifen, ein
     * nötiger cHash wird neu berechnet. Die Parameter des Such-Plugins bleiben unverändert.
     *
     * @return array{path: string, query: array}|null
     */
    private static function getBase(ServerRequestInterface $request): ?array
    {
        $routing = $request->getAttribute('routing');
        $site = $request->getAttribute('site');
        if (!$routing instanceof PageArguments || !$site instanceof Site) {
            return null;
        }
        $query = array_replace_recursive($routing->getQueryArguments(), $routing->getRouteArguments());
        $key = $site->getIdentifier() . '|' . $routing->getPageId() . '|' . serialize($query);

        if (!isset(self::$baseCache[$key])) {
            $foreign = $query;
            unset($foreign[self::PREFIX], $foreign['cHash'], $foreign['id']);
            $uri = $site->getRouter()->generateUri(
                $routing->getPageId(),
                array_merge($foreign, ['_language' => $request->getAttribute('language')]),
                '',
                RouterInterface::ABSOLUTE_PATH
            );
            parse_str($uri->getQuery(), $routedQuery);
            if (isset($query[self::PREFIX])) {
                $routedQuery[self::PREFIX] = $query[self::PREFIX];
            }
            self::$baseCache[$key] = ['path' => $uri->getPath(), 'query' => $routedQuery];
        }

        return self::$baseCache[$key];
    }

    /** Request der Frontend-Anfrage (auch für andere ViewHelper, z.B. CompactNumberViewHelper) */
    public static function requestFromContext(RenderingContextInterface $context): ?ServerRequestInterface
    {
        if (method_exists($context, 'hasAttribute') && $context->hasAttribute(ServerRequestInterface::class)) {
            return $context->getAttribute(ServerRequestInterface::class);
        }
        if (method_exists($context, 'getRequest') && $context->getRequest() instanceof ServerRequestInterface) {
            return $context->getRequest();
        }
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;

        return $request instanceof ServerRequestInterface ? $request : null;
    }

    /** Leere Arrays entfernen (z.B. eine Facette ohne verbleibende Werte) */
    private static function clean(array $array): array
    {
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $value = self::clean($value);
                if ($value === []) {
                    unset($array[$key]);
                } else {
                    $array[$key] = $value;
                }
            }
        }

        return $array;
    }

    private static function sortRecursive(array &$array): void
    {
        ksort($array, SORT_NATURAL);
        foreach ($array as &$value) {
            if (is_array($value)) {
                self::sortRecursive($value);
            }
        }
    }
}
