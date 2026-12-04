<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Middleware;

use Dla\DlaOpacNg\Middleware\ProofOfWorkMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class ProofOfWorkMiddlewareTest extends UnitTestCase
{
    /** @var array<string, string|false> */
    private array $previousEnv = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['campusRanges', 'sandboxRanges', 'staffRanges', 'opacPowEnabled'] as $envName) {
            $this->previousEnv[$envName] = getenv($envName);
        }
        $this->setEnvironmentVariable('campusRanges', '10.0.0.0/8');
        $this->setEnvironmentVariable('sandboxRanges', '192.168.0.0/16');
        $this->setEnvironmentVariable('staffRanges', '172.16.0.0/12');
    }

    protected function tearDown(): void
    {
        foreach ($this->previousEnv as $envName => $value) {
            $this->restoreEnvironmentVariable($envName, $value);
        }

        parent::tearDown();
    }

    #[Test]
    public function singleForwardedForAddressMatchingCampusRangeIsWhitelisted(): void
    {
        $request = $this->createRequestWithServerParams([
            'HTTP_X_FORWARDED_FOR' => '10.23.45.67',
            'REMOTE_ADDR' => '127.0.0.1',
        ]);

        self::assertTrue($this->invokeIsWhitelistedIp($request));
    }

    #[Test]
    public function firstForwardedForAddressIsUsedWhenMultipleAddressesArePresent(): void
    {
        $this->setEnvironmentVariable('sandboxRanges', '');
        $this->setEnvironmentVariable('staffRanges', '');
        $request = $this->createRequestWithServerParams([
            'HTTP_X_FORWARDED_FOR' => '10.23.45.67, 172.16.1.5',
            'REMOTE_ADDR' => '127.0.0.1',
        ]);

        self::assertTrue($this->invokeIsWhitelistedIp($request));
    }

    #[Test]
    public function remoteAddrIsUsedWhenForwardedForHeaderIsAbsent(): void
    {
        $request = $this->createRequestWithServerParams([
            'REMOTE_ADDR' => '10.23.45.67',
        ]);

        self::assertTrue($this->invokeIsWhitelistedIp($request));
    }

    #[Test]
    public function remoteAddrIsUsedWhenForwardedForHeaderIsEmpty(): void
    {
        $request = $this->createRequestWithServerParams([
            'HTTP_X_FORWARDED_FOR' => '   ',
            'REMOTE_ADDR' => '10.23.45.67',
        ]);

        self::assertTrue($this->invokeIsWhitelistedIp($request));
    }

    #[Test]
    public function forwardedForHeaderIsIgnoredForDirectPublicRequests(): void
    {
        $request = $this->createRequestWithServerParams([
            'HTTP_X_FORWARDED_FOR' => '10.23.45.67',
            'REMOTE_ADDR' => '203.0.113.7',
        ]);

        self::assertFalse($this->invokeIsWhitelistedIp($request));
    }

    #[Test]
    public function invalidForwardedForEntryFallsBackToRemoteAddr(): void
    {
        $request = $this->createRequestWithServerParams([
            'HTTP_X_FORWARDED_FOR' => 'unknown, 10.23.45.68',
            'REMOTE_ADDR' => '127.0.0.1',
        ]);

        self::assertFalse($this->invokeIsWhitelistedIp($request));
    }

    /**
     * Fragmente der Instant Search werden per fetch() geladen: ohne gültiges Cookie kurze Antwort mit 403
     * statt der Seite mit der Sicherheitsprüfung, die Anfrage erreicht TYPO3 nicht.
     */
    public static function fragmentRequestProvider(): array
    {
        return [
            'Treffer mit Suchanfrage' => [['type' => '2026120401', 'tx_find_find' => ['q' => ['default' => 'Kafka']]]],
            'Facetten mit Suchanfrage' => [['type' => '2026120402', 'tx_find_find' => ['q' => ['default' => 'Kafka']]]],
            'Treffer ohne Parameter des Such-Plugins' => [['type' => '2026120401']],
            'Facetten ohne Parameter des Such-Plugins' => [['type' => '2026120402']],
        ];
    }

    #[Test]
    #[DataProvider('fragmentRequestProvider')]
    public function fragmentRequestWithoutCookieIsRejectedWith403(array $queryParams): void
    {
        $this->setEnvironmentVariable('opacPowEnabled', '1');
        $request = (new ServerRequest('http://example.org/find', 'GET', 'php://input', [], ['REMOTE_ADDR' => '203.0.113.5']))
            ->withQueryParams($queryParams);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');

        $response = (new ProofOfWorkMiddleware())->process($request, $handler);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function fragmentRequestIsPassedThroughWhenProofOfWorkIsDisabled(): void
    {
        $this->setEnvironmentVariable('opacPowEnabled', '0');
        $request = (new ServerRequest('http://example.org/find', 'GET', 'php://input', [], ['REMOTE_ADDR' => '203.0.113.5']))
            ->withQueryParams(['type' => '2026120401', 'tx_find_find' => ['q' => ['default' => 'Kafka']]]);

        $response = $this->createMock(ResponseInterface::class);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())->method('handle')->willReturn($response);

        self::assertSame($response, (new ProofOfWorkMiddleware())->process($request, $handler));
    }

    private function createRequestWithServerParams(array $serverParams): ServerRequestInterface&MockObject
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getServerParams')->willReturn($serverParams);

        return $request;
    }

    private function restoreEnvironmentVariable(string $envName, string|false $value): void
    {
        if ($value === false) {
            putenv($envName);
            unset($_ENV[$envName], $_SERVER[$envName]);
            return;
        }

        putenv($envName . '=' . $value);
        $_ENV[$envName] = $value;
        $_SERVER[$envName] = $value;
    }

    private function setEnvironmentVariable(string $envName, string $value): void
    {
        putenv($envName . '=' . $value);
        $_ENV[$envName] = $value;
        $_SERVER[$envName] = $value;
    }

    private function invokeIsWhitelistedIp(ServerRequestInterface $request): bool
    {
        $middleware = new ProofOfWorkMiddleware();
        $method = new \ReflectionMethod($middleware, 'isWhitelistedIp');
        $method->setAccessible(true);

        return $method->invoke($middleware, $request);
    }
}
