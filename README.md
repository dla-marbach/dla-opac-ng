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
| `task test:php:record` | `subqueries/` | fehlende Anfragen beim Ausführen der PHPUnit-Tests, v.a. Unterabfragen der Partials (`dla:countFromSolr`, `dla:fromSolr`) |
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

## Instant Search

Die Trefferliste tauscht Treffer und Facetten ohne Neuladen der Seite aus: schon während der Eingabe im Suchfeld,
bei Facetten, Blättern, Sortierung und Trefferzahl pro Seite. Ohne Suchbegriff zeigt sie alle Datensätze. Ohne
JavaScript funktioniert die Suche wie gewohnt mit Seitenaufrufen.

- Solr: Trefferlisten verwenden den Request-Handler `/instant` (Relevanzranking, Wortanfänge, Synonyme und
  ausgeschlossene vertrauliche Datensätze sind dort fest eingestellt, siehe `config/solr/solrconfig.xml` in
  dla-opac-transform). TYPO3 übergibt den Text im Suchfeld unverändert als `q` (keine Feldsyntax, kein Maskieren);
  ausgewählte Namen und Werke (Filter `Normdatum`, `searchEntity_id_mv`) und die übrigen Suchfelder
  aus `queryFields` (z.B. Verknüpfungen der Detailansicht) kommen als `fq`, siehe
  `SolrServiceProvider::createQueryForArguments()`.
- [Resources/Public/JavaScript/instant-search.js](Resources/Public/JavaScript/instant-search.js) lädt zwei
  Fragmente der Seite mit dem Such-Plugin: Seitentyp `2026120401` (Trefferzahl und Trefferliste, ohne Facetten)
  und danach `2026120402` (Facetten und Relevante Namen und Werke, ohne Treffer), siehe
  [Configuration/TypoScript/setup.ts](Configuration/TypoScript/setup.ts).
- Ohne Proof-of-Work-Cookie antworten die Fragmente mit 403 und der Aufgabe als JSON; das JavaScript löst sie im
  Hintergrund und wiederholt die Anfrage. Bei Solr-Fehlern (503) lädt es die Seite normal. Schlägt das Nachladen
  während der Eingabe fehl, bleibt die bisherige Trefferliste stehen.
- Während des Nachladens trägt `#content-area` das Attribut `aria-busy="true"` (für Tests: darauf warten statt
  auf `networkidle`).
- Eine neue Suche behält die ausgewählten Facetten; „alle Filter zurücksetzen“ entfernt sie, das X im Suchfeld
  leert nur den Suchbegriff.
- Startseite des Katalogs (`mainPageUid`, z.B. `/katalog`, indexiert): Das Plugin DlaStart zeigt den Kopf mit
  Suchschlitz ohne Solr-Anfrage. Die redaktionellen Inhalte der Seite darunter (`settings.startContentSelector`,
  in Produktion DCEs in `section.content-index`) übernimmt das JavaScript in den Startzustand neben die Facetten,
  die erst per Fragment geladen werden (keine Facettenlinks im HTML für Suchmaschinen). Beim Suchen wechselt die
  Seite ohne Neuladen auf die Trefferliste (`indexPageUid`, per History API), ohne Suchbegriff und Filter wieder
  zurück; Titel, Brotkrümelnavigation und Sprachumschalter folgen. Links auf die Startseite mit Suchparametern
  leiten mit 301 auf die Trefferliste weiter, die Trefferliste ohne Parameter mit 302 auf die Startseite.
  Lokal enthält die Seite `Katalog` zwei HTML-Inhaltselemente in Spalte 1 als Ersatz für die DCEs, dazu englische
  Übersetzungen der Katalogseiten unter `/en/catalogue` (wie im Produktivsystem).
- Der Kopf bleibt wie bisher (Merkliste und Feedback oben; unter dem Suchschlitz erweiterte Suche,
  Bestandsübersicht, Hilfe & Auskunft), nur die Vorfilter über dem Suchfeld entfallen (Einschränkungen über die
  Facetten). Die erweiterte Suche ist ein Panel unter dem Kopf, ihre Felder (`settings.extendedSearch`) wirken als
  Filter.
- Die Werkzeugzeile (Trefferzahl, Filter-Chips, Sortierung, Download) steht über den Treffern in der linken Spalte,
  damit die Facetten wie auf der Startseite oben beginnen und beim Wechsel nicht springen. Sortierung und Download
  sind Kästen wie „merken“ in der Trefferliste; die Sortierung öffnet ihre Optionen als Links (`details`, ohne
  JavaScript bedienbar).
- Wortergänzung im Suchschlitz (Ghost Text, Versuch): Ein grauer Text ergänzt das letzte Wort, Tab oder Pfeil
  rechts übernimmt ihn, Escape blendet ihn aus
  ([search-completion.js](Resources/Public/JavaScript/search-completion.js)). Die Vorschläge kommen aus dem
  Solr-Wörterbuch `text` (häufige Wörter und Wortfolgen aus `display`) über `/?tx_dlaopacng_completion=<Text>`
  ([Classes/Ajax/Completion.php](Classes/Ajax/Completion.php)).
- Der Suchschlitz bietet keine Vorschlagsliste. Namen und Werke bietet „Tipp: Relevante
  Namen & Werke“ über der Trefferliste an: zwei Spalten Namen (Personen und Körperschaften) und Werke, die häufigsten
  im Trefferset (versteckte Facetten mit Präfix PE, KS, AK auf `searchEntity_id_mv`). Je Spalte zwei Karten (mobil
  eine), „mehr zeigen“ blendet bis zu zehn ein. Der Titel führt zur Detailseite, „Nach dieser Person filtern“ usw.
  setzt wie eine Facette den Filter `Normdatum` (Filter-Chip), der Suchbegriff bleibt. Alte Links mit `searchEntity_id_mv:ID` im
  Suchtext leiten mit 301 auf diesen Filter weiter.
- Statt Blättern hängt „Mehr laden“ die nächste Seite an die Trefferliste an (bis `maxResultWindow`). Zurück aus
  der Detailansicht oder nach Neuladen stellt das JavaScript die geladene Länge und die Scrollposition wieder her
  (History-State). Ohne JavaScript bleibt das Blättern.
- Auf schmalen Bildschirmen (bis 640 px) öffnet „Filter“ in der Werkzeugzeile die Facetten als Seitenleiste von
  rechts (schließen mit ×, Escape, Klick daneben oder „N Treffer anzeigen“). Im Startzustand stehen die Facetten
  weiter unter den redaktionellen Inhalten.
- Seitentitel: Suchbegriff und Filter (Texte der Filter-Chips) bzw. Titel des Datensatzes statt des Titels der Seite,
  z.B. „Katalog: kafka · Medientyp: Gedrucktes - DLA Marbach“ (Übersetzung `search.pageTitle`), gekürzt nach 100 bzw. 80 Zeichen; den Namen der Website
  ergänzt TYPO3 wie auf allen Seiten. Ohne Trefferzahl, damit Lesezeichen und Verlauf ruhig bleiben. Gesetzt über
  einen PageTitleProvider (`config.pageTitleProviders.dlaOpacNg`, [PageTitleViewHelper](Classes/ViewHelpers/PageTitleViewHelper.php));
  die Instant Search übernimmt den Titel aus dem Fragment der Trefferliste.
- Zahlen formatiert das JavaScript in der Sprache der Seite (`data-instant-locale` aus dem XLIFF-Schlüssel
  `search.locale`), weil das Site-Package auch auf englischen Seiten `<html lang="de">` ausgibt.

## Tests

### Playwright

End-to-End-Tests aus dem Submodul [dla-opac-tests](dla-opac-tests) gegen die laufende Instanz:

```
task test -- "katalog/"                                      # alle Tests für den Katalog
task test -- -g "robots"                                     # einzelner Test
BASE_URL=https://www.dla-marbach.de task test -- -g "robots" # Vergleich mit dem Produktivsystem
```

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
  * Reiter Plugins: "DlaStart" auswählen (Startzustand der Instant Search, siehe [Instant Search](#instant-search))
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

### Plugins als Inhaltselemente (Upgrade-Wizard)

TYPO3 v14 kennt das Inhaltselement "Plugin" (CType `list` mit `list_type`) nicht mehr. Die vier Plugins der Extension
(`find_find`, `dlaopacng_dlastart`, `dlaopacng_dlacollection`, `dlaopacng_dlaclassification`) sind deshalb in allen
TYPO3-Versionen eigene Inhaltselemente (CType = Plugin-Signatur). Vorhandene Inhaltselemente und die Berechtigungen der
Backend-Benutzergruppen stellt ein Upgrade-Wizard um:

```
vendor/bin/typo3 upgrade:run dlaOpacNg_pluginListTypeToCType
```

* Unter TYPO3 v12 und v13 werden noch nicht umgestellte Inhaltselemente weiterhin ausgegeben; der Wizard kann also
  nach dem Update der Extension in Ruhe ausgeführt werden. Im Backend lassen sich solche Elemente erst nach der
  Umstellung wieder sinnvoll bearbeiten.
* **Vor dem Upgrade auf TYPO3 v14 muss der Wizard gelaufen sein** (spätestens unter v14 vor der Datenbankanalyse, die
  das Feld `list_type` entfernt).
* Im HTML ändert sich dadurch nur die Klasse des umgebenden Elements von `frame-type-list` in
  `frame-type-<Plugin-Signatur>`. Eigenes TypoScript, das `tt_content.list.20.find_find` verwendet, muss auf
  `tt_content.find_find.20` umgestellt werden.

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
