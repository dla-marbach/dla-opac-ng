<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Cli;

use Dla\DlaOpacNg\Cli\StatisticsAggregate;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class StatisticsAggregateTest extends UnitTestCase
{
    private string $directory;

    private string|false $previousPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/dla-opac-stats-cli-' . bin2hex(random_bytes(4));
        mkdir($this->directory . '/raw', 0775, true);
        $this->previousPath = getenv('opacStatsPath');
        putenv('opacStatsPath=' . $this->directory);
    }

    protected function tearDown(): void
    {
        putenv($this->previousPath === false ? 'opacStatsPath' : 'opacStatsPath=' . $this->previousPath);
        @unlink($this->directory . '/aggregate.lock');
        @rmdir($this->directory . '/aggregate.lock');
        @rmdir($this->directory . '/raw');
        @rmdir($this->directory);
        parent::tearDown();
    }

    #[Test]
    public function runningAggregationIsNoFailure(): void
    {
        $lock = fopen($this->directory . '/aggregate.lock', 'c');
        flock($lock, LOCK_EX);

        $tester = new CommandTester(new StatisticsAggregate('dla_opac_ng:stats:aggregate'));
        $status = $tester->execute([]);

        flock($lock, LOCK_UN);
        fclose($lock);
        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('Another aggregation is running', $tester->getDisplay());
    }

    #[Test]
    public function lockFileThatCannotBeOpenedIsAFailure(): void
    {
        mkdir($this->directory . '/aggregate.lock');

        $tester = new CommandTester(new StatisticsAggregate('dla_opac_ng:stats:aggregate'));

        self::assertSame(Command::FAILURE, $tester->execute([]));
    }
}
