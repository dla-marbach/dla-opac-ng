<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Fragmente der Instant Search (Seitentypen tx_find_instant_results/-facets/-detail in setup.ts).
 *
 * Die Links in den Fragmenten (Pager, Facetten, Sortierung) übernehmen per addQueryString die Parameter der
 * aktuellen Anfrage. Damit sie auf die Trefferliste zeigen und nicht auf das Fragment, wird der Seitentyp nach
 * der cHash-Prüfung aus den Query-Argumenten entfernt; der Seitentyp selbst (und damit das Rendering) bleibt.
 *
 * Der Seitentyp kommt aus dem Parameter type der Anfrage. Ein Route-Enhancer vom Typ PageType (z.B. PageTypeSuffix
 * mit default "/" in der Site-Konfiguration der Website) leitet ihn sonst aus der Endung der URL ab: /find/?type=…
 * ergäbe Seitentyp 0, also die normale Trefferliste (ohne Parameter mit Weiterleitung auf die Startseite).
 *
 * Facetten des Startzustands (Facetten-Fragment ohne weitere Parameter, Startseite des Katalogs): Sie sind für alle
 * gleich und kosten bei 4 Mio. Datensätzen die meiste Zeit in Solr. Die Antwort wird deshalb je Seite und Sprache
 * eine Stunde zwischengespeichert (Cache dla_opac_ng_fragments, Gruppe pages, siehe ext_localconf.php). Das Plugin
 * selbst bleibt ungecacht (USER_INT); andere Anfragen, auch Suchen, werden nicht gespeichert.
 */
class InstantFragmentMiddleware implements MiddlewareInterface
{
    /** Seitentypen der Fragmente, siehe Configuration/TypoScript/setup.ts */
    public const PAGE_TYPES = ['2026120401', '2026120402', '2026120403'];

    /** Seitentyp des Facetten-Fragments */
    public const FACETS_TYPE = '2026120402';

    /** Name des Caches für die Facetten des Startzustands */
    public const CACHE = 'dla_opac_ng_fragments';

    /** Kopfzeilen der gespeicherten Antwort, die bei einem Treffer wieder gesendet werden */
    private const CACHED_HEADERS = ['Content-Type', 'Content-Language', 'X-Robots-Tag', 'Cache-Control'];

    public function __construct(private readonly FrontendInterface $cache)
    {
    }

    public static function isFragmentRequest(ServerRequestInterface $request): bool
    {
        return in_array((string)($request->getQueryParams()['type'] ?? ''), self::PAGE_TYPES, true);
    }

    /**
     * Facetten-Fragment ohne Suche, Filter und andere Parameter (instant-search.js: loadStartFacets). Argumente aus
     * Route-Enhancern (z.B. Detailansicht /find/opac/id/…) hat der PageResolver schon in die Query-Parameter
     * übernommen, solche Anfragen gelten also nicht als Startzustand.
     */
    public static function isStartFacetsRequest(ServerRequestInterface $request): bool
    {
        return 'GET' === $request->getMethod() && ['type' => self::FACETS_TYPE] === $request->getQueryParams();
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $pageArguments = $request->getAttribute('routing');
        if (!$pageArguments instanceof PageArguments || !self::isFragmentRequest($request)) {
            return $handler->handle($request);
        }

        $queryArguments = $pageArguments->getQueryArguments();
        unset($queryArguments['type']);
        $request = $request->withAttribute('routing', new PageArguments(
            $pageArguments->getPageId(),
            (string)$request->getQueryParams()['type'],
            $pageArguments->getRouteArguments(),
            $pageArguments->getStaticArguments(),
            $queryArguments
        ));

        if (!self::isStartFacetsRequest($request)) {
            return $handler->handle($request);
        }

        $identifier = $this->cacheIdentifier($request, $pageArguments->getPageId());
        $cached = $this->cache->get($identifier);
        if (is_array($cached) && is_string($cached['body'] ?? null) && is_array($cached['headers'] ?? null)) {
            return new HtmlResponse($cached['body'], 200, $cached['headers']);
        }

        $response = $handler->handle($request);
        if (200 === $response->getStatusCode()) {
            $headers = [];
            foreach (self::CACHED_HEADERS as $name) {
                if ($response->hasHeader($name)) {
                    $headers[$name] = $response->getHeaderLine($name);
                }
            }
            $this->cache->set($identifier, ['body' => (string)$response->getBody(), 'headers' => $headers]);
        }

        return $response;
    }

    private function cacheIdentifier(ServerRequestInterface $request, int $pageId): string
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');

        return 'startFacets_' . sha1(implode('|', [
            $site instanceof Site ? $site->getIdentifier() : '',
            $pageId,
            $language instanceof SiteLanguage ? $language->getLanguageId() : 0,
        ]));
    }
}
