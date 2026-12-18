<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Statistics;

use Dla\DlaOpacNg\Statistics\StatisticsRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class StatisticsRepositoryTest extends UnitTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/dla-opac-stats-test-' . bin2hex(random_bytes(4));
        mkdir($this->directory . '/days', 0775, true);
        mkdir($this->directory . '/months', 0775, true);
    }

    protected function tearDown(): void
    {
        foreach (array_merge(glob($this->directory . '/days/*') ?: [], glob($this->directory . '/months/*') ?: []) as $file) {
            unlink($file);
        }
        rmdir($this->directory . '/days');
        rmdir($this->directory . '/months');
        rmdir($this->directory);
        parent::tearDown();
    }

    #[Test]
    public function upTo92DaysAreLoadedFromDayFiles(): void
    {
        $hours = array_fill(0, 24, 0);
        $this->writeJson('days/2026-08-01.json', [
            'pow' => ['issued' => 3, 'solved' => 2],
            'audiences' => ['ext' => ['search' => ['hits' => 2, 'hours' => array_replace($hours, [9 => 2]), 'sort' => ['default' => 2]]]],
        ]);
        $this->writeJson('days/2026-10-31.json', [
            'pow' => ['issued' => 1, 'solved' => 1],
            'audiences' => [
                'ext' => ['search' => ['hits' => 1, 'hours' => array_replace($hours, [9 => 1]), 'sort' => ['title' => 1]]],
                'staff' => ['detail' => ['hits' => 4, 'hours' => array_replace($hours, [14 => 4])]],
            ],
        ]);
        // außerhalb des Zeitraums
        $this->writeJson('days/2026-11-01.json', ['audiences' => ['ext' => ['search' => ['hits' => 100]]]]);
        $this->writeJson('months/2026-08.json', ['audiences' => ['ext' => ['search' => ['hits' => 100]]]]);

        $result = $this->load('2026-08-01', '2026-10-31');

        self::assertSame('day', $result['granularity']);
        self::assertSame(['2026-08-01', '2026-10-31'], [$result['from'], $result['to']]);
        self::assertCount(92, $result['series']);
        self::assertSame(['label' => '2026-08-01', 'pow' => ['issued' => 3, 'solved' => 2], 'hits' => ['ext' => ['search' => 2]]], $result['series'][0]);
        self::assertSame(['label' => '2026-08-02', 'pow' => ['issued' => 0, 'solved' => 0], 'hits' => []], $result['series'][1]);
        self::assertSame(['ext' => ['search' => 1], 'staff' => ['detail' => 4]], $result['series'][91]['hits']);
        self::assertSame(['issued' => 4, 'solved' => 3], $result['pow']);

        $search = $result['audiences']['ext']['search'];
        self::assertSame(3, $search['hits']);
        self::assertSame(3, $search['hours'][9]);
        self::assertSame(['default' => 2, 'title' => 1], $search['sort']);
        self::assertSame(4, $result['audiences']['staff']['detail']['hits']);
    }

    #[Test]
    public function longerPeriodsAreLoadedFromMonthFilesAndExtendedToWholeMonths(): void
    {
        $this->writeJson('months/2026-08.json', [
            'pow' => ['issued' => 10, 'solved' => 5],
            'audiences' => ['int' => ['start' => ['hits' => 7, 'days' => ['01' => 3, '31' => 4], 'lang' => ['de' => 7]]]],
        ]);
        $this->writeJson('months/2026-11.json', [
            'audiences' => ['int' => ['start' => ['hits' => 2, 'days' => ['30' => 2], 'lang' => ['en' => 2]]]],
        ]);
        $this->writeJson('days/2026-08-15.json', ['audiences' => ['int' => ['start' => ['hits' => 100]]]]);

        // 93 Tage, Anfang und Ende vertauscht
        $result = $this->load('2026-11-01', '2026-08-01');

        self::assertSame('month', $result['granularity']);
        self::assertSame(['2026-08-01', '2026-11-30'], [$result['from'], $result['to']]);
        self::assertSame(['2026-08', '2026-09', '2026-10', '2026-11'], array_column($result['series'], 'label'));
        self::assertSame(['int' => ['start' => 7]], $result['series'][0]['hits']);
        self::assertSame(['issued' => 10, 'solved' => 5], $result['pow']);
        // Verlauf pro Tag nur in den Monatsdateien, nicht im Gesamtergebnis
        self::assertSame(['hits' => 9, 'lang' => ['de' => 7, 'en' => 2]], $result['audiences']['int']['start']);
    }

    #[Test]
    public function rareSearchTermsAreSummedUpAsOther(): void
    {
        $this->writeJson('days/2026-10-01.json', [
            'audiences' => ['ext' => ['search' => [
                'hits' => 20,
                'terms' => ['schiller' => 4, 'goethe' => 6, 'kafka' => 2, '_other' => 3],
                'zeroTerms' => ['schilller' => 1],
            ]]],
        ]);
        $this->writeJson('days/2026-10-02.json', [
            'audiences' => ['ext' => ['search' => ['hits' => 5, 'terms' => ['schiller' => 1]]]],
        ]);

        $result = $this->load('2026-10-01', '2026-10-02', 5);

        self::assertSame(5, $result['termsMinCount']);
        $search = $result['audiences']['ext']['search'];
        // Über den Zeitraum summiert, erst dann gefiltert: schiller 4 + 1 erreicht die Mindesthäufigkeit
        self::assertSame(['schiller' => 5, 'goethe' => 6, '_other' => 5], $search['terms']);
        self::assertSame(['_other' => 1], $search['zeroTerms']);
    }

    private function load(string $from, string $to, int $termsMinCount = 1): array
    {
        return (new StatisticsRepository($this->directory))
            ->load(new \DateTimeImmutable($from), new \DateTimeImmutable($to), $termsMinCount);
    }

    private function writeJson(string $path, array $data): void
    {
        file_put_contents($this->directory . '/' . $path, json_encode($data));
    }
}
