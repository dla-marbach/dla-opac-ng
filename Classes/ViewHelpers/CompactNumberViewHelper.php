<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\ViewHelpers;

use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Kurze Trefferzahl, z.B. für die Kacheln der Medientypen: bis 999.999 mit Tausendertrennzeichen, darüber in
 * Millionen mit einer Nachkommastelle ("1,7 Mio."). Trennzeichen und Einheit nach der Sprache der Site
 * (Deutsch, sonst Englisch: "1.7M").
 * Mit compact: false immer ausgeschrieben ("4.096.321").
 *
 *   {dla:compactNumber(value: tile.count)}
 *   {dla:compactNumber(value: results.numfound, compact: false)}
 */
class CompactNumberViewHelper extends AbstractViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('value', 'int', 'Zahl', false, null);
        $this->registerArgument('compact', 'bool', 'false: immer ausgeschrieben mit Tausendertrennzeichen', false, true);
    }

    public function render(): string
    {
        $value = $this->arguments['value'] ?? $this->renderChildren();
        $german = $this->languageCode() === 'de';

        return self::format(
            (int)$value,
            $german ? ',' : '.',
            $german ? '.' : ',',
            $this->arguments['compact'] ? ($german ? '%s Mio.' : '%sM') : ''
        );
    }

    /** @param string $million Format für Millionen, %s ist die Zahl; leer: nicht abkürzen */
    public static function format(int $value, string $decimalSeparator, string $thousandsSeparator, string $million): string
    {
        if ($million === '' || abs($value) < 1000000) {
            return number_format($value, 0, $decimalSeparator, $thousandsSeparator);
        }
        $millions = round($value / 1000000, 1);
        $decimals = $millions == floor($millions) ? 0 : 1;

        return sprintf($million, number_format($millions, $decimals, $decimalSeparator, $thousandsSeparator));
    }

    /** Sprache der aktuellen Seite, ohne Frontend-Anfrage (z.B. in Tests) Deutsch */
    private function languageCode(): string
    {
        $request = FacetUriViewHelper::requestFromContext($this->renderingContext);
        $language = $request?->getAttribute('language');

        return $language instanceof SiteLanguage ? $language->getLocale()->getLanguageCode() : 'de';
    }
}
