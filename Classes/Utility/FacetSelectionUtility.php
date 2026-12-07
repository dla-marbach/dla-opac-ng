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
     * Filter für Solr (fq), wie sie der SolrServiceProvider für die aktiven Facetten bildet. Unbekannte Facetten
     * ergeben null: Die Auswahl ließe sich auf der Trefferliste nicht herstellen.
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
            $pattern = (string)($config['query'] ?? (($config['field'] ?? $facetId) . ':"%s"'));
            if ('multi_select_facet' === ($config['facettype'] ?? '') && str_contains($pattern, '"%s"')) {
                $quoted = array_map(static fn (string $term): string => '"' . self::escapePhrase($term) . '"', $terms);
                $filterQueries[] = str_replace('"%s"', implode(' OR ', $quoted), $pattern);
                continue;
            }
            foreach ($terms as $term) {
                $filterQueries[] = sprintf($pattern, self::escapePhrase($term));
            }
        }

        return $filterQueries;
    }

    /**
     * Auswahl eines Suchfelds mit Facetten statt Abfrage (queryFields.<n>.facets), z.B. für ältere Links mit
     * tx_find_find[q][detail_von_gedrucktes]=…: Die Platzhalter %1$s, %2$s … ersetzen die Werte des Suchfelds.
     *
     * @param array $queryField Konfiguration des Suchfelds
     * @param mixed $value Wert des Suchfelds aus der Anfrage (Text oder Liste)
     * @return array<string, list<string>>|null null, wenn das Suchfeld keine Facetten definiert oder keinen Wert hat
     *                                          (wie die Abfrage, die ohne Wert nicht filtert)
     */
    public static function fromQueryField(array $queryField, mixed $value): ?array
    {
        if (!is_array($queryField['facets'] ?? null) || [] === $queryField['facets']) {
            return null;
        }
        $values = array_values(array_map(
            static fn ($part): string => is_scalar($part) ? (string)$part : '',
            is_array($value) ? $value : [$value]
        ));
        if ('' === trim(implode('', $values))) {
            return null;
        }
        $replacements = [];
        foreach ($values as $index => $replacement) {
            $replacements['%' . ($index + 1) . '$s'] = $replacement;
        }

        $selection = [];
        foreach ($queryField['facets'] as $facetId => $terms) {
            foreach (is_array($terms) ? $terms : [$terms] as $term) {
                $selection[(string)$facetId][] = strtr((string)$term, $replacements);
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
