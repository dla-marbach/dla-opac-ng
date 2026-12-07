<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Middleware;

use Dla\DlaOpacNg\Middleware\InstantFragmentMiddleware;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class InstantFragmentMiddlewareTest extends UnitTestCase
{
    private const QUERY = ['tx_find_find' => ['q' => ['default' => 'Kafka']]];

    /** Inhalt des Caches (Mock von FrontendInterface, die Konstruktoren der Cache-Klassen unterscheiden sich in v14) */
    private array $cacheEntries = [];

    /**
     * Links in den Fragmenten (addQueryString) sollen auf die Trefferliste zeigen: Der Seitentyp wird aus den
     * Query-Argumenten entfernt, bleibt aber Seitentyp der Anfrage.
     */
    #[Test]
    public function pageTypeIsRemovedFromQueryArgumentsOfFragmentRequests(): void
    {
        $routing = $this->process(new PageArguments(6, '2026120401', [], [], self::QUERY + ['type' => '2026120401']));

        self::assertSame('2026120401', $routing->getPageType());
        self::assertSame(6, $routing->getPageId());
        self::assertSame(self::QUERY, $routing->getQueryArguments());
    }

    /**
     * Route-Enhancer PageTypeSuffix mit default "/" (Website): Für /find/?type=2026120402 ergibt das Routing
     * Seitentyp 0, das Fragment kommt trotzdem aus dem Parameter type
     */
    #[Test]
    public function pageTypeComesFromTheTypeParameter(): void
    {
        $routing = $this->process(new PageArguments(6, '0', [], [], self::QUERY + ['type' => '2026120402']));

        self::assertSame('2026120402', $routing->getPageType());
        self::assertSame(self::QUERY, $routing->getQueryArguments());
    }

    /**
     * Suchkontext der Detailansicht (/find/opac/id/…/?type=2026120403&tx_find_find[underlyingQuery]…): Die
     * Argumente der Route (Datensatz) bleiben, damit die Links zum Blättern auf Detailseiten ohne Seitentyp zeigen
     */
    #[Test]
    public function detailFragmentKeepsRouteArguments(): void
    {
        $route = ['tx_find_find' => ['action' => 'detail', 'controller' => 'Search', 'id' => 'HS00592439']];
        $query = ['tx_find_find' => ['underlyingQuery' => ['q' => ['default' => 'Kafka'], 'position' => '2']]];
        $routing = $this->process(new PageArguments(6, '0', $route, [], $query + ['type' => '2026120403']));

        self::assertSame('2026120403', $routing->getPageType());
        self::assertSame($route, $routing->getRouteArguments());
        // PageArguments sortiert die Parameter
        self::assertEquals($query, $routing->getQueryArguments());
    }

    #[Test]
    public function otherPageTypesAreLeftUnchanged(): void
    {
        $pageArguments = new PageArguments(6, '1369315139', [], [], self::QUERY + ['type' => '1369315139']);

        self::assertSame($pageArguments, $this->process($pageArguments));
    }

    #[Test]
    public function isFragmentRequestChecksTheTypeParameter(): void
    {
        $request = new ServerRequest('http://example.org/find', 'GET');

        self::assertTrue(InstantFragmentMiddleware::isFragmentRequest($request->withQueryParams(['type' => '2026120402'])));
        self::assertFalse(InstantFragmentMiddleware::isFragmentRequest($request->withQueryParams(['type' => '0'])));
        self::assertFalse(InstantFragmentMiddleware::isFragmentRequest($request));
    }

    /** Facetten des Startzustands: nur der erste Aufruf je Seite und Sprache wird gerendert */
    #[Test]
    public function startFacetsAreCachedPerPageAndLanguage(): void
    {
        $handler = $this->handler();
        $start = new PageArguments(6, '2026120402', [], [], ['type' => '2026120402']);

        $first = $this->middleware()->process($this->request($start), $handler);
        $second = $this->middleware()->process($this->request($start), $handler);
        $english = $this->middleware()->process($this->request($start, 1), $handler);

        self::assertSame(2, $handler->calls);
        self::assertSame('<template>Facetten</template>', (string)$second->getBody());
        self::assertSame((string)$first->getBody(), (string)$second->getBody());
        self::assertSame('noindex, nofollow', $second->getHeaderLine('X-Robots-Tag'));
        self::assertSame('text/html; charset=utf-8', $second->getHeaderLine('Content-Type'));
        self::assertFalse($second->hasHeader('Set-Cookie'));
        self::assertSame(200, $english->getStatusCode());
        self::assertCount(2, $this->cacheEntries);
    }

    #[Test]
    public function searchesAndOtherFragmentsAreNotCached(): void
    {
        $handler = $this->handler();
        $requests = [
            new PageArguments(6, '2026120402', [], [], self::QUERY + ['type' => '2026120402']),
            new PageArguments(6, '2026120402', [], [], ['tx_find_find' => ['sort' => 'title asc'], 'type' => '2026120402']),
            new PageArguments(6, '2026120401', [], [], ['type' => '2026120401']),
        ];

        foreach ($requests as $pageArguments) {
            $this->middleware()->process($this->request($pageArguments), $handler);
            $this->middleware()->process($this->request($pageArguments), $handler);
        }

        self::assertSame(6, $handler->calls);
        self::assertSame([], $this->cacheEntries);
    }

    /** z.B. Solr nicht erreichbar (503): beim nächsten Aufruf erneut versuchen */
    #[Test]
    public function failedStartFacetsAreNotCached(): void
    {
        $handler = $this->handler(503);
        $start = new PageArguments(6, '2026120402', [], [], ['type' => '2026120402']);

        $this->middleware()->process($this->request($start), $handler);
        $this->middleware()->process($this->request($start), $handler);

        self::assertSame(2, $handler->calls);
        self::assertSame([], $this->cacheEntries);
    }

    private function process(PageArguments $pageArguments): PageArguments
    {
        $handler = $this->handler();
        $this->middleware()->process($this->request($pageArguments), $handler);

        return $handler->request->getAttribute('routing');
    }

    private function request(PageArguments $pageArguments, int $languageId = 0): ServerRequestInterface
    {
        $site = new Site('main', 1, [
            'base' => 'http://example.org/',
            'languages' => [
                ['languageId' => 0, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/en/'],
            ],
        ]);

        return (new ServerRequest('http://example.org/find/', 'GET'))
            ->withQueryParams($pageArguments->getQueryArguments())
            ->withAttribute('routing', $pageArguments)
            ->withAttribute('site', $site)
            ->withAttribute('language', $site->getLanguageById($languageId));
    }

    private function handler(int $status = 200): RequestHandlerInterface
    {
        return new class ($status) implements RequestHandlerInterface {
            public ?ServerRequestInterface $request = null;
            public int $calls = 0;

            public function __construct(private readonly int $status)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->request = $request;
                $this->calls++;
                if (200 !== $this->status) {
                    return new Response(null, $this->status);
                }
                return new HtmlResponse('<template>Facetten</template>', 200, [
                    'Content-Type' => 'text/html; charset=utf-8',
                    'X-Robots-Tag' => 'noindex, nofollow',
                    'Set-Cookie' => 'fe_typo_user=abc',
                ]);
            }
        };
    }

    private function middleware(): InstantFragmentMiddleware
    {
        $cache = $this->createMock(FrontendInterface::class);
        $cache->method('get')->willReturnCallback(fn (string $id): mixed => $this->cacheEntries[$id] ?? false);
        $cache->method('set')->willReturnCallback(function (string $id, mixed $data): void {
            $this->cacheEntries[$id] = $data;
        });

        return new InstantFragmentMiddleware($cache);
    }
}
