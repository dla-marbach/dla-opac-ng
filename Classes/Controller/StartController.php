<?php
namespace Dla\DlaOpacNg\Controller;

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;

/**
 * Frühere Startseite des Katalogs (Plugin DlaStart). Mit der Instant Search beginnt die Suche direkt auf der
 * Trefferliste (alle Datensätze, Treffer schon während der Eingabe): Das Plugin leitet dorthin weiter, damit
 * Lesezeichen und Links auf die Startseite weiter funktionieren. Suchparameter (tx_find_find) bleiben erhalten.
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

        $this->settings = $settings['plugin.']['tx_find.']['settings.'];
    }

    public function startAction(): ResponseInterface
    {
        $findParams = $this->request->getQueryParams()['tx_find_find'] ?? [];

        $uri = $this->uriBuilder->reset()
            ->setTargetPageUid((int)($this->settings['indexPageUid'] ?? 0))
            ->setArguments(is_array($findParams) && [] !== $findParams ? ['tx_find_find' => $findParams] : [])
            ->setCreateAbsoluteUri(true)
            ->build();

        return new RedirectResponse($uri, 301);
    }
}
