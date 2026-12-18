<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Statistics;

/**
 * Fasst die Rohdateien (raw/YYYYMMDDHH-<host>.ndjson) zu Tagesdateien (days/YYYY-MM-DD.json) und
 * Monatsdateien (months/YYYY-MM.json) zusammen und löscht die verarbeiteten Rohdateien bzw. verschiebt sie für
 * die eingestellte Aufbewahrungsdauer nach raw-archive/ (opacStatsRawRetentionDays).
 *
 * Aufbau einer Tages- bzw. Monatsdatei:
 *   {
 *     "date": "2026-10-27" | "month": "2026-10",
 *     "sources": ["2026102714-web1", ...],          (nur Tagesdateien: verarbeitete Rohdateien)
 *     "capped": true,                               (nur Tagesdateien: abgeschlossen, auf TOP_N gekürzt)
 *     "pow": {"issued": n, "solved": n},
 *     "audiences": {
 *       "ext" | "int" | "staff" | "bot": {         (extern, Campusnetz, Mitarbeiternetz, Bots)
 *         "<Bereich>": {
 *           "hits": n, "hours": [24 Werte] (Tagesdateien) | "days": {"01": n, ...} (Monatsdateien),
 *           "lang": {...}, "ref": {...}, "entry": {"<pid>": n},
 *           ... bereichsspezifische Merkmale, jeweils {Wert: Anzahl} ...
 *         }
 *       }
 *     }
 *   }
 *
 * Suchen während der Eingabe, die nur Zwischenstände waren, zählen nicht (siehe TYPING_WINDOW); ihre Anzahl steht
 * im Bereich »search« unter »typingSuperseded«.
 *
 * Alle Zahlen sind additiv: Mehrere Webserver und mehrere Läufe werden einfach aufsummiert. Über
 * »sources« wird jede Rohdatei nur einmal gezählt, auch wenn ein Lauf vor dem Löschen abbricht.
 */
class StatisticsAggregator
{
    /**
     * Maximale Anzahl Einträge pro Merkmal (z.B. Suchbegriffe, Facettenwerte); der Rest wird unter »_other« summiert.
     */
    public const TOP_N = 500;

    public const OTHER_KEY = '_other';

    /**
     * Merkmale mit Suchbegriffen, die nur befristet und ab einer Mindesthäufigkeit aufbewahrt werden.
     */
    public const TERM_DIMENSIONS = ['terms', 'zeroTerms'];

    /**
     * Verarbeitete Rohdateien während der Aufbewahrungsdauer (opacStatsRawRetentionDays).
     */
    public const RAW_ARCHIVE_DIRECTORY = 'raw-archive';

    /**
     * Eine Rohdatei wird erst verarbeitet, wenn ihre Stunde seit dieser Zeit (Sekunden) vorbei ist,
     * damit späte Schreibzugriffe laufender Requests nicht verloren gehen.
     */
    private const GRACE_PERIOD = 120;

    /**
     * Suchen während der Eingabe (Instant Search) zählen nur, wenn in den nächsten so vielen Zeilen derselben Rohdatei
     * keine Suche folgt, die sie fortsetzt (siehe continuesTyping()). Zwischenstände wie »goet« vor »goethe« werden
     * so herausgerechnet, damit die Suchen mit der bisherigen Suche (Absenden mit Enter) vergleichbar bleiben. Die
     * Rohdaten enthalten keine Uhrzeit, das Fenster ist daher eine Anzahl Zeilen: In verkehrsreichen Stunden liegen
     * die Tipp-Pausen einer Person viele Zeilen auseinander.
     */
    private const TYPING_WINDOW = 50;

    /**
     * Rohdatei »YYYYMMDDHH-<host>.ndjson« bzw. die zur Verarbeitung umbenannte Generation
     * »YYYYMMDDHH-<host>+<generation>.ndjson« (»+« kommt in Hostnamen nicht vor, siehe RawLogWriter).
     */
    private const RAW_FILE_PATTERN = '/^(\d{4})(\d{2})(\d{2})(\d{2})-[A-Za-z0-9._-]+(\+[0-9a-f]+)?\.ndjson$/';

    /**
     * Alle Maps als JSON-Objekte schreiben, auch wenn die Schlüssel zufällig 0, 1, 2 … lauten.
     */
    public const JSON_FLAGS = JSON_FORCE_OBJECT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

    private string $directory;

    private int $termsRetentionDays;

    private int $termsMinCount;

    private int $rawRetentionDays;

    public function __construct(
        ?string $directory = null,
        ?int $termsRetentionDays = null,
        ?int $termsMinCount = null,
        ?int $rawRetentionDays = null
    ) {
        $this->directory = rtrim($directory ?? StatisticsConfiguration::getStorageDirectory(), '/');
        $this->termsRetentionDays = $termsRetentionDays ?? StatisticsConfiguration::getTermsRetentionDays();
        $this->termsMinCount = $termsMinCount ?? StatisticsConfiguration::getTermsMinCount();
        $this->rawRetentionDays = $rawRetentionDays ?? StatisticsConfiguration::getRawRetentionDays();
    }

    /**
     * Verarbeitet alle abgeschlossenen Rohdateien.
     *
     * @return array{files: int, records: int, days: string[], months: string[]}
     */
    public function aggregate(?\DateTimeImmutable $now = null, bool $includeCurrentHour = false): array
    {
        $now ??= new \DateTimeImmutable();
        $result = ['files' => 0, 'records' => 0, 'days' => [], 'months' => []];

        $filesByDay = [];
        foreach ($this->findRawFiles($now, $includeCurrentHour) as $file => $hourInfo) {
            $filesByDay[$hourInfo['day']][$this->claimRawFile($file)] = $hourInfo['hour'];
        }
        ksort($filesByDay);

        $processed = [];
        foreach ($filesByDay as $day => $files) {
            $dayData = $this->readJson($this->getDayFile($day)) ?? $this->createDay($day);
            foreach ($files as $file => $hour) {
                $source = basename($file, '.ndjson');
                if (!in_array($source, $dayData['sources'], true)) {
                    $result['records'] += $this->aggregateFile($dayData, $file, $hour);
                    $dayData['sources'][] = $source;
                }
                $processed[] = $file;
            }
            $this->writeJson($this->getDayFile($day), $dayData);

            $result['days'][] = $day;
            $result['months'][substr($day, 0, 7)] = substr($day, 0, 7);
        }

        foreach ($result['months'] as $month) {
            $this->rebuildMonth($month);
        }

        // Rohdateien erst löschen bzw. archivieren, wenn Tages- und Monatsdateien geschrieben sind. Bricht ein Lauf
        // vorher ab, zählt der nächste die Dateien nicht erneut (»sources«), baut aber die Monate neu auf.
        foreach ($processed as $file) {
            $this->removeRawFile($file);
        }
        $result['files'] = count($processed);
        $this->pruneRawArchive($now);

        $pendingDays = $this->findPendingDays();
        [$finalizedMonths, $cappedThrough] = $this->finalizeDays($now, $pendingDays);
        foreach ($finalizedMonths as $month) {
            $this->rebuildMonth($month);
            $result['months'][$month] = $month;
        }
        // Erst nach dem Monatsaufbau quittieren: Bricht er ab, prüft der nächste Lauf dieselben Tage erneut und baut
        // ihre Monate nach.
        $this->saveState('cappedThrough', $cappedThrough);
        $result['months'] = array_values($result['months']);

        $this->pruneTerms($now, $pendingDays);

        return $result;
    }

    /**
     * Berechnet eine Monatsdatei aus den Tagesdateien neu. Suchbegriffe bleiben dort nur ab der Mindesthäufigkeit.
     */
    public function rebuildMonth(string $month): void
    {
        $monthData = ['month' => $month, 'pow' => ['issued' => 0, 'solved' => 0], 'audiences' => []];

        foreach (glob($this->directory . '/days/' . $month . '-*.json') ?: [] as $dayFile) {
            $dayData = $this->readJson($dayFile);
            if ($dayData === null) {
                continue;
            }
            $dayOfMonth = substr((string)($dayData['date'] ?? basename($dayFile, '.json')), 8, 2);
            self::mergeCounts($monthData['pow'], $dayData['pow'] ?? []);

            foreach ($dayData['audiences'] ?? [] as $audience => $areas) {
                foreach ($areas as $area => $stats) {
                    $hits = (int)($stats['hits'] ?? 0);
                    unset($stats['hours']);
                    $target = &$monthData['audiences'][$audience][$area];
                    $target ??= [];
                    self::mergeCounts($target, $stats);
                    $target['days'][$dayOfMonth] = ($target['days'][$dayOfMonth] ?? 0) + $hits;
                    unset($target);
                }
            }
        }

        self::capDimensions($monthData['audiences']);
        self::filterTerms($monthData['audiences'], $this->termsMinCount);
        $this->writeJson($this->directory . '/months/' . $month . '.json', $monthData);
    }

    /**
     * Addiert Zählerstände rekursiv (Schlüssel für Schlüssel).
     */
    public static function mergeCounts(array &$target, array $source): void
    {
        foreach ($source as $key => $value) {
            if (is_array($value)) {
                if (!isset($target[$key]) || !is_array($target[$key])) {
                    $target[$key] = [];
                }
                self::mergeCounts($target[$key], $value);
            } elseif (is_int($value) || is_float($value)) {
                $target[$key] = (int)(($target[$key] ?? 0) + $value);
            } elseif (!isset($target[$key])) {
                $target[$key] = $value;
            }
        }
    }

    /**
     * Entfernt Suchbegriffe unterhalb der Mindesthäufigkeit (nur Anzeige- und Monatsdaten).
     */
    public static function filterTerms(array &$audiences, int $minCount): void
    {
        foreach ($audiences as &$areas) {
            foreach ($areas as &$stats) {
                foreach (self::TERM_DIMENSIONS as $dimension) {
                    if (!isset($stats[$dimension]) || !is_array($stats[$dimension])) {
                        continue;
                    }
                    $other = 0;
                    foreach ($stats[$dimension] as $term => $count) {
                        if ($term === self::OTHER_KEY || $count < $minCount) {
                            $other += $count;
                            unset($stats[$dimension][$term]);
                        }
                    }
                    if ($other > 0) {
                        $stats[$dimension][self::OTHER_KEY] = $other;
                    }
                }
            }
            unset($stats);
        }
        unset($areas);
    }

    /**
     * Begrenzt jedes Merkmal auf die TOP_N häufigsten Werte; der Rest wird unter »_other« summiert.
     */
    public static function capDimensions(array &$audiences): void
    {
        foreach ($audiences as &$areas) {
            foreach ($areas as &$stats) {
                foreach ($stats as $dimension => &$values) {
                    if (!is_array($values) || $dimension === 'hours' || $dimension === 'days') {
                        continue;
                    }
                    if ($dimension === 'facetValues') {
                        foreach ($values as &$facetValues) {
                            $facetValues = self::capMap($facetValues);
                        }
                        unset($facetValues);
                    } else {
                        $values = self::capMap($values);
                    }
                }
                unset($values);
            }
            unset($stats);
        }
        unset($areas);
    }

    public function getDayFile(string $day): string
    {
        return $this->directory . '/days/' . $day . '.json';
    }

    /**
     * Zählt eine Rohdatei in die Tagesdaten ein.
     */
    private function aggregateFile(array &$dayData, string $file, int $hour): int
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            // Abbrechen: Die Datei bleibt (umbenannt) liegen und wird im nächsten Lauf verarbeitet.
            throw new \RuntimeException('Cannot read statistics file ' . $file, 1793000003);
        }

        $records = 0;
        // Suchen während der Eingabe, die noch als Zwischenstand herausfallen können (Zeilennummer => Datensatz)
        $typing = [];
        while (($line = fgets($handle)) !== false) {
            $record = json_decode($line, true);
            if (!is_array($record) || !isset($record['a']) || !is_string($record['a'])) {
                continue;
            }
            $records++;

            if ($record['a'] === StatisticsCollector::AREA_SEARCH) {
                foreach ($typing as $number => $previous) {
                    if (self::continuesTyping($previous, $record)) {
                        $this->countSupersededTyping($dayData, $previous);
                        unset($typing[$number]);
                    }
                }
            }
            foreach ($typing as $number => $previous) {
                if ($number > $records - self::TYPING_WINDOW) {
                    break;
                }
                $this->countRecord($dayData, $previous, $hour);
                unset($typing[$number]);
            }

            if (self::isTypingSearch($record)) {
                $typing[$records] = $record;
            } else {
                $this->countRecord($dayData, $record, $hour);
            }
        }
        fclose($handle);

        foreach ($typing as $previous) {
            $this->countRecord($dayData, $previous, $hour);
        }

        return $records;
    }

    private static function isTypingSearch(array $record): bool
    {
        return $record['a'] === StatisticsCollector::AREA_SEARCH
            && is_array($record['d'] ?? null)
            && ($record['d']['v'] ?? null) === StatisticsCollector::TRIGGER_TYPING;
    }

    /**
     * Ob eine Suche während der Eingabe ein Zwischenstand war: Kurz darauf (TYPING_WINDOW) folgt eine Suche auf der
     * ersten Ergebnisseite mit denselben Merkmalen, deren Suchbegriff im Hauptsuchfeld den bisherigen fortsetzt oder
     * kürzt (»goet« vor »goethe«), z.B. die nächste Tipp-Pause oder das Absenden. Tipp-Suchen in der erweiterten
     * Suche zählen weiter einzeln. Die Rohdaten enthalten keine Kennung: Gleiche
     * Netz-, Bot-, Sprach- und Seitenmerkmale machen es nur wahrscheinlich, dass beide Suchen von derselben Person
     * stammen.
     */
    private static function continuesTyping(array $typing, array $next): bool
    {
        foreach (['in', 'st', 'bot', 'l', 'pid'] as $flag) {
            if (($typing[$flag] ?? null) !== ($next[$flag] ?? null)) {
                return false;
            }
        }

        $previous = $typing['d'];
        $data = is_array($next['d'] ?? null) ? $next['d'] : [];
        if ((int)($data['p'] ?? 1) !== 1) {
            return false;
        }
        foreach (['e', 'x', 's', 'f'] as $key) {
            if (($previous[$key] ?? null) != ($data[$key] ?? null)) {
                return false;
            }
        }
        // Nur Suchen allein im Hauptsuchfeld (»default«, siehe StatisticsCollector::recordSearch()): Von weiteren
        // Suchfeldern speichert die Statistik nur die Namen, nicht die Eingaben. Zwei verschiedene Autorensuchen
        // wären sonst nicht zu unterscheiden.
        foreach ([$previous, $data] as $search) {
            if ((array)($search['qf'] ?? []) !== ['default'] || (string)($search['t'] ?? '') === '') {
                return false;
            }
        }

        $previousTerm = (string)$previous['t'];
        $term = (string)$data['t'];

        return str_starts_with($term, $previousTerm) || str_starts_with($previousTerm, $term);
    }

    /**
     * Herausgerechnete Zwischenstände nur als Anzahl, zur Kontrolle der Regel (JSON-Export).
     */
    private function countSupersededTyping(array &$dayData, array $record): void
    {
        $stats = &$dayData['audiences'][self::audience($record)][StatisticsCollector::AREA_SEARCH];
        $stats ??= ['hits' => 0, 'hours' => array_fill(0, 24, 0)];
        $stats['typingSuperseded'] = ($stats['typingSuperseded'] ?? 0) + 1;
        unset($stats);
    }

    private function countRecord(array &$dayData, array $record, int $hour): void
    {
        $area = $record['a'];
        if ($area === 'pow:issued' || $area === 'pow:solved') {
            $key = substr($area, 4);
            $dayData['pow'][$key] = ($dayData['pow'][$key] ?? 0) + 1;
            return;
        }

        $audience = self::audience($record);
        $stats = &$dayData['audiences'][$audience][$area];
        $stats ??= ['hits' => 0, 'hours' => array_fill(0, 24, 0)];

        $stats['hits']++;
        $stats['hours'][$hour]++;
        self::increment($stats, 'lang', $record['l'] ?? '');
        self::increment($stats, 'ref', $record['r'] ?? '');
        self::increment($stats, 'entry', $record['pid'] ?? '');

        $data = is_array($record['d'] ?? null) ? $record['d'] : [];
        match ($area) {
            StatisticsCollector::AREA_SEARCH => $this->countSearch($stats, $data),
            StatisticsCollector::AREA_DETAIL => $this->countDetail($stats, $data, $audience === 'bot'),
            default => $this->countGeneric($stats, $data),
        };
        unset($stats);
    }

    /**
     * Zugriffsart: Bots (User-Agent), Mitarbeiternetz (staff), übrige Campusnetze (int) oder extern. Rohdaten ohne
     * »st« (vor der Trennung erfasst) zählen vollständig als »int«.
     */
    private static function audience(array $record): string
    {
        if (!empty($record['bot'])) {
            return 'bot';
        }
        if (!empty($record['in'])) {
            return !empty($record['st']) ? 'staff' : 'int';
        }

        return 'ext';
    }

    private function countSearch(array &$stats, array $data): void
    {
        $page = max(1, (int)($data['p'] ?? 1));
        self::increment($stats, 'pages', self::bucket($page, [1 => '1', 2 => '2', 5 => '3-5', 10 => '6-10'], '11+'));
        self::increment($stats, 'mode', empty($data['e']) ? 'text' : 'browse');
        self::increment($stats, 'form', empty($data['x']) ? 'simple' : 'extended');
        self::increment($stats, 'trigger', $data['v'] ?? StatisticsCollector::TRIGGER_PAGE);

        foreach ((array)($data['qf'] ?? []) as $field) {
            self::increment($stats, 'fields', $field);
        }

        $facets = is_array($data['f'] ?? null) ? $data['f'] : [];
        $filters = 0;
        foreach ($facets as $facetId => $values) {
            self::increment($stats, 'facets', $facetId);
            foreach ((array)$values as $value => $mode) {
                $key = ($mode === 'not' ? 'not:' : '') . $value;
                $stats['facetValues'][(string)$facetId][$key] = ($stats['facetValues'][(string)$facetId][$key] ?? 0) + 1;
                $filters++;
            }
        }
        self::increment($stats, 'filters', self::bucket($filters, [0 => '0', 1 => '1', 2 => '2', 3 => '3'], '4+'));

        self::increment($stats, 'sort', $data['s'] ?? 'default');
        if (isset($data['c'])) {
            self::increment($stats, 'count', $data['c']);
        }

        if (isset($data['n'])) {
            $numFound = (int)$data['n'];
            self::increment(
                $stats,
                'results',
                self::bucket($numFound, [0 => '0', 1 => '1', 10 => '2-10', 100 => '11-100', 1000 => '101-1000'], '>1000')
            );
            // Suchbegriffe nur bei neuen Suchen (erste Seite) zählen, nicht beim Blättern.
            if (isset($data['t']) && $page === 1) {
                self::increment($stats, 'terms', $data['t']);
                if ($numFound === 0) {
                    self::increment($stats, 'zeroTerms', $data['t']);
                }
            }
        } elseif (isset($data['t']) && $page === 1) {
            self::increment($stats, 'terms', $data['t']);
        }
    }

    /**
     * Für Bots keine einzelnen Datensätze: Crawler rufen sehr viele verschiedene Detailseiten auf, das ließe die
     * Tagesdatei bis zum Kürzen stark wachsen (Speicher beim Zusammenfassen und im Backend-Modul).
     */
    private function countDetail(array &$stats, array $data, bool $bot): void
    {
        self::increment($stats, 'found', empty($data['nf']) ? 'yes' : 'no');
        self::increment($stats, 'source', empty($data['u']) ? 'direct' : 'results');
        self::increment($stats, 'format', empty($data['pdf']) ? 'html' : 'pdf');
        if (isset($data['id']) && !$bot) {
            self::increment($stats, 'records', $data['id']);
        }
    }

    private function countGeneric(array &$stats, array $data): void
    {
        if (isset($data['m'])) {
            self::increment($stats, 'mode', $data['m']);
        }
        if (isset($data['t'])) {
            self::increment($stats, 'terms', $data['t']);
        }
    }

    private static function increment(array &$stats, string $dimension, mixed $value): void
    {
        if (!is_scalar($value) || (string)$value === '') {
            return;
        }
        $key = StatisticsCollector::truncate((string)$value);
        $stats[$dimension][$key] = ($stats[$dimension][$key] ?? 0) + 1;
    }

    /**
     * @param array<int, string> $limits Obergrenze => Bezeichnung, aufsteigend
     */
    private static function bucket(int $value, array $limits, string $above): string
    {
        foreach ($limits as $limit => $label) {
            if ($value <= $limit) {
                return $label;
            }
        }

        return $above;
    }

    private static function capMap(mixed $values): mixed
    {
        if (!is_array($values) || count($values) <= self::TOP_N) {
            return $values;
        }

        $other = (int)($values[self::OTHER_KEY] ?? 0);
        unset($values[self::OTHER_KEY]);
        arsort($values);
        foreach (array_slice($values, self::TOP_N, null, true) as $count) {
            $other += (int)$count;
        }
        $values = array_slice($values, 0, self::TOP_N, true);
        $values[self::OTHER_KEY] = $other;

        return $values;
    }

    /**
     * Schließt Tage ab, deren Stunden alle verarbeitet sind: Erst dann wird auf TOP_N Werte je Merkmal gekürzt.
     * Bis dahin bleiben die Zähler exakt, sonst hinge die Rangliste davon ab, wann aggregiert wurde.
     *
     * Liefert die Monate aller geprüften Tage (auch bereits gekürzter: ein abgebrochener Monatsaufbau wird so
     * nachgeholt) und das neue cappedThrough, das der Aufrufer nach dem Monatsaufbau speichert.
     *
     * @param array<string, true> $pendingDays Tage mit noch nicht verarbeiteten Rohdateien
     * @return array{0: string[], 1: string}
     */
    private function finalizeDays(\DateTimeImmutable $now, array $pendingDays): array
    {
        $settledDay = $this->settledUntil($now)->format('Y-m-d');
        $state = $this->readState();
        $through = $state['cappedThrough'];
        $advance = true;
        $months = [];

        // Nur Tage nach cappedThrough prüfen (bis dahin sind alle gekürzt), damit nicht jeder Lauf alle Tagesdateien liest
        foreach ($this->dayFilesAfter($through) as $day => $dayFile) {
            if ($day >= $settledDay) {
                break;
            }
            if (isset($pendingDays[$day])) {
                $advance = false;
                continue;
            }
            $dayData = $this->readJson($dayFile);
            if ($dayData !== null && empty($dayData['capped'])) {
                self::capDimensions($dayData['audiences']);
                $dayData['capped'] = true;
                $this->writeJson($dayFile, $dayData);
            }
            $months[substr($day, 0, 7)] = substr($day, 0, 7);
            if ($advance) {
                $through = $day;
            }
        }

        return [array_values($months), $through];
    }

    /**
     * Entfernt Suchbegriffe aus Tagesdateien, die älter als die Aufbewahrungsdauer sind und zu einem vollständig
     * zusammengefassten Monat gehören. Die Monatsdateien behalten die Begriffe ab der Mindesthäufigkeit.
     *
     * @param array<string, true> $pendingDays Tage mit noch nicht verarbeiteten Rohdateien
     */
    private function pruneTerms(\DateTimeImmutable $now, array $pendingDays): void
    {
        $limit = $now->setTimezone(StatisticsConfiguration::getTimezone())
            ->modify('-' . $this->termsRetentionDays . ' days')
            ->format('Y-m-d');

        // Laufender Monat (bis zum Ende der Schonfrist) und Monate mit noch offenen Rohdateien: Deren
        // Monatsdatei wird noch neu aufgebaut und braucht dafür die Begriffe der Tagesdateien.
        $openMonths = [$this->settledUntil($now)->format('Y-m') => true];
        foreach (array_keys($pendingDays) as $day) {
            $openMonths[substr($day, 0, 7)] = true;
        }
        $firstOpenMonth = min(array_keys($openMonths));

        $state = $this->readState();
        $through = $state['prunedThrough'];

        // Nur Tage nach prunedThrough prüfen (bis dahin sind alle bereinigt)
        foreach ($this->dayFilesAfter($through) as $day => $dayFile) {
            if ($day >= $limit || substr($day, 0, 7) >= $firstOpenMonth) {
                break;
            }
            $through = $day;
            $dayData = $this->readJson($dayFile);
            if ($dayData === null || !empty($dayData['termsPruned'])) {
                continue;
            }
            foreach ($dayData['audiences'] as &$areas) {
                foreach ($areas as &$stats) {
                    foreach (self::TERM_DIMENSIONS as $dimension) {
                        unset($stats[$dimension]);
                    }
                }
                unset($stats);
            }
            unset($areas);
            $dayData['termsPruned'] = true;
            $this->writeJson($dayFile, $dayData);
        }

        $this->saveState('prunedThrough', $through);
    }

    /**
     * Löscht eine verarbeitete Rohdatei oder verschiebt sie während der Aufbewahrungsdauer nach raw-archive/.
     */
    private function removeRawFile(string $file): void
    {
        if ($this->rawRetentionDays < 1) {
            @unlink($file);
            return;
        }

        $archive = $this->directory . '/' . self::RAW_ARCHIVE_DIRECTORY;
        if (!is_dir($archive) && !@mkdir($archive, 0775, true) && !is_dir($archive)) {
            throw new \RuntimeException('Cannot create statistics directory ' . $archive, 1793000006);
        }
        // Scheitert das Verschieben, bleibt die Datei in raw/ und wird im nächsten Lauf (ohne erneute Zählung,
        // siehe »sources«) noch einmal archiviert.
        if (!@rename($file, $archive . '/' . basename($file))) {
            throw new \RuntimeException('Cannot archive statistics file ' . $file, 1793000007);
        }
    }

    /**
     * Löscht archivierte Rohdateien, deren Stunde länger als die Aufbewahrungsdauer zurückliegt (ohne Aufbewahrung:
     * alle, z.B. nach dem Ende des Testbetriebs).
     */
    private function pruneRawArchive(\DateTimeImmutable $now): void
    {
        // Ohne Aufbewahrung unabhängig von der Stunde löschen, auch mit --include-current-hour archivierte Dateien
        $limit = $this->rawRetentionDays < 1 ? null : $now->setTimezone(StatisticsConfiguration::getTimezone())
            ->modify('-' . $this->rawRetentionDays . ' days')
            ->format('YmdH');

        foreach (glob($this->directory . '/' . self::RAW_ARCHIVE_DIRECTORY . '/*.ndjson') ?: [] as $file) {
            if (preg_match(self::RAW_FILE_PATTERN, basename($file), $matches) === 1
                && ($limit === null || $matches[1] . $matches[2] . $matches[3] . $matches[4] < $limit)
            ) {
                @unlink($file);
            }
        }
    }

    private function saveState(string $key, string $value): void
    {
        $state = $this->readState();
        if ($state[$key] !== $value) {
            $state[$key] = $value;
            $this->writeJson($this->getStateFile(), $state);
        }
    }

    /**
     * Tagesdateien nach einem Datum, aufsteigend.
     *
     * @return array<string, string> Tag => Datei
     */
    private function dayFilesAfter(string $day): array
    {
        $files = [];
        foreach (glob($this->directory . '/days/*.json') ?: [] as $file) {
            $fileDay = basename($file, '.json');
            if ($fileDay > $day) {
                $files[$fileDay] = $file;
            }
        }
        ksort($files);

        return $files;
    }

    private function getStateFile(): string
    {
        return $this->directory . '/state.json';
    }

    /**
     * Fortschritt der Nachbearbeitung: Bis cappedThrough sind alle Tage gekürzt, bis prunedThrough alle bereinigt.
     *
     * @return array{cappedThrough: string, prunedThrough: string}
     */
    private function readState(): array
    {
        $state = is_file($this->getStateFile()) ? json_decode((string)@file_get_contents($this->getStateFile()), true) : [];
        $state = is_array($state) ? $state : [];

        return [
            'cappedThrough' => is_string($state['cappedThrough'] ?? null) ? $state['cappedThrough'] : '',
            'prunedThrough' => is_string($state['prunedThrough'] ?? null) ? $state['prunedThrough'] : '',
        ];
    }

    /**
     * Benennt eine Rohdatei vor der Verarbeitung in eine eindeutige Generation um. Requests, die danach in
     * dieselbe Stunde schreiben, legen wieder eine neue Datei an, die ein späterer Lauf verarbeitet.
     * Bereits umbenannte Dateien (aus abgebrochenen Läufen) werden unverändert übernommen.
     */
    private function claimRawFile(string $file): string
    {
        if (str_contains(basename($file), '+')) {
            return $file;
        }

        $claimed = substr($file, 0, -strlen('.ndjson')) . '+' . dechex(time()) . bin2hex(random_bytes(4)) . '.ndjson';
        if (!@rename($file, $claimed)) {
            // Abbrechen statt still zu überspringen (z.B. fehlende Schreibrechte), damit der Befehl scheitert
            throw new \RuntimeException('Cannot claim statistics file ' . $file, 1793000005);
        }

        // Auf einen gerade laufenden Schreibzugriff warten (RawLogWriter schreibt unter LOCK_EX).
        $handle = @fopen($claimed, 'rb');
        if ($handle !== false) {
            flock($handle, LOCK_SH);
            fclose($handle);
        }

        return $claimed;
    }

    /**
     * Zeitpunkt, bis zu dem alle Stunden regulär (ohne --include-current-hour) verarbeitet werden: Tage und Monate
     * davor sind abgeschlossen.
     */
    private function settledUntil(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->setTimezone(StatisticsConfiguration::getTimezone())->modify('-' . self::GRACE_PERIOD . ' seconds');
    }

    /**
     * Tage, für die noch Rohdateien vorliegen (noch nicht fällig oder nicht verarbeitet).
     *
     * @return array<string, true>
     */
    private function findPendingDays(): array
    {
        $days = [];
        foreach (glob($this->directory . '/' . RawLogWriter::RAW_DIRECTORY . '/*.ndjson') ?: [] as $file) {
            if (preg_match(self::RAW_FILE_PATTERN, basename($file), $matches) === 1) {
                $days[sprintf('%s-%s-%s', $matches[1], $matches[2], $matches[3])] = true;
            }
        }

        return $days;
    }

    /**
     * @return array<string, array{day: string, hour: int}>
     */
    private function findRawFiles(\DateTimeImmutable $now, bool $includeCurrentHour): array
    {
        $timezone = StatisticsConfiguration::getTimezone();
        $files = [];

        foreach (glob($this->directory . '/' . RawLogWriter::RAW_DIRECTORY . '/*.ndjson') ?: [] as $file) {
            if (preg_match(self::RAW_FILE_PATTERN, basename($file), $matches) !== 1) {
                continue;
            }
            [, $year, $month, $day, $hour] = $matches;
            $hourStart = new \DateTimeImmutable(sprintf('%s-%s-%s %s:00:00', $year, $month, $day, $hour), $timezone);
            if (!$includeCurrentHour && $hourStart->getTimestamp() + 3600 + self::GRACE_PERIOD > $now->getTimestamp()) {
                continue;
            }
            $files[$file] = ['day' => sprintf('%s-%s-%s', $year, $month, $day), 'hour' => (int)$hour];
        }
        ksort($files);

        return $files;
    }

    private function createDay(string $day): array
    {
        return ['date' => $day, 'sources' => [], 'capped' => false, 'pow' => ['issued' => 0, 'solved' => 0], 'audiences' => []];
    }

    /**
     * Liest eine Tages- bzw. Monatsdatei; null nur, wenn sie fehlt. Eine unlesbare oder beschädigte Datei bricht
     * den Lauf ab, statt sie mit leeren Zählern zu überschreiben (die Rohdateien früherer Läufe sind gelöscht).
     */
    private function readJson(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }
        $json = @file_get_contents($file);
        $data = $json === false ? null : json_decode($json, true);
        if (!is_array($data)) {
            throw new \RuntimeException('Cannot read statistics file ' . $file, 1793000004);
        }
        $data['sources'] ??= [];
        $data['audiences'] ??= [];

        return $data;
    }

    /**
     * Schreibt atomar (temporäre Datei, dann rename), damit das Backend-Modul nie halbe Dateien liest.
     */
    private function writeJson(string $file, array $data): void
    {
        $directory = dirname($file);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Cannot create statistics directory ' . $directory, 1793000001);
        }

        $temporaryFile = $file . '.' . getmypid() . '.tmp';
        $json = json_encode($data, self::JSON_FLAGS);
        if ($json === false || file_put_contents($temporaryFile, $json) === false || !rename($temporaryFile, $file)) {
            @unlink($temporaryFile);
            throw new \RuntimeException('Cannot write statistics file ' . $file, 1793000002);
        }
    }
}
