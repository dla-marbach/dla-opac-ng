<?php

namespace Dla\DlaOpacNg\Tests\Unit\Partials;

use Dla\DlaOpacNg\Tests\Support\FluidPartialTestCase;
use PHPUnit\Framework\Attributes\Test;

class ResultCountTest extends FluidPartialTestCase
{
    #[Test]
    public function rendersSingleResultCount(): void
    {
        $html = $this->renderPartial('Components/ResultCount', [
            'results' => ['numfound' => 1],
            'error' => false,
            'config' => ['counterStart' => 1, 'counterEnd' => 1],
        ]);

        self::assertStringContainsString('1 result', $html);
    }

    #[Test]
    public function rendersLargeCountWithThousandsSeparator(): void
    {
        $html = $this->renderPartial('Components/ResultCount', [
            'results' => ['numfound' => 49621],
            'error' => false,
        ]);

        self::assertMatchesRegularExpression('#<strong>49[.,]621</strong>\s*results#', $html);
    }
}
