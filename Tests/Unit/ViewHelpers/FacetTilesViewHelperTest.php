<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\ViewHelpers;

use Dla\DlaOpacNg\ViewHelpers\FacetTilesViewHelper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class FacetTilesViewHelperTest extends UnitTestCase
{
    private const FACET = [
        'id' => 'Medientypen',
        'reverseFacet' => '1',
        'tiles' => [
            '20' => ['term' => 'Handschriften', 'icon' => 'bel-schreiben'],
            '10' => ['term' => 'Gedrucktes', 'icon' => 'bel-mag'],
            '40' => [
                'term' => 'Audio, Video',
                'label' => 'Audio & Video',
                'icon' => 'bel-mkombo06',
                'combinedFacet' => 'MedientypenHidden',
            ],
            '50' => ['term' => 'Normdaten', 'icon' => 'bel-idkarte'],
        ],
    ];

    private const VALUES = ['Gedrucktes' => 18799, 'Handschriften' => 26533, 'Audio' => 700, 'Video' => 55];

    private const QUERY = ['tx_find_find' => ['q' => ['default' => 'hesse'], 'page' => '2']];

    private static function tile(array $tiles, string $label): array
    {
        foreach ($tiles as $tile) {
            if ($tile['label'] === $label) {
                return $tile;
            }
        }
        self::fail('Kachel ' . $label . ' fehlt');
    }

    #[Test]
    public function tilesFollowConfiguredOrderAndSkipEmptyValues(): void
    {
        $tiles = FacetTilesViewHelper::buildTiles('/find', self::QUERY, self::FACET, self::VALUES, []);

        self::assertSame(['Gedrucktes', 'Handschriften', 'Audio & Video'], array_column($tiles, 'label'));
        self::assertSame('bel-mag', $tiles[0]['icon']);
        self::assertSame(18799, $tiles[0]['count']);
        self::assertSame(
            '/find?tx_find_find%5Bfacet%5D%5BMedientypen%5D%5BGedrucktes%5D=1'
            . '&tx_find_find%5Bq%5D%5Bdefault%5D=hesse',
            $tiles[0]['uri']
        );
        self::assertSame(
            '/find?tx_find_find%5Bfacet%5D%5BMedientypen%5D%5BGedrucktes%5D=not'
            . '&tx_find_find%5Bq%5D%5Bdefault%5D=hesse',
            $tiles[0]['excludeUri']
        );
    }

    #[Test]
    public function combinedTileTakesCountFromSolrInsteadOfSum(): void
    {
        // 13 Datensätze sind Audio und Video zugleich: Solr zählt sie einmal (Facettenabfrage Medientypen-tiles)
        $tiles = FacetTilesViewHelper::buildTiles('/find', self::QUERY, self::FACET, self::VALUES, [], '', ['Medientypen-tiles-40' => 742]);

        self::assertSame(742, self::tile($tiles, 'Audio & Video')['count']);
        self::assertSame(18799, self::tile($tiles, 'Gedrucktes')['count']);
    }

    #[Test]
    public function combinedTileSumsCountsAndSelectsBothValuesOfTheMultiSelectFacet(): void
    {
        $tile = self::tile(FacetTilesViewHelper::buildTiles('/find', self::QUERY, self::FACET, self::VALUES, []), 'Audio & Video');

        self::assertSame(['Audio', 'Video'], $tile['terms']);
        self::assertSame(755, $tile['count']);
        self::assertFalse($tile['active']);
        self::assertSame(
            '/find?'
            . 'tx_find_find%5Bfacet%5D%5BMedientypenHidden%5D%5BAudio%5D=1'
            . '&tx_find_find%5Bfacet%5D%5BMedientypenHidden%5D%5BVideo%5D=1'
            . '&tx_find_find%5Bq%5D%5Bdefault%5D=hesse',
            $tile['uri']
        );
        self::assertSame(
            '/find?'
            . 'tx_find_find%5Bfacet%5D%5BMedientypen%5D%5BAudio%5D=not'
            . '&tx_find_find%5Bfacet%5D%5BMedientypen%5D%5BVideo%5D=not'
            . '&tx_find_find%5Bq%5D%5Bdefault%5D=hesse',
            $tile['excludeUri']
        );
    }

    #[Test]
    public function activeCombinedTileRemovesBothValues(): void
    {
        $query = self::QUERY;
        $query['tx_find_find']['facet']['MedientypenHidden'] = ['Audio' => '1', 'Video' => '1'];
        $active = ['MedientypenHidden' => [
            'Audio' => ['id' => 'MedientypenHidden', 'term' => 'Audio', 'modifier' => ''],
            'Video' => ['id' => 'MedientypenHidden', 'term' => 'Video', 'modifier' => ''],
        ]];

        $tile = self::tile(FacetTilesViewHelper::buildTiles('/find', $query, self::FACET, self::VALUES, $active), 'Audio & Video');

        self::assertTrue($tile['active']);
        self::assertSame('', $tile['excludeUri']);
        self::assertSame(
            '/find?tx_find_find%5Bq%5D%5Bdefault%5D=hesse',
            $tile['uri']
        );
    }

    #[Test]
    public function excludedTileStaysVisibleWithoutCountAndRemovesTheExclusion(): void
    {
        $query = self::QUERY;
        $query['tx_find_find']['facet']['Medientypen'] = ['Normdaten' => 'not'];
        $active = ['Medientypen' => [
            'Normdaten' => ['id' => 'Medientypen', 'term' => 'Normdaten', 'modifier' => 'not'],
        ]];

        $tile = self::tile(FacetTilesViewHelper::buildTiles('/find', $query, self::FACET, self::VALUES, $active), 'Normdaten');

        self::assertTrue($tile['excluded']);
        self::assertFalse($tile['active']);
        self::assertSame(0, $tile['count']);
        self::assertSame(
            '/find?tx_find_find%5Bq%5D%5Bdefault%5D=hesse',
            $tile['uri']
        );
    }

    /** älterer Link mit ausgeschlossenem Teilwert: die kombinierte Auswahl ersetzt den Ausschluss */
    #[Test]
    public function combinedTileReplacesExclusionOfOneOfItsValues(): void
    {
        $query = self::QUERY;
        $query['tx_find_find']['facet']['Medientypen'] = ['Audio' => 'not'];
        $active = ['Medientypen' => [
            'Audio' => ['id' => 'Medientypen', 'term' => 'Audio', 'modifier' => 'not'],
        ]];

        $tile = self::tile(FacetTilesViewHelper::buildTiles('/find', $query, self::FACET, self::VALUES, $active), 'Audio & Video');

        self::assertFalse($tile['active']);
        self::assertSame(
            '/find?'
            . 'tx_find_find%5Bfacet%5D%5BMedientypenHidden%5D%5BAudio%5D=1'
            . '&tx_find_find%5Bfacet%5D%5BMedientypenHidden%5D%5BVideo%5D=1'
            . '&tx_find_find%5Bq%5D%5Bdefault%5D=hesse',
            $tile['uri']
        );
    }

    /** älterer Link mit nur einem Wert der kombinierten Facette: Ausschluss ohne widersprüchliche Auswahl */
    #[Test]
    public function excludingPartlySelectedCombinedTileRemovesTheSelection(): void
    {
        $query = self::QUERY;
        $query['tx_find_find']['facet']['MedientypenHidden'] = ['Audio' => '1'];
        $active = ['MedientypenHidden' => [
            'Audio' => ['id' => 'MedientypenHidden', 'term' => 'Audio', 'modifier' => ''],
        ]];

        $tile = self::tile(FacetTilesViewHelper::buildTiles('/find', $query, self::FACET, self::VALUES, $active), 'Audio & Video');

        self::assertFalse($tile['active']);
        self::assertSame(
            '/find?'
            . 'tx_find_find%5Bfacet%5D%5BMedientypen%5D%5BAudio%5D=not'
            . '&tx_find_find%5Bfacet%5D%5BMedientypen%5D%5BVideo%5D=not'
            . '&tx_find_find%5Bq%5D%5Bdefault%5D=hesse',
            $tile['excludeUri']
        );
    }
}
