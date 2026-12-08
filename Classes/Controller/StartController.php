<?php
namespace Dla\DlaOpacNg\Controller;

use Dla\DlaOpacNg\Statistics\StatisticsCollector;
use Dla\DlaOpacNg\Utility\PageRecordUtility;
use Dla\Find\Utility\FrontendUtility;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\TypoScript\TypoScriptService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;

/**
 * Startseite des Katalogs (Plugin DlaStart, z.B. /katalog): Kopf mit Suchschlitz und ein leerer Bereich für die
 * Instant Search, ohne Solr-Anfrage. Die redaktionellen Inhalte darunter (Inhaltselemente der Seite) bleiben für
 * Suchmaschinen sichtbar; instant-search.js übernimmt sie in den Startzustand, lädt die Facetten nach (Fragment,
 * Proof of Work) und wechselt beim Suchen ohne Neuladen auf die Trefferliste (indexPageUid).
 *
 * Links mit Suchparametern (tx_find_find, z.B. alte Lesezeichen) leiten auf die Trefferliste weiter.
 */
class StartController extends \Dla\Find\Controller\SearchController
{

    public function initializeAction(): void
    {
        $settings = $this->configurationManager->getConfiguration(
            ConfigurationManagerInterface::CONFIGURATION_TYPE_FULL_TYPOSCRIPT,
            'find',
            'find'
        );

        // Einstellungen des Such-Plugins (wie dort ohne Punkte in den Schlüsseln)
        $this->settings = GeneralUtility::makeInstance(TypoScriptService::class)
            ->convertTypoScriptArrayToPlainArray($settings['plugin.']['tx_find.']['settings.'] ?? []);
    }

    public function startAction(): ResponseInterface
    {
        $listUid = (int)($this->settings['indexPageUid'] ?? 0);
        $findParams = $this->request->getQueryParams()['tx_find_find'] ?? [];

        if (is_array($findParams) && [] !== $findParams) {
            $uri = $this->uriBuilder->reset()
                ->setTargetPageUid($listUid)
                ->setArguments(['tx_find_find' => $findParams])
                ->setCreateAbsoluteUri(true)
                ->build();

            return new RedirectResponse($uri, 301);
        }

        GeneralUtility::makeInstance(StatisticsCollector::class)->record(StatisticsCollector::AREA_START);

        $page = PageRecordUtility::fromRequest($this->request);
        $startUid = (int)($page['uid'] ?? 0);

        // wie auf der Trefferliste (Blättern in der Detailansicht, find.js)
        GeneralUtility::makeInstance(AssetCollector::class)->addInlineJavaScript(
            'my_identifier',
            FrontendUtility::addQueryInformationAsJavaScript([], $this->settings),
            [],
            ['priority' => true]
        );

        $this->view->assignMultiple([
            // für das Suchformular (Partials/Form/Form.html)
            'config' => [
                'uid' => $this->request->getAttribute('currentContentObject')?->data['uid'] ?? 0,
                'query' => [],
                'activeFacets' => [],
            ],
            'startUrl' => $this->uriBuilder->reset()->setTargetPageUid($startUid)->build(),
            'listUrl' => $this->uriBuilder->reset()->setTargetPageUid($listUid)->build(),
            'startTitle' => (string)($page['title'] ?? ''),
            'listTitle' => $this->pageTitle($listUid),
            'languages' => json_encode($this->languagePaths($startUid, $listUid), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);

        return $this->htmlResponse();
    }

    /**
     * Pfade der Start- und Trefferlistenseite je Sprache der Site: Startseite => Trefferliste (ohne abschließenden
     * Schrägstrich), damit instant-search.js die Links des Sprachumschalters im Zustand Trefferliste anpassen kann.
     *
     * @return array<string, string>
     */
    protected function languagePaths(int $startUid, int $listUid): array
    {
        $site = $this->request->getAttribute('site');
        if (!$site instanceof Site || $startUid <= 0 || $listUid <= 0) {
            return [];
        }

        $paths = [];
        foreach ($site->getLanguages() as $language) {
            $start = $this->pageUri($site, $startUid, $language);
            $list = $this->pageUri($site, $listUid, $language);
            if ($start !== null && $list !== null) {
                $paths[rtrim($start->getPath(), '/')] = rtrim($list->getPath(), '/');
            }
        }

        return $paths;
    }

    protected function pageUri(Site $site, int $pageUid, SiteLanguage $language): ?UriInterface
    {
        try {
            return $site->getRouter()->generateUri($pageUid, ['_language' => $language]);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Titel einer Seite in der Sprache der Anfrage
     */
    protected function pageTitle(int $pageUid): string
    {
        if ($pageUid <= 0) {
            return '';
        }

        return (string)(GeneralUtility::makeInstance(PageRepository::class)->getPage($pageUid)['title'] ?? '');
    }
}
