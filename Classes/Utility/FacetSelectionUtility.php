<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Utility;

/**
 * Suchen als Auswahl von Facettenwerten statt als eigene Abfrage (Verknüpfungen der Normdaten-Detailseiten,
 * z.B. "von Schiller … Gedrucktes" = Relation "Von" und Medientyp "Gedrucktes"). Die Trefferliste zeigt die Filter
 * dann als Chips, die einzeln aufgehoben werden können, und die Facetten zeigen die Auswahl.
 *
 * Eine Auswahl ist ein Array Facetten-ID => Wert oder Liste von Werten, z.B.
 *   ['filterAuthorityRelation_mv' => 'Schiller, Friedrich von (1759-1805)␝Von', 'Medientypen' => 'Gedrucktes']
 *   ['MedientypenHidden' => ['Audio', 'Video']]
 *
 * Mehrere Werte einer Facette mit facettype = multi_select_facet sind oder-verknüpft, sonst und-verknüpft (wie im
 * SolrServiceProvider). Mehrere Facetten sind immer und-verknüpft.
 */
final class FacetSelectionUtility
{
    /**
     * Auswahl normalisieren: Facetten-ID => Liste nicht leerer Werte, Facetten ohne Werte entfallen.
     *
     * @return array<string, list<string>>
     */
    public static function normalize(array $selection): array
    {
        $normalized = [];
        foreach ($selection as $facetId => $terms) {
            $terms = array_values(array_filter(
                array_map(static fn ($term): string => trim((string)$term), is_array($terms) ? $terms : [$terms]),
                static fn (string $term): bool => '' !== $term
            ));
            if ([] !== $terms) {
                $normalized[(string)$facetId] = $terms;
            }
        }

        return $normalized;
    }

    /**
     * Argumente des Such-Plugins (tx_find_find) für die Trefferliste mit dieser Auswahl.
     *
     * @return array{facet: array<string, array<string, int>>}
     */
    public static function linkArguments(array $selection): array
    {
        $facets = [];
        foreach (self::normalize($selection) as $facetId => $terms) {
            foreach ($terms as $term) {
                $facets[$facetId][$term] = 1;
            }
        }

        return ['facet' => $facets];
    }

    /**
     * Argumente des Such-Plugins für einen Link auf die Trefferliste mit dieser Auswahl: Facetten, oder dieselben
     * Filter als Suchfeld raw, wenn sich ein Wert nicht als Facette übertragen lässt (isTransportable()).
     *
     * @param array $facetSettings konfigurierte Facetten (settings.facets)
     */
    public static function searchArguments(array $facetSettings, array $selection): array
    {
        $filterQueries = self::isTransportable($selection) ? null : self::filterQueries($facetSettings, $selection);

        return null === $filterQueries || [] === $filterQueries
            ? self::linkArguments($selection)
            : ['q' => ['raw' => implode(' AND ', $filterQueries)]];
    }

    /**
     * Ob sich die Auswahl als Facetten in der URL übertragen lässt: Die Werte sind Array-Schlüssel
     * (tx_find_find[facet][<ID>][<Wert>]=1), PHP schneidet einen Schlüssel aber am ersten "]" ab (z.B. Namen wie
     * "Allmende <Zeitschrift, Sigmaringen [u.a.]>").
     */
    public static function isTransportable(array $selection): bool
    {
        foreach (self::normalize($selection) as $terms) {
            foreach ($terms as $term) {
                if (str_contains($term, ']')) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Filter für Solr (fq), wie sie der SolrServiceProvider für die aktiven Facetten bildet (facetQuery(),
     * multiSelectQuery()). Unbekannte Facetten ergeben null: Die Auswahl ließe sich auf der Trefferliste nicht
     * herstellen.
     *
     * @param array $facetSettings konfigurierte Facetten (settings.facets)
     * @return list<string>|null
     */
    public static function filterQueries(array $facetSettings, array $selection): ?array
    {
        $filterQueries = [];
        foreach (self::normalize($selection) as $facetId => $terms) {
            $config = self::facetConfig($facetSettings, $facetId);
            if (null === $config) {
                return null;
            }
            $pattern = (string)($config['query'] ?? (($config['field'] ?? $facetId) . ':%s'));
            if ('multi_select_facet' === ($config['facettype'] ?? '')) {
                $filterQueries[] = self::multiSelectQuery($pattern, $terms);
                continue;
            }
            foreach ($terms as $term) {
                $filterQueries[] = self::facetQuery($pattern, $term);
            }
        }

        return $filterQueries;
    }

    /**
     * Filter für einen Facettenwert aus dem Muster der Facette (facets.<n>.query, z.B. filterType_mv:("%s")). Steht
     * der Platzhalter in Anführungszeichen, werden Anführungszeichen und Backslashes im Wert maskiert.
     */
    public static function facetQuery(string $pattern, string $term): string
    {
        return sprintf($pattern, str_contains($pattern, '"%s"') ? self::escapePhrase($term) : $term);
    }

    /**
     * Filter für mehrere oder-verknüpfte Werte einer Facette mit facettype = multi_select_facet, z.B.
     * filterType_mv:("Audio" OR "Video").
     *
     * @param list<string> $terms
     */
    public static function multiSelectQuery(string $pattern, array $terms): string
    {
        if (!str_contains($pattern, '"%s"')) {
            return sprintf($pattern, implode(' OR ', $terms));
        }
        $quoted = array_map(static fn (string $term): string => '"' . self::escapePhrase($term) . '"', $terms);

        return str_replace('"%s"', implode(' OR ', $quoted), $pattern);
    }

    /**
     * Auswahl eines Suchfelds mit Facetten statt Abfrage (queryFields.<n>.facets), z.B. für ältere Links mit
     * tx_find_find[q][detail_von_gedrucktes]=…: Die Platzhalter %1$s, %2$s … ersetzen die Werte des Suchfelds.
     *
     * @param array $queryField Konfiguration des Suchfelds
     * @param mixed $value Wert des Suchfelds aus der Anfrage (Text oder Liste)
     * @return array<string, list<string>>|null null, wenn das Suchfeld keine Facetten definiert oder ein in den
     *                                          Facetten verwendeter Platzhalter keinen Wert hat
     */
    public static function fromQueryField(array $queryField, mixed $value): ?array
    {
        if (!is_array($queryField['facets'] ?? null) || [] === $queryField['facets']) {
            return null;
        }
        $values = array_values(array_map(
            static fn ($part): string => is_scalar($part) ? trim((string)$part) : '',
            is_array($value) ? $value : [$value]
        ));

        $selection = [];
        foreach ($queryField['facets'] as $facetId => $terms) {
            foreach (is_array($terms) ? $terms : [$terms] as $term) {
                $term = (string)$term;
                $complete = true;
                $term = (string)preg_replace_callback('/%(\d+)\$s/', static function (array $match) use ($values, &$complete): string {
                    $replacement = $values[(int)$match[1] - 1] ?? '';
                    $complete = $complete && '' !== $replacement;
                    return $replacement;
                }, $term);
                if (!$complete) {
                    return null;
                }
                $selection[(string)$facetId][] = $term;
            }
        }

        return self::normalize($selection);
    }

    private static function facetConfig(array $facetSettings, string $facetId): ?array
    {
        foreach ($facetSettings as $config) {
            if (is_array($config) && $facetId === (string)($config['id'] ?? '')) {
                return $config;
            }
        }

        return null;
    }

    /** Wert innerhalb von Anführungszeichen (Phrase) für Solr maskieren */
    private static function escapePhrase(string $term): string
    {
        return addcslashes($term, '"\\');
    }
}
