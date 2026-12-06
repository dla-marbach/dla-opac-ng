<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Middleware;

use Dla\DlaOpacNg\Middleware\InstantFragmentMiddleware;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class InstantFragmentMiddlewareTest extends UnitTestCase
{
    private const QUERY = ['tx_find_find' => ['q' => ['default' => 'Kafka']]];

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

    private function process(PageArguments $pageArguments): PageArguments
    {
        $handler = new class () implements RequestHandlerInterface {
            public ?ServerRequestInterface $request = null;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->request = $request;
                return new Response();
            }
        };
        $request = (new ServerRequest('http://example.org/find/', 'GET'))
            ->withQueryParams($pageArguments->getQueryArguments())
            ->withAttribute('routing', $pageArguments);

        (new InstantFragmentMiddleware())->process($request, $handler);

        return $handler->request->getAttribute('routing');
    }
}
