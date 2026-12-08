<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\ViewHelpers;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Aktive Filter der Trefferliste als Chips (Werkzeugzeile): ausgewählte und ausgeschlossene Facettenwerte sowie
 * Suchfelder außer dem Suchschlitz (erweiterte Suche, Verknüpfungen von Detailseiten, redaktionelle Einstiege
 * mit tx_find_find[q][raw]). Je Chip ein Link, der nur diesen Filter aufhebt.
 *
 * Zusammengefasste Kacheln (facets.<n>.tiles mit combinedFacet, z.B. Audio & Video) erscheinen als ein Chip,
 * wenn alle ihre Werte ausgewählt sind.
 *
 * Je Chip: type (facet|query), facetId, facetLabel, field, term, name und relation (term "Name␝Von" geteilt, sonst
 * name = term), text (Switch-Facetten), entityId (Suchfeld mit der ID eines Normdatums als Wert), excluded, uri.
 *
 *   <dla:filterChips facets="{settings.facets}" activeFacets="{config.activeFacets}" mainField="default"
 *                    section="{settings.jumpToID}" as="chips" resetAs="resetUri">…</dla:filterChips>
 */
class FilterChipsViewHelper extends AbstractViewHelper
{
    private const PREFIX = 'tx_find_find';

    /** ID eines Normdatums (Person, Körperschaft, Werk, Sachbegriff, Kette …) als Wert eines Suchfelds */
    private const ENTITY_ID = '/^[A-Z]{2}\d{8}$/';

    /** Der Inhalt ist Fluid-Markup, dessen Variablen Fluid schon beim Rendern maskiert */
    protected $escapeChildren = false;

    protected $escapeOutput = false;

    public function initializeArguments(): void
    {
        $this->registerArgument('facets', 'array', 'Konfigurierte Facetten (settings.facets; config.facets fehlt im Treffer-Fragment)', false, []);
        $this->registerArgument('activeFacets', 'array', 'Aktive Facetten (config.activeFacets)', false, []);
        $this->registerArgument('mainField', 'string', 'Suchfeld des Suchschlitzes', false, 'default');
        $this->registerArgument('section', 'string', 'Anker der Links', false, '');
        $this->registerArgument('as', 'string', 'Name der Variablen für die Chips', false, 'chips');
        $this->registerArgument('resetAs', 'string', 'Name der Variablen für "alle Filter aufheben"', false, 'resetUri');
    }

    public function render(): string
    {
        $base = FacetUriViewHelper::baseFromContext($this->renderingContext);
        $chips = [];
        $resetUri = '';
        if ($base !== null) {
            $section = (string)$this->arguments['section'];
            $mainField = (string)$this->arguments['mainField'];
            $chips = self::buildChips(
                $base['path'],
                $base['query'],
                (array)$this->arguments['facets'],
                (array)$this->arguments['activeFacets'],
                $mainField,
                $section
            );
            $resetUri = self::resetUri($base['path'], $base['query'], $mainField, $section);
        }

        $variables = $this->renderingContext->getVariableProvider();
        $variables->add((string)$this->arguments['as'], $chips);
        $variables->add((string)$this->arguments['resetAs'], $resetUri);
        $content = (string)$this->renderChildren();
        $variables->remove((string)$this->arguments['as']);
        $variables->remove((string)$this->arguments['resetAs']);

        return $content;
    }

    /**
     * @param array $query Parameter der aktuellen Anfrage (siehe FacetUriViewHelper::baseFromContext())
     * @return list<array{type: string, facetId: string, facetLabel: string, field: string, term: string,
     *                    name: string, relation: string, text: string, entityId: string, excluded: bool, uri: string}>
     */
    public static function buildChips(
        string $path,
        array $query,
        array $facets,
        array $activeFacets,
        string $mainField = 'default',
        string $section = ''
    ): array {
        ksort($facets, SORT_NATURAL);
        $chips = [];
        $consumed = [];

        // zusammengefasste Kacheln: ein Chip für alle Werte
        foreach ($facets as $facetInfo) {
            foreach ((array)($facetInfo['tiles'] ?? []) as $tile) {
                $combined = (string)($tile['combinedFacet'] ?? '');
                $terms = array_values(array_filter(array_map('trim', explode(',', (string)($tile['term'] ?? '')))));
                if ($combined === '' || count($terms) < 2) {
                    continue;
                }
                $all = true;
                foreach ($terms as $term) {
                    $all = $all && isset($activeFacets[$combined][$term])
                        && self::modifier($activeFacets[$combined][$term]) !== 'not';
                }
                if (!$all) {
                    continue;
                }
                $target = $query;
                foreach ($terms as $term) {
                    unset($target[self::PREFIX]['facet'][$combined][$term]);
                    $consumed[$combined][$term] = true;
                }
                $chips[] = self::chip('facet', [
                    'facetId' => (string)($facetInfo['id'] ?? ''),
                    'facetLabel' => (string)($facetInfo['label'] ?? ''),
                    'term' => (string)($tile['label'] ?? implode(', ', $terms)),
                    'uri' => FacetUriViewHelper::finishUri($path, $target, $section),
                ]);
            }
        }

        foreach ($facets as $facetInfo) {
            $facetId = (string)($facetInfo['id'] ?? '');
            foreach ((array)($activeFacets[$facetId] ?? []) as $term => $active) {
                $term = (string)$term;
                if (isset($consumed[$facetId][$term])) {
                    continue;
                }
                $target = $query;
                unset($target[self::PREFIX]['facet'][$facetId][$term]);
                $chips[] = self::chip('facet', [
                    'facetId' => $facetId,
                    'facetLabel' => (string)($facetInfo['label'] ?? ''),
                    'term' => $term,
                    'text' => (string)($facetInfo['text'] ?? ''),
                    'excluded' => self::modifier($active) === 'not',
                    'uri' => FacetUriViewHelper::finishUri($path, $target, $section),
                ]);
            }
        }

        foreach ((array)($query[self::PREFIX]['q'] ?? []) as $field => $value) {
            $field = (string)$field;
            $term = self::queryTerm($value);
            if ($field === $mainField || $term === '') {
                continue;
            }
            $target = $query;
            unset($target[self::PREFIX]['q'][$field]);
            $chips[] = self::chip('query', [
                'field' => $field,
                'term' => $term,
                'entityId' => preg_match(self::ENTITY_ID, $term) === 1 ? $term : '',
                'uri' => self::listUri($path, $target, $mainField, $section),
            ]);
        }

        return $chips;
    }

    /** Alle Facetten und Suchfelder außer dem Suchschlitz aufheben (Sortierung und Trefferzahl bleiben) */
    public static function resetUri(string $path, array $query, string $mainField = 'default', string $section = ''): string
    {
        unset($query[self::PREFIX]['facet']);
        foreach (array_keys((array)($query[self::PREFIX]['q'] ?? [])) as $field) {
            if ((string)$field !== $mainField) {
                unset($query[self::PREFIX]['q'][$field]);
            }
        }

        return self::listUri($path, $query, $mainField, $section);
    }

    /**
     * Ohne Suchtext und Filter bliebe kein Parameter des Such-Plugins übrig: leeren Suchschlitz behalten, damit
     * die URL eine Trefferliste bleibt (wie das Absenden eines leeren Suchformulars).
     */
    private static function listUri(string $path, array $query, string $mainField, string $section): string
    {
        if (!isset($query[self::PREFIX]['q'][$mainField])) {
            $query[self::PREFIX]['q'][$mainField] = '';
        }
        return FacetUriViewHelper::finishUri($path, $query, $section);
    }

    /**
     * Wert eines Suchfelds: Text oder, bei Suchfeldern mit mehreren Platzhaltern (z.B. detail_weitere_gedrucktes mit
     * ID und Name), der erste nicht leere Wert.
     */
    private static function queryTerm(mixed $value): string
    {
        foreach (is_array($value) ? $value : [$value] as $part) {
            if (is_string($part) && trim($part) !== '') {
                return trim($part);
            }
        }

        return '';
    }

    private static function chip(string $type, array $values): array
    {
        // Werte mit Relation oder Funktion (Facetten filterAuthorityRelation_mv, filterAuthorityRole_mv und
        // entsprechende Suchfelder): "Name␝Von" → name "Name", relation "Von"
        $parts = explode('␝', (string)($values['term'] ?? ''), 2);
        $values += ['name' => trim($parts[0]), 'relation' => trim($parts[1] ?? '')];

        return $values + [
            'type' => $type,
            'facetId' => '',
            'facetLabel' => '',
            'field' => '',
            'term' => '',
            'text' => '',
            'entityId' => '',
            'excluded' => false,
            'uri' => '',
        ];
    }

    private static function modifier(mixed $active): string
    {
        return is_array($active) ? (string)($active['modifier'] ?? '') : '';
    }
}
