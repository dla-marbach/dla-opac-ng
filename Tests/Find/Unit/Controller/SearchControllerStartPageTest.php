<?php

namespace Dla\Find\Tests\Unit\Controller;

use Dla\Find\Controller\SearchController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Log\LogManagerInterface;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Mvc\Web\Routing\UriBuilder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Trefferliste ohne Parameter des Such-Plugins: Weiterleitung auf die Startseite des Katalogs (mainPageUid).
 */
class SearchControllerStartPageTest extends UnitTestCase
{
    private function createController(array $arguments, array $settings, int $currentPageUid = 3): SearchController
    {
        $logManager = $this->createStub(LogManagerInterface::class);
        $logManager->method('getLogger')->willReturn($this->createStub(\Psr\Log\LoggerInterface::class));
        $controller = new SearchController($logManager);

        $parameters = (new ExtbaseRequestParameters())
            ->setControllerExtensionName('Find')
            ->setPluginName('Find')
            ->setControllerName('Search')
            ->setControllerActionName('index')
            ->setArguments($arguments);
        // Seitendatensatz wie in TYPO3 v12 (PageRecordUtility::fromRequest)
        $frontendController = new \stdClass();
        $frontendController->page = ['uid' => $currentPageUid];
        $request = new Request(
            (new ServerRequest('https://example.org/find'))
                ->withAttribute('extbase', $parameters)
                ->withAttribute('frontend.controller', $frontendController)
        );

        $uriBuilder = $this->createStub(UriBuilder::class);
        $uriBuilder->method('reset')->willReturnSelf();
        $uriBuilder->method('setTargetPageUid')->willReturnCallback(function (int $uid) use ($uriBuilder) {
            self::assertSame(2, $uid);
            return $uriBuilder;
        });
        $uriBuilder->method('setCreateAbsoluteUri')->willReturnSelf();
        $uriBuilder->method('build')->willReturn('https://example.org/katalog');

        foreach (['request' => $request, 'uriBuilder' => $uriBuilder, 'settings' => $settings, 'requestArguments' => $arguments] as $name => $value) {
            $property = new \ReflectionProperty(SearchController::class, $name);
            $property->setAccessible(true);
            $property->setValue($controller, $value);
        }

        return $controller;
    }

    private function redirect(SearchController $controller): ?\Psr\Http\Message\ResponseInterface
    {
        $method = new \ReflectionMethod(SearchController::class, 'redirectToStartPage');
        $method->setAccessible(true);
        return $method->invoke($controller);
    }

    #[Test]
    public function searchPageWithoutArgumentsRedirectsToStartPage(): void
    {
        $response = $this->redirect($this->createController(['controller' => 'Search', 'action' => 'index'], ['mainPageUid' => '2']));

        self::assertNotNull($response);
        self::assertSame(302, $response->getStatusCode());
        self::assertSame('https://example.org/katalog', $response->getHeaderLine('Location'));
    }

    public static function noRedirectProvider(): array
    {
        return [
            'Suchanfrage' => [['q' => ['default' => 'Kafka']], ['mainPageUid' => '2'], 3],
            'leere Suchanfrage' => [['q' => ['default' => '']], ['mainPageUid' => '2'], 3],
            'Facette' => [['facet' => ['Medientypen' => ['Gedrucktes' => '1']]], ['mainPageUid' => '2'], 3],
            'Fragment der Instant Search' => [[], ['mainPageUid' => '2', 'fragment' => 'facets'], 3],
            'ohne Startseite' => [[], [], 3],
            'nur Suchformular' => [[], ['mainPageUid' => '2', 'searchOnly' => '1'], 3],
            'auf der Startseite selbst' => [[], ['mainPageUid' => '2'], 2],
        ];
    }

    #[Test]
    #[DataProvider('noRedirectProvider')]
    public function noRedirect(array $arguments, array $settings, int $currentPageUid): void
    {
        self::assertNull($this->redirect($this->createController($arguments, $settings, $currentPageUid)));
    }
}
