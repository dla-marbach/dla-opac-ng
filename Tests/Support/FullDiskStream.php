<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Support;

/**
 * Stream-Wrapper, der einen vollen Datenträger nachbildet: Schreibt nur bis zur Kapazität und meldet dann einen Fehler.
 */
class FullDiskStream
{
    public const PROTOCOL = 'dlafulldisk';

    /**
     * @var array<string, string>
     */
    public static array $files = [];

    public static int $capacity = 0;

    /**
     * @var resource|null
     */
    public $context;

    private string $path = '';

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        $this->path = $path;
        self::$files[$path] ??= '';

        return true;
    }

    public function stream_write(string $data): int
    {
        $free = max(0, self::$capacity - strlen(self::$files[$this->path]));
        if ($free === 0) {
            trigger_error('fwrite(): Write failed, no space left on device', E_USER_NOTICE);

            return 0;
        }
        $part = substr($data, 0, $free);
        self::$files[$this->path] .= $part;

        return strlen($part);
    }

    public function stream_truncate(int $size): bool
    {
        self::$files[$this->path] = substr(self::$files[$this->path], 0, $size);

        return true;
    }

    public function stream_lock(int $operation): bool
    {
        return true;
    }

    public function stream_stat(): array
    {
        return ['size' => strlen(self::$files[$this->path])];
    }

    public function stream_close(): void
    {
    }

    public function url_stat(string $path, int $flags): array|false
    {
        if (isset(self::$files[$path])) {
            return ['mode' => 0100644, 'size' => strlen(self::$files[$path])];
        }

        return ['mode' => 040755];
    }
}
