<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\ViewHelpers;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Kacheln einer Facette (z.B. Medientypen als Icons mit Trefferzahl), konfiguriert in setup.ts unter
 * facets.<n>.tiles:
 *
 *   tiles {
 *       10 {
 *           term = Gedrucktes
 *           icon = bel-mag
 *       }
 *       40 {
 *           # mehrere Werte in einer Kachel, oder-verknüpft über eine Mehrfachfacette
 *           term = Audio,Video
 *           label = Audio & Video
 *           icon = bel-mkombo06
 *           combinedFacet = MedientypenHidden
 *       }
 *   }
 *
 * Je Kachel: label, terms, icon, count (Summe der Werte), active, excluded, uri (hinzufügen bzw. aufheben) und
 * excludeUri (ausschließen, nur mit reverseFacet). Kacheln ohne Treffer entfallen, außer sie sind ausgewählt.
 *
 *   <dla:facetTiles facetInfo="{facetInfo}" values="{facetData.values}" activeFacets="{config.activeFacets}"
 *                   section="{settings.jumpToID}" as="tiles"/>
 */
class FacetTilesViewHelper extends AbstractViewHelper
{
    private const PREFIX = 'tx_find_find';

    /** Der Inhalt ist Fluid-Markup, dessen Variablen Fluid schon beim Rendern maskiert */
    protected $escapeChildren = false;

    protected $escapeOutput = false;

    public function initializeArguments(): void
    {
        $this->registerArgument('facetInfo', 'array', 'Konfiguration der Facette (id, tiles, reverseFacet)', true);
        $this->registerArgument('values', 'array', 'Facettenwerte (Wert => Anzahl)', false, []);
        $this->registerArgument('activeFacets', 'array', 'Aktive Facetten', false, []);
        $this->registerArgument('section', 'string', 'Anker der Links', false, '');
        $this->registerArgument('as', 'string', 'Name der Variablen für die Kacheln', false, 'tiles');
    }

    public function render(): string
    {
        $base = FacetUriViewHelper::baseFromContext($this->renderingContext);
        $tiles = $base !== null ? self::buildTiles(
            $base['path'],
            $base['query'],
            (array)$this->arguments['facetInfo'],
            (array)($this->arguments['values'] ?? []),
            (array)($this->arguments['activeFacets'] ?? []),
            (string)$this->arguments['section']
        ) : [];

        $variables = $this->renderingContext->getVariableProvider();
        $variables->add((string)$this->arguments['as'], $tiles);
        $content = (string)$this->renderChildren();
        $variables->remove((string)$this->arguments['as']);

        return $content;
    }

    /**
     * @param array $query Parameter der aktuellen Anfrage (siehe FacetUriViewHelper::baseFromContext())
     * @return list<array{label: string, terms: list<string>, icon: string, count: int, active: bool,
     *                    excluded: bool, uri: string, excludeUri: string}>
     */
    public static function buildTiles(
        string $path,
        array $query,
        array $facetInfo,
        array $values,
        array $activeFacets,
        string $section = ''
    ): array {
        $facetId = (string)($facetInfo['id'] ?? '');
        $config = (array)($facetInfo['tiles'] ?? []);
        ksort($config, SORT_NATURAL);
        $tiles = [];

        foreach ($config as $tileConfig) {
            if (!is_array($tileConfig)) {
                continue;
            }
            $terms = array_values(array_filter(
                array_map('trim', explode(',', (string)($tileConfig['term'] ?? ''))),
                static fn (string $term): bool => $term !== ''
            ));
            if ($terms === []) {
                continue;
            }
            $combined = (string)($tileConfig['combinedFacet'] ?? '');

            $count = 0;
            $direct = [];
            $excluded = [];
            $combinedActive = $combined !== '';
            foreach ($terms as $term) {
                $count += (int)($values[$term] ?? 0);
                $modifier = self::modifier($activeFacets, $facetId, $term);
                if ($modifier === 'not') {
                    $excluded[] = $term;
                } elseif ($modifier !== null) {
                    $direct[] = $term;
                }
                if ($combined !== '' && self::modifier($activeFacets, $combined, $term) === null) {
                    $combinedActive = false;
                }
            }
            $allExcluded = count($excluded) === count($terms);
            $active = $combinedActive || $direct !== [];

            if ($count === 0 && !$active && !$allExcluded) {
                continue;
            }

            $target = $query;
            if ($active || $allExcluded) {
                // Auswahl bzw. Ausschluss aufheben
                foreach ($terms as $term) {
                    if ($combinedActive) {
                        unset($target[self::PREFIX]['facet'][$combined][$term]);
                    }
                    unset($target[self::PREFIX]['facet'][$facetId][$term]);
                }
            } else {
                foreach ($terms as $term) {
                    if ($combined !== '') {
                        // Auswahl in der kombinierten Facette; Ausschlüsse einzelner Teilwerte (z.B. aus älteren
                        // Links) entfallen, sonst blieben sie mit der neuen Auswahl verknüpft
                        $target[self::PREFIX]['facet'][$combined][$term] = 1;
                        unset($target[self::PREFIX]['facet'][$facetId][$term]);
                    } else {
                        $target[self::PREFIX]['facet'][$facetId][$term] = 1;
                    }
                }
            }

            $excludeUri = '';
            if (!empty($facetInfo['reverseFacet']) && !$active && !$allExcluded) {
                $exclude = $query;
                foreach ($terms as $term) {
                    $exclude[self::PREFIX]['facet'][$facetId][$term] = 'not';
                    // nur teilweise ausgewählte kombinierte Kachel: Auswahl und Ausschluss widersprächen sich
                    if ($combined !== '') {
                        unset($exclude[self::PREFIX]['facet'][$combined][$term]);
                    }
                }
                $excludeUri = FacetUriViewHelper::finishUri($path, $exclude, $section);
            }

            $tiles[] = [
                'label' => (string)($tileConfig['label'] ?? $terms[0]),
                'terms' => $terms,
                'icon' => (string)($tileConfig['icon'] ?? 'bel-leer'),
                'count' => $count,
                'active' => $active,
                'excluded' => $allExcluded,
                'uri' => FacetUriViewHelper::finishUri($path, $target, $section),
                'excludeUri' => $excludeUri,
            ];
        }

        return $tiles;
    }

    /** Modifikator eines aktiven Facettenwerts ('' für ausgewählt, 'not' für ausgeschlossen), sonst null */
    private static function modifier(array $activeFacets, string $facetId, string $term): ?string
    {
        if (!isset($activeFacets[$facetId][$term])) {
            return null;
        }
        $active = $activeFacets[$facetId][$term];

        return is_array($active) ? (string)($active['modifier'] ?? '') : '';
    }
}
