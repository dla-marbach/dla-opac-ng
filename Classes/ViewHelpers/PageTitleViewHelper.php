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
 * text ist Klartext (Suchtext, Titel des Datensatzes) und bleibt unverändert, auch mit spitzen Klammern wie in
 * "Hesse, Hermann <1877-1962>"; parts sind von Fluid gerendertes HTML (Filter-Chips als Text), daraus wird Text.
 *
 * Mit set="1" wird der Titel für das <title>-Element gesetzt (CatalogPageTitleProvider); ohne Besonderes bleibt es beim
 * Titel von TYPO3 (Seitentitel bzw. SEO-Titel). Die Ausgabe ist der Titel als Text, z.B. für die Instant Search
 * (data-instant-title bzw. Fragment der Trefferliste).
 *
 *   <f:variable name="title" value="{dla:pageTitle(text:query, parts:{0:filters}, format:'Katalog: %s', pageTitle:config.pageTitle, set:1)}"/>
 */
class PageTitleViewHelper extends AbstractViewHelper
{
    public const SEPARATOR_PARTS = ' · ';

    public function initializeArguments(): void
    {
        $this->registerArgument('text', 'mixed', 'Klartext am Anfang des Besonderen (Suchfeld mit Alternativen als Array mit "term")', false, null);
        $this->registerArgument('parts', 'array', 'weitere Teile des Besonderen als HTML (leere entfallen)', false, []);
        $this->registerArgument('format', 'string', 'Titel mit Platzhalter %s für das Besondere', false, '%s');
        $this->registerArgument('pageTitle', 'string', 'Titel der Seite (Seitendatensatz), falls es nichts Besonderes gibt', false, '');
        $this->registerArgument('maxLength', 'int', 'Höchstlänge des Besonderen in Zeichen', false, 100);
        $this->registerArgument('set', 'bool', 'Titel für das <title>-Element setzen', false, false);
    }

    public function render(): string
    {
        $title = self::compose(
            (array)$this->arguments['parts'],
            '',
            (int)$this->arguments['maxLength'],
            (string)$this->arguments['format'],
            $this->arguments['text']
        );
        if ($title === '') {
            return self::text((string)$this->arguments['pageTitle']);
        }
        if ($this->arguments['set']) {
            GeneralUtility::makeInstance(CatalogPageTitleProvider::class)->setTitle($title);
        }

        return $title;
    }

    /**
     * @param array $parts von Fluid gerendertes HTML
     * @param mixed $text Klartext vor den Teilen; ein Suchfeld mit Alternativen als Array mit "term"
     */
    public static function compose(array $parts, string $pageTitle, int $maxLength = 100, string $format = '%s', mixed $text = null): string
    {
        if (is_array($text)) {
            $text = $text['term'] ?? reset($text);
        }
        $texts = [is_scalar($text) ? self::squeeze((string)$text) : ''];
        foreach ($parts as $part) {
            $texts[] = is_scalar($part) ? self::text((string)$part) : '';
        }
        $texts = array_filter($texts, static fn (string $value): bool => $value !== '');
        $special = self::crop(implode(self::SEPARATOR_PARTS, $texts), $maxLength);

        if ($special === '') {
            return self::text($pageTitle);
        }

        return str_contains($format, '%s') ? str_replace('%s', $special, $format) : $special;
    }

    /** Text aus HTML: ohne Markup und Entitäten */
    private static function text(string $html): string
    {
        return self::squeeze(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Ohne überzählige Leerzeichen */
    private static function squeeze(string $text): string
    {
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
