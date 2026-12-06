<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\ViewHelpers;

use Dla\DlaOpacNg\Service\EntityService;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * "Tipp: Relevante Namen & Werke": die häufigsten Normdaten im Trefferset in zwei Spalten, Namen (Personen und
 * Körperschaften, nach Häufigkeit zusammengeführt) und Werke. Grundlage sind die versteckten Facetten
 * entitiesPE, entitiesKS und entitiesAK (setup.ts, Präfix der ID in searchEntity_id_mv).
 *
 * Je Eintrag: id, type (PE|KS|AK), count, die Anzeigefelder aus EntityService::getEntityCards() und filterUri.
 * filterUri sucht nach genau diesem Namen oder Werk (Facette Normdatum, als Filter-Chip sichtbar) und leert dabei
 * den Suchschlitz: Der Suchtext diente dazu, den Namen zu finden, und würde die Suche über die ID wieder
 * einschränken. Facetten und übrige Suchfelder bleiben.
 *
 *   <dla:featuredNormdata persons="{facets.entitiesPE.values}" corporations="{facets.entitiesKS.values}"
 *       works="{facets.entitiesAK.values}" activeFacets="{config.activeFacets}"
 *       mainField="{settings.queryFields.0.id}" section="{settings.jumpToID}" as="featured">…</dla:featuredNormdata>
 */
class FeaturedNormdataViewHelper extends AbstractViewHelper
{
    public const FILTER_FACET = 'Normdatum';

    /** Einträge je Spalte (die Facetten liefern einen Wert mehr, falls ein Platzhalter entfällt) */
    public const LIMIT = 10;

    /** Platzhalter ohne Aussagekraft (Anzeigetext, Kleinschreibung) */
    private const PLACEHOLDERS = ['unbekannt', 'n.n.', 'n. n.'];

    private const PREFIX = 'tx_find_find';

    /** Der Inhalt ist Fluid-Markup, dessen Variablen Fluid schon beim Rendern maskiert */
    protected $escapeChildren = false;

    protected $escapeOutput = false;

    public function __construct(private readonly EntityService $entityService)
    {
    }

    public function initializeArguments(): void
    {
        $this->registerArgument('persons', 'array', 'Facettenwerte Personen (ID => Anzahl)', false, []);
        $this->registerArgument('corporations', 'array', 'Facettenwerte Körperschaften (ID => Anzahl)', false, []);
        $this->registerArgument('works', 'array', 'Facettenwerte Werke (ID => Anzahl)', false, []);
        $this->registerArgument('activeFacets', 'array', 'Aktive Facetten (ausgewählte Namen und Werke entfallen)', false, []);
        $this->registerArgument('mainField', 'string', 'Suchfeld des Suchschlitzes', false, 'default');
        $this->registerArgument('section', 'string', 'Anker der Links', false, '');
        $this->registerArgument('as', 'string', 'Name der Variablen', false, 'featured');
    }

    public function render(): string
    {
        $columns = self::columns(
            (array)($this->arguments['persons'] ?? []),
            (array)($this->arguments['corporations'] ?? []),
            (array)($this->arguments['works'] ?? []),
            array_keys((array)(($this->arguments['activeFacets'] ?? [])[self::FILTER_FACET] ?? []))
        );

        $ids = [];
        foreach ($columns as $items) {
            foreach ($items as $item) {
                $ids[] = $item['id'];
            }
        }
        $cards = $ids !== [] ? $this->entityService->getEntityCards($ids) : [];

        $base = FacetUriViewHelper::baseFromContext($this->renderingContext);
        $featured = [];
        foreach ($columns as $column => $items) {
            $featured[$column] = [];
            foreach ($items as $item) {
                $card = $cards[$item['id']] ?? null;
                if ($card === null || self::isPlaceholder((string)$card['display'])) {
                    continue;
                }
                $featured[$column][] = $item + $card + ['filterUri' => $base !== null ? self::filterUri(
                    $base['path'],
                    $base['query'],
                    $item['id'],
                    (string)$this->arguments['mainField'],
                    (string)$this->arguments['section']
                ) : ''];
                if (count($featured[$column]) >= self::LIMIT) {
                    break;
                }
            }
        }
        if ($featured['names'] === [] && $featured['works'] === []) {
            $featured = [];
        }

        $variables = $this->renderingContext->getVariableProvider();
        $variables->add((string)$this->arguments['as'], $featured);
        $content = (string)$this->renderChildren();
        $variables->remove((string)$this->arguments['as']);

        return $content;
    }

    /**
     * Spalten ohne Anzeigefelder: Namen (Personen und Körperschaften nach Anzahl, bei Gleichstand Personen zuerst)
     * und Werke, jeweils ohne die bereits ausgewählten Namen und Werke. Ein Wert mehr als LIMIT, damit nach dem
     * Entfernen eines Platzhalters noch LIMIT Einträge bleiben.
     *
     * @param list<int|string> $activeIds
     * @return array{names: list<array{id: string, type: string, count: int}>, works: list<array{id: string, type: string, count: int}>}
     */
    public static function columns(array $persons, array $corporations, array $works, array $activeIds): array
    {
        $active = array_flip(array_map('strval', $activeIds));
        $entries = static function (array $values, string $type) use ($active): array {
            $result = [];
            foreach ($values as $id => $count) {
                $id = (string)$id;
                if ($id !== '' && !isset($active[$id])) {
                    $result[] = ['id' => $id, 'type' => $type, 'count' => (int)$count];
                }
            }
            return $result;
        };

        $names = array_merge($entries($persons, 'PE'), $entries($corporations, 'KS'));
        // usort ist stabil: bei gleicher Anzahl bleibt die Reihenfolge (Personen vor Körperschaften)
        usort($names, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);

        return [
            'names' => array_slice($names, 0, self::LIMIT + 1),
            'works' => array_slice($entries($works, 'AK'), 0, self::LIMIT + 1),
        ];
    }

    /**
     * Suche nach genau diesem Namen oder Werk: Filter Normdatum, Suchschlitz leer, zurück auf Seite 1.
     *
     * @param array $query Parameter der aktuellen Anfrage (siehe FacetUriViewHelper::baseFromContext())
     */
    public static function filterUri(string $path, array $query, string $id, string $mainField = 'default', string $section = ''): string
    {
        unset($query[self::PREFIX]['q'][$mainField]);
        $query[self::PREFIX]['facet'][self::FILTER_FACET][$id] = 1;

        return FacetUriViewHelper::finishUri($path, $query, $section);
    }

    private static function isPlaceholder(string $display): bool
    {
        return in_array(mb_strtolower(trim(html_entity_decode($display))), self::PLACEHOLDERS, true);
    }
}
