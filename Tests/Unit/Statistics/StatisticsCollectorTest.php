<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Statistics;

use Dla\DlaOpacNg\Statistics\StatisticsCollector;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class StatisticsCollectorTest extends UnitTestCase
{
    private const SETTINGS = [
        'paging' => ['perPage' => 20, 'maximumPerPage' => 100],
        'queryFields' => [
            ['id' => 'default', 'type' => 'Text'],
            ['id' => 'title', 'type' => 'Text'],
            ['id' => 'author', 'type' => 'Text'],
        ],
        'extendedSearch' => ['fields' => [10 => ['id' => 'author'], 20 => ['id' => 'title']]],
        'facets' => [10 => ['id' => 'Medientypen'], 20 => ['id' => 'Digital']],
    ];

    #[Test]
    public function searchRecordsFieldsFacetsPageSortAndHits(): void
    {
        $collector = new StatisticsCollector();
        $collector->recordSearch([
            'q' => ['default' => "  Schiller \t Räuber ", 'title' => 'Die Räuber', 'author' => ''],
            'facet' => ['Medientypen' => ['Buch' => '1', 'Handschrift' => 'not']],
            'page' => '3',
            'sort' => 'year desc',
            'count' => '50',
        ], self::SETTINGS, 0, StatisticsCollector::TRIGGER_TYPING);

        self::assertSame(['search' => [
            'e' => 0,
            'v' => 'typing',
            'qf' => ['default', 'title'],
            'x' => 1,
            't' => 'schiller räuber',
            'f' => ['Medientypen' => ['Buch' => 1, 'Handschrift' => 'not']],
            'p' => 3,
            's' => 'year desc',
            'c' => 50,
            'n' => 0,
        ]], $collector->pull());
    }

    #[Test]
    public function emptySearchHasNoTermAndStartsOnFirstPage(): void
    {
        $collector = new StatisticsCollector();
        $collector->recordSearch(['q' => ['default' => '*'], 'facet' => ['Digital' => ['ja' => '1']]], self::SETTINGS, 1234);

        $search = $collector->pull()['search'];
        self::assertSame(1, $search['e']);
        self::assertArrayNotHasKey('t', $search);
        self::assertArrayNotHasKey('qf', $search);
        self::assertSame(1, $search['p']);
        self::assertSame(1234, $search['n']);
        self::assertSame(0, $search['x']);
        self::assertSame('page', $search['v']);
    }

    #[Test]
    public function unknownFacetsAreIgnored(): void
    {
        $collector = new StatisticsCollector();
        $collector->recordSearch([
            'q' => ['default' => 'Kafka'],
            'facet' => ['Digital' => ['ja' => '1'], 'beliebig123' => ['x' => '1']],
        ], self::SETTINGS, 5);
        self::assertSame(['Digital' => ['ja' => 1]], $collector->pull()['search']['f']);

        $collector->recordSearch(['q' => ['default' => 'Kafka'], 'facet' => ['beliebig123' => ['x' => '1']]], self::SETTINGS, 5);
        self::assertArrayNotHasKey('f', $collector->pull()['search']);
    }

    #[Test]
    public function extendedSearchIsDetectedFromTheFieldsBelowTheSearchSlot(): void
    {
        $collector = new StatisticsCollector();
        $collector->recordSearch(['q' => ['default' => 'Kafka']], self::SETTINGS, 5);
        self::assertSame(0, $collector->pull()['search']['x']);

        $collector->recordSearch(['q' => ['author' => 'Kafka']], self::SETTINGS, 5);
        self::assertSame(1, $collector->pull()['search']['x']);

        $collector->recordSearch(['q' => ['not_date' => '1']], self::SETTINGS, 5);
        self::assertSame(1, $collector->pull()['search']['x']);
    }

    #[Test]
    public function extendedSearchFieldsOfTheFormerSearchAreUsedWithoutExtendedSearchSettings(): void
    {
        $settings = self::SETTINGS;
        unset($settings['extendedSearch']);
        $settings['queryFields'][] = ['id' => 'signatur', 'type' => 'Text'];

        $collector = new StatisticsCollector();
        $collector->recordSearch(['q' => ['default' => 'Kafka']], $settings, 5);
        self::assertSame(0, $collector->pull()['search']['x']);

        $collector->recordSearch(['q' => ['default' => 'Kafka', 'signatur' => 'A:Kafka']], $settings, 5);
        self::assertSame(1, $collector->pull()['search']['x']);
    }

    #[Test]
    public function effectiveResultsPerPageIsRecorded(): void
    {
        $collector = new StatisticsCollector();
        $collector->recordSearch(['q' => ['default' => 'x'], 'count' => '1000'], self::SETTINGS, 5);
        self::assertSame(100, $collector->pull()['search']['c']);

        $collector->recordSearch(['q' => ['default' => 'x']], self::SETTINGS, 5);
        self::assertSame(20, $collector->pull()['search']['c']);
    }

    #[Test]
    public function longValuesAreTruncated(): void
    {
        $collector = new StatisticsCollector();
        $collector->recordSearch(['q' => ['default' => str_repeat('ä', 300)]], self::SETTINGS, null);

        self::assertSame(StatisticsCollector::MAX_STRING_LENGTH, mb_strlen($collector->pull()['search']['t']));
    }

    #[Test]
    public function firstRecordOfAnAreaWinsAndPullEmptiesTheCollector(): void
    {
        $collector = new StatisticsCollector();
        $collector->recordDetail('DE-123', true, true, false);
        $collector->recordDetail('DE-456', true, false, true);
        $collector->record(StatisticsCollector::AREA_START);

        self::assertTrue($collector->hasEntries());
        self::assertSame([
            'detail' => ['id' => 'DE-123', 'u' => 1, 'pdf' => 0],
            'start' => [],
        ], $collector->pull());
        self::assertFalse($collector->hasEntries());
        self::assertSame([], $collector->pull());
    }

    #[Test]
    public function unknownDetailIdsAreNotRecorded(): void
    {
        $collector = new StatisticsCollector();
        $collector->recordDetail('../../etc/passwd', false, false, false);

        self::assertSame(['detail' => ['nf' => 1, 'u' => 0, 'pdf' => 0]], $collector->pull());
    }

    #[Test]
    public function treeModesAreDetected(): void
    {
        $collector = new StatisticsCollector();
        $collector->recordTree('collection', '', '', '');
        $collector->recordTree('classification', '', '', '  Lyrik ');
        self::assertSame([
            'collection' => ['m' => 'entry'],
            'classification' => ['m' => 'search', 't' => 'lyrik'],
        ], $collector->pull());

        $collector->recordTree('collection', 'HS00001', '', '');
        $collector->recordTree('classification', '', '42', '');
        self::assertSame([
            'collection' => ['m' => 'record'],
            'classification' => ['m' => 'node'],
        ], $collector->pull());
    }
}
