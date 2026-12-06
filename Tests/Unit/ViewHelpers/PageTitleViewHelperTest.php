<?php

namespace Dla\DlaOpacNg\Tests\Unit\ViewHelpers;

use Dla\DlaOpacNg\PageTitle\CatalogPageTitleProvider;
use Dla\DlaOpacNg\ViewHelpers\PageTitleViewHelper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class PageTitleViewHelperTest extends UnitTestCase
{
    #[Test]
    public function searchTermAndFiltersReplaceThePageTitle(): void
    {
        self::assertSame(
            'kafka · Medientyp: Gedrucktes',
            PageTitleViewHelper::compose(['kafka', 'Medientyp: Gedrucktes'], 'Find')
        );
    }

    #[Test]
    public function formatPutsTheSpecialPartIntoTheTitle(): void
    {
        self::assertSame('Katalog: kafka', PageTitleViewHelper::compose(['kafka'], 'Find', 100, 'Katalog: %s'));
        self::assertSame('Find', PageTitleViewHelper::compose([''], 'Find', 100, 'Katalog: %s'), 'ohne Besonderes ohne Format');
    }

    #[Test]
    public function emptyPartsAreLeftOut(): void
    {
        self::assertSame(
            'Person: Dürrenmatt, Friedrich (1921-1990)',
            PageTitleViewHelper::compose([null, '  ', 'Person: Dürrenmatt, Friedrich (1921-1990)'], 'Find')
        );
    }

    #[Test]
    public function withoutSpecialPartThePageTitleRemains(): void
    {
        self::assertSame('Find', PageTitleViewHelper::compose(['', ''], 'Find'));
    }

    #[Test]
    public function renderedHtmlBecomesPlainText(): void
    {
        // Filter-Chips als Text (von Fluid maskiert, mit Zeilenumbrüchen aus dem Template)
        self::assertSame(
            'Benn & Co · Titel: "Prozess"',
            PageTitleViewHelper::compose(['Benn &amp; Co', "\n    Titel: &quot;Prozess&quot;\n  "], 'Find')
        );
        self::assertSame('Briefe', PageTitleViewHelper::compose(['<em class="highlight">Briefe</em>'], 'Find'));
    }

    #[Test]
    public function searchFieldWithAlternativesUsesItsTerm(): void
    {
        self::assertSame('kafka', PageTitleViewHelper::compose([['term' => 'kafka', 'alternate' => 1]], 'Find'));
    }

    #[Test]
    public function longTitlesAreCroppedAtAWordBoundary(): void
    {
        $title = PageTitleViewHelper::compose(
            ['Sämtliche Werke. - Abt. 3, Aufsätze, Kritiken, Erinnerungen ; 4. Aufsätze und Kritiken 1902-1930'],
            'Find',
            40
        );

        self::assertSame('Sämtliche Werke. - Abt. 3, Aufsätze…', $title);
        self::assertLessThanOrEqual(40, mb_strlen($title));
    }

    #[Test]
    public function providerKeepsTheTitleForTypo3(): void
    {
        $provider = new CatalogPageTitleProvider();
        self::assertSame('', $provider->getTitle());
        $provider->setTitle('kafka');
        self::assertSame('kafka', $provider->getTitle());
    }
}
