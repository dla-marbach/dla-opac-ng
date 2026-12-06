<?php

namespace Dla\DlaOpacNg\Tests\Unit\Service;

use Dla\DlaOpacNg\Service\EntityService;
use Dla\DlaOpacNg\Service\SolrConnection;
use Dla\DlaOpacNg\Tests\Support\MockSolrServerProcess;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Tests EntityService against a local Solr mock server replaying recorded
 * real-world responses (see Tests/Fixtures/Solr/cassettes/entity-*.json).
 */
class EntityServiceTest extends UnitTestCase
{
    private static ?MockSolrServerProcess $mockSolr = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$mockSolr = MockSolrServerProcess::start();
    }

    protected function setUp(): void
    {
        parent::setUp();
        putenv('SOLR_HOST=' . self::$mockSolr->getBaseUrl());
        putenv('SOLR_CORE=internformat');
    }

    #[Test]
    public function getEntityReturnsEscapedFieldsForKnownId(): void
    {
        $entity = (new EntityService())->getEntity('PE00000863');

        self::assertSame('PE00000863', $entity['id']);
        self::assertSame('Goethe, Johann Wolfgang von (1749-1832)', $entity['display']);
        self::assertSame('', $entity['displayName']);
        self::assertSame('Schriftsteller, Politiker, Naturwissenschaftler', $entity['displayAddition1']);
        self::assertSame(
            'https://commons.wikimedia.org/wiki/Special:FilePath/Goethe%20%28Stieler%201828%29.jpg?width=120px',
            $entity['image']
        );
        self::assertSame('Joseph Karl Stieler | Wikimedia Commons | Public domain', $entity['imageRights']);
    }

    #[Test]
    public function getEntityReturnsEmptyResultForUnknownId(): void
    {
        self::assertSame([], (new EntityService())->getEntity('DOES-NOT-EXIST-XYZ'));
    }

    #[Test]
    public function getEntityAsksSolrOnlyOncePerId(): void
    {
        // z.B. Filter-Chip und Seitentitel derselben Seite
        $connection = $this->createMock(SolrConnection::class);
        $connection->expects(self::once())->method('request')
            ->willReturn(['response' => ['docs' => [['id' => 'PE1', 'display' => 'Name']]]]);
        $service = new EntityService($connection);

        self::assertSame('Name', $service->getEntity('PE1')['display']);
        self::assertSame('Name', $service->getEntity('PE1')['display']);
    }

    #[Test]
    public function getEntityCardsResolvesAllIdsWithOneRequest(): void
    {
        $connection = $this->createMock(SolrConnection::class);
        $connection->expects(self::once())->method('request')
            ->with('select', self::callback(static fn(array $params): bool => $params['q'] === 'id:("PE1" OR "AK1")' && $params['rows'] === 2))
            ->willReturn(['response' => ['docs' => [
                ['id' => 'AK1', 'display' => 'Der große Krieg <Roman>', 'displayName' => 'Huch, Ricarda'],
                ['id' => 'PE1', 'display' => 'Huch, Ricarda', 'linkCommonsImage_file_mv' => ['Ricarda%20Huch.jpg'], 'linkCommonsImage_rights_mv' => ['<b>gemeinfrei</b>']],
            ]]]);

        $cards = (new EntityService($connection))->getEntityCards(['PE1', 'AK1', 'PE1', '']);

        self::assertSame(['AK1', 'PE1'], array_keys($cards));
        self::assertSame('Der große Krieg &lt;Roman&gt;', $cards['AK1']['display']);
        self::assertSame('', $cards['AK1']['image']);
        self::assertSame('https://commons.wikimedia.org/wiki/Special:FilePath/Ricarda%20Huch.jpg?width=120px', $cards['PE1']['image']);
        self::assertSame('gemeinfrei', $cards['PE1']['imageRights']);
    }

    #[Test]
    public function getEntityCardsWithoutIdsSendsNoRequest(): void
    {
        $connection = $this->createMock(SolrConnection::class);
        $connection->expects(self::never())->method('request');

        self::assertSame([], (new EntityService($connection))->getEntityCards([]));
    }

    #[Test]
    public function getEntitiesReturnsAllRequestedEntitiesWithComposedTitle(): void
    {
        $entities = (new EntityService())->getEntities('PE00000863,BF00025111');

        self::assertCount(2, $entities);

        $byId = [];
        foreach ($entities as $entity) {
            $byId[$entity['id']] = $entity;
        }

        self::assertArrayHasKey('PE00000863', $byId);
        self::assertArrayHasKey('BF00025111', $byId);
        self::assertSame('Personen', $byId['PE00000863']['filterSource']);
        self::assertSame(
            'Goethe, Johann Wolfgang von (1749-1832) / Schriftsteller, Politiker, Naturwissenschaftler',
            $byId['PE00000863']['title']
        );
        self::assertSame('Nachlässe und Spezialsammlungen', $byId['BF00025111']['filterSource']);
        self::assertStringContainsString('Cotta', $byId['BF00025111']['title']);
    }

    #[Test]
    public function getEntitiesReturnsEmptyArrayForBlankQuery(): void
    {
        self::assertSame([], (new EntityService())->getEntities('   '));
    }
}
