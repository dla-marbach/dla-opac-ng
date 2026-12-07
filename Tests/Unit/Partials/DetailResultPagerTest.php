<?php

namespace Dla\DlaOpacNg\Tests\Unit\Partials;

use Dla\DlaOpacNg\Tests\Support\FluidPartialTestCase;
use Dla\DlaOpacNg\Tests\Support\SolrFixture;
use PHPUnit\Framework\Attributes\Test;

/**
 * Rendert Resources/Private/Partials/Components/DetailResultPager.html (Leiste der Detailansicht mit Suchkontext,
 * per Fragment von instant-search.js nachgeladen) mit einem echten Solr-Dokument
 * (siehe Tests/Fixtures/Solr/cassettes/detail-person.json).
 */
class DetailResultPagerTest extends FluidPartialTestCase
{
    private function render(array $underlyingQuery, array $config): string
    {
        $document = SolrFixture::document('PE00000863');

        return $this->renderPartial('Components/DetailResultPager', [
            'document' => $document,
            'document-previous' => $document,
            'document-previous-number' => 1,
            'document-next' => $document,
            'document-next-number' => 3,
            'results' => SolrFixture::select('id:(PE00000863)', 1),
            'arguments' => ['underlyingQuery' => $underlyingQuery + ['position' => '2']],
            'config' => $config + ['uid' => 1, 'query' => [], 'activeFacets' => []],
            'settings' => [
                'paging' => ['detailPagePaging' => 1, 'perPage' => 25],
                'queryFields' => [0 => ['id' => 'default']],
                'standardFields' => ['title' => 'display'],
                'facets' => [15 => ['id' => 'FormUndInhalt', 'label' => 'Form und Inhalt']],
                'jumpToID' => 'tx_find',
            ],
        ]);
    }

    /** Blättern per GET (bisher POST über find.js): Position für instant-search.js, Rücksprung im Verlauf */
    #[Test]
    public function linksCarryPositionsInsteadOfPostingTheQuery(): void
    {
        $html = $this->render(['q' => ['default' => 'goethe']], ['query' => ['default' => 'goethe']]);

        self::assertStringNotContainsString('onclick', $html);
        self::assertStringContainsString('data-detail-position="1"', $html);
        self::assertStringContainsString('data-detail-position="3"', $html);
        self::assertStringContainsString('data-detail-back="1"', $html);
        self::assertStringContainsString('role="navigation"', $html);
    }

    /** Suchbegriff, Filter und Felder der erweiterten Suche aus der underlyingQuery (nicht aus der Anfrage) */
    #[Test]
    public function showsQueryAndFiltersOfTheSearch(): void
    {
        $html = $this->render(
            ['q' => ['default' => 'goethe', 'author' => 'Rilke'], 'facet' => ['FormUndInhalt' => ['Brief' => '1']]],
            [
                'query' => ['default' => 'goethe'],
                'activeFacets' => ['FormUndInhalt' => ['Brief' => ['id' => 'FormUndInhalt', 'term' => 'Brief']]],
            ]
        );

        self::assertStringContainsString('ctg-detail-query', $html);
        $text = self::visibleText($html);
        self::assertStringContainsString('goethe · ', $text);
        self::assertStringContainsString('Brief', $text);
        self::assertStringContainsString('Rilke', $text);
    }

    /** Alle Datensätze ohne Suchbegriff und Filter: keine leere Zeile */
    #[Test]
    public function omitsContextLineWithoutQueryAndFilters(): void
    {
        $html = $this->render([], []);

        self::assertStringContainsString('ctg-info-actions', $html);
        self::assertStringNotContainsString('ctg-detail-query', $html);
    }
}
