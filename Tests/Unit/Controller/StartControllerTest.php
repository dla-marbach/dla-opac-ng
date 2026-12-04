<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Controller;

use Dla\DlaOpacNg\Controller\StartController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Log\LogManagerInterface;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Mvc\Web\Routing\UriBuilder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Die frühere Startseite leitet auf die Trefferliste weiter (Instant Search), mit den Suchparametern.
 */
class StartControllerTest extends UnitTestCase
{
    public static function queryParamsProvider(): array
    {
        return [
            'ohne Suchparameter' => [['foo' => 'bar'], []],
            'mit Suchparametern' => [
                ['tx_find_find' => ['q' => ['default' => 'Kafka']]],
                ['tx_find_find' => ['q' => ['default' => 'Kafka']]],
            ],
        ];
    }

    #[Test]
    #[DataProvider('queryParamsProvider')]
    public function startActionRedirectsToSearchPage(array $queryParams, array $expectedArguments): void
    {
        $logManager = $this->createMock(LogManagerInterface::class);
        $logManager->method('getLogger')->willReturn($this->createMock(\Psr\Log\LoggerInterface::class));
        $controller = new StartController($logManager);

        $uriBuilder = $this->createMock(UriBuilder::class);
        $uriBuilder->method('reset')->willReturnSelf();
        $uriBuilder->expects(self::once())->method('setTargetPageUid')->with(3)->willReturnSelf();
        $uriBuilder->expects(self::once())->method('setArguments')->with($expectedArguments)->willReturnSelf();
        $uriBuilder->method('setCreateAbsoluteUri')->willReturnSelf();
        $uriBuilder->method('build')->willReturn('https://example.org/find?tx_find_find%5Bq%5D%5Bdefault%5D=Kafka');

        $parameters = (new ExtbaseRequestParameters())
            ->setControllerExtensionName('DlaOpacNg')
            ->setPluginName('DlaStart')
            ->setControllerName('Start')
            ->setControllerActionName('start');
        $request = new Request(
            (new ServerRequest('https://example.org/katalog'))
                ->withQueryParams($queryParams)
                ->withAttribute('extbase', $parameters)
        );
        foreach (['request' => $request, 'uriBuilder' => $uriBuilder, 'settings' => ['indexPageUid' => '3']] as $property => $value) {
            $reflection = new \ReflectionProperty($controller, $property);
            $reflection->setAccessible(true);
            $reflection->setValue($controller, $value);
        }

        $response = $controller->startAction();

        self::assertSame(301, $response->getStatusCode());
        self::assertSame('https://example.org/find?tx_find_find%5Bq%5D%5Bdefault%5D=Kafka', $response->getHeaderLine('Location'));
    }
}
