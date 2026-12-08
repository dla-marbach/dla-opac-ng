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
 * Ältere Links auf Verknüpfungen der Normdaten-Detailseiten (tx_find_find[q][detail_…]), die sich mit Facetten
 * abbilden lassen (queryFields.<n>.facets): Weiterleitung auf die Facetten.
 */
class SearchControllerFacetQueryFieldsTest extends UnitTestCase
{
    private const QUERY_FIELDS = [
        ['id' => 'default'],
        [
            'id' => 'detail_von_aundv',
            'query' => '(filterAuthorityRelation_mv:("%1$s") AND (filterType_mv:("Audio") OR filterType_mv:("Video")))',
            'facets' => ['filterAuthorityRelation_mv' => '%1$s', 'MedientypenHidden' => ['10' => 'Audio', '20' => 'Video']],
        ],
        [
            'id' => 'detail_werke_ueber_bundo',
            'query' => 'work_id_mv:("%1$s") AND source:("BI")',
            'facets' => ['Normdatum' => '%1$s', 'Medientypen' => 'Bilder und Objekte'],
        ],
        ['id' => 'detail_all', 'query' => 'personBy_id_mv:("%1$s")'],
        [
            'id' => 'detail_ks_an_handschriften',
            'query' => '(corporationTo_id_mv:("%1$s") AND source:("HS")) OR (filterAuthorityRelation_mv:("%2$s") AND source:("AK"))',
            'facets' => ['filterAuthorityRelation_mv' => '%2$s', 'Medientypen' => 'Handschriften'],
        ],
    ];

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

        $settings = ['queryFields' => self::QUERY_FIELDS];
        foreach (['request' => $request, 'settings' => $settings, 'requestArguments' => $arguments] as $name => $value) {
            $property = new \ReflectionProperty(SearchController::class, $name);
            $property->setValue($controller, $value);
        }

        return (new \ReflectionMethod(SearchController::class, 'redirectFacetQueryFields'))->invoke($controller);
    }

    #[Test]
    public function detailQueryBecomesFacetsAndOtherParametersStay(): void
    {
        $response = $this->redirect(['tx_find_find' => [
            'q' => ['detail_von_aundv' => 'Schiller, Friedrich von (1759-1805)␝Von'],
            'sort' => 'dateOrigin desc',
        ], 'cHash' => 'abc']);

        self::assertNotNull($response);
        self::assertSame(301, $response->getStatusCode());
        self::assertSame(
            'https://example.org/find?tx_find_find%5Bsort%5D=dateOrigin%20desc'
            . '&tx_find_find%5Bfacet%5D%5BfilterAuthorityRelation_mv%5D%5BSchiller%2C%20Friedrich%20von%20%281759-1805%29%E2%90%9DVon%5D=1'
            . '&tx_find_find%5Bfacet%5D%5BMedientypenHidden%5D%5BAudio%5D=1'
            . '&tx_find_find%5Bfacet%5D%5BMedientypenHidden%5D%5BVideo%5D=1',
            $response->getHeaderLine('Location')
        );
    }

    #[Test]
    public function searchTextAndOtherDetailQueriesStay(): void
    {
        $response = $this->redirect(['tx_find_find' => [
            'q' => ['default' => 'Brief', 'detail_werke_ueber_bundo' => 'AK00032651', 'detail_all' => 'PE00034281'],
            'facet' => ['FormUndInhalt' => ['Brief' => '1']],
        ]]);

        self::assertSame(
            'https://example.org/find?tx_find_find%5Bq%5D%5Bdefault%5D=Brief'
            . '&tx_find_find%5Bq%5D%5Bdetail_all%5D=PE00034281'
            . '&tx_find_find%5Bfacet%5D%5BFormUndInhalt%5D%5BBrief%5D=1'
            . '&tx_find_find%5Bfacet%5D%5BNormdatum%5D%5BAK00032651%5D=1'
            . '&tx_find_find%5Bfacet%5D%5BMedientypen%5D%5BBilder%20und%20Objekte%5D=1',
            $response?->getHeaderLine('Location')
        );
    }

    public static function noRedirectProvider(): array
    {
        return [
            'Suchtext' => [['tx_find_find' => ['q' => ['default' => 'Schiller']]]],
            'Abfrage ohne Facetten' => [['tx_find_find' => ['q' => ['detail_all' => 'PE00034281']]]],
            'Facetten' => [['tx_find_find' => ['facet' => ['Medientypen' => ['Gedrucktes' => '1']]]]],
            'unbekanntes Suchfeld' => [['tx_find_find' => ['q' => ['detail_unbekannt' => 'x']]]],
            'Zielfacette schon gewählt' => [['tx_find_find' => [
                'q' => ['detail_von_aundv' => 'Schiller, Friedrich von (1759-1805)␝Von'],
                'facet' => ['MedientypenHidden' => ['Audio' => '1']],
            ]]],
            'Wert mit ]' => [['tx_find_find' => ['q' => ['detail_von_aundv' => 'Allmende <Zeitschrift, Sigmaringen [u.a.]> (1981-2001)␝Von']]]],
            'leerer zweiter Wert' => [['tx_find_find' => ['q' => ['detail_ks_an_handschriften' => ['KS00011400', '']]]]],
            'fehlender zweiter Wert' => [['tx_find_find' => ['q' => ['detail_ks_an_handschriften' => ['KS00011400']]]]],
        ];
    }

    #[Test]
    #[DataProvider('noRedirectProvider')]
    public function noRedirect(array $query): void
    {
        self::assertNull($this->redirect($query));
    }
}
