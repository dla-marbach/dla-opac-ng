<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\ViewHelpers;

use Dla\DlaOpacNg\ViewHelpers\FeaturedNormdataViewHelper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * "Tipp: Relevante Namen & Werke": Spalten aus den Facetten entitiesPE, entitiesKS und entitiesAK und Links für die
 * Suche nach genau einem Namen oder Werk.
 */
class FeaturedNormdataViewHelperTest extends UnitTestCase
{
    #[Test]
    public function columnsMergePersonsAndCorporationsByCount(): void
    {
        $columns = FeaturedNormdataViewHelper::columns(
            ['PE1' => 50, 'PE2' => 10],
            ['KS1' => 20, 'KS2' => 10],
            ['AK1' => 7],
            []
        );

        self::assertSame(['PE1', 'KS1', 'PE2', 'KS2'], array_column($columns['names'], 'id'));
        self::assertSame(['PE', 'KS', 'PE', 'KS'], array_column($columns['names'], 'type'));
        self::assertSame([50, 20, 10, 10], array_column($columns['names'], 'count'));
        self::assertSame([['id' => 'AK1', 'type' => 'AK', 'count' => 7]], $columns['works']);
    }

    #[Test]
    public function columnsSkipSelectedEntities(): void
    {
        $columns = FeaturedNormdataViewHelper::columns(['PE1' => 50, 'PE2' => 10], [], ['AK1' => 7, 'AK2' => 3], ['PE1', 'AK2']);

        self::assertSame(['PE2'], array_column($columns['names'], 'id'));
        self::assertSame(['AK1'], array_column($columns['works'], 'id'));
    }

    #[Test]
    public function columnsKeepOneSpareEntryForPlaceholders(): void
    {
        $persons = [];
        for ($i = 1; $i <= 20; $i++) {
            $persons['PE' . $i] = 100 - $i;
        }

        $columns = FeaturedNormdataViewHelper::columns($persons, [], [], []);

        self::assertCount(FeaturedNormdataViewHelper::LIMIT + 1, $columns['names']);
        self::assertSame([], $columns['works']);
    }

    #[Test]
    public function filterUriAddsFilterAndKeepsSearchText(): void
    {
        $query = [
            'tx_find_find' => [
                'q' => ['default' => 'Ricarda Huch', 'title' => 'Krieg'],
                'page' => '2',
                'facet' => ['Medientypen' => ['Gedrucktes' => '1']],
            ],
        ];

        self::assertSame(
            '/find?tx_find_find%5Bfacet%5D%5BMedientypen%5D%5BGedrucktes%5D=1'
            . '&tx_find_find%5Bfacet%5D%5BNormdatum%5D%5BPE00003793%5D=1'
            . '&tx_find_find%5Bq%5D%5Bdefault%5D=Ricarda%20Huch&tx_find_find%5Bq%5D%5Btitle%5D=Krieg#tx_find',
            FeaturedNormdataViewHelper::filterUri('/find', $query, 'PE00003793', 'tx_find')
        );
    }
}
