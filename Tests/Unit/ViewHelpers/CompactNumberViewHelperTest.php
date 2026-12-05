<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\ViewHelpers;

use Dla\DlaOpacNg\ViewHelpers\CompactNumberViewHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class CompactNumberViewHelperTest extends UnitTestCase
{
    public static function numberProvider(): array
    {
        return [
            'klein' => [2, '2'],
            'Tausender' => [18799, '18.799'],
            'knapp unter einer Million' => [999999, '999.999'],
            'Millionen mit Nachkommastelle' => [1734567, '1,7 Mio.'],
            'glatte Millionen' => [4012345, '4 Mio.'],
        ];
    }

    #[Test]
    #[DataProvider('numberProvider')]
    public function formatsGerman(int $value, string $expected): void
    {
        self::assertSame($expected, CompactNumberViewHelper::format($value, ',', '.', '%s Mio.'));
    }

    #[Test]
    public function formatsEnglish(): void
    {
        self::assertSame('18,799', CompactNumberViewHelper::format(18799, '.', ',', '%sM'));
        self::assertSame('1.7M', CompactNumberViewHelper::format(1734567, '.', ',', '%sM'));
    }

    #[Test]
    public function writesOutLargeNumbersWithoutMillionFormat(): void
    {
        self::assertSame('4.096.321', CompactNumberViewHelper::format(4096321, ',', '.', ''));
    }
}
