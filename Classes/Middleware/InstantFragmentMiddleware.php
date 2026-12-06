<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Routing\PageArguments;

/**
 * Fragmente der Instant Search (Seitentypen tx_find_instant_results/-facets in setup.ts).
 *
 * Die Links in den Fragmenten (Pager, Facetten, Sortierung) übernehmen per addQueryString die Parameter der
 * aktuellen Anfrage. Damit sie auf die Trefferliste zeigen und nicht auf das Fragment, wird der Seitentyp nach
 * der cHash-Prüfung aus den Query-Argumenten entfernt; der Seitentyp selbst (und damit das Rendering) bleibt.
 *
 * Der Seitentyp kommt aus dem Parameter type der Anfrage. Ein Route-Enhancer vom Typ PageType (z.B. PageTypeSuffix
 * mit default "/" in der Site-Konfiguration der Website) leitet ihn sonst aus der Endung der URL ab: /find/?type=…
 * ergäbe Seitentyp 0, also die normale Trefferliste (ohne Parameter mit Weiterleitung auf die Startseite).
 */
class InstantFragmentMiddleware implements MiddlewareInterface
{
    /** Seitentypen der Fragmente, siehe Configuration/TypoScript/setup.ts */
    public const PAGE_TYPES = ['2026120401', '2026120402'];

    public static function isFragmentRequest(ServerRequestInterface $request): bool
    {
        return in_array((string)($request->getQueryParams()['type'] ?? ''), self::PAGE_TYPES, true);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $pageArguments = $request->getAttribute('routing');
        if ($pageArguments instanceof PageArguments && self::isFragmentRequest($request)) {
            $queryArguments = $pageArguments->getQueryArguments();
            unset($queryArguments['type']);
            $request = $request->withAttribute('routing', new PageArguments(
                $pageArguments->getPageId(),
                (string)$request->getQueryParams()['type'],
                $pageArguments->getRouteArguments(),
                $pageArguments->getStaticArguments(),
                $queryArguments
            ));
        }

        return $handler->handle($request);
    }
}
