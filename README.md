# dla-opac-ng

TYPO3-Extension für den Katalog des Deutschen Literaturarchivs Marbach https://www.dla-marbach.de/katalog

Das integrierte Such-Plugin basiert auf subugoe/typo3-find (siehe [Herkunft und Credits](#herkunft-und-credits)).

Unterstützt werden TYPO3 12.4, 13.4 und 14.3 (siehe [TYPO3-Versionen](#typo3-versionen)); das Produktivsystem läuft mit
TYPO3 12.4.

## Installation

Die Entwicklungsumgebung (Ubuntu 24.04) wird mit [Task](https://taskfile.dev) eingerichtet ([Taskfile.yml](Taskfile.yml)):
PHP 8.3, Composer, Apache (mit PHP-FPM) und MariaDB (wie im Produktivsystem 11.8, sonst die Version der
Distribution) werden per `apt` installiert, eine bereits auf Port 3306 laufende Datenbank wird verwendet.
In einem Codespace und lokal im Devcontainer (VS Code mit Docker, „Reopen in Container“) geschieht das automatisch
([.devcontainer/startup.sh](.devcontainer/startup.sh)), sonst mit:

```
task install
```

| Task | |
|---|---|
| `task install` | PHP/Composer/Apache/MariaDB installieren (falls nötig), TYPO3 in `t3example/` aufsetzen, Extension einbinden und starten; andere TYPO3-Version als 12 mit `task install TYPO3_VERSION=13` bzw. `TYPO3_VERSION=14` |
| `task start` / `task stop` | MariaDB, Solr-Mock-Server, PHP-FPM und Apache starten bzw. Solr-Mock-Server, PHP-FPM und Apache stoppen (MariaDB läuft weiter); im Codespace und Devcontainer startet `task start` automatisch |
| `task cache` | TYPO3-Cache leeren, nötig nach Änderungen z.B. an TypoScript, `Configuration/Services.yaml` oder `ext_localconf.php` |
| `task reinstall` | TYPO3-Instanz und Datenbank löschen und neu aufsetzen, z.B. `task reinstall TYPO3_VERSION=14` für eine andere TYPO3-Version |

Die Extension ist per Composer-Path-Repository eingebunden (`t3example/packages/dla-dla_opac_ng` ist ein Symlink auf
dieses Repository), Änderungen am Code wirken also direkt. Konfiguration: [.devfiles/apache.conf](.devfiles/apache.conf),
[.devfiles/php-fpm.conf](.devfiles/php-fpm.conf) und Umgebungsvariablen in [.devfiles/.env](.devfiles/.env)
(werden mit `task start` übernommen). Logs: `/tmp/typo3-apache-error.log`, `/tmp/typo3-php-error.log`,
`t3example/var/log/` und `/tmp/solr-mock.log`.

Für den Copilot-Agent richtet [.github/workflows/copilot-setup-steps.yml](.github/workflows/copilot-setup-steps.yml)
dieselbe Umgebung ein.

Anweisungen für KI-Agenten stehen in [AGENTS.md](AGENTS.md).

## GUIs

Katalog: [http://127.0.0.1/katalog](http://127.0.0.1/katalog)
* Die Seite enthält zwei HTML-Inhaltselemente als Ersatz für die DCEs des Produktivsystems, englische Übersetzungen
  der Katalogseiten liegen unter http://127.0.0.1/en/catalogue
* Trefferliste: http://127.0.0.1/find
* Bestandsübersicht: http://127.0.0.1/bestandsuebersicht
* Thematischer Sucheinstieg: http://127.0.0.1/systematik

TYPO3 Backend: [http://127.0.0.1/typo3](http://127.0.0.1/typo3)
* admin
* Dla1337!

## Solr

Alle Solr-Zugriffe (Such-Plugin, ViewHelper, Ajax-Endpunkte) laufen über
[Classes/Service/SolrConnection.php](Classes/Service/SolrConnection.php) und werden ausschließlich über
Umgebungsvariablen konfiguriert:

| Variable | Beispiel | |
|---|---|---|
| `SOLR_HOST` | `http://127.0.0.1:8984/solr/` | Basis-URL inkl. Solr-Kontext |
| `SOLR_CORE` | `internformat` | Name des Cores |
| `SOLR_TIMEOUT` | `10` | optional, Timeout in Sekunden (Standard: 10) |

Trefferlisten verwenden den Request-Handler `/instant` aus `config/solr/configset/solrconfig.xml` in dla-opac-transform;
die Solr-Konfiguration muss vor einer neuen Version dieser Extension eingespielt sein.

Die Facetten der Katalog-Startseite (Fragment ohne Suche und Filter) werden je Sprache eine Stunde
zwischengespeichert (Cache `dla_opac_ng_fragments`, Gruppe `pages`). Nach einem neuen Solr-Index sofort
aktualisieren: `vendor/bin/typo3 cache:flush --group pages`.

### Solr-Mock-Server

In der Entwicklungsumgebung und in den PHPUnit-Tests wird statt eines echten Solr der Solr-Mock-Server
[Tests/Fixtures/Solr/MockSolrServer.php](Tests/Fixtures/Solr/MockSolrServer.php) abgefragt. Er beantwortet Anfragen
aus aufgezeichneten, echten Solr-Antworten (Cassetten) in [Tests/Fixtures/Solr/cassettes](Tests/Fixtures/Solr/cassettes),
die dauerhaft im Repository liegen. So funktionieren Instanz und Tests auch ohne Solr-Zugriff (z.B. für Copilot
und Claude), allerdings nur für bereits aufgezeichnete Anfragen. Unbekannte Anfragen beantwortet er mit HTTP 404
und protokolliert sie in `Tests/Fixtures/Solr/missing-requests.log`.

Die TYPO3-Instanz nutzt den Mock-Server auf Port 8984 (`task start`). Ist der
[echte Solr erreichbar](#zugriff-auf-den-echten-solr), reicht er alle Anfragen unverändert dorthin durch
(Antwort-Header `X-Solr-Mock: proxy`), ohne dass umgeschaltet werden muss. Die PHPUnit-Tests starten einen eigenen
Mock-Server.

### Cassetten aufnehmen

Neue Cassetten lassen sich nur mit [Zugriff auf den echten Solr](#zugriff-auf-den-echten-solr) aufnehmen;
anschließend die neuen Dateien committen.

| Befehl | Ablage in `cassettes/` | Inhalt |
|---|---|---|
| `php Tests/Fixtures/Solr/recorder.php [szenario ...]` | `*.json` | Szenarien (Pfad + Query-Parameter) aus [recorder.php](Tests/Fixtures/Solr/recorder.php), ohne Argumente alle; ohne Tunnel mit vorangestelltem `SOLR_RECORD_BASE=http://<solr-host>:8983` |
| `task test:php:record` | `subqueries/` | fehlende Anfragen beim Ausführen der PHPUnit-Tests, v.a. Unterabfragen der Partials (`dla:countFromSolr`, `dla:searchLink`, `dla:fromSolr`) |
| `task solr:record` | `typo3/` | fehlende Anfragen der TYPO3-Instanz beim Aufruf im Browser bzw. mit Playwright; danach mit `task solr:stop solr:start` zurückwechseln |

Hinweise:

* Der Anfang der Datumsfacette in den Trefferlisten hängt vom aktuellen Jahr ab (`NOW/YEAR-…YEARS`): Nach dem
  Jahreswechsel die Cassetten in `typo3/` neu aufnehmen.
* Nach Änderungen an den `queryFields` in [Configuration/TypoScript/setup.ts](Configuration/TypoScript/setup.ts) den
  Ordner `subqueries/` vorher löschen, damit keine veralteten Cassetten zurückbleiben.

### Zugriff auf den echten Solr

Der Solr-Server ist nur im DLA-Netz bzw. per VPN erreichbar; `<solr-host>` steht im Folgenden für seine Adresse.
Mock-Server und `task test:php:record` fragen den echten Solr unter `SOLR_UPSTREAM` ab (Standard:
`http://127.0.0.1:8983`, also ein Tunnel auf Port 8983).

**Codespace:** Der Tunnel wird vom lokalen PC aus (mit aktiver VPN-Verbindung) per GitHub CLI
[gh](https://cli.github.com) in den Codespace aufgebaut und endet dort auf `127.0.0.1:8983`:

```
gh codespace ssh -- -N -o ExitOnForwardFailure=yes -o ServerAliveInterval=30 -o ServerAliveCountMax=3 -R 127.0.0.1:8983:<solr-host>:8983
```

**Lokaler Devcontainer:** Der Container nutzt die VPN-Verbindung des Rechners, ein Tunnel ist nicht nötig. Die
Adresse in der nicht versionierten Datei `.devfiles/.env.local` eintragen und den Mock-Server neu starten:

```
echo 'SOLR_UPSTREAM=http://<solr-host>:8983' > .devfiles/.env.local
task solr:stop solr:start
```

Einmalig für einen Aufruf geht auch `task solr:start SOLR_UPSTREAM=…` (hat Vorrang vor `.devfiles/.env.local`).

## Nutzungsstatistik

Die Extension erfasst eine datensparsame Nutzungsstatistik des Katalogs (keine IP-Adressen, User-Agents, Cookies
oder URLs) und zeigt sie im Backend-Modul **Web > Katalog-Statistik** an. Die Erfassung schreibt Rohdaten nach
`var/opac-stats/raw/`, der Befehl `dla_opac_ng:stats:aggregate` fasst sie zu Tages- und Monatsdateien zusammen.
Was erfasst wird, beschreiben [StatisticsCollector](Classes/Statistics/StatisticsCollector.php) und
[StatisticsMiddleware](Classes/Middleware/StatisticsMiddleware.php).

### Einrichtung

Umgebungsvariablen (z.B. in der `.env` der TYPO3-Instanz, wie `opacPowEnabled`):

| Variable | Standard | |
|---|---|---|
| `opacStatsEnabled` | – | Erfassung einschalten (`1`). Ohne diese Variable wird nichts erfasst; vorhandene Daten bleiben im Backend-Modul sichtbar. |
| `opacStatsPath` | `var/opac-stats` der Instanz | optional, anderes Verzeichnis, z.B. gemeinsam für mehrere Webserver; nicht im Webroot |
| `opacStatsTermsMinCount` | `5` | optional, Mindesthäufigkeit von Suchbegriffen im Backend-Modul und in den Monatsdateien |
| `opacStatsTermsRetentionDays` | `90` | optional, Aufbewahrung der Suchbegriffe in den Tagesdateien (Tage, frühestens bis Monatsende) |
| `opacStatsRawRetentionDays` | `0` | optional, verarbeitete Rohdateien so viele Tage in `raw-archive/` aufbewahren (z.B. `180` im Testbetrieb); `0` löscht sie sofort und leert ein vorhandenes Archiv |

Die Zugriffsarten im Backend-Modul ergeben sich aus den Netzbereichen der Proof-of-Work-Whitelist: Mitarbeiter/-innen
aus `staffRanges`, Benutzer aus `campusRanges` und `sandboxRanges` (ohne `staffRanges`), alle übrigen sind extern.

Suchen während der Eingabe (Instant Search) zählen ohne Zwischenstände wie „goet“ vor „goethe“: Die Aggregation
verwirft eine solche Suche, wenn in den nächsten 50 Zeilen derselben Rohdatei eine Suche mit denselben Merkmalen
folgt, die ihren Suchbegriff fortsetzt (Näherung, siehe `TYPING_WINDOW` in
[StatisticsAggregator](Classes/Statistics/StatisticsAggregator.php)). Das gilt nur für Suchen allein im
Hauptsuchfeld; von weiteren Suchfeldern speichert die Statistik nur die Namen, deren Tipp-Suchen zählen weiter einzeln.
Die Anzahl der verworfenen Suchen steht im JSON-Export unter `typingSuperseded`.

Aggregation alle 15 Minuten ausführen, z.B. per Crontab des Webserver-Benutzers oder als Scheduler-Task „Execute
console commands“. Bei mehreren Webservern nur auf einem Knoten, alle schreiben in ein gemeinsames `opacStatsPath`.
Bei 3 Mio. erfassten Aufrufen pro Tag braucht ein Lauf etwa 1 s und bis zu 100 MB Speicher (`memory_limit` der CLI).

```
*/15 * * * * cd /pfad/zur/instanz && vendor/bin/typo3 dla_opac_ng:stats:aggregate --quiet
```

Außerdem:

* Redaktionsgruppen das Modul „Katalog-Statistik“ freigeben (Zugriffsrechte > Module).
* Nach dem Update den TYPO3-Cache leeren.
* Einen Hinweis auf die anonyme Nutzungsstatistik in die Datenschutzerklärung aufnehmen.

### Lokal testen

In [.devfiles/.env](.devfiles/.env) ist `opacStatsEnabled=1` gesetzt. Nach einigen Aufrufen im Katalog auch die
laufende Stunde zusammenfassen, danach zeigt das Backend-Modul die Daten:

```
t3example/vendor/bin/typo3 dla_opac_ng:stats:aggregate --include-current-hour
```

## Tests

### Playwright

End-to-End-Tests aus dem Submodul [dla-opac-tests](dla-opac-tests) gegen die laufende Instanz:

```
task test -- "katalog/"                                      # alle Tests für den Katalog
task test -- -g "robots"                                     # einzelner Test
BASE_URL=https://www.dla-marbach.de task test -- -g "robots" # Vergleich mit dem Produktivsystem
```

Die Instant Search lädt Treffer und Facetten per JavaScript nach; währenddessen trägt `#content-area` das Attribut
`aria-busy="true"`. Tests warten darauf statt auf `networkidle`.

### PHPUnit

Die PHPUnit-Tests (`Tests/Unit`, Tests des Such-Plugins in `Tests/Find/Unit`) brauchen weder TYPO3-Instanz noch
Datenbank oder Solr-Tunnel. Sie laufen mit lokalem PHP gegen den [Solr-Mock-Server](#solr-mock-server), wie in der
CI ([.github/workflows/phpunit.yml](.github/workflows/phpunit.yml)):

```
task test:php
task test:php -- --filter MediaPlayer   # einzelne Tests
task test:php TYPO3_VERSION=14          # mit einer anderen TYPO3-Version als 12 (installiert vendor/ neu)
```

Die CI führt die Tests mit allen unterstützten TYPO3-Versionen jeweils unter PHP 8.3 und 8.4 aus.

[Tests/Unit/Partials](Tests/Unit/Partials) rendert einzelne Fluid-Partials aus
[Resources/Private/Partials](Resources/Private/Partials) und prüft das erzeugte HTML:

* [Tests/Support/FluidPartialTestCase.php](Tests/Support/FluidPartialTestCase.php) baut einen minimalen
  Fluid-`RenderingContext` ohne TYPO3-Bootstrap. `f:translate` (immer Default-Sprache, direkt aus den XLIFF-Dateien)
  und `f:link.action` (Platzhalter-Link `#test-link`) sind dafür durch Test-Varianten in
  [Tests/Support/FluidViewHelperOverrides](Tests/Support/FluidViewHelperOverrides) ersetzt. Tests schlagen fehl,
  wenn eine Solr-Anfrage ohne Cassette ankommt (sonst würde z.B. `dla:countFromSolr` still `0` anzeigen).
  Mit TYPO3 v14 prüft Fluid dabei wie im Betrieb die Typen der ViewHelper-Argumente strikt.
* [Tests/Support/SolrFixture.php](Tests/Support/SolrFixture.php) liefert echte Solarium-Dokumente bzw.
  Trefferlisten aus den Cassetten (`detail-*.json`, `resultlist-*.json`), die echte TypoScript-Konfiguration
  (`SolrFixture::settings()`, u.a. `queryFields`) und setzt `SOLR_HOST`/`SOLR_CORE` auf den Mock-Server.
* `dla:collection` (Bestandsbaum aus der Datenbank) wird durch `FakeCollectionService` ersetzt, Testdaten über
  `FakeCollectionService::$parents`.

## Datenbankdump für TYPO3-Grundkonfiguration

Bei der Installation (task install) wird ein Datenbank-Dump [.devfiles/init.sql](.devfiles/init.sql) eingespielt. Der Dump
stammt aus TYPO3 v12; `task install` passt die Tabellen anschließend an die installierte TYPO3-Version an
([.devfiles/update-schema.php](.devfiles/update-schema.php)) und führt die Upgrade-Wizards aus (`typo3 upgrade:run`).
Für eine TYPO3-Version, bei der das nicht mehr genügt, muss der Dump manuell neu erstellt werden.

### TYPO3-Grundkonfiguration ohne Datenbankdump

1. Menü Maintenance / Analyze Database Structure: Alle Vorschläge übernehmen (ggf. mehrmals)

2. Menü Page: Neue Seite auf DLA OPAC ziehen und `Start` nennen

  * Start anklicken und "Create new content" auswählen
  * Menu > Sitemap auswählen
  * Speichern
  * Kontextmenü im Seitenbaum für diese Seite aufrufen und Enable auswählen

3. Menü Page: Neue Seite auf Start ziehen und `Katalog` nennen

  * Katalog anklicken und "Create new content" auswählen
  * Reiter Plugins: "DlaStart" auswählen (Startseite des Katalogs mit Suchschlitz; die Facetten lädt das JavaScript nach)
  * Speichern
  * Kontextmenü im Seitenbaum für diese Seite aufrufen und Enable auswählen

4. Menü Page: Neue Unterseite von Katalog und `Find` nennen

  * find anklicken und "Create new content" auswählen
  * Reiter Plugins: "TYPO3 Find" auswählen
  * Speichern
  * Edit page properties > URL Segment /katalog entfernen
  * Kontextmenü im Seitenbaum für diese Seite aufrufen und Enable auswählen

5. Menü Page: Neue Unterseite von Katalog und `Bestandsübersicht` nennen

  * Bestandsuebersicht anklicken und "Create new content" auswählen
  * Reiter Plugins: "DlaCollection" auswählen
  * Speichern
  * Edit page properties > URL Segment /katalog entfernen
  * Kontextmenü im Seitenbaum für diese Seite aufrufen und Enable auswählen

6. Menü Page: Neue Unterseite von Katalog und `Systematik` nennen

  * Systematik anklicken und "Create new content" auswählen
  * Reiter Plugins: "DlaClassification" auswählen
  * Speichern
  * Edit page properties > URL Segment /katalog entfernen
  * Kontextmenü im Seitenbaum für diese Seite aufrufen und Enable auswählen

7. Menü Page: Neuen Ordner unterhalb von Katalog und `Daten` nennen

  * Kontextmenü im Seitenbaum für diese Seite aufrufen und Enable auswählen

8. Menü Typoscript für Seite `Start`

  * Oben im Pulldown "Edit Typoscript Record" aufrufen
  * Create a root TypoScript record
  * Edit the whole Typoscript record
  * Reiter Advanced Options / Include TypoScript sets auswählen: Alle Fluid Items und "Find configuration for DLA Catalog (dla_opac_ng)"
  * Reiter General im Bereich Setup einfügen:

    `site.min.css` ist eine Kopie des Stylesheets der Website (Site-Package, nicht in diesem Repository), damit
    die lokale Instanz wie die Produktion aussieht; bei Änderungen an der Website von dort aktualisieren.

    ```
    page.5 > // Flux-Renderer überschreiben, sonst Ausgabe doppelt
    page = PAGE
    page {
      typeNum = 0
      includeCSS.site = EXT:dla_opac_ng/Resources/Public/CSS/site.min.css
      10 = FLUIDTEMPLATE
      10 {
        file = EXT:dla_opac_ng/Resources/Private/Templates/Page/Start.html
        section = Main
        layoutRootPaths.10 = EXT:dla_opac_ng/Resources/Private/Layouts/
        partialRootPaths.10 = EXT:dla_opac_ng/Resources/Private/Partials/
      }
    }
    ```

9. Menü Typoscript für Seite `Katalog`

  * Create an additional TypoScript record
  * Edit the whole Typoscript record
  * Reiter Advanced Options / Include TypoScript sets auswählen: Alle Fluid Items und "Find configuration for DLA Catalog (dla_opac_ng)"
  * Reiter General im Bereich Setup einfügen:

    ```
    plugin.tx_find.settings.mainPageUid = 2
    plugin.tx_find.settings.indexPageUid = 3
    plugin.tx_find.settings.collectionUid = 4
    plugin.tx_find.settings.helpUid = 1
    plugin.tx_find.settings.orderlink = https://www.dla-marbach.de/cgi-bin/aDISCGI/kallias_prod/lib/ng-ausleihe.html?test=test

    # Browser-Zurück ermöglichen
    config.additionalHeaders {
        20.header = Cache-control: private, must-revalidate
    }
    ```

10. Menü Typoscript für Seite `find`

  * Create an additional TypoScript record
  * Setup auswählen und einfügen:

    ```
    # Trefferliste noindex,nofollow; Detailseite nur nofollow
    page.meta.robots = noindex, nofollow
    page.meta.robots.replace = 1
    [traverse(request.getQueryParams(), 'tx_find_find/action') == 'detail']
      page.meta.robots = nofollow
      page.meta.robots.replace = 1
    [END]

    # Links rel="canonical" und rel="alternate" deaktivieren
    config.disableCanonical = 1
    config.disableHrefLang = 1
    ```

### Datenbankdump erstellen

1. TYPO3 Backoffice > Maintenance > Clear Persistent Database Tables (dabei "be_sessions" zuletzt)

2. init.sql ersetzen:

```
task db:export
```

## TYPO3-Versionen

Die Extension läuft mit TYPO3 12.4, 13.4 und 14.3. Entwickelt und getestet wird mit PHP 8.3, die CI prüft zusätzlich
PHP 8.4. TYPO3 14.3 setzt PHP 8.3 voraus, weil erst `fluidtypo3/vhs` 8 TYPO3 v14 unterstützt. Entwicklungsinstanz und
PHPUnit-Tests verwenden ohne weitere Angabe TYPO3 12, mit `TYPO3_VERSION=13` bzw. `TYPO3_VERSION=14` eine andere
Version (siehe [Installation](#installation) und [PHPUnit](#phpunit)).

## Herkunft und Credits

Das Such-Plugin (Code unter [Classes/Find](Classes/Find), [Tests/Find](Tests/Find),
[Configuration/TypoScript/Find](Configuration/TypoScript/Find) sowie Teile von `Resources/`) basiert auf der
TYPO3-Extension [subugoe/typo3-find](https://github.com/subugoe/typo3-find) von Sven-S. Porst, Ingo Pfennigstorf
und weiteren Beitragenden der Niedersächsischen Staats- und Universitätsbibliothek Göttingen (SUB Göttingen).
Sie wurde als Fork [dla-marbach/typo3-find](https://github.com/dla-marbach/typo3-find) von effective WEBWORK
und Open Culture Consulting für den Katalog des DLA Marbach weiterentwickelt und mit vollständiger
Git-Historie in dieses Repository übernommen (`git log -- Classes/Find`).

Der übernommene Code steht unter der GNU General Public License, Version 2 oder später
([LICENSES/find-GPL-2.0-or-later.txt](LICENSES/find-GPL-2.0-or-later.txt)); die Extension insgesamt steht unter
der GNU General Public License, Version 3 oder später ([LICENSE](LICENSE)).
