<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\ViewHelpers;

use Dla\DlaOpacNg\Service\SolrConnection;
use Dla\DlaOpacNg\Utility\FacetSelectionUtility;
use Solarium\Exception\HttpException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Link auf die Trefferliste mit einer Auswahl von Facettenwerten und die Zahl der Treffer, z.B. für die
 * Verknüpfungen der Normdaten-Detailseiten:
 *
 *   <dla:searchLink facets="{filterAuthorityRelation_mv: '{display}␝Von', Medientypen: 'Gedrucktes'}" as="link"/>
 *   <f:link.action action="index" arguments="{link.arguments}">Gedrucktes ({link.count})</f:link.action>
 *
 * Die Facetten (Facetten-IDs aus settings.facets) erscheinen auf der Trefferliste als Filter-Chips und in den
 * Facetten, anders als frühere Suchfelder (tx_find_find[q][detail_…]). Mehrere Werte einer Facette als Liste,
 * z.B. {MedientypenHidden: {0: 'Audio', 1: 'Video'}}. Siehe FacetSelectionUtility.
 *
 * Die Zahl ermittelt eine Solr-Anfrage mit den Filtern, die auch die Trefferliste setzt (ohne Suchtext, mit
 * settings.additionalFilters). Unbekannte Facetten oder Fehler ergeben 0. Werte mit "]" (z.B. "Allmende
 * <Zeitschrift, Sigmaringen [u.a.]>") lassen sich nicht als Facette in der URL übertragen; dann verlinkt der Link
 * dieselben Filter als Suchfeld raw.
 */
class SearchLinkViewHelper extends AbstractViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('facets', 'array', 'Auswahl: Facetten-ID => Wert oder Liste von Werten', true);
        $this->registerArgument('settings', 'array', 'Einstellungen des Such-Plugins (Standard: Variable settings)', false, null);
        $this->registerArgument('as', 'string', 'Name der Variablen mit arguments und count', false, 'link');
    }

    public function render(): string
    {
        $variables = $this->renderingContext->getVariableProvider();
        $settings = $this->arguments['settings'] ?? $variables->get('settings');
        $settings = is_array($settings) ? $settings : [];
        $selection = (array)$this->arguments['facets'];

        $name = (string)$this->arguments['as'];
        if ($variables->exists($name)) {
            $variables->remove($name);
        }
        $facetSettings = (array)($settings['facets'] ?? []);
        $variables->add($name, [
            'arguments' => FacetSelectionUtility::searchArguments($facetSettings, $selection),
            'count' => $this->count(FacetSelectionUtility::filterQueries($facetSettings, $selection), $settings),
        ]);

        return '';
    }

    /** @param list<string>|null $filterQueries */
    private function count(?array $filterQueries, array $settings): int
    {
        if (null === $filterQueries || [] === $filterQueries) {
            return 0;
        }
        $solr = GeneralUtility::makeInstance(SolrConnection::class)->getClient();
        $query = $solr->createSelect();
        $query->setQuery('*:*');
        $query->setRows(0);
        foreach ((array)($settings['additionalFilters'] ?? []) as $key => $filterQuery) {
            $query->createFilterQuery('additionalFilter-' . $key)->setQuery((string)$filterQuery);
        }
        foreach ($filterQueries as $index => $filterQuery) {
            $query->createFilterQuery('facet-' . $index)->setQuery($filterQuery);
        }

        try {
            return (int)$solr->select($query)->getNumFound();
        } catch (HttpException) {
            return 0;
        }
    }
}
