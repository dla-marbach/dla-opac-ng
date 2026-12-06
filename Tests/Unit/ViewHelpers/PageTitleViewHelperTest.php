<?php

namespace Dla\DlaOpacNg\Tests\Unit\ViewHelpers;

use Dla\DlaOpacNg\PageTitle\CatalogPageTitleProvider;
use Dla\DlaOpacNg\ViewHelpers\PageTitleViewHelper;
use Dla\Find\Tests\Unit\ViewHelpers\ViewHelperTestTrait;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class PageTitleViewHelperTest extends UnitTestCase
{
    use ViewHelperTestTrait;

    protected bool $resetSingletonInstances = true;

    private function render(array $arguments): string
    {
        $viewHelper = new PageTitleViewHelper();
        $this->injectDependenciesIntoViewHelper($viewHelper);
        $this->setArgumentsWithDefaults($viewHelper, $arguments);

        return $viewHelper->initializeArgumentsAndRender();
    }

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
        self::assertSame('kafka', PageTitleViewHelper::compose([], 'Find', 100, '%s', ['term' => 'kafka', 'alternate' => 1]));
    }

    #[Test]
    public function plainTextKeepsAngleBracketsAndEntities(): void
    {
        // Suchtext und Titel des Datensatzes sind Klartext, kein HTML
        self::assertSame(
            'Jahr<1900 Brief · Medientyp: Gedrucktes',
            PageTitleViewHelper::compose(['Medientyp: Gedrucktes'], 'Find', 100, '%s', 'Jahr<1900 Brief')
        );
        self::assertSame(
            "J.-G.-Cotta'sche Buchhandlung <Stuttgart> (1810-1889)",
            PageTitleViewHelper::compose([], 'Find', 100, '%s', "J.-G.-Cotta'sche Buchhandlung <Stuttgart> (1810-1889)")
        );
        self::assertSame('Tom &amp; Jerry', PageTitleViewHelper::compose([], 'Find', 100, '%s', 'Tom &amp; Jerry'));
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
    public function renderSetsTheTitleForTypo3(): void
    {
        self::assertSame('Katalog: kafka', $this->render(['text' => 'kafka', 'format' => 'Katalog: %s', 'pageTitle' => 'Find', 'set' => true]));
        self::assertSame('Katalog: kafka', GeneralUtility::makeInstance(CatalogPageTitleProvider::class)->getTitle());
    }

    #[Test]
    public function withoutSpecialPartTypo3KeepsItsTitle(): void
    {
        // Seitentitel bzw. SEO-Titel der Seite bleiben, ausgegeben wird der Titel der Seite
        self::assertSame('Find', $this->render(['text' => '', 'format' => 'Katalog: %s', 'pageTitle' => 'Find', 'set' => true]));
        self::assertSame('', GeneralUtility::makeInstance(CatalogPageTitleProvider::class)->getTitle());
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
