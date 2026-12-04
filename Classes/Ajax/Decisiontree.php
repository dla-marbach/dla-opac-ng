<?php

namespace Dla\DlaOpacNg\Ajax;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Dla\DlaOpacNg\Service\SolrConnection;
use Dla\Find\Service\SolrServiceProvider;
use TYPO3\CMS\Core\Http\JsonResponse;

class Decisiontree implements MiddlewareInterface
{
    public function __construct(
        private readonly SolrConnection $solrConnection = new SolrConnection()
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!isset($request->getQueryParams()['q'], $request->getQueryParams()['p'], $request->getQueryParams()['decisiontree'])) {
            return $handler->handle($request);
        }

        // Get query string
        $queryParams = $request->getQueryParams();
        $query = $queryParams['q'];

        $prefix = $queryParams['p'];

        $activeFacets = $queryParams['activeFacets'] ?? '';

        // add parameter for "filterAuthorityRelation_mv" and "filterAuthorityRole_mv"
        $relationField1 = trim((string)($queryParams['relation1'] ?? ''));
        $relationField2 = trim((string)($queryParams['relation2'] ?? ''));

        if ($relationField1 === '') {
            return new JsonResponse([]);
        }

        // Dieselben Treffer wie die Trefferliste (SolrServiceProvider::createQueryForArguments): Suchtext als q
        // des Handlers /instant, Suchfilter (ausgewählte Namen und Werke, Verknüpfungen) und Facetten als fq
        $filters = ['NOT source:(AU OR MM)'];
        foreach ([(string)($queryParams['filter'] ?? ''), (string)$activeFacets] as $filter) {
            if (trim($filter) !== '') {
                $filters[] = $filter;
            }
        }

        $output = [];

        // Get relations
        foreach (array_filter([$relationField1, $relationField2], static fn(string $field): bool => $field !== '') as $relationField) {
            $json = $this->solrConnection->request(SolrServiceProvider::SEARCH_HANDLER, [
                'facet.field' => $relationField,
                'facet' => 'on',
                'facet.mincount' => 1,
                'facet.prefix' => $prefix,
                'fq' => $filters,
                'q' => $query,
                'rows' => 0,
            ]);
            if ($json !== null) {
                $output[] = $json['facet_counts']['facet_fields'][$relationField] ?? [];
            }
        }

        // Return result
        return new JsonResponse($output);
    }
}