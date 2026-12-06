<?php

namespace Dla\DlaOpacNg\Service;

class EntityService
{
    private const MAX_ENTITIES_PER_REQUEST = 200;

    /** Bereits gelesene Namen und Werke (getEntity) je ID, z.B. Filter-Chip und Seitentitel derselben Seite */
    private array $entities = [];

    public function __construct(
        private readonly SolrConnection $solrConnection = new SolrConnection()
    ) {
    }

    private function composeTitle(array $doc): string
    {
        $display = !empty($doc['display']) ? htmlspecialchars((string)$doc['display']) : '';
        $displayName = !empty($doc['displayName']) ? htmlspecialchars((string)$doc['displayName']) : '';
        $displayAddition1 = !empty($doc['displayAddition1']) ? htmlspecialchars((string)$doc['displayAddition1']) : '';
        $displayAddition2 = !empty($doc['displayAddition2']) ? htmlspecialchars((string)$doc['displayAddition2']) : '';

        $titleParts = array_values(array_filter([$displayName, $displayAddition1, $displayAddition2], static fn(string $value): bool => $value !== ''));
        $title = '';

        if (!empty($titleParts)) {
            $title = implode('. - ', $titleParts);
            if ($display !== '') {
                $title = $display . ' / ' . $title;
            }
        } elseif ($display !== '') {
            $title = $display;
        }

        if ($title === '' && !empty($doc['title'])) {
            $title = htmlspecialchars((string)$doc['title']);
        }
        if ($title === '' && !empty($doc['titleMain_text'])) {
            $title = htmlspecialchars((string)$doc['titleMain_text']);
        }
        if ($title === '' && !empty($doc['id'])) {
            $title = htmlspecialchars((string)$doc['id']);
        }

        return $title;
    }

    private function escapeSolrTerm(string $value): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], trim($value));
    }

    /**
     * Vorschaubild aus Wikimedia Commons (erstes Bild, wie auf der Detailseite), z.B. für "Relevante Namen und
     * Werke" in der Trefferliste. Der Dateiname steht im Index bereits URL-kodiert.
     *
     * @return array{image: string, imageRights: string}
     */
    private function commonsImage(array $doc): array
    {
        $file = trim((string)($doc['linkCommonsImage_file_mv'][0] ?? ''));
        if ($file === '') {
            return ['image' => '', 'imageRights' => ''];
        }

        return [
            'image' => htmlspecialchars('https://commons.wikimedia.org/wiki/Special:FilePath/' . $file . '?width=120px'),
            'imageRights' => htmlspecialchars(strip_tags((string)($doc['linkCommonsImage_rights_mv'][0] ?? ''))),
        ];
    }

    public function getEntity($id): array
    {
        if (isset($this->entities[$id])) {
            return $this->entities[$id];
        }

        // Array of entity facts
        $entity = [];

        // Get Solr record
        $json = $this->solrConnection->request('select', ['q' => 'id:(' . $id . ')', 'rows' => 1]);

        if ($json !== null && isset($json['response']['docs'][0])) {
            $entity = $this->card((array)$json['response']['docs'][0]);
        }

        return $this->entities[$id] = $entity;
    }

    /**
     * Mehrere Namen und Werke mit einer Anfrage (z.B. für "Relevante Namen und Werke"), Felder wie getEntity().
     *
     * @param list<string> $ids
     * @return array<string, array> Einträge je ID; unbekannte IDs fehlen
     */
    public function getEntityCards(array $ids): array
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('strval', $ids), static fn(string $id): bool => $id !== ''))), 0, self::MAX_ENTITIES_PER_REQUEST);
        if ($ids === []) {
            return [];
        }
        $query = 'id:("' . implode('" OR "', array_map([$this, 'escapeSolrTerm'], $ids)) . '")';
        $json = $this->solrConnection->request('select', [
            'q' => $query,
            'rows' => count($ids),
            'fl' => 'id,display,displayName,displayAddition1,displayAddition2,linkCommonsImage_file_mv,linkCommonsImage_rights_mv',
        ]);

        $cards = [];
        foreach ((array)($json['response']['docs'] ?? []) as $doc) {
            if (isset($doc['id'])) {
                $cards[(string)$doc['id']] = $this->card((array)$doc);
            }
        }

        return $cards;
    }

    /** Felder eines Namens oder Werks für die Anzeige (HTML-maskiert), mit Vorschaubild aus Wikimedia Commons */
    private function card(array $doc): array
    {
        $field = static fn(string $name): string => !empty($doc[$name]) ? htmlspecialchars((string)$doc[$name]) : '';

        return [
            'id' => htmlspecialchars((string)($doc['id'] ?? '')),
            'display' => $field('display'),
            'displayName' => $field('displayName'),
            'displayAddition1' => $field('displayAddition1'),
            'displayAddition2' => $field('displayAddition2'),
        ] + $this->commonsImage($doc);
    }

    public function getEntities(String $query): array
    {
        $entities = [];

        $ids = array_filter(array_map('trim', explode(',', $query)), static fn(string $id): bool => $id !== '');
        $ids = array_values(array_unique($ids));
        if (empty($ids)) {
            return [];
        }
        $ids = array_slice($ids, 0, self::MAX_ENTITIES_PER_REQUEST);
        $escapedIds = array_map([$this, 'escapeSolrTerm'], $ids);
        $solrIdQuery = 'id:("' . implode('" OR "', $escapedIds) . '")';

        // Get Solr records
        $json = $this->solrConnection->request('select', ['q' => $solrIdQuery, 'rows' => count($ids)]);

        if ($json !== null) {
            foreach ($json['response']['docs'] as $key => $doc) {
                $title = $this->composeTitle($doc);

                $entities[] = [
                    'id' => htmlspecialchars($doc['id']),
                    'display' => !empty($doc['display']) ? htmlspecialchars($doc['display']) : '',
                    'displayName' => !empty($doc['displayName']) ? htmlspecialchars($doc['displayName']) : '',
                    'displayAddition1' => !empty($doc['displayAddition1']) ? htmlspecialchars($doc['displayAddition1']) : '',
                    'filterType_mv' => !empty($doc['filterType_mv']) ? array_map('htmlspecialchars', (array)$doc['filterType_mv']) : [],
                    'filterFormContent_mv' => !empty($doc['filterFormContent_mv']) ? array_map('htmlspecialchars', $doc['filterFormContent_mv']) : '',
                    'filterMedium_mv' => !empty($doc['filterMedium_mv']) ? array_map('htmlspecialchars', $doc['filterMedium_mv']) : '',
                    'filterDateRange_mv' => !empty($doc['filterDateRange_mv']) ? array_map('htmlspecialchars', $doc['filterDateRange_mv']) : '',
                    'filterAuthority_mv' => !empty($doc['filterAuthority_mv']) ? array_map('htmlspecialchars', $doc['filterAuthority_mv']) : '',
                    'filterSubject_mv' => !empty($doc['filterSubject_mv']) ? array_map('htmlspecialchars', $doc['filterSubject_mv']) : '',
                    'filterLanguage_mv' => !empty($doc['filterLanguage_mv']) ? array_map('htmlspecialchars', $doc['filterLanguage_mv']) : '',
                    'filterLocation_mv' => !empty($doc['filterLocation_mv']) ? array_map('htmlspecialchars', $doc['filterLocation_mv']) : '',
                    'filterSource' => !empty($doc['filterSource']) ? htmlspecialchars($doc['filterSource']) : '',
                    'filterBibliography_mv' => !empty($doc['filterBibliography_mv']) ? array_map('htmlspecialchars', $doc['filterBibliography_mv']) : '',
                    'filterCollection_mv' => !empty($doc['filterCollection_mv']) ? array_map('htmlspecialchars', $doc['filterCollection_mv']) : '',
                    'filterDigital' => !empty($doc['filterDigital']) ? $doc['filterDigital'] : '',
                    'title' => $title,
                ];
            }
            return $entities;
        }
        return [];
    }
}