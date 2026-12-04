<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\ViewHelpers;

use Dla\DlaOpacNg\ViewHelpers\FacetUriViewHelper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * URLs wie f:link.action mit addQueryString="untrusted" und s:find.facetLinkArguments (in der Instanz für alle
 * Facettenlinks einer Trefferliste verglichen).
 */
class FacetUriViewHelperTest extends UnitTestCase
{
    private const QUERY = [
        'tx_find_find' => [
            'q' => ['default' => 'Kafka'],
            'page' => '3',
            'facet' => ['Medientypen' => ['Gedrucktes' => '1'], 'Sprache' => ['Englisch' => 'not']],
        ],
    ];

    #[Test]
    public function addLinkAddsFacetValueAndGoesBackToFirstPage(): void
    {
        self::assertSame(
            '/find?tx_find_find%5Bcontroller%5D=Search'
            . '&tx_find_find%5Bfacet%5D%5BMedientypen%5D%5BGedrucktes%5D=1'
            . '&tx_find_find%5Bfacet%5D%5BSprache%5D%5BDeutsch%5D=1'
            . '&tx_find_find%5Bfacet%5D%5BSprache%5D%5BEnglisch%5D=not'
            . '&tx_find_find%5Bq%5D%5Bdefault%5D=Kafka#tx_find',
            FacetUriViewHelper::buildUri('/find', self::QUERY, ['facetID' => 'Sprache', 'facetTerm' => 'Deutsch', 'section' => 'tx_find'])
        );
    }

    #[Test]
    public function excludeLinkAddsModifier(): void
    {
        self::assertSame(
            '/find?tx_find_find%5Bcontroller%5D=Search&tx_find_find%5Bfacet%5D%5BOrt%5D%5BMarbach%20am%20Neckar%5D=not'
            . '&tx_find_find%5Bq%5D%5Bdefault%5D=Kafka',
            FacetUriViewHelper::buildUri('/find', ['tx_find_find' => ['q' => ['default' => 'Kafka']]], [
                'facetID' => 'Ort',
                'facetTerm' => 'Marbach am Neckar',
                'modifier' => 'not',
            ])
        );
    }

    #[Test]
    public function removeLinkRemovesActiveValueOrWholeFacet(): void
    {
        $activeFacets = ['Medientypen' => ['Gedrucktes' => []], 'Sprache' => ['Englisch' => []]];

        self::assertSame(
            '/find?tx_find_find%5Bcontroller%5D=Search&tx_find_find%5Bfacet%5D%5BSprache%5D%5BEnglisch%5D=not'
            . '&tx_find_find%5Bq%5D%5Bdefault%5D=Kafka',
            FacetUriViewHelper::buildUri('/find', self::QUERY, [
                'facetID' => 'Medientypen',
                'facetTerm' => 'Gedrucktes',
                'activeFacets' => $activeFacets,
                'mode' => 'remove',
            ])
        );
        // Wert nicht aktiv: ganze Facette entfernen (wie s:find.facetLinkArguments)
        self::assertSame(
            '/find?tx_find_find%5Bcontroller%5D=Search&tx_find_find%5Bfacet%5D%5BMedientypen%5D%5BGedrucktes%5D=1'
            . '&tx_find_find%5Bq%5D%5Bdefault%5D=Kafka',
            FacetUriViewHelper::buildUri('/find', self::QUERY, [
                'facetID' => 'Sprache',
                'facetTerm' => 'Deutsch',
                'activeFacets' => $activeFacets,
                'mode' => 'remove',
            ])
        );
    }

    #[Test]
    public function parametersOfOtherExtensionsAndTheirCHashAreKept(): void
    {
        // cHash aus getBase(), berechnet nur über die Parameter anderer Extensions
        $query = ['tx_other' => ['item' => '5'], 'cHash' => 'abc123', 'tx_find_find' => ['q' => ['default' => 'Kafka']]];

        self::assertSame(
            '/find?tx_find_find%5Bcontroller%5D=Search&tx_find_find%5Bfacet%5D%5BSprache%5D%5BDeutsch%5D=1'
            . '&tx_find_find%5Bq%5D%5Bdefault%5D=Kafka&tx_other%5Bitem%5D=5&cHash=abc123',
            FacetUriViewHelper::buildUri('/find', $query, ['facetID' => 'Sprache', 'facetTerm' => 'Deutsch'])
        );
    }
}
