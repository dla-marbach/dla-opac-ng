<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Statistics;

use Dla\DlaOpacNg\Statistics\StatisticsAggregator;
use Dla\DlaOpacNg\Statistics\StatisticsConfiguration;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class StatisticsAggregatorTest extends UnitTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/dla-opac-stats-test-' . bin2hex(random_bytes(4));
        mkdir($this->directory . '/raw', 0775, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->directory);
        parent::tearDown();
    }

    #[Test]
    public function rawFilesOfSeveralHostsAreSummedUpAndDeleted(): void
    {
        $this->writeRaw('2026102714-web1', [
            ['a' => 'search', 'pid' => 12, 'l' => 'de', 'r' => 'int', 'in' => 0, 'bot' => 0,
                'd' => ['e' => 0, 'v' => 'typing', 'x' => 0, 'qf' => ['default'], 't' => 'schiller', 'f' => ['Medientypen' => ['Buch' => 1]], 'p' => 1, 'n' => 0]],
            ['a' => 'search', 'l' => 'de', 'r' => 'int', 'in' => 0, 'bot' => 0, 'd' => ['e' => 1, 'x' => 0, 'p' => 4, 'n' => 2000]],
            ['a' => 'pow:issued'],
            ['a' => 'pow:issued'],
            ['a' => 'pow:solved'],
        ]);
        $this->writeRaw('2026102714-web2', [
            ['a' => 'search', 'l' => 'en', 'r' => 'ext', 'in' => 1, 'bot' => 0,
                'd' => ['e' => 0, 'x' => 1, 'qf' => ['title'], 't' => 'schiller', 'f' => ['Medientypen' => ['Buch' => 'not']], 'p' => 1, 'n' => 5]],
            ['a' => 'detail', 'r' => 'none', 'in' => 0, 'bot' => 1, 'd' => ['id' => 'DE-1', 'u' => 0, 'pdf' => 0]],
            ['a' => 'detail', 'r' => 'none', 'in' => 0, 'bot' => 1, 'd' => ['nf' => 1, 'u' => 0, 'pdf' => 0]],
            'kein JSON',
        ]);

        $result = $this->createAggregator()->aggregate($this->now('2026-10-27 16:00:00'));

        self::assertSame(2, $result['files']);
        self::assertSame(8, $result['records']);
        self::assertSame(['2026-10-27'], $result['days']);
        self::assertSame([], glob($this->directory . '/raw/*'));

        $day = $this->readJson('days/2026-10-27.json');
        self::assertSame(['issued' => 2, 'solved' => 1], $day['pow']);

        $search = $day['audiences']['ext']['search'];
        self::assertSame(2, $search['hits']);
        self::assertSame(2, $search['hours'][14]);
        // Reihenfolge egal: Suchen während der Eingabe werden erst nach dem Fenster (TYPING_WINDOW) gezählt
        self::assertEquals(['1' => 1, '3-5' => 1], $search['pages']);
        self::assertEquals(['text' => 1, 'browse' => 1], $search['mode']);
        // ohne Auslöser (v): ganze Seite
        self::assertEquals(['typing' => 1, 'page' => 1], $search['trigger']);
        self::assertEquals(['0' => 1, '>1000' => 1], $search['results']);
        self::assertSame(['schiller' => 1], $search['terms']);
        self::assertSame(['schiller' => 1], $search['zeroTerms']);
        self::assertSame(['Buch' => 1], $search['facetValues']['Medientypen']);
        self::assertSame(['12' => 1], $search['entry']);

        $internal = $day['audiences']['int']['search'];
        self::assertSame(['extended' => 1], $internal['form']);
        self::assertSame(['not:Buch' => 1], $internal['facetValues']['Medientypen']);
        self::assertArrayNotHasKey('zeroTerms', $internal);

        // Bots: keine einzelnen Datensätze
        self::assertArrayNotHasKey('records', $day['audiences']['bot']['detail']);
        self::assertSame(['yes' => 1, 'no' => 1], $day['audiences']['bot']['detail']['found']);

        $month = $this->readJson('months/2026-10.json');
        self::assertSame(2, $month['audiences']['ext']['search']['hits']);
        self::assertSame(['27' => 2], $month['audiences']['ext']['search']['days']);
        self::assertArrayNotHasKey('hours', $month['audiences']['ext']['search']);
    }

    #[Test]
    public function currentAndJustFinishedHoursAreLeftForLaterRuns(): void
    {
        $this->writeRaw('2026102715-web1', [['a' => 'start', 'in' => 0, 'bot' => 0]]);
        $this->writeRaw('2026102716-web1', [['a' => 'start', 'in' => 0, 'bot' => 0]]);

        $result = $this->createAggregator()->aggregate($this->now('2026-10-27 16:01:00'));

        self::assertSame(0, $result['files']);
        self::assertCount(2, glob($this->directory . '/raw/*'));

        $result = $this->createAggregator()->aggregate($this->now('2026-10-27 16:03:00'));
        self::assertSame(1, $result['files']);
        self::assertCount(1, glob($this->directory . '/raw/*'));
    }

    #[Test]
    public function abortedRunKeepsRawFilesAndIsCompletedWithoutCountingTwice(): void
    {
        $record = ['a' => 'start', 'in' => 0, 'bot' => 0];
        $this->writeRaw('2026102710-web1', [$record]);

        $failing = new class ($this->directory, 90, 5) extends StatisticsAggregator {
            public function rebuildMonth(string $month): void
            {
                throw new \RuntimeException('Abbruch', 1793000099);
            }
        };
        try {
            $failing->aggregate($this->now('2026-10-27 16:00:00'));
            self::fail('Exception expected');
        } catch (\RuntimeException) {
        }
        self::assertCount(1, glob($this->directory . '/raw/*'));
        self::assertFileDoesNotExist($this->directory . '/months/2026-10.json');

        $this->writeRaw('2026102711-web1', [$record]);
        $this->createAggregator()->aggregate($this->now('2026-10-27 16:00:00'));

        self::assertSame(2, $this->readJson('days/2026-10-27.json')['audiences']['ext']['start']['hits']);
        self::assertSame(2, $this->readJson('months/2026-10.json')['audiences']['ext']['start']['hits']);
        self::assertSame([], glob($this->directory . '/raw/*'));
    }

    #[Test]
    public function currentHourCanBeAggregatedRepeatedly(): void
    {
        $record = ['a' => 'start', 'in' => 0, 'bot' => 0];
        $this->writeRaw('2026102716-web1', [$record]);
        $this->createAggregator()->aggregate($this->now('2026-10-27 16:30:00'), true);

        // Weitere Requests derselben Stunde schreiben wieder in eine Datei mit demselben Namen.
        $this->writeRaw('2026102716-web1', [$record, $record]);
        $this->createAggregator()->aggregate($this->now('2026-10-27 16:45:00'), true);

        self::assertSame(3, $this->readJson('days/2026-10-27.json')['audiences']['ext']['start']['hits']);
        self::assertSame([], glob($this->directory . '/raw/*'));
    }

    #[Test]
    public function runningDaysKeepExactCountsAndAreCappedWhenComplete(): void
    {
        $records = [];
        for ($i = 0; $i < StatisticsAggregator::TOP_N + 20; $i++) {
            $records[] = ['a' => 'detail', 'in' => 0, 'bot' => 0, 'd' => ['id' => 'ID-' . $i]];
        }
        $this->writeRaw('2026102710-web1', $records);
        $this->createAggregator()->aggregate($this->now('2026-10-27 16:00:00'));

        $this->writeRaw('2026102714-web1', [['a' => 'detail', 'in' => 0, 'bot' => 0, 'd' => ['id' => 'ID-' . (StatisticsAggregator::TOP_N + 10)]]]);
        $this->createAggregator()->aggregate($this->now('2026-10-27 16:00:00'));

        $ids = $this->readJson('days/2026-10-27.json')['audiences']['ext']['detail']['records'];
        self::assertCount(StatisticsAggregator::TOP_N + 20, $ids);
        self::assertSame(2, $ids['ID-' . (StatisticsAggregator::TOP_N + 10)]);

        $this->writeRaw('2026102723-web1', [['a' => 'start', 'in' => 0, 'bot' => 0]]);
        $this->createAggregator()->aggregate($this->now('2026-10-28 00:05:00'));

        $ids = $this->readJson('days/2026-10-27.json')['audiences']['ext']['detail']['records'];
        self::assertCount(StatisticsAggregator::TOP_N + 1, $ids);
        self::assertSame(2, $ids['ID-' . (StatisticsAggregator::TOP_N + 10)]);
        self::assertSame(20, $ids[StatisticsAggregator::OTHER_KEY]);
    }

    #[Test]
    public function dimensionsAreCappedWithRemainderInOther(): void
    {
        $records = [];
        for ($i = 0; $i < StatisticsAggregator::TOP_N + 20; $i++) {
            $records[] = ['a' => 'detail', 'in' => 0, 'bot' => 0, 'd' => ['id' => 'ID-' . $i]];
        }
        $records[] = ['a' => 'detail', 'in' => 0, 'bot' => 0, 'd' => ['id' => 'ID-7']];
        $this->writeRaw('2026102710-web1', $records);

        $this->createAggregator()->aggregate($this->now('2026-10-28 08:00:00'));

        $ids = $this->readJson('days/2026-10-27.json')['audiences']['ext']['detail']['records'];
        self::assertCount(StatisticsAggregator::TOP_N + 1, $ids);
        self::assertSame(2, $ids['ID-7']);
        self::assertSame(20, $ids[StatisticsAggregator::OTHER_KEY]);
    }

    #[Test]
    public function monthFilesOnlyKeepFrequentTerms(): void
    {
        $records = [];
        foreach (['häufig' => 5, 'selten' => 2] as $term => $count) {
            for ($i = 0; $i < $count; $i++) {
                $records[] = ['a' => 'search', 'in' => 0, 'bot' => 0, 'd' => ['e' => 0, 't' => $term, 'p' => 1, 'n' => 3]];
            }
        }
        $this->writeRaw('2026102710-web1', $records);

        $this->createAggregator()->aggregate($this->now('2026-10-27 16:00:00'));

        self::assertSame(['häufig' => 5, 'selten' => 2], $this->readJson('days/2026-10-27.json')['audiences']['ext']['search']['terms']);
        self::assertSame(
            ['häufig' => 5, StatisticsAggregator::OTHER_KEY => 2],
            $this->readJson('months/2026-10.json')['audiences']['ext']['search']['terms']
        );
    }

    #[Test]
    public function termsAreRemovedFromOldDayFiles(): void
    {
        $this->writeRaw('2026070110-web1', [['a' => 'search', 'in' => 0, 'bot' => 0, 'd' => ['e' => 0, 't' => 'alt', 'p' => 1, 'n' => 0]]]);
        $this->createAggregator()->aggregate($this->now('2026-07-02 12:00:00'));
        self::assertArrayHasKey('terms', $this->readJson('days/2026-07-01.json')['audiences']['ext']['search']);

        $this->createAggregator()->aggregate($this->now('2026-10-27 12:00:00'));

        $day = $this->readJson('days/2026-07-01.json');
        self::assertArrayNotHasKey('terms', $day['audiences']['ext']['search']);
        self::assertArrayNotHasKey('zeroTerms', $day['audiences']['ext']['search']);
        self::assertSame(1, $day['audiences']['ext']['search']['hits']);
    }

    #[Test]
    public function termsOfTheRunningMonthAreKeptDespiteShortRetention(): void
    {
        $records = array_fill(0, 5, ['a' => 'search', 'in' => 0, 'bot' => 0, 'd' => ['e' => 0, 't' => 'goethe', 'p' => 1, 'n' => 3]]);
        $this->writeRaw('2026100210-web1', $records);
        $aggregator = new StatisticsAggregator($this->directory, 7, 5);
        $aggregator->aggregate($this->now('2026-10-03 12:00:00'));

        $this->writeRaw('2026102710-web1', [['a' => 'start', 'in' => 0, 'bot' => 0]]);
        $aggregator->aggregate($this->now('2026-10-27 12:00:00'));

        self::assertSame(['goethe' => 5], $this->readJson('days/2026-10-02.json')['audiences']['ext']['search']['terms']);
        self::assertSame(['goethe' => 5], $this->readJson('months/2026-10.json')['audiences']['ext']['search']['terms']);

        $aggregator->aggregate($this->now('2026-11-01 12:00:00'));
        self::assertArrayNotHasKey('terms', $this->readJson('days/2026-10-02.json')['audiences']['ext']['search']);
        self::assertSame(['goethe' => 5], $this->readJson('months/2026-10.json')['audiences']['ext']['search']['terms']);
    }

    #[Test]
    public function unreadableRawFileAbortsTheRunAndIsKeptForTheNextOne(): void
    {
        $this->writeRaw('2026102709-web1', [['a' => 'start', 'in' => 0, 'bot' => 0]]);
        // bereits umbenannte Generation, die nicht geöffnet werden kann
        symlink($this->directory . '/fehlt.ndjson', $this->directory . '/raw/2026102710-web1+abc.ndjson');

        try {
            $this->createAggregator()->aggregate($this->now('2026-10-27 16:00:00'));
            self::fail('Exception expected');
        } catch (\RuntimeException $exception) {
            self::assertSame(1793000003, $exception->getCode());
        }

        self::assertTrue(is_link($this->directory . '/raw/2026102710-web1+abc.ndjson'));
        self::assertCount(2, glob($this->directory . '/raw/*'));
        self::assertFileDoesNotExist($this->directory . '/days/2026-10-27.json');
    }

    #[Test]
    public function corruptDayFileAbortsTheRunInsteadOfBeingOverwritten(): void
    {
        mkdir($this->directory . '/days');
        file_put_contents($this->directory . '/days/2026-10-27.json', '{"date":"2026-10-27", abgeschnitten');
        $this->writeRaw('2026102710-web1', [['a' => 'start', 'in' => 0, 'bot' => 0]]);

        try {
            $this->createAggregator()->aggregate($this->now('2026-10-27 16:00:00'));
            self::fail('Exception expected');
        } catch (\RuntimeException $exception) {
            self::assertSame(1793000004, $exception->getCode());
        }

        self::assertSame('{"date":"2026-10-27", abgeschnitten', file_get_contents($this->directory . '/days/2026-10-27.json'));
        self::assertCount(1, glob($this->directory . '/raw/*'));
    }

    #[Test]
    public function completedDayIsCappedWithoutNewRawFiles(): void
    {
        $records = [];
        for ($i = 0; $i < StatisticsAggregator::TOP_N + 20; $i++) {
            $records[] = ['a' => 'detail', 'in' => 0, 'bot' => 0, 'd' => ['id' => 'ID-' . $i]];
        }
        $this->writeRaw('2026102722-web1', $records);
        $this->createAggregator()->aggregate($this->now('2026-10-27 23:30:00'));
        self::assertCount(StatisticsAggregator::TOP_N + 20, $this->readJson('days/2026-10-27.json')['audiences']['ext']['detail']['records']);

        // keine Rohdatei für 23 Uhr, der Tag ist trotzdem abgeschlossen
        $this->createAggregator()->aggregate($this->now('2026-10-28 00:15:00'));

        $day = $this->readJson('days/2026-10-27.json');
        self::assertTrue($day['capped']);
        self::assertCount(StatisticsAggregator::TOP_N + 1, $day['audiences']['ext']['detail']['records']);
        self::assertCount(StatisticsAggregator::TOP_N + 1, $this->readJson('months/2026-10.json')['audiences']['ext']['detail']['records']);
    }

    #[Test]
    public function dayWithPendingRawFileIsNotCappedYet(): void
    {
        $records = [];
        for ($i = 0; $i < StatisticsAggregator::TOP_N + 20; $i++) {
            $records[] = ['a' => 'detail', 'in' => 0, 'bot' => 0, 'd' => ['id' => 'ID-' . $i]];
        }
        $this->writeRaw('2026102722-web1', $records);
        // 23-Uhr-Datei noch in der Schonfrist
        $this->writeRaw('2026102723-web1', [['a' => 'start', 'in' => 0, 'bot' => 0]]);
        $this->createAggregator()->aggregate($this->now('2026-10-28 00:01:00'));

        self::assertArrayNotHasKey('_other', $this->readJson('days/2026-10-27.json')['audiences']['ext']['detail']['records']);
        self::assertFalse($this->readJson('days/2026-10-27.json')['capped']);
    }

    #[Test]
    public function termsOfTheLastMonthAreKeptUntilItsLastHourIsAggregated(): void
    {
        $records = array_fill(0, 5, ['a' => 'search', 'in' => 0, 'bot' => 0, 'd' => ['e' => 0, 't' => 'goethe', 'p' => 1, 'n' => 3]]);
        $this->writeRaw('2026100210-web1', $records);
        $aggregator = new StatisticsAggregator($this->directory, 7, 5);
        $aggregator->aggregate($this->now('2026-10-03 12:00:00'));

        // Cron-Lauf um Mitternacht: Die 23-Uhr-Datei ist noch in der Schonfrist, Oktober noch nicht vollständig.
        $this->writeRaw('2026103123-web1', [['a' => 'start', 'in' => 0, 'bot' => 0]]);
        $aggregator->aggregate($this->now('2026-11-01 00:00:00'));
        self::assertSame(['goethe' => 5], $this->readJson('days/2026-10-02.json')['audiences']['ext']['search']['terms']);

        $aggregator->aggregate($this->now('2026-11-01 00:15:00'));
        self::assertArrayNotHasKey('terms', $this->readJson('days/2026-10-02.json')['audiences']['ext']['search']);
        $month = $this->readJson('months/2026-10.json')['audiences']['ext'];
        self::assertSame(['goethe' => 5], $month['search']['terms']);
        self::assertSame(1, $month['start']['hits']);
    }

    #[Test]
    public function completedDaysAreNotReadAgainInLaterRuns(): void
    {
        $this->writeRaw('2026102710-web1', [['a' => 'start', 'in' => 0, 'bot' => 0]]);
        $this->createAggregator()->aggregate($this->now('2026-10-28 08:00:00'));
        self::assertSame('2026-10-27', $this->readJson('state.json')['cappedThrough']);

        // Eine beschädigte Datei vor cappedThrough würde den Lauf abbrechen, wenn sie erneut gelesen würde.
        file_put_contents($this->directory . '/days/2026-10-27.json', 'kein JSON');
        $this->createAggregator()->aggregate($this->now('2026-10-29 08:00:00'));

        self::assertSame('kein JSON', file_get_contents($this->directory . '/days/2026-10-27.json'));
    }

    #[Test]
    public function abortedMonthRebuildAfterCappingIsRepeatedInTheNextRun(): void
    {
        $records = [];
        for ($i = 0; $i < StatisticsAggregator::TOP_N + 20; $i++) {
            $records[] = ['a' => 'detail', 'in' => 0, 'bot' => 0, 'd' => ['id' => 'ID-' . $i]];
        }
        $this->writeRaw('2026102722-web1', $records);
        $this->createAggregator()->aggregate($this->now('2026-10-27 23:30:00'));

        // Kürzen am nächsten Tag, der Monatsaufbau danach bricht ab
        $failing = new class ($this->directory, 90, 5) extends StatisticsAggregator {
            public function rebuildMonth(string $month): void
            {
                throw new \RuntimeException('Abbruch', 1793000099);
            }
        };
        try {
            $failing->aggregate($this->now('2026-10-28 00:15:00'));
            self::fail('Exception expected');
        } catch (\RuntimeException) {
        }
        self::assertTrue($this->readJson('days/2026-10-27.json')['capped']);
        self::assertFileDoesNotExist($this->directory . '/state.json');

        // Der nächste Lauf ohne neue Rohdaten baut den Monat nach
        $recording = new class ($this->directory, 90, 5) extends StatisticsAggregator {
            public array $rebuilt = [];

            public function rebuildMonth(string $month): void
            {
                $this->rebuilt[] = $month;
                parent::rebuildMonth($month);
            }
        };
        $recording->aggregate($this->now('2026-10-28 00:30:00'));

        self::assertSame(['2026-10'], $recording->rebuilt);
        self::assertSame('2026-10-27', $this->readJson('state.json')['cappedThrough']);
        self::assertSame(StatisticsAggregator::OTHER_KEY, array_key_last($this->readJson('months/2026-10.json')['audiences']['ext']['detail']['records']));
    }

    #[Test]
    public function rawFileThatCannotBeClaimedAbortsTheRun(): void
    {
        $this->writeRaw('2026102710-web1', [['a' => 'start', 'in' => 0, 'bot' => 0]]);
        // Rohdatenverzeichnis schreibgeschützt: Umbenennen scheitert (als root nicht prüfbar)
        chmod($this->directory . '/raw', 0555);
        if (is_writable($this->directory . '/raw')) {
            chmod($this->directory . '/raw', 0775);
            self::markTestSkipped('Schreibschutz wirkt nicht (root)');
        }
        try {
            $this->createAggregator()->aggregate($this->now('2026-10-27 16:00:00'));
            self::fail('Exception expected');
        } catch (\RuntimeException $exception) {
            self::assertSame(1793000005, $exception->getCode());
        } finally {
            chmod($this->directory . '/raw', 0775);
        }
        self::assertFileExists($this->directory . '/raw/2026102710-web1.ndjson');
    }

    #[Test]
    public function staffNetworkIsCountedSeparatelyFromOtherCampusNetworks(): void
    {
        $this->writeRaw('2026102714-web1', [
            ['a' => 'start', 'in' => 1, 'st' => 0, 'bot' => 0],
            ['a' => 'start', 'in' => 1, 'st' => 1, 'bot' => 0],
            ['a' => 'start', 'in' => 1, 'st' => 1, 'bot' => 0],
            // vor der Trennung erfasst: ganzes Campusnetz
            ['a' => 'start', 'in' => 1, 'bot' => 0],
            ['a' => 'start', 'in' => 1, 'st' => 1, 'bot' => 1],
        ]);

        $this->createAggregator()->aggregate($this->now('2026-10-27 16:00:00'));

        $audiences = $this->readJson('days/2026-10-27.json')['audiences'];
        self::assertSame(2, $audiences['int']['start']['hits']);
        self::assertSame(2, $audiences['staff']['start']['hits']);
        self::assertSame(1, $audiences['bot']['start']['hits']);
        self::assertArrayNotHasKey('ext', $audiences);
    }

    #[Test]
    public function processedRawFilesAreArchivedForTheRetentionPeriod(): void
    {
        mkdir($this->directory . '/raw-archive');
        file_put_contents($this->directory . '/raw-archive/2026092714-web1+abc.ndjson', '');
        file_put_contents($this->directory . '/raw-archive/2026092716-web1+abc.ndjson', '');
        $this->writeRaw('2026102714-web1', [['a' => 'start', 'in' => 0, 'bot' => 0]]);

        $aggregator = new StatisticsAggregator($this->directory, 90, 5, 30);
        $result = $aggregator->aggregate($this->now('2026-10-27 16:30:00'));

        self::assertSame(1, $result['files']);
        self::assertSame([], glob($this->directory . '/raw/*'));
        $archived = array_map('basename', glob($this->directory . '/raw-archive/*.ndjson'));
        // älter als 30 Tage gelöscht, die gerade verarbeitete Datei unter ihrem Verarbeitungsnamen archiviert
        self::assertCount(2, $archived);
        self::assertSame('2026092716-web1+abc.ndjson', $archived[0]);
        self::assertMatchesRegularExpression('/^2026102714-web1\+[0-9a-f]+\.ndjson$/', $archived[1]);
        self::assertSame(['{"a":"start","in":0,"bot":0}'], file($this->directory . '/raw-archive/' . $archived[1], FILE_IGNORE_NEW_LINES));

        // Archivierte Dateien werden nicht noch einmal gezählt
        $aggregator->aggregate($this->now('2026-10-27 16:45:00'));
        self::assertSame(1, $this->readJson('days/2026-10-27.json')['audiences']['ext']['start']['hits']);

        // Ohne Aufbewahrung (Ende des Testbetriebs) wird das Archiv geleert, auch Dateien der laufenden Stunde
        // (archiviert mit --include-current-hour)
        file_put_contents($this->directory . '/raw-archive/2026102717-web1+abc.ndjson', '');
        $this->createAggregator()->aggregate($this->now('2026-10-27 17:00:00'));
        self::assertSame([], glob($this->directory . '/raw-archive/*'));
    }

    #[Test]
    public function intermediateStagesOfSearchesWhileTypingAreNotCounted(): void
    {
        $other = ['a' => 'detail', 'r' => 'int', 'in' => 1, 'st' => 0, 'bot' => 0, 'd' => ['id' => 'DE-1', 'u' => 1, 'pdf' => 0]];
        $this->writeRaw('2026102714-web1', [
            // Tippen bis »goethe«, dazwischen Zugriffe anderer, dann Wechsel zu »kafka«
            $this->search('typing', 'g'),
            $other,
            $this->search('typing', 'goet'),
            $this->search('typing', 'goethe'),
            $this->search('typing', 'k'),
            $this->search('typing', 'kafka'),
            // Korrektur mit der Rücktaste
            $this->search('typing', 'rilkee'),
            $this->search('typing', 'rilke'),
            // Absenden vor der nächsten Tipp-Pause: das Absenden zählt
            $this->search('typing', 'hess'),
            $this->search('instant', 'hesse'),
        ]);

        $this->createAggregator()->aggregate($this->now('2026-10-27 16:00:00'));

        $search = $this->readJson('days/2026-10-27.json')['audiences']['int']['search'];
        // g, goet, k, rilkee und hess waren Zwischenstände
        self::assertSame(4, $search['hits']);
        self::assertEquals(['goethe' => 1, 'kafka' => 1, 'rilke' => 1, 'hesse' => 1], $search['terms']);
        self::assertEquals(['typing' => 3, 'instant' => 1], $search['trigger']);
        self::assertSame(5, $search['typingSuperseded']);
    }

    #[Test]
    public function searchesWhileTypingFollowedByOtherSearchesAreCounted(): void
    {
        $lines = [
            // danach ein Filter, die nächste Seite, eine andere Sortierung
            $this->search('typing', 'goethe'),
            $this->search('instant', 'goethe', ['f' => ['Medientypen' => ['Buch' => 1]]]),
            $this->search('typing', 'schiller'),
            $this->search('instant', 'schiller', ['p' => 2]),
            $this->search('typing', 'kafka'),
            $this->search('instant', 'kafka', ['s' => 'title asc']),
            // gleicher Begriff, aber aus einem anderen Netz
            $this->search('typing', 'rilke'),
            $this->search('typing', 'rilke m', ['in' => 0]),
            // erweiterte Suche: Eingaben in weiteren Feldern speichert die Statistik nicht, z.B. »goethe«, dann »kafka«
            $this->search('typing', null, ['qf' => ['author'], 'x' => 1]),
            $this->search('typing', null, ['qf' => ['author'], 'x' => 1]),
            $this->search('typing', 'faust', ['qf' => ['default', 'author'], 'x' => 1]),
            $this->search('typing', 'faust', ['qf' => ['default', 'author'], 'x' => 1]),
            // Fortsetzung erst außerhalb des Fensters
            $this->search('typing', 'mann'),
        ];
        for ($i = 0; $i < 50; $i++) {
            $lines[] = ['a' => 'start', 'r' => 'int', 'in' => 1, 'st' => 0, 'bot' => 0];
        }
        $lines[] = $this->search('typing', 'mann thomas');
        $this->writeRaw('2026102714-web1', $lines);

        $this->createAggregator()->aggregate($this->now('2026-10-27 16:00:00'));

        $audiences = $this->readJson('days/2026-10-27.json')['audiences'];
        // alle Suchen außer »rilke m« (anderes Netz) aus dem Campusnetz
        self::assertSame(13, $audiences['int']['search']['hits']);
        self::assertArrayNotHasKey('typingSuperseded', $audiences['int']['search']);
        self::assertSame(1, $audiences['ext']['search']['hits']);
    }

    private function search(string $trigger, ?string $term, array $changes = []): array
    {
        $record = ['a' => 'search', 'pid' => 12, 'l' => 'de', 'r' => 'int', 'in' => 1, 'st' => 0, 'bot' => 0,
            'd' => ['e' => 0, 'v' => $trigger, 'qf' => ['default'], 'x' => 0, 't' => $term, 'p' => 1, 'c' => 20, 'n' => 10]];
        if ($term === null) {
            unset($record['d']['t']);
        }
        foreach ($changes as $key => $value) {
            if (in_array($key, ['in', 'st', 'bot', 'l', 'pid', 'r'], true)) {
                $record[$key] = $value;
            } else {
                $record['d'][$key] = $value;
            }
        }

        return $record;
    }

    private function createAggregator(): StatisticsAggregator
    {
        return new StatisticsAggregator($this->directory, 90, 5, 0);
    }

    private function now(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, StatisticsConfiguration::getTimezone());
    }

    private function writeRaw(string $name, array $records): void
    {
        $lines = array_map(
            static fn($record): string => is_string($record) ? $record : json_encode($record, JSON_UNESCAPED_UNICODE),
            $records
        );
        file_put_contents($this->directory . '/raw/' . $name . '.ndjson', implode("\n", $lines) . "\n");
    }

    private function readJson(string $path): array
    {
        return json_decode((string)file_get_contents($this->directory . '/' . $path), true);
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($directory);
    }
}
