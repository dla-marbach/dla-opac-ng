<?php

namespace Dla\DlaOpacNg\Tests\Unit\Partials;

use Dla\DlaOpacNg\Tests\Support\FluidPartialTestCase;
use Dla\DlaOpacNg\Tests\Support\SolrFixture;
use PHPUnit\Framework\Attributes\Test;

/**
 * Rendert Resources/Private/Partials/Display/Result.html (Trefferlisten-Eintrag) mit einem
 * echten, über den Solr-Mock-Server geladenen Dokument (siehe Tests/Fixtures/Solr/cassettes/detail-person.json).
 */
class ResultTest extends FluidPartialTestCase
{
    private const STANDARD_FIELDS = [
        'title' => 'display',
        'filterType_mv' => 'filterType_mv',
        'displayName' => 'displayName',
        'display' => 'display',
        'displayAddition1' => 'displayAddition1',
        'displayAddition2' => 'displayAddition2',
    ];

    #[Test]
    public function rendersPersonResultWithTitleAndDetailLink(): void
    {
        $document = SolrFixture::document('PE00000863');

        $html = $this->renderPartial('Display/Result', [
            'document' => $document,
            'results' => SolrFixture::select('id:(PE00000863)', 1),
            'config' => ['uid' => 1, 'jumpToID' => ''],
            'settings' => ['standardFields' => self::STANDARD_FIELDS],
        ]);

        self::assertStringContainsString('Goethe, Johann Wolfgang von', $html);
        self::assertStringContainsString('ctg-result-item', $html);
        self::assertStringContainsString('ctg-result-normdata', $html);
    }

    /** Normdaten lassen sich wie die übrigen Treffer aufklappen: Datenbestand, Detailansicht, GND */
    #[Test]
    public function normdataResultHasExpandableDetails(): void
    {
        $document = SolrFixture::document('PE00000863');

        $html = $this->renderPartial('Display/Result', [
            'document' => $document,
            'results' => SolrFixture::select('id:(PE00000863)', 1),
            'config' => ['uid' => 1, 'jumpToID' => ''],
            'settings' => ['standardFields' => self::STANDARD_FIELDS],
        ]);

        self::assertStringContainsString('data-details-toggle="1"', $html);
        self::assertStringContainsString('Personen', $html);
        self::assertStringContainsString('href="https://d-nb.info/gnd/118540238"', $html);
        // Angaben zu Bestellung und Benutzung entfallen bei Normdaten
        self::assertStringNotContainsString('Zur Bestellung', $html);
    }
}
