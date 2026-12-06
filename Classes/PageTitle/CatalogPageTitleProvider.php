<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\PageTitle;

use TYPO3\CMS\Core\PageTitle\AbstractPageTitleProvider;

/**
 * Seitentitel der Trefferliste und der Detailansicht (z.B. "kafka · Medientyp: Gedrucktes" statt "Find"), gesetzt
 * von PageTitleViewHelper. Registriert in setup.ts (config.pageTitleProviders.dlaOpacNg) vor dem Titel des
 * Seitendatensatzes; den Namen der Website ergänzt TYPO3 wie auf allen Seiten.
 *
 * Das Such-Plugin wird nicht gecacht (USER_INT); TYPO3 erzeugt den Titel danach neu und fragt die Provider dabei
 * erneut ab (TypoScriptFrontendController::INTincScript()).
 */
class CatalogPageTitleProvider extends AbstractPageTitleProvider
{
    public function setTitle(string $title): void
    {
        $this->title = $title;
    }
}
