<?php

namespace Dla\Find\Tests\Unit\Controller;

use Dla\Find\Controller\SearchController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Log\LogManagerInterface;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Alte Links mit Namen und Werken im Suchtext (searchEntity_id_mv:ID, Tokeninput): Weiterleitung auf den Filter
 * Normdatum.
 */
class SearchControllerEntityTokensTest extends UnitTestCase
{
    private function redirect(array $query): ?ResponseInterface
    {
        $logManager = $this->createStub(LogManagerInterface::class);
        $logManager->method('getLogger')->willReturn($this->createStub(\Psr\Log\LoggerInterface::class));
        $controller = new SearchController($logManager);

        $arguments = $query['tx_find_find'] ?? [];
        $parameters = (new ExtbaseRequestParameters())
            ->setControllerExtensionName('Find')
            ->setPluginName('Find')
            ->setControllerName('Search')
            ->setControllerActionName('index')
            ->setArguments($arguments);
        $request = new Request(
            (new ServerRequest('https://example.org/find?' . http_build_query($query) . '#tx_find'))
                ->withQueryParams($query)
                ->withAttribute('extbase', $parameters)
        );

        $settings = ['queryFields' => [['id' => 'default']]];
        foreach (['request' => $request, 'settings' => $settings, 'requestArguments' => $arguments] as $name => $value) {
            $property = new \ReflectionProperty(SearchController::class, $name);
            $property->setAccessible(true);
            $property->setValue($controller, $value);
        }

        $method = new \ReflectionMethod(SearchController::class, 'redirectEntityTokens');
        $method->setAccessible(true);
        return $method->invoke($controller);
    }

    #[Test]
    public function entityTokensBecomeFiltersAndTextStays(): void
    {
        $response = $this->redirect(['tx_find_find' => [
            'q' => ['default' => 'searchEntity_id_mv:PE00003793 Brief searchEntity_id_mv:AK00000001'],
            'facet' => ['Medientypen' => ['Gedrucktes' => '1']],
        ], 'cHash' => 'abc']);

        self::assertNotNull($response);
        self::assertSame(301, $response->getStatusCode());
        self::assertSame(
            'https://example.org/find?tx_find_find%5Bq%5D%5Bdefault%5D=Brief'
            . '&tx_find_find%5Bfacet%5D%5BMedientypen%5D%5BGedrucktes%5D=1'
            . '&tx_find_find%5Bfacet%5D%5BNormdatum%5D%5BPE00003793%5D=1'
            . '&tx_find_find%5Bfacet%5D%5BNormdatum%5D%5BAK00000001%5D=1',
            $response->getHeaderLine('Location')
        );
    }

    #[Test]
    public function onlyEntityTokensRemoveSearchText(): void
    {
        $response = $this->redirect(['tx_find_find' => ['q' => ['default' => 'searchEntity_id_mv:KS00000042']]]);

        self::assertSame(
            'https://example.org/find?tx_find_find%5Bfacet%5D%5BNormdatum%5D%5BKS00000042%5D=1',
            $response?->getHeaderLine('Location')
        );
    }

    public static function noRedirectProvider(): array
    {
        return [
            'Suchtext' => [['tx_find_find' => ['q' => ['default' => 'Ricarda Huch']]]],
            'leerer Suchtext' => [['tx_find_find' => ['q' => ['default' => '']]]],
            'ohne Suchtext' => [['tx_find_find' => ['facet' => ['Normdatum' => ['PE00003793' => '1']]]]],
            'anderes Suchfeld' => [['tx_find_find' => ['q' => ['title' => 'searchEntity_id_mv:PE00003793']]]],
        ];
    }

    #[Test]
    #[DataProvider('noRedirectProvider')]
    public function noRedirect(array $query): void
    {
        self::assertNull($this->redirect($query));
    }
}
