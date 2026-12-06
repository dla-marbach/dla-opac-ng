<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\ViewHelpers;

use Dla\DlaOpacNg\PageTitle\CatalogPageTitleProvider;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Seitentitel aus dem Besonderen der Seite: Suchbegriff und aktive Filter bzw. Titel des Datensatzes, eingesetzt in
 * format (Übersetzung search.pageTitle), z.B. "Katalog: kafka · Medientyp: Gedrucktes" statt des Titels der Seite
 * ("Find"); den Namen der Website ergänzt TYPO3. Das Besondere wird nach maxLength Zeichen gekürzt; ohne Besonderes
 * bleibt der Titel der Seite.
 *
 * Mit set="1" wird der Titel für das <title>-Element gesetzt (CatalogPageTitleProvider). Die Ausgabe ist der Titel
 * als Text, z.B. für die Instant Search (data-instant-title bzw. Fragment der Trefferliste).
 *
 *   <f:variable name="title" value="{dla:pageTitle(parts:{0:query, 1:filters}, format:'Katalog: %s', pageTitle:config.pageTitle, set:1)}"/>
 */
class PageTitleViewHelper extends AbstractViewHelper
{
    public const SEPARATOR_PARTS = ' · ';

    public function initializeArguments(): void
    {
        $this->registerArgument('parts', 'array', 'Teile des Besonderen (Text oder HTML, leere entfallen)', false, []);
        $this->registerArgument('format', 'string', 'Titel mit Platzhalter %s für das Besondere', false, '%s');
        $this->registerArgument('pageTitle', 'string', 'Titel der Seite (Seitendatensatz), falls es nichts Besonderes gibt', false, '');
        $this->registerArgument('maxLength', 'int', 'Höchstlänge des Besonderen in Zeichen', false, 100);
        $this->registerArgument('set', 'bool', 'Titel für das <title>-Element setzen', false, false);
    }

    public function render(): string
    {
        $title = self::compose(
            (array)$this->arguments['parts'],
            (string)$this->arguments['pageTitle'],
            (int)$this->arguments['maxLength'],
            (string)$this->arguments['format']
        );
        if ($this->arguments['set'] && $title !== '') {
            GeneralUtility::makeInstance(CatalogPageTitleProvider::class)->setTitle($title);
        }

        return $title;
    }

    /**
     * @param array $parts Text oder von Fluid gerendertes HTML; ein Suchfeld mit Alternativen als Array mit "term"
     */
    public static function compose(array $parts, string $pageTitle, int $maxLength = 100, string $format = '%s'): string
    {
        $texts = [];
        foreach ($parts as $part) {
            if (is_array($part)) {
                $part = $part['term'] ?? reset($part);
            }
            $text = is_scalar($part) ? self::text((string)$part) : '';
            if ($text !== '') {
                $texts[] = $text;
            }
        }
        $special = self::crop(implode(self::SEPARATOR_PARTS, $texts), $maxLength);

        if ($special === '') {
            return self::text($pageTitle);
        }

        return str_contains($format, '%s') ? str_replace('%s', $special, $format) : $special;
    }

    /** Text ohne Markup, Entitäten und überzählige Leerzeichen */
    private static function text(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }

    /** Auf maxLength Zeichen kürzen, möglichst an einer Wortgrenze, mit "…" */
    private static function crop(string $text, int $maxLength): string
    {
        if ($maxLength < 1 || mb_strlen($text) <= $maxLength) {
            return $text;
        }
        $cut = mb_substr($text, 0, $maxLength - 1);
        $space = mb_strrpos($cut, ' ');
        if ($space !== false && $space > $maxLength * 0.6) {
            $cut = mb_substr($cut, 0, $space);
        }

        return preg_replace('/[\s·–\-,;:]+$/u', '', $cut) . '…';
    }
}
