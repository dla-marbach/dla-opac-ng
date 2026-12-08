<?php

namespace Dla\DlaOpacNg\Ajax;

use Dla\DlaOpacNg\Service\SolrConnection;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * Wortergänzung im Suchschlitz (Ghost Text, search-completion.js): Vorschläge des Solr-Wörterbuchs "text"
 * (FreeTextLookupFactory auf "display", siehe dla-opac-transform config/solr/configset/solrconfig.xml).
 *
 * Aufruf: /?tx_dlaopacng_completion=<letzte Wörter der Eingabe>, Antwort: JSON-Liste der Vorschläge
 * (kleingeschrieben, ein oder mehrere Wörter), z.B. ["schachnovelle","schachner"].
 */
class Completion implements MiddlewareInterface
{
    public const PARAMETER = 'tx_dlaopacng_completion';

    private const DICTIONARY = 'text';
    private const COUNT = 5;
    private const MAX_LENGTH = 100;

    public function __construct(
        private readonly SolrConnection $solrConnection = new SolrConnection()
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $queryParams = $request->getQueryParams();
        if (!isset($queryParams[self::PARAMETER]) || !is_string($queryParams[self::PARAMETER])) {
            return $handler->handle($request);
        }

        $query = trim($queryParams[self::PARAMETER]);
        if ($query === '' || mb_strlen($query) > self::MAX_LENGTH) {
            return new JsonResponse([]);
        }

        $json = $this->solrConnection->request('suggest', [
            'suggest' => 'true',
            'suggest.dictionary' => self::DICTIONARY,
            'suggest.q' => $query,
            'suggest.count' => (string)self::COUNT,
        ]);

        $terms = [];
        foreach ($json['suggest'][self::DICTIONARY][$query]['suggestions'] ?? [] as $suggestion) {
            if (isset($suggestion['term']) && is_string($suggestion['term'])) {
                $terms[] = $suggestion['term'];
            }
        }

        return new JsonResponse($terms);
    }
}
