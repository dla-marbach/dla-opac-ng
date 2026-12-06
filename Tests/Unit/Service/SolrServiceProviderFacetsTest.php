<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Service;

use Dla\Find\Service\SolrServiceProvider;
use PHPUnit\Framework\Attributes\Test;
use Solarium\Client;
use Solarium\Core\Client\Adapter\Curl;
use Solarium\QueryType\Select\Query\Query;
use Symfony\Component\EventDispatcher\EventDispatcher;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Facetten in den Fragmenten der Instant Search: Im Startzustand (Facetten-Fragment ohne Suche und Filter) zählt
 * Solr die Facetten mit skipInStartState nicht (Relevante Namen und Werke, auf der Startseite nicht angezeigt).
 */
class SolrServiceProviderFacetsTest extends UnitTestCase
{
    /** Der Konstruktor holt den LogManager per makeInstance() */
    protected bool $resetSingletonInstances = true;

    #[Test]
    public function startStateSkipsFacetsMarkedForIt(): void
    {
        self::assertSame(['Thema'], $this->facetKeys('facets', []));
    }

    #[Test]
    public function searchesAndFiltersCountAllFacets(): void
    {
        $all = ['Thema', 'entitiesPE'];

        self::assertSame($all, $this->facetKeys('facets', ['q' => ['default' => 'Kafka']]));
        self::assertSame($all, $this->facetKeys('facets', ['facet' => ['Thema' => ['Lyrik' => 1]]]));
    }

    #[Test]
    public function emptySearchTextIsTheStartState(): void
    {
        self::assertSame(['Thema'], $this->facetKeys('facets', ['q' => ['default' => '']]));
    }

    /** @return string[] Schlüssel der Facetten in der Solr-Anfrage */
    private function facetKeys(string $fragment, array $arguments): array
    {
        $provider = new SolrServiceProvider('default', [
            'fragment' => $fragment,
            'queryFields' => [['id' => 'default', 'query' => '%1$s']],
            'features' => ['eDisMax' => 0],
            'facetDefaults' => ['fetchMinimum' => 1, 'fetchMaximum' => 50, 'sortOrder' => 'count'],
            'facets' => [
                10 => ['id' => 'Thema', 'field' => 'filterSubject_mv', 'query' => 'filterSubject_mv:("%s")'],
                20 => ['id' => 'entitiesPE', 'field' => 'searchEntity_id_mv', 'prefix' => 'PE', 'hidden' => 1,
                    'skipInStartState' => 1],
            ],
        ]);
        $provider->setRequestArguments($arguments);
        $connection = new \ReflectionProperty(SolrServiceProvider::class, 'connection');
        $connection->setValue($provider, new Client(new Curl(), new EventDispatcher()));

        (new \ReflectionMethod(SolrServiceProvider::class, 'createQueryForArguments'))->invoke($provider, $arguments);

        $query = (new \ReflectionProperty(SolrServiceProvider::class, 'query'))->getValue($provider);
        self::assertInstanceOf(Query::class, $query);

        return array_keys($query->getFacetSet()->getFacets());
    }
}
