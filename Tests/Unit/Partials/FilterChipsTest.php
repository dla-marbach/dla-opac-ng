<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Partials;

use Dla\DlaOpacNg\Tests\Support\FluidPartialTestCase;
use Dla\DlaOpacNg\Tests\Support\SolrFixture;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Display/List/FilterChips: Bezeichnungen der Chips für Verknüpfungen der Normdaten-Detailseiten, als Facetten
 * (Relation und Medientyp) und als Suchfelder (detail_…) mit Label aus der Sprachdatei und dem Namen des Normdatums.
 */
class FilterChipsTest extends FluidPartialTestCase
{
    private const SCHILLER_VON = 'Schiller, Friedrich von (1759-1805)␝Von';

    private const FACETS = [
        '11' => ['id' => 'Medientypen', 'label' => 'Medientyp'],
        '90' => ['id' => 'filterAuthorityRelation_mv'],
    ];

    private function chips(array $pluginArguments, array $activeFacets = []): string
    {
        // Namen der Normdaten (dla:normdataResolver) aus den Cassetten
        SolrFixture::useMockSolr();
        $router = $this->createStub(RouterInterface::class);
        $router->method('generateUri')->willReturn(new Uri('/find'));
        $site = $this->createStub(Site::class);
        $site->method('getIdentifier')->willReturn('main');
        $site->method('getRouter')->willReturn($router);

        $html = $this->renderPartial(
            'Display/List/FilterChips',
            [
                'settings' => [
                    'facets' => self::FACETS,
                    'queryFields' => [['id' => 'default']],
                    'languageRootPath' => 'EXT:dla_opac_ng/Resources/Private/Language/',
                ],
                'config' => ['activeFacets' => $activeFacets],
            ],
            ['routing' => new PageArguments(1, '0', [], [], ['tx_find_find' => $pluginArguments]), 'site' => $site]
        );

        return self::visibleText($html);
    }

    #[Test]
    public function relationFacetShowsRelationAndName(): void
    {
        $text = $this->chips(
            ['facet' => ['filterAuthorityRelation_mv' => [self::SCHILLER_VON => '1'], 'Medientypen' => ['Gedrucktes' => '1']]],
            [
                'Medientypen' => ['Gedrucktes' => ['id' => 'Medientypen', 'term' => 'Gedrucktes']],
                'filterAuthorityRelation_mv' => [self::SCHILLER_VON => ['id' => 'filterAuthorityRelation_mv', 'term' => self::SCHILLER_VON]],
            ]
        );

        self::assertStringContainsString('By: Schiller, Friedrich von (1759-1805)', $text);
        self::assertStringContainsString('Media type: Gedrucktes', $text);
    }

    #[Test]
    public function detailQueryFieldsShowLabelAndName(): void
    {
        $text = $this->chips(['q' => [
            'detail_an_handschriften' => ['PE00034281', 'Schiller, Friedrich von (1759-1805)␝An'],
            'detail_werke_translation_gedrucktes' => 'Goethe, Johann Wolfgang von (1749-1832) Faust',
            'raw' => 'filterFormContent_mv:(Podcast)',
        ]]);

        self::assertStringContainsString('Manuscripts to: Schiller, Friedrich von (1759-1805)', $text);
        self::assertStringContainsString('Translations, printed works: Goethe, Johann Wolfgang von (1749-1832) Faust', $text);
        self::assertStringContainsString('Selection', $text);
    }
}
