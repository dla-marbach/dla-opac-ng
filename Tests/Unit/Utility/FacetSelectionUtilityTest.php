<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Utility;

use Dla\DlaOpacNg\Utility\FacetSelectionUtility;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class FacetSelectionUtilityTest extends UnitTestCase
{
    /** Ausschnitt aus settings.facets (Configuration/TypoScript/setup.ts) */
    private const FACETS = [
        '11' => ['id' => 'Medientypen', 'field' => 'filterType_mv', 'query' => 'filterType_mv:("%s")'],
        '60' => ['id' => 'Datenbestand', 'field' => 'filterSource', 'query' => 'filterSource:("%s")'],
        '77' => ['id' => 'MedientypenHidden', 'facettype' => 'multi_select_facet', 'field' => 'filterType_mv', 'query' => 'filterType_mv:("%s")'],
        '90' => ['id' => 'filterAuthorityRelation_mv', 'field' => 'filterAuthorityRelation_mv', 'query' => 'filterAuthorityRelation_mv:("%s")'],
        '98' => ['id' => 'Normdatum', 'field' => 'searchEntity_id_mv', 'query' => 'searchEntity_id_mv:("%s")'],
    ];

    private const SCHILLER_VON = 'Schiller, Friedrich von (1759-1805)␝Von';

    #[Test]
    public function linkArgumentsSelectEveryValue(): void
    {
        self::assertSame(
            ['facet' => [
                'filterAuthorityRelation_mv' => [self::SCHILLER_VON => 1],
                'MedientypenHidden' => ['Audio' => 1, 'Video' => 1],
            ]],
            FacetSelectionUtility::linkArguments([
                'filterAuthorityRelation_mv' => self::SCHILLER_VON,
                'MedientypenHidden' => ['Audio', 'Video', ''],
                'Datenbestand' => '',
            ])
        );
    }

    #[Test]
    public function filterQueriesMatchTheResultList(): void
    {
        self::assertSame(
            [
                'filterAuthorityRelation_mv:("Schiller, Friedrich von (1759-1805)␝Von")',
                'filterType_mv:("Audio" OR "Video")',
                'filterSource:("Bibliotheksmaterialien")',
            ],
            FacetSelectionUtility::filterQueries(self::FACETS, [
                'filterAuthorityRelation_mv' => self::SCHILLER_VON,
                'MedientypenHidden' => ['Audio', 'Video'],
                'Datenbestand' => 'Bibliotheksmaterialien',
            ])
        );
    }

    #[Test]
    public function filterQueriesEscapeQuotesAndRejectUnknownFacets(): void
    {
        self::assertSame(
            ['filterAuthorityRelation_mv:("Der \\"Blaue Reiter\\"␝Über")'],
            FacetSelectionUtility::filterQueries(self::FACETS, ['filterAuthorityRelation_mv' => 'Der "Blaue Reiter"␝Über'])
        );
        self::assertNull(FacetSelectionUtility::filterQueries(self::FACETS, ['Unbekannt' => 'x', 'Medientypen' => 'Daten']));
    }

    #[Test]
    public function queryFieldWithFacetsReplacesPlaceholders(): void
    {
        $queryField = [
            'id' => 'detail_von_aundv',
            'query' => '(filterAuthorityRelation_mv:("%1$s") AND (filterType_mv:("Audio") OR filterType_mv:("Video")))',
            'facets' => [
                'filterAuthorityRelation_mv' => '%1$s',
                'MedientypenHidden' => ['10' => 'Audio', '20' => 'Video'],
            ],
        ];

        self::assertSame(
            ['filterAuthorityRelation_mv' => [self::SCHILLER_VON], 'MedientypenHidden' => ['Audio', 'Video']],
            FacetSelectionUtility::fromQueryField($queryField, self::SCHILLER_VON)
        );
        self::assertSame(
            ['Normdatum' => ['AK00032651'], 'Medientypen' => ['Handschriften']],
            FacetSelectionUtility::fromQueryField(
                ['facets' => ['Normdatum' => '%1$s', 'Medientypen' => 'Handschriften']],
                ['AK00032651']
            )
        );
        self::assertNull(FacetSelectionUtility::fromQueryField(['id' => 'detail_all', 'query' => 'x:"%1$s"'], 'PE00034281'));
        self::assertNull(FacetSelectionUtility::fromQueryField($queryField, ''));
    }
}
