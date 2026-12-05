<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\ViewHelpers;

use Dla\DlaOpacNg\ViewHelpers\FilterChipsViewHelper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class FilterChipsViewHelperTest extends UnitTestCase
{
    private const FACETS = [
        '11' => [
            'id' => 'Medientypen',
            'label' => 'Medientyp',
            'tiles' => [
                '40' => ['term' => 'Audio,Video', 'label' => 'Audio & Video', 'combinedFacet' => 'MedientypenHidden'],
            ],
        ],
        '10' => ['id' => 'Digital', 'text' => 'nur digitale Medien', 'hidden' => '1'],
        '15' => ['id' => 'FormUndInhalt', 'label' => 'Form und Inhalt'],
        '77' => ['id' => 'MedientypenHidden'],
    ];

    private static function active(string $id, string $term, string $modifier = ''): array
    {
        return ['id' => $id, 'term' => $term, 'modifier' => $modifier];
    }

    #[Test]
    public function facetValuesExclusionsAndQueryFieldsBecomeChips(): void
    {
        $query = ['tx_find_find' => [
            'q' => ['default' => 'hesse', 'raw' => 'filterFormContent_mv:(Podcast)', 'title' => ' ', 'author' => 'Rilke'],
            'facet' => ['FormUndInhalt' => ['Brief' => '1', 'Lyrik' => 'not']],
        ]];
        $active = ['FormUndInhalt' => [
            'Brief' => self::active('FormUndInhalt', 'Brief'),
            'Lyrik' => self::active('FormUndInhalt', 'Lyrik', 'not'),
        ]];

        $chips = FilterChipsViewHelper::buildChips('/find', $query, self::FACETS, $active);

        self::assertSame(['Brief', 'Lyrik', 'filterFormContent_mv:(Podcast)', 'Rilke'], array_column($chips, 'term'));
        self::assertSame(['facet', 'facet', 'query', 'query'], array_column($chips, 'type'));
        self::assertSame([false, true, false, false], array_column($chips, 'excluded'));
        self::assertSame('Form und Inhalt', $chips[0]['facetLabel']);
        self::assertSame('raw', $chips[2]['field']);
        self::assertSame(
            '/find?tx_find_find%5Bcontroller%5D=Search&tx_find_find%5Bfacet%5D%5BFormUndInhalt%5D%5BLyrik%5D=not'
            . '&tx_find_find%5Bq%5D%5Bauthor%5D=Rilke&tx_find_find%5Bq%5D%5Bdefault%5D=hesse'
            . '&tx_find_find%5Bq%5D%5Braw%5D=filterFormContent_mv%3A%28Podcast%29&tx_find_find%5Bq%5D%5Btitle%5D=%20',
            $chips[0]['uri']
        );
    }

    #[Test]
    public function combinedTileValuesBecomeOneChip(): void
    {
        $query = ['tx_find_find' => ['facet' => ['MedientypenHidden' => ['Audio' => '1', 'Video' => '1']]]];
        $active = ['MedientypenHidden' => [
            'Audio' => self::active('MedientypenHidden', 'Audio'),
            'Video' => self::active('MedientypenHidden', 'Video'),
        ]];

        $chips = FilterChipsViewHelper::buildChips('/find', $query, self::FACETS, $active);

        self::assertCount(1, $chips);
        self::assertSame('Medientypen', $chips[0]['facetId']);
        self::assertSame('Audio & Video', $chips[0]['term']);
        self::assertSame(
            '/find?tx_find_find%5Bcontroller%5D=Search',
            $chips[0]['uri']
        );
    }

    #[Test]
    public function hiddenSwitchFacetKeepsItsTextForOldLinks(): void
    {
        $active = ['Digital' => ['true' => self::active('Digital', 'true')]];

        $chips = FilterChipsViewHelper::buildChips('/find', ['tx_find_find' => ['facet' => ['Digital' => ['true' => '1']]]], self::FACETS, $active);

        self::assertSame('nur digitale Medien', $chips[0]['text']);
    }

    #[Test]
    public function resetKeepsSearchTextSortAndCount(): void
    {
        $query = ['tx_find_find' => [
            'q' => ['default' => 'hesse', 'author' => 'Rilke'],
            'facet' => ['FormUndInhalt' => ['Brief' => '1']],
            'sort' => 'display asc',
            'count' => '25',
        ]];

        self::assertSame(
            '/find?tx_find_find%5Bcontroller%5D=Search&tx_find_find%5Bcount%5D=25&tx_find_find%5Bq%5D%5Bdefault%5D=hesse'
            . '&tx_find_find%5Bsort%5D=display%20asc',
            FilterChipsViewHelper::resetUri('/find', $query)
        );
    }
}
