<?php

namespace Dla\Find\Tests\Unit\Service;

/* * *************************************************************
 *  Copyright notice
 *
 *  (c) 2015 Ingo Pfennigstorf <pfennigstorf@sub-goettingen.de>
 *      Goettingen State Library
 *
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 * ************************************************************* */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Dla\Find\Service\SolrServiceProvider;
use Solarium\Client;
use Solarium\Exception\HttpException;
use Solarium\QueryType\Select\Query\Query;
use Solarium\QueryType\Select\Result\Document;
use Solarium\QueryType\Select\Result\Result;

/**
 * Solr ServiceProvider Test.
 */
class SolrServiceProviderTest extends UnitTestCase
{
    /**
     * @var SolrServiceProvider
     */
    protected $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = $this->getMockBuilder(SolrServiceProvider::class)
            ->onlyMethods([])
            ->disableOriginalConstructor()
            ->getMock();
    }

    public static function solrErrorProvider(): array
    {
        return [
            'ungültige Suchanfrage' => [new HttpException('Bad Request', 400), false],
            'keine Verbindung (cURL 7)' => [new HttpException('HTTP request failed', 7), true],
            'Timeout (cURL 28)' => [new HttpException('HTTP request failed', 28), true],
            'Serverfehler' => [new HttpException('Internal Server Error', 500), true],
            'Core fehlt' => [new HttpException('Not Found', 404), true],
            'andere Exception' => [new \RuntimeException('kaputt', 400), true],
        ];
    }

    #[Test]
    #[DataProvider('solrErrorProvider')]
    public function isUnavailableErrorDistinguishesInvalidQueries(\Throwable $exception, bool $unavailable): void
    {
        self::assertSame($unavailable, SolrServiceProvider::isUnavailableError($exception));
    }

    #[Test]
    public function setConfigurationAddsTheValueToConfigurationArray()
    {
        $key = 'foo';
        $value = 'bar';

        $this->fixture->setConfigurationValue($key, $value);
        self::assertArrayHasKey($key, $this->fixture->getConfiguration());
    }

    #[Test]
    public function setConfigurationAddsAKeyValuePairToAnExistingConfiguration()
    {
        $key = 'foo';
        $value = 'bar';

        $key1 = 'bar';
        $value1 = 'baz';

        $this->fixture->setConfigurationValue($key1, $value1);
        $this->fixture->setConfigurationValue($key, $value);
        self::assertArrayHasKey($key, $this->fixture->getConfiguration());
        self::assertArrayHasKey($key1, $this->fixture->getConfiguration());
    }

    /**
     * The request parameter »data-fields« must no longer influence the Solr field
     * list (»fl«). Otherwise a caller could expose internal fields or inject
     * expensive Solr pseudo-fields such as [explain] or [docid].
     */
    #[Test]
    public function setFieldsIgnoresDataFieldsRequestParameter()
    {
        $query = $this->createMock(Query::class);
        // With no configured dataFields the attacker-supplied field list must be
        // dropped completely, so setFields() must never be called on the query.
        $query->expects(self::never())->method('setFields');

        $this->injectProperty($this->fixture, 'query', $query);
        $this->injectProperty($this->fixture, 'settings', ['dataFields' => ['default' => []]]);
        $this->injectProperty($this->fixture, 'action', 'index');

        $this->invokeProtected($this->fixture, 'setFields', [
            ['data-fields' => '*,[explain],[docid]'],
        ]);
    }

    /**
     * The configured default field list is still applied.
     */
    #[Test]
    public function setFieldsUsesConfiguredDefaultFields()
    {
        $query = $this->createMock(Query::class);
        $query->expects(self::once())
            ->method('setFields')
            ->with(['id', 'title']);

        $this->injectProperty($this->fixture, 'query', $query);
        $this->injectProperty($this->fixture, 'settings', [
            'dataFields' => ['default' => ['default' => ['id', 'title']]],
        ]);
        $this->injectProperty($this->fixture, 'action', 'index');

        // Even if »data-fields« is supplied, only the configured defaults are used.
        $this->invokeProtected($this->fixture, 'setFields', [
            ['data-fields' => 'secret_internal_field'],
        ]);
    }

    public static function dateRangeFacetBoundsProvider(): array
    {
        return [
            'weniger als 50 Jahre: Abstand 1 Jahr' => ['2000-06-15', '2026-03-01', 'NOW/YEAR-27YEARS', 1],
            'mehr als 50 Jahre: Abstand gerundet' => ['1900-01-01', '2026-10-14', 'NOW/YEAR-129YEARS', 3],
            'Fallback Jahr 0' => ['0000-01-01', '2026-10-14', 'NOW/YEAR-2050YEARS', 41],
            'Solr-Zeitstempel als Minimum' => ['1910-06-15T00:00:00Z', '2026-10-14', 'NOW/YEAR-118YEARS', 2],
        ];
    }

    #[Test]
    #[DataProvider('dateRangeFacetBoundsProvider')]
    public function getDateRangeFacetBoundsUsesSolrDateMathRelativeToNow(string $minValue, string $now, string $expectedStart, int $expectedGap)
    {
        [$start, $end, $gap] = $this->invokeProtected($this->fixture, 'getDateRangeFacetBounds', [
            $minValue,
            new \DateTimeImmutable($now),
        ]);

        self::assertSame($expectedStart, $start);
        self::assertSame('NOW/DAY+1YEAR', $end);
        self::assertSame($expectedGap, $gap);
    }

    #[Test]
    public function getDateRangeFacetBoundsOnlyChangeAtNewYear()
    {
        $start = fn (string $now) => $this->invokeProtected($this->fixture, 'getDateRangeFacetBounds', [
            '2000-06-15',
            new \DateTimeImmutable($now),
        ])[0];

        // Unverändert über das ganze Jahr, auch am Jahrestag des ältesten Datums
        self::assertSame('NOW/YEAR-27YEARS', $start('2026-01-01T00:00:00Z'));
        self::assertSame('NOW/YEAR-27YEARS', $start('2026-06-15T12:00:00Z'));
        self::assertSame('NOW/YEAR-27YEARS', $start('2026-12-31T23:59:59Z'));
        // Änderung erst zum Jahreswechsel
        self::assertSame('NOW/YEAR-28YEARS', $start('2027-01-01T00:00:00Z'));
    }

    /**
     * Facetten mit filterOnly = 1 werden nicht in Solr gezählt, bleiben aber in der Konfiguration
     * (für Filterabfragen und die Anzeige aktiver Facetten).
     */
    #[Test]
    public function addFacetQueriesSkipsFilterOnlyFacets()
    {
        $query = new Query();
        $this->injectProperty($this->fixture, 'query', $query);
        $this->injectProperty($this->fixture, 'settings', [
            'facetDefaults' => ['fetchMinimum' => 1, 'fetchMaximum' => 50, 'sortOrder' => 'count'],
            'facets' => [
                10 => ['id' => 'Sprache', 'field' => 'filterLanguage_mv'],
                20 => ['id' => 'filterLanguageType_mv', 'field' => 'filterLanguageType_mv', 'hidden' => 1, 'filterOnly' => 1],
            ],
        ]);

        $this->invokeProtected($this->fixture, 'addFacetQueries', []);

        self::assertSame(['Sprache'], array_keys($query->getFacetSet()->getFacets()));
        $facets = $this->fixture->getConfiguration()['facets'];
        self::assertSame('filterLanguageType_mv', $facets[20]['id']);
        self::assertSame(50, $facets[20]['fetchMaximum']);
    }

    public static function fragmentProvider(): array
    {
        return [
            'Seite' => ['', true, true],
            'Fragment Trefferliste' => [SolrServiceProvider::FRAGMENT_RESULTS, false, true],
            'Fragment Facetten' => [SolrServiceProvider::FRAGMENT_FACETS, true, false],
        ];
    }

    /**
     * Fragmente der Instant Search: Die Trefferliste kommt ohne Facetten, die Facetten ohne Treffer und
     * ohne Highlighting. Filter aus aktiven Facetten gelten immer.
     */
    #[Test]
    #[DataProvider('fragmentProvider')]
    public function createQueryForArgumentsBuildsFragmentQueries(string $fragment, bool $facets, bool $results)
    {
        $fixture = $this->getMockBuilder(SolrServiceProvider::class)
            ->onlyMethods([
                'createQuery', 'queryComponentsForQueryParameters', 'addFacetFilters', 'addFacetQueries',
                'setFields', 'setRange', 'setSortOrder', 'addHighlighting',
            ])
            ->disableOriginalConstructor()
            ->getMock();
        $query = new Query();
        $this->injectProperty($fixture, 'query', $query);
        $this->injectProperty($fixture, 'settings', ['fragment' => $fragment]);
        $fixture->method('queryComponentsForQueryParameters')->willReturn(['Kafka']);
        $fixture->expects(self::once())->method('addFacetFilters')->willReturn([]);
        $fixture->expects(self::exactly($facets ? 1 : 0))->method('addFacetQueries');
        foreach (['setFields', 'setRange', 'setSortOrder', 'addHighlighting'] as $method) {
            $fixture->expects(self::exactly($results ? 1 : 0))->method($method);
        }

        $this->invokeProtected($fixture, 'createQueryForArguments', [['q' => ['default' => 'Kafka']]]);

        if (!$results) {
            self::assertSame(0, $query->getRows());
            self::assertSame(['id'], $query->getFields());
        }
    }

    /**
     * Beginn der Zeitleiste: kleinster Wert per Sortierung des ersten Treffers (ohne Treffer ohne Wert),
     * ohne Highlighting und Facetten der Trefferliste.
     */
    #[Test]
    public function getMinimumValueSortsByMinimumOfMultivaluedField()
    {
        $baseQuery = new Query();
        $baseQuery->setQuery('Kafka')->setRows(25)->addSort('score', Query::SORT_DESC);
        $baseQuery->getHighlighting()->setFields(['display']);
        $baseQuery->getFacetSet()->createFacetField('Sprache')->setField('filterLanguage_mv');

        $result = $this->createMock(Result::class);
        $result->method('getDocuments')->willReturn([
            new Document(['filterDatePoint_mv' => ['1920-01-01T00:00:00Z', '1814-01-01T00:00:00Z']]),
        ]);
        $client = $this->createMock(Client::class);
        $client->expects(self::once())->method('select')->with(self::callback(
            static fn (Query $query): bool => $query->getRows() === 1
                && $query->getSorts() === ['field(filterDatePoint_mv,min)' => Query::SORT_ASC]
                && $query->getFields() === ['filterDatePoint_mv']
                && $query->getFilterQuery('minimumValueExists')?->getQuery() === 'filterDatePoint_mv:[* TO *]'
                && $query->getComponent(Query::COMPONENT_HIGHLIGHTING) === null
                && $query->getComponent(Query::COMPONENT_FACETSET) === null
        ))->willReturn($result);
        $this->injectProperty($this->fixture, 'connection', $client);

        self::assertSame('1814-01-01T00:00:00Z', $this->invokeProtected($this->fixture, 'getMinimumValue', [$baseQuery, 'filterDatePoint_mv']));
        // Basisabfrage unverändert
        self::assertSame(25, $baseQuery->getRows());
        self::assertNotNull($baseQuery->getComponent(Query::COMPONENT_HIGHLIGHTING));
    }

    private function injectProperty(object $object, string $property, $value): void
    {
        $reflection = new \ReflectionProperty($object, $property);
        $reflection->setAccessible(true);
        $reflection->setValue($object, $value);
    }

    private function invokeProtected(object $object, string $method, array $arguments)
    {
        $reflection = new \ReflectionMethod($object, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($object, $arguments);
    }
}
