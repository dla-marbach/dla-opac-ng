<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Statistics;

use Dla\DlaOpacNg\Statistics\RawLogWriter;
use Dla\DlaOpacNg\Tests\Support\FullDiskStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class RawLogWriterTest extends UnitTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/dla-opac-stats-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/raw/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->directory . '/raw');
        @rmdir($this->directory);
        if (in_array(FullDiskStream::PROTOCOL, stream_get_wrappers(), true)) {
            stream_wrapper_unregister(FullDiskStream::PROTOCOL);
        }
        parent::tearDown();
    }

    #[Test]
    public function recordsAreAppendedToTheFileOfTheCurrentHourAndHost(): void
    {
        $writer = new RawLogWriter($this->directory);
        $time = new \DateTimeImmutable('2026-10-27 14:30:00');

        self::assertTrue($writer->append(['a' => 'start', 'in' => 0], $time));
        self::assertTrue($writer->append(['a' => 'search', 'd' => ['t' => 'schiller']], $time));

        $file = $this->directory . '/raw/' . RawLogWriter::buildFileName($time, RawLogWriter::getHostName());
        self::assertSame(
            ['{"a":"start","in":0}', '{"a":"search","d":{"t":"schiller"}}'],
            file($file, FILE_IGNORE_NEW_LINES)
        );
    }

    public static function fullDiskCapacities(): array
    {
        return [
            'kein Platz mehr (Fehlermeldung)' => [14],
            'Zeile nur teilweise geschrieben' => [20],
        ];
    }

    #[Test]
    #[DataProvider('fullDiskCapacities')]
    public function writeErrorsOnAFullDiskNeitherThrowNorLeaveIncompleteLines(int $capacity): void
    {
        stream_wrapper_register(FullDiskStream::PROTOCOL, FullDiskStream::class);
        $time = new \DateTimeImmutable('2026-10-27 14:30:00');
        $file = FullDiskStream::PROTOCOL . '://stats/raw/' . RawLogWriter::buildFileName($time, RawLogWriter::getHostName());
        FullDiskStream::$files = [$file => "{\"a\":\"start\"}\n"];
        FullDiskStream::$capacity = $capacity;

        // Wie der ErrorHandler von TYPO3 mit strengem exceptionalErrors: jede nicht unterdrückte Meldung wird zur Exception
        set_error_handler(static function (int $level, string $message): bool {
            if ((error_reporting() & $level) === 0) {
                return true;
            }
            throw new \ErrorException($message, 0, $level);
        });
        try {
            $written = (new RawLogWriter(FullDiskStream::PROTOCOL . '://stats'))->append(['a' => 'search', 'p' => 1], $time);
        } finally {
            restore_error_handler();
        }

        self::assertFalse($written);
        self::assertSame("{\"a\":\"start\"}\n", FullDiskStream::$files[$file]);
    }
}
