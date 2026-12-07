/**
 * Instant Search für den Katalog.
 *
 * Kopf (alle Seiten mit dem Suchformular, Partials/Form/Form.html):
 *   - Suchschlitz als einfaches Textfeld; Namen und Werke bietet "Tipp: Relevante Namen & Werke" in der
 *     Trefferliste an (Suche über die ID als Filter-Chip, Partials/Display/List/FeaturedNormdata.html).
 *   - Erweiterte Suche: Felder (q[author] usw.) wirken als Filter und erscheinen als Chips in der Werkzeugzeile;
 *     auf der Trefferliste sofort, auf anderen Seiten mit Enter bzw. beim Absenden des Suchformulars.
 *   - Linktexte redaktioneller Einstiege (tx_find_find[q][raw]) werden als Bezeichnung des Filter-Chips gemerkt.
 *   - Pfeil hoch/runter im Suchschlitz scrollen die Seite, wenn der Cursor schon am Anfang bzw. Ende steht (dort
 *     bewirkt die Taste im einzeiligen Feld nichts; sonst springt der Cursor wie gewohnt).
 *
 * Trefferliste (#content-area mit dem Attribut data-instant-search, Templates/Search/Index.html, samt
 * Werkzeugzeile data-instant-target="toolbar"; Startseite des Katalogs siehe unten):
 *   Statt die ganze Seite neu zu laden, werden Trefferliste und Facetten über zwei Fragment-Seitentypen
 *   nachgeladen (siehe Configuration/TypoScript/setup.ts, tx_find_instant_results und tx_find_instant_facets):
 *     1. Treffer (schnell, Solr zählt keine Facetten): Werkzeugzeile, Trefferspalte
 *     2. Facetten und Relevante Namen und Werke (rows=0)
 *   Die URL im Browser wird per History API mitgeführt, Zurück/Vor lädt die jeweilige Suche.
 *   Abgefangen werden:
 *     - Links in Treffer- und Facettenspalte und in der Werkzeugzeile, die auf die Trefferliste dieser Seite führen
 *     - Sortierung und Trefferzahl pro Seite (über dlaNavigate in dla-opac-ng.js)
 *     - das Suchformular: Absenden, Eingabe (verzögert), Leeren
 *   Mehr laden hängt die folgenden Seiten an (der Pager bleibt ohne JavaScript). Wie viele Seiten geladen sind und
 *   die Scrollposition stehen im History-Eintrag, damit die Position beim Zurückkehren (z.B. von einer
 *   Detailseite) wiederhergestellt wird.
 *   Beim Tippen rückt der Katalogkopf an den oberen Rand, damit möglichst viele Treffer sichtbar sind.
 *
 * Startseite des Katalogs (Templates/Start/Start.html, Plugin DlaStart, z.B. /katalog; indexiert):
 *   Startzustand ohne Suche und Filter: die redaktionellen Inhalte der Seite (data-instant-start-content) neben den
 *   nachgeladenen Facetten (Fragment, keine Facettenlinks im HTML für Suchmaschinen). Beim Suchen wechselt die
 *   Seite ohne Neuladen auf die Trefferliste (data-instant-list-url, per History API), ohne Suche und Filter wieder
 *   zurück. Titel, Brotkrümelnavigation und Sprachumschalter folgen dem Zustand. Auf der Trefferliste selbst führt
 *   das Aufheben aller Filter auf die Startseite (data-instant-start-url). Ausdrückliches Absenden ohne Suchbegriff
 *   und Filter (Lupe, Enter) zeigt dagegen die Trefferliste aller Datensätze (z.B. für den Download).
 *
 * Detailseite (Templates/Search/Detail.html, Platzhalter data-detail-context):
 *   Beim Klick auf einen Treffer werden die Trefferliste (URL) und die Position des Treffers im sessionStorage
 *   übergeben und auf der Detailseite in deren History-Eintrag übernommen (auch für Neuladen und Zurück/Vor). Die
 *   Leiste mit "Zurück zur Ergebnisliste", Position, vorigem und nächstem Treffer, Suchbegriff und Filtern kommt
 *   als Fragment (Seitentyp 2026120403) mit der Suche als tx_find_find[underlyingQuery]; die Detailseite selbst ist
 *   eine normale Seite ohne Suchparameter. "Zurück zur Ergebnisliste" geht im Verlauf so viele Schritte zurück, wie
 *   seit der Trefferliste geblättert wurde: Nachgeladene Treffer und Scrollposition bleiben erhalten. Suchschlitz
 *   und erweiterte Suche zeigen die Suche der Trefferliste, eine neue Suche behält ihre Filter wie dort.
 *
 * Proof of Work: Ohne gültiges Cookie antwortet ProofOfWorkMiddleware auf Fragmente mit 403 und der Aufgabe als
 * JSON. Sie wird im Hintergrund gelöst, danach wird die Anfrage wiederholt.
 * Bei anderen Fehlern (z.B. Solr nicht erreichbar) wird die Seite normal geladen.
 */
(function ($) {
    'use strict';

    // Seitentypen der Fragmente, siehe setup.ts und Classes/Middleware/InstantFragmentMiddleware.php
    var RESULTS_TYPE = '2026120401';
    var FACETS_TYPE = '2026120402';
    var DETAIL_TYPE = '2026120403';
    var PREFIX = 'tx_find_find';
    var TYPING_DELAY = 300;
    var EXTENDED_DELAY = 400;
    // Scrollweite je Pfeiltaste wie in Chrome
    var ARROW_SCROLL = 40;
    // sessionStorage: Linktext eines redaktionellen Einstiegs zur Abfrage q[raw]
    var RAW_LABEL_KEY = 'dla-instant-raw:';
    // Textfeld des Suchschlitzes
    var TEXT_INPUT = '.searchForm .inputType-text';
    // sessionStorage: Suchkontext für die nächste Detailseite (Klick auf einen Treffer, Blättern)
    var DETAIL_NAV_KEY = 'dla-detail-nav';

    var area = null;
    // Pfad der Trefferliste (auf der Startseite eine andere Seite als die aktuelle)
    var listPath = null;
    // Startseite des Katalogs (URL) und ob sie die aktuelle Seite ist
    var startUrl = null;
    var startDocument = false;
    // redaktionelle Inhalte der Startseite, Facetten des Startzustands (Fragment), Titel usw. je Zustand
    var startContent = null;
    var startFacets = null;
    var chrome = null;
    var controller = null;
    var moreController = null;
    // zuletzt angezeigte Trefferliste (siehe urlKey) und ihre URL (Grundlage für Mehr laden)
    var shownKey = null;
    var shownUrl = null;
    // Ziel eines laufenden Ladevorgangs: Grundlage für weitere Änderungen, bevor die URL umgestellt ist
    var pendingUrl = null;
    var pendingOptions = null;
    // Trefferzahl der angezeigten Liste
    var shownNumfound = null;
    // Seitentitel: Teil vor und nach dem Titel der Seite (Name der Website, siehe initTitle) und Titel der Liste
    var titleFrame = null;
    var shownTitle = '';
    var typingTimer = null;
    // Während einer Eingabe nur einen History-Eintrag anlegen, danach ersetzen (je Eingabefeld)
    var typingPushed = false;
    var typingSource = null;
    // Facetten passen nicht zur angezeigten Trefferliste (Fehler beim Nachladen während der Eingabe)
    var facetsStale = false;
    // Von Hand auf- oder zugeklappte Facetten (id => sichtbar), bleiben beim Austausch erhalten
    var facetOpen = {};
    // laufende Lösung des Proof of Work (gemeinsam für parallele Anfragen)
    var proofOfWork = null;
    // Zahlenformat der Seitensprache (data-instant-locale); <html lang> ist im Site-Package immer "de"
    var numberFormat = null;

    // Detailseite: Suchkontext {state: {list, position, steps}, list: URL der Trefferliste}
    var detailContext = null;

    // Kopf
    var extendedToggle = null;
    var extendedPanel = null;
    var extendedRows = null;
    var extendedNoDate = null;
    var extendedTimer = null;

    /** Pfad ohne abschließenden Schrägstrich (/find/ und /find sind dieselbe Seite) */
    function path(url) {
        return url.pathname.replace(/\/+$/, '');
    }

    /** URL auf die Trefferliste dieser Seite (gleicher Pfad, nur Parameter des Such-Plugins, keine Detailansicht)? */
    function isListUrl(url) {
        if (url.origin !== window.location.origin || path(url) !== (listPath || path(window.location))) {
            return false;
        }
        var hasFind = false;
        var other = false;
        url.searchParams.forEach(function (value, key) {
            if (key === 'cHash') {
                return;
            }
            if (key.indexOf(PREFIX + '[') !== 0) {
                other = true;
            } else if (/^tx_find_find\[(id|underlyingQuery)\]/.test(key)) {
                other = true;
            } else if (key === PREFIX + '[action]' && value !== 'index') {
                other = true;
            } else {
                hasFind = true;
            }
        });
        return hasFind && !other;
    }

    /** Vergleichbare Form einer URL: ohne Anker und cHash, Parameter sortiert */
    function urlKey(url) {
        var params = new URLSearchParams(url.search);
        params.delete('cHash');
        params.sort();
        return path(url) + '?' + params.toString();
    }

    /** Startzustand: Startseite ohne Parameter oder Trefferliste ohne Suchbegriffe und Facetten */
    function isStartState(url) {
        if (!startUrl || url.origin !== window.location.origin) {
            return false;
        }
        var path0 = path(url);
        if (path0 !== path(startUrl) && path0 !== listPath) {
            return false;
        }
        var empty = true;
        url.searchParams.forEach(function (value, key) {
            if (/^tx_find_find\[(q|facet)\]/.test(key) && $.trim(value) !== '') {
                empty = false;
            }
        });
        return empty;
    }

    function fragmentUrl(url, type) {
        var fragment = new URL(url.href);
        fragment.hash = '';
        fragment.searchParams.delete('cHash');
        fragment.searchParams.set('type', type);
        return fragment.href;
    }

    // Proof of Work

    /** Nonce, mit der sha256(challenge:nonce) mit difficulty Hex-Nullen beginnt (wie auf der Seite der Prüfung) */
    function findNonce(task) {
        if (!window.crypto || !window.crypto.subtle || !window.TextEncoder) {
            return Promise.reject(new Error('Proof of Work: crypto.subtle nicht verfügbar'));
        }
        var encoder = new TextEncoder();
        var difficulty = parseInt(task.difficulty, 10) || 0;
        function solved(hash) {
            for (var i = 0; i < (difficulty >> 1); i++) {
                if (hash[i] !== 0) {
                    return false;
                }
            }
            return !(difficulty & 1) || (hash[difficulty >> 1] & 0xf0) === 0;
        }
        function batch(base) {
            var digests = [];
            for (var i = 0; i < 500; i++) {
                digests.push(window.crypto.subtle.digest('SHA-256', encoder.encode(task.challenge + ':' + (base + i))));
            }
            return Promise.all(digests).then(function (hashes) {
                for (var i = 0; i < hashes.length; i++) {
                    if (solved(new Uint8Array(hashes[i]))) {
                        return base + i;
                    }
                }
                return batch(base + 500);
            });
        }
        return batch(0);
    }

    /**
     * Aufgabe lösen und die Lösung per POST an die URL des Fragments senden: Die Antwort (Weiterleitung) setzt das
     * Cookie, ihr wird nicht gefolgt.
     */
    function solveProofOfWork(task, url) {
        if (!proofOfWork) {
            proofOfWork = findNonce(task).then(function (nonce) {
                var body = new URLSearchParams();
                body.set('pow_challenge', task.challenge);
                body.set('pow_signature', task.signature);
                body.set('pow_nonce', String(nonce));
                return fetch(url, {method: 'POST', body: body, credentials: 'same-origin', redirect: 'manual'});
            }).then(function (response) {
                proofOfWork = null;
                if (response.type !== 'opaqueredirect' && !response.ok) {
                    throw new Error('Proof of Work: HTTP ' + response.status);
                }
            }, function (error) {
                proofOfWork = null;
                throw error;
            });
        }
        return proofOfWork;
    }

    function fetchFragment(url, type, signal, isRetry) {
        if (signal.aborted) {
            return Promise.reject(new Error('aborted'));
        }
        var target = fragmentUrl(url, type);
        return fetch(target, {
            credentials: 'same-origin',
            signal: signal,
            headers: {'Accept': 'text/html'}
        }).then(function (response) {
            if (response.status === 403 && !isRetry && /json/.test(response.headers.get('Content-Type') || '')) {
                return response.json().then(function (task) {
                    return solveProofOfWork(task, target);
                }).then(function () {
                    return fetchFragment(url, type, signal, true);
                });
            }
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            return response.text().then(function (html) {
                // Antwort einer inzwischen abgelösten Anfrage nicht mehr anzeigen
                if (signal.aborted) {
                    throw new Error('aborted');
                }
                return new DOMParser().parseFromString(html, 'text/html');
            });
        });
    }

    // Austausch der Inhalte

    /** Inhalt eines <template data-instant-region="…"> als Fragment; Skripte werden neu erzeugt, damit sie laufen */
    function region(doc, name) {
        var template = doc.querySelector('template[data-instant-region="' + name + '"]');
        if (!template) {
            return null;
        }
        var fragment = document.importNode(template.content, true);
        fragment.querySelectorAll('script').forEach(function (old) {
            var script = document.createElement('script');
            Array.prototype.forEach.call(old.attributes, function (attribute) {
                script.setAttribute(attribute.name, attribute.value);
            });
            script.text = old.textContent;
            old.parentNode.replaceChild(script, old);
        });
        return fragment;
    }

    function initContent(root) {
        if (window.DlaSlideshow) {
            window.DlaSlideshow.init(root);
        }
        if (window.DlaMediaplayer) {
            window.DlaMediaplayer.init(root);
        }
    }

    function disposeContent(root) {
        if (window.DlaMediaplayer) {
            window.DlaMediaplayer.dispose(root);
        }
    }

    /** Inhalt von target ersetzen (Diashow und Medienplayer abbauen bzw. neu einrichten) */
    function replaceContent(target, fragment) {
        disposeContent(target);
        target.replaceChildren(fragment);
        initContent(target);
    }

    /** Merkliste: gemerkte Treffer in root markieren (dla-opac-ng.js) */
    function markWatchlist(root) {
        if (typeof markWatchlistButtons === 'function') {
            markWatchlistButtons(root);
        }
    }

    /** URL ohne Anker, relativ zur aktuellen Seite */
    function pageUrl(href) {
        var url = new URL(href, window.location.href);
        url.hash = '';
        // Standardwerte des Plugins (z.B. aus dem Formularziel) weglassen, wie beim Absenden des Formulars per GET
        if (url.searchParams.get(PREFIX + '[controller]') === 'Search' && (url.searchParams.get(PREFIX + '[action]') || 'index') === 'index') {
            url.searchParams.delete(PREFIX + '[controller]');
            url.searchParams.delete(PREFIX + '[action]');
        }
        return url;
    }

    /**
     * Parameter tx_find_find[…] der URL als verschachteltes Objekt. Alle Objekte ohne Prototyp, damit Schlüssel wie
     * __proto__ aus der URL nicht Object.prototype verändern.
     */
    function pluginArguments(url) {
        var result = Object.create(null);
        url.searchParams.forEach(function (value, key) {
            if (key.indexOf(PREFIX + '[') !== 0) {
                return;
            }
            var path = key.substring(PREFIX.length).match(/\[([^\]]*)\]/g).map(function (part) {
                return part.slice(1, -1);
            });
            var target = result;
            path.forEach(function (part, index) {
                if (index === path.length - 1) {
                    target[part] = value;
                } else {
                    if (typeof target[part] !== 'object' || target[part] === null) {
                        target[part] = Object.create(null);
                    }
                    target = target[part];
                }
            });
        });
        return result;
    }

    function applyResults(doc, url) {
        if (area.classList.contains('instant-start')) {
            setStartState(false);
        }
        // Seitentitel mit Suchbegriff und Filtern (Search/Title.html), nach dem History-Eintrag: gilt für diesen
        var titleTemplate = doc.querySelector('template[data-instant-region="title"]');
        shownTitle = titleTemplate ? $.trim(titleTemplate.getAttribute('data-title') || '') : '';
        setTitle(shownTitle);
        // Fehlermeldung der Suche (Form/QueryError.html in Page/Standard.html) ersetzen oder leeren
        var errorTarget = document.querySelector('[data-instant-target="error"]');
        if (errorTarget) {
            var error = region(doc, 'error');
            if (error) {
                errorTarget.replaceChildren(error);
            } else {
                errorTarget.replaceChildren();
            }
        }

        // Werkzeugzeile mit Trefferzahl, aktiven Filtern, Sortierung und Download
        var toolbar = region(doc, 'toolbar');
        var toolbarTarget = document.querySelector('[data-instant-target="toolbar"]');
        if (toolbar && toolbarTarget) {
            toolbarTarget.replaceChildren(toolbar);
            labelRawChips();
        }
        updateDrawer();

        var results = region(doc, 'results');
        var column = area.querySelector('.ctg-content-column');
        if (column) {
            column.inert = false;
        }
        // Treffer unter der Werkzeugzeile (beide in der Trefferspalte)
        var resultsTarget = area.querySelector('[data-instant-target="results"]');
        if (results && resultsTarget) {
            // Relevante Namen und Werke bis zum Facetten-Fragment stehen lassen
            var oldNormdata = resultsTarget.querySelector('[data-instant-target="normdata"]');
            var newNormdata = results.querySelector('[data-instant-target="normdata"]');
            if (oldNormdata && newNormdata) {
                newNormdata.replaceWith(oldNormdata);
            }
            replaceContent(resultsTarget, results);
            markWatchlist(resultsTarget);
        }
        updateMore();
    }

    function applyFacets(doc) {
        var facets = region(doc, 'facets');
        var aside = area.querySelector('.ctg-facet-colum');
        if (facets && aside) {
            aside.replaceChildren(facets);
            restoreFacetState(aside);
            // z.B. hierarchische Facetten mit aktiver Auswahl aufklappen (decisiontree.js); an der Spalte, das
            // Fragment selbst ist nach dem Einfügen leer und hängt nicht im Dokument
            aside.dispatchEvent(new CustomEvent('dla:facets-updated', {bubbles: true}));
        }
        if (aside) {
            aside.inert = false;
        }
        var normdata = region(doc, 'normdata');
        var target = area.querySelector('[data-instant-target="normdata"]');
        if (normdata && target) {
            replaceContent(target, normdata);
        }
    }

    function restoreFacetState(root) {
        Object.keys(facetOpen).forEach(function (id) {
            var section = document.getElementById(id);
            if (!section || !root.contains(section)) {
                return;
            }
            $(section).find('.facetList').toggle(facetOpen[id]);
            $(section).find('[data-facet-toggle] .icon')
                .toggleClass('bel-pfeil-o01', facetOpen[id])
                .toggleClass('bel-pfeil-u01', !facetOpen[id]);
        });
    }

    // Facetten als Seitenleiste auf schmalen Bildschirmen (CSS: body.instant-drawer, nicht im Startzustand)

    var drawer = null;

    /** Kopf und Fuß der Seitenleiste anlegen (einmal); die Facettenspalte selbst wird bei jeder Suche gefüllt */
    function initDrawer() {
        var aside = area.querySelector('.ctg-facet-colum');
        if (!aside) {
            return;
        }
        aside.id = aside.id || 'ctg-facets';
        var head = document.createElement('div');
        head.className = 'ctg-drawer-head';
        var title = document.createElement('strong');
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'ctg-drawer-close';
        close.innerHTML = '<span class="icon bel-ende01" aria-hidden="true"></span>';
        head.append(title, close);
        var foot = document.createElement('div');
        foot.className = 'ctg-drawer-foot';
        var show = document.createElement('button');
        show.type = 'button';
        show.className = 'ctg-button ctg-drawer-show';
        foot.appendChild(show);
        var backdrop = document.createElement('div');
        backdrop.className = 'ctg-drawer-backdrop';
        document.body.append(backdrop, head, foot);
        drawer = {aside: aside, title: title, close: close, show: show};

        close.addEventListener('click', function () {
            setDrawer(false);
        });
        backdrop.addEventListener('click', function () {
            setDrawer(false);
        });
        show.addEventListener('click', function () {
            setDrawer(false);
            scrollToHeader();
        });
        $(document).on('click', '.ctg-filter-toggle', function () {
            setDrawer(!document.body.classList.contains('ctg-drawer-open'));
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && document.body.classList.contains('ctg-drawer-open')) {
                setDrawer(false);
            }
        });
        document.body.classList.add('instant-drawer');
        updateDrawer();
    }

    function setDrawer(open) {
        if (!drawer || open === document.body.classList.contains('ctg-drawer-open')) {
            return;
        }
        document.body.classList.toggle('ctg-drawer-open', open);
        // auch aria-expanded am Schalter
        updateDrawer();
        var toggle = document.querySelector('.ctg-filter-toggle');
        if (open) {
            drawer.close.focus();
        } else if (toggle) {
            // Fokus zurück auf den Schalter, auch wenn das fokussierte Element beim Nachladen ersetzt wurde
            var active = document.activeElement;
            if (!active || active === document.body || drawer.aside.contains(active) || active === drawer.close) {
                toggle.focus();
            }
        }
    }

    /** Texte aus der Werkzeugzeile (Übersetzungen), Zahl der aktiven Filter und Treffer */
    function updateDrawer() {
        var toggle = document.querySelector('.ctg-filter-toggle');
        if (!drawer || !toggle) {
            return;
        }
        toggle.setAttribute('aria-controls', drawer.aside.id);
        toggle.setAttribute('aria-expanded', document.body.classList.contains('ctg-drawer-open') ? 'true' : 'false');
        var count = document.querySelectorAll('[data-instant-target="toolbar"] .ctg-chip').length;
        toggle.querySelector('.ctg-filter-count').textContent = count ? '(' + count + ')' : '';
        drawer.title.textContent = toggle.getAttribute('data-title') || '';
        drawer.close.title = toggle.getAttribute('data-close') || '';
        drawer.close.setAttribute('aria-label', drawer.close.title);
        var numfound = parseInt(shownNumfound || '', 10);
        drawer.show.textContent = (toggle.getAttribute('data-show') || '%s')
            .replace('%s', isNaN(numfound) ? '' : formatNumber(numfound)).trim();
    }

    function setInert(selector, inert) {
        var element = area.querySelector(selector);
        if (element) {
            element.inert = inert;
        }
    }

    // Verlauf

    /** Angaben zum aktuellen History-Eintrag ergänzen (URL bleibt) */
    function saveState(values) {
        window.history.replaceState($.extend({}, window.history.state, values), '');
    }

    function updateHistory(url, mode) {
        if (mode === 'push') {
            // Scrollposition der bisherigen Liste für Zurück merken
            saveState({instantScroll: window.scrollY});
            window.history.pushState({instantSearch: true}, '', url.href);
        } else if (mode === 'replace') {
            window.history.replaceState({instantSearch: true}, '', url.href);
        }
    }

    /** Nach Zurück/Vor oder Neuladen: zuvor nachgeladene Seiten wieder anhängen, dann die Scrollposition setzen */
    function restorePosition(state) {
        if (!state) {
            return;
        }
        var pages = parseInt(state.instantMore, 10) || 0;
        var next = function () {
            var info = moreInfo();
            if (info && info.hasNext && info.nextPage <= pages) {
                return loadMore().then(next);
            }
            return null;
        };
        Promise.resolve().then(next).catch(function () {
            // Fehler beim Nachladen: Position so weit wie möglich herstellen
        }).then(function () {
            if (typeof state.instantScroll === 'number') {
                window.scrollTo(0, state.instantScroll);
            }
        });
    }

    // Laden

    /** Laufende Anfragen (Trefferliste, Facetten, Mehr laden) abbrechen */
    function abortLoads() {
        if (controller) {
            controller.abort();
        }
        if (moreController) {
            moreController.abort();
        }
    }

    function clearPending() {
        pendingUrl = null;
        pendingOptions = null;
    }

    /**
     * Trefferliste für url laden und austauschen.
     *
     * @param {URL} url Ziel (ohne Anker)
     * @param {object} options history: push|replace|none, scroll: Trefferliste in den sichtbaren Bereich holen,
     *                         single: bei genau einem Treffer wie bisher die Detailansicht öffnen
     *                         (redirectAllOneHitToDetail, die Weiterleitung übernimmt der Server),
     *                         typing: Suche während der Eingabe, restore: History-Eintrag (Zurück/Vor)
     */
    function load(url, options) {
        var mode = options.history || 'push';
        // options.all: Trefferliste auch ohne Suchbegriff und Filter (Absenden des Suchformulars)
        if (!options.all && isStartState(url)) {
            if (startDocument) {
                showStart(mode, options);
                return;
            }
            // Trefferliste: alle Filter aufgehoben, auf die Startseite (beim Tippen und Zurück/Vor stehen bleiben)
            if (!options.typing && mode !== 'none') {
                window.location.assign(startUrl.href);
                return;
            }
        }
        // eine noch ausstehende Tipp-Suche würde diese Navigation (z.B. Zurück auf Seite 2) wieder ablösen
        if (!options.typing) {
            window.clearTimeout(typingTimer);
        }
        abortLoads();
        pendingUrl = url;
        pendingOptions = options;
        controller = new AbortController();
        var signal = controller.signal;
        var historyUpdated = false;

        area.classList.add('instant-loading', 'instant-loading-facets');
        area.setAttribute('aria-busy', 'true');
        // Veraltete Spalten bis zum Austausch sperren (Maus und Tastatur): Links darin enthalten die vorherige Suche
        setInert('.ctg-content-column', true);
        setInert('.ctg-facet-colum', true);

        fetchFragment(url, RESULTS_TYPE, signal).then(function (doc) {
            var countTemplate = doc.querySelector('template[data-instant-region="count"]');
            if (options.single && countTemplate && countTemplate.getAttribute('data-numfound') === '1') {
                window.location.assign(url.href);
                return null;
            }
            updateHistory(url, mode);
            historyUpdated = true;
            shownUrl = url;
            shownNumfound = countTemplate ? countTemplate.getAttribute('data-numfound') : null;
            applyResults(doc, url);
            if (options.typing) {
                // erst nach dem pushState: weitere Eingaben ersetzen diesen Eintrag
                typingPushed = true;
            }
            shownKey = urlKey(url);
            clearPending();
            area.classList.remove('instant-loading');
            syncExtended(url, false);
            updateChrome(false);
            if (options.restore) {
                restorePosition(options.restore);
            } else if (options.scroll && area.getBoundingClientRect().top < 0) {
                area.scrollIntoView();
            }
            return fetchFragment(url, FACETS_TYPE, signal);
        }).then(function (doc) {
            if (!doc) {
                return;
            }
            applyFacets(doc);
            facetsStale = false;
            area.classList.remove('instant-loading-facets');
            area.removeAttribute('aria-busy');
        }).catch(function (error) {
            if (signal.aborted) {
                return;
            }
            clearPending();
            // z.B. Fehler im Solr: Seite normal laden
            if (window.console) {
                window.console.warn('Instant Search: ' + error.message);
            }
            if (options.typing) {
                // Während der Eingabe die Seite nicht neu laden (Eingaben gingen verloren): Die bisherigen Treffer
                // bleiben stehen, beim Absenden lädt die Seite dann normal mit Fehlermeldung. Passen die Facetten
                // nicht mehr zu den Treffern, bleiben sie gesperrt.
                area.classList.remove('instant-loading');
                area.removeAttribute('aria-busy');
                setInert('.ctg-content-column', false);
                if (historyUpdated) {
                    facetsStale = true;
                } else {
                    area.classList.remove('instant-loading-facets');
                    setInert('.ctg-facet-colum', false);
                }
                return;
            }
            if (historyUpdated || mode === 'none') {
                window.location.replace(url.href);
            } else {
                window.location.assign(url.href);
            }
        });
    }

    /** Für dlaNavigate in dla-opac-ng.js: true, wenn die Instant Search den Seitenwechsel übernimmt */
    function navigate(href, options) {
        if (!area) {
            return false;
        }
        var url = pageUrl(href);
        if (!isListUrl(url)) {
            return false;
        }
        // z.B. "Nach dieser Person suchen" leert den Suchschlitz
        syncFormWithUrl(url);
        typingPushed = false;
        load(url, $.extend({history: 'push', scroll: true, single: true}, options || {}));
        return true;
    }

    // Startseite

    /** Startzustand anzeigen: redaktionelle Inhalte und Facetten aller Datensätze statt Trefferliste */
    function showStart(mode, options) {
        window.clearTimeout(typingTimer);
        abortLoads();
        clearPending();
        // Startzustand wird schon angezeigt (z.B. Suchfeld geleert): kein weiterer History-Eintrag
        if (shownKey === urlKey(startUrl)) {
            mode = 'none';
        }
        updateHistory(startUrl, mode);
        if (options && options.typing) {
            typingPushed = true;
        }
        shownKey = urlKey(startUrl);
        shownUrl = null;
        shownNumfound = null;
        setStartState(true);
        loadStartFacets();
        syncExtended(startUrl, false);
        if (options && options.restore) {
            restorePosition(options.restore);
        }
    }

    function setStartState(start) {
        area.classList.toggle('instant-start', start);
        if (start) {
            setDrawer(false);
        }
        var column = area.querySelector('.ctg-content-column');
        if (column) {
            column.hidden = start;
        }
        if (startContent) {
            startContent.hidden = !start;
        }
        var toolbar = document.querySelector('[data-instant-target="toolbar"]');
        if (toolbar) {
            toolbar.hidden = start;
        }
        if (start) {
            area.classList.remove('instant-loading', 'instant-loading-facets');
            area.removeAttribute('aria-busy');
            setInert('.ctg-content-column', false);
            setInert('.ctg-facet-colum', false);
        }
        updateChrome(start);
    }

    /**
     * Facetten des Startzustands (alle Datensätze) als Fragment der Trefferliste ohne Parameter: nicht im HTML der
     * Startseite, damit Suchmaschinen den Links auf Facettenwerte nicht folgen (Fragmente erfordern den Proof of
     * Work und sind per robots.txt gesperrt).
     */
    function loadStartFacets() {
        if (startFacets) {
            applyFacets(startFacets);
            return;
        }
        controller = new AbortController();
        var signal = controller.signal;
        var url = new URL(area.getAttribute('data-instant-list-url'), window.location.href);
        area.classList.add('instant-loading-facets');
        fetchFragment(url, FACETS_TYPE, signal).then(function (doc) {
            startFacets = doc;
            applyFacets(doc);
            area.classList.remove('instant-loading-facets');
        }).catch(function () {
            if (!signal.aborted) {
                area.classList.remove('instant-loading-facets');
            }
        });
    }

    /** Redaktionelle Inhalte der Seite (unter dem Plugin) in den Startzustand übernehmen, neben die Facetten */
    function moveStartContent() {
        var selector = area.getAttribute('data-instant-start-content');
        try {
            startContent = selector ? document.querySelector(selector) : null;
        } catch (e) {
            startContent = null;
        }
        if (!startContent || startContent.contains(area)) {
            startContent = null;
            return;
        }
        var parent = startContent.parentElement;
        startContent.classList.remove('small-12');
        startContent.classList.add('small-9', 'column', 'ctg-start-column');
        area.insertBefore(startContent, area.firstChild);
        if (parent && !parent.children.length) {
            parent.hidden = true;
        }
    }

    /**
     * Titel, Brotkrümelnavigation und Sprachumschalter der Startseite für beide Zustände vorbereiten. Im Zustand
     * Trefferliste: Seitentitel der Trefferliste statt der Startseite, Startseite als Link in der
     * Brotkrümelnavigation, Links auf die Startseite in anderen Sprachen führen auf deren Trefferliste mit derselben
     * Suche (data-instant-languages: Pfad der Startseite => Pfad der Trefferliste je Sprache).
     */
    function initChrome() {
        var languages = {};
        try {
            languages = JSON.parse(area.getAttribute('data-instant-languages') || '{}') || {};
        } catch (e) {
            languages = {};
        }
        chrome = {
            startTitle: area.getAttribute('data-instant-start-title') || '',
            listTitle: area.getAttribute('data-instant-list-title') || '',
            links: []
        };
        var own = path(startUrl);
        document.querySelectorAll('a[href]').forEach(function (link) {
            if (area.contains(link)) {
                return;
            }
            var url = new URL(link.href, window.location.href);
            var linkPath = path(url);
            if (url.origin === window.location.origin && linkPath !== own && Object.prototype.hasOwnProperty.call(languages, linkPath) && !url.search) {
                chrome.links.push({
                    link: link,
                    href: link.getAttribute('href'),
                    list: languages[linkPath] + (/\/$/.test(url.pathname) ? '/' : '')
                });
            }
        });
        var crumbs = document.querySelector('ul.breadcrumbs');
        var last = crumbs ? crumbs.lastElementChild : null;
        if (last && chrome.listTitle) {
            chrome.crumbStart = last;
            chrome.crumbLinked = last.cloneNode(true);
            var label = chrome.crumbLinked.querySelector('span') || chrome.crumbLinked;
            var link = document.createElement('a');
            link.href = startUrl.href;
            link.textContent = $.trim(label.textContent);
            label.replaceWith(link);
            chrome.crumbLinked.classList.remove('current');
            chrome.crumbList = last.cloneNode(true);
            (chrome.crumbList.querySelector('span') || chrome.crumbList).textContent = chrome.listTitle;
        }
    }

    /**
     * Seitentitel vorbereiten: TYPO3 setzt den Titel der Seite (current) vor oder hinter den Namen der Website
     * (data-instant-site-title, mit Trenner, je nach Konfiguration). Der Name der Website entscheidet, auf welcher
     * Seite der austauschbare Teil steht, auch wenn er darin vorkommt (z.B. Suche nach "Marbach").
     */
    function initTitle(current) {
        var title = document.title;
        var site = area.getAttribute('data-instant-site-title') || '';
        var fits = site && current && current.length + site.length <= title.length;
        var at = -1;
        if (current && title === current) {
            at = 0;
        } else if (fits && title.indexOf(current) === 0 && title.slice(-site.length) === site) {
            at = 0;
        } else if (fits && title.indexOf(site) === 0 && title.slice(-current.length) === current) {
            at = title.length - current.length;
        } else if (current) {
            at = title.lastIndexOf(current);
        }
        titleFrame = at > -1 ? {before: title.substring(0, at), after: title.substring(at + current.length)} : null;
    }

    /** Titel der Seite im Dokumenttitel ersetzen (z.B. Suchbegriff und Filter statt "Find") */
    function setTitle(title) {
        if (titleFrame && title) {
            document.title = titleFrame.before + title + titleFrame.after;
        }
    }

    function updateChrome(start) {
        if (!chrome) {
            return;
        }
        setTitle(start ? chrome.startTitle : shownTitle || chrome.listTitle);
        chrome.links.forEach(function (item) {
            item.link.setAttribute('href', start ? item.href : item.list + window.location.search);
        });
        if (chrome.crumbStart) {
            if (start && chrome.crumbList.parentNode) {
                chrome.crumbLinked.replaceWith(chrome.crumbStart);
                chrome.crumbList.remove();
            } else if (!start && !chrome.crumbList.parentNode) {
                chrome.crumbStart.replaceWith(chrome.crumbLinked);
                chrome.crumbLinked.after(chrome.crumbList);
            }
        }
    }

    // Mehr laden

    /** Stand der Trefferliste: angezeigte Treffer und nächste Seite (höchstens bis maxResultWindow) */
    function moreInfo() {
        var box = area ? area.querySelector('.ctg-more') : null;
        var list = area ? area.querySelector('.ctg-content-column ol.ctg-result-list') : null;
        if (!box || !list) {
            return null;
        }
        var start = parseInt(box.getAttribute('data-start'), 10) || 1;
        var count = (parseInt(box.getAttribute('data-end'), 10) || 0) - start + 1;
        var total = parseInt(box.getAttribute('data-numfound'), 10) || 0;
        var max = parseInt(box.getAttribute('data-max'), 10) || 0;
        var shown = start - 1 + list.querySelectorAll(':scope > li.ctg-result-item').length;
        var complete = count > 0 && shown % count === 0;
        return {
            box: box,
            list: list,
            start: start,
            count: count,
            total: total,
            shown: shown,
            hasNext: complete && shown < total && (max <= 0 || shown + count <= max),
            nextPage: complete ? shown / count + 1 : 0
        };
    }

    function formatNumber(value) {
        if (!numberFormat) {
            var locale = (area && area.getAttribute('data-instant-locale')) || document.documentElement.lang || 'de';
            try {
                numberFormat = new Intl.NumberFormat(locale);
            } catch (error) {
                numberFormat = new Intl.NumberFormat('de');
            }
        }
        return numberFormat.format(value);
    }

    function updateMore() {
        var info = moreInfo();
        if (!info) {
            return;
        }
        info.box.querySelector('.ctg-more-info').textContent = (info.box.getAttribute('data-info') || '')
            .replace('%1$s', formatNumber(info.shown))
            .replace('%2$s', formatNumber(info.total));
        info.box.querySelector('.ctg-more-button').hidden = !info.hasNext;
        // nur bei mehr als einer Seite
        info.box.hidden = info.start === 1 && info.total <= info.count;
    }

    /** Nächste Seite anhängen; liefert den ersten neuen Treffer */
    function loadMore() {
        var info = moreInfo();
        if (!info || !info.hasNext || !shownUrl) {
            return Promise.resolve(null);
        }
        var button = info.box.querySelector('.ctg-more-button');
        if (!button.hasAttribute('data-label')) {
            button.setAttribute('data-label', button.textContent);
        }
        if (moreController) {
            moreController.abort();
        }
        moreController = new AbortController();
        var signal = moreController.signal;
        var url = new URL(shownUrl.href);
        url.searchParams.set(PREFIX + '[page]', String(info.nextPage));
        button.disabled = true;
        button.textContent = info.box.getAttribute('data-loading');
        area.classList.add('instant-loading-more');

        var done = function (label) {
            area.classList.remove('instant-loading-more');
            button.disabled = false;
            button.textContent = label;
        };

        return fetchFragment(url, RESULTS_TYPE, signal).then(function (doc) {
            var results = region(doc, 'results');
            var items = results ? results.querySelectorAll('ol.ctg-result-list > li.ctg-result-item') : [];
            var first = items.length ? items[0] : null;
            Array.prototype.forEach.call(items, function (item) {
                info.list.appendChild(item);
                initContent(item);
            });
            markWatchlist(info.list);
            done(button.getAttribute('data-label'));
            saveState({instantMore: info.nextPage});
            updateMore();
            return first;
        }, function (error) {
            done(signal.aborted ? button.getAttribute('data-label') : info.box.getAttribute('data-retry'));
            throw error;
        });
    }

    // Suchformular

    function textInput() {
        return document.querySelector(TEXT_INPUT);
    }

    function queryFromForm() {
        var input = textInput();
        return {name: input ? input.name : '', value: $.trim(input ? input.value : '')};
    }

    /**
     * URL der aktuellen Trefferliste mit neuer Suchanfrage im Suchschlitz: Facetten, übrige Suchfelder (erweiterte
     * Suche, redaktionelle Einstiege), Sortierung und Trefferzahl bleiben, Seite 1.
     */
    function searchUrl() {
        var query = queryFromForm();
        var name = query.name || PREFIX + '[q][default]';
        var url = pageUrl((pendingUrl || window.location).href);
        if (!isListUrl(url)) {
            // Detailseite: Suche der Trefferliste, aus der sie geöffnet wurde (Filter bleiben wie dort); sonst, z.B.
            // beim ersten Aufruf ohne Parameter, Ziel des Formulars
            url = pageUrl(detailContext ? detailContext.list.href : ($('.searchForm').attr('action') || window.location.href));
        }
        var remove = [];
        url.searchParams.forEach(function (value, key) {
            if (key === name || key.indexOf(name + '[') === 0 || key === PREFIX + '[page]' || key === 'cHash') {
                remove.push(key);
            }
        });
        remove.forEach(function (key) {
            url.searchParams.delete(key);
        });
        url.searchParams.set(name, query.value);
        return url;
    }

    /** Ziel der Suche: Suchschlitz und Felder der erweiterten Suche */
    function targetUrl() {
        return extendedPanel ? extendedUrl() : searchUrl();
    }

    /** History-Modus einer Suche während der Eingabe: ein Eintrag je Eingabefeld, danach ersetzen */
    function typingHistory(source) {
        if (typingSource !== source) {
            typingSource = source;
            typingPushed = false;
        }
        return typingPushed ? 'replace' : 'push';
    }

    /**
     * @param {URL} url Ziel
     * @param {string} historyMode push|replace
     * @param {boolean} single bei genau einem Treffer die Detailansicht öffnen (nicht beim Tippen)
     * @param {boolean} typing Suche während der Eingabe
     * @param {boolean} all Trefferliste auch ohne Suchbegriff und Filter (statt Startzustand)
     */
    function searchWith(url, historyMode, single, typing, all) {
        window.clearTimeout(typingTimer);
        if (path(url) !== listPath) {
            window.location.assign(url.href);
            return;
        }
        var current = pendingUrl || new URL(window.location.href);
        var same = urlKey(url) === urlKey(current);
        if (same && !(facetsStale && !pendingUrl)) {
            // Absenden derselben Suche: nur noch prüfen, ob sie genau einen Treffer hat
            if (single && pendingOptions && pendingUrl) {
                pendingOptions.single = true;
            } else if (single && shownNumfound === '1') {
                window.location.assign(url.href);
            }
            return;
        }
        // dieselbe Suche mit veralteten Facetten: neu laden, ohne weiteren History-Eintrag
        load(url, {history: same ? 'replace' : historyMode, single: single, typing: !!typing, all: !!all});
    }

    function search(historyMode, single, typing, all) {
        searchWith(targetUrl(), historyMode, single, typing, all);
    }

    function searchWhileTyping() {
        window.clearTimeout(typingTimer);
        typingTimer = window.setTimeout(function () {
            search(typingHistory('query'), false, true);
        }, TYPING_DELAY);
    }

    /** Beim Tippen den Katalogkopf an den oberen Rand holen, damit möglichst viele Treffer sichtbar sind */
    function scrollToHeader() {
        var header = document.querySelector('figure.ctg-header');
        if (!header) {
            return;
        }
        var top = header.getBoundingClientRect().top;
        if (Math.abs(top) > 1) {
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({top: window.scrollY + top, behavior: reduce ? 'auto' : 'smooth'});
        }
    }

    // Kopf: erweiterte Suche

    function extendedFields() {
        var template = extendedPanel.querySelector('.ctg-hd-extended-row-template');
        return Array.prototype.map.call(template.content.querySelectorAll('option'), function (option) {
            return option.value;
        });
    }

    function extendedValues() {
        var values = Object.create(null);
        var order = [];
        extendedRows.querySelectorAll('.ctg-hd-extended-row').forEach(function (row) {
            var field = row.querySelector('select').value;
            var value = $.trim(row.querySelector('input').value);
            if (value) {
                if (!values[field]) {
                    order.push(field);
                }
                values[field] = values[field] ? values[field] + ' ' + value : value;
            }
        });
        return {values: values, order: order};
    }

    function hasExtendedValues() {
        return !!extendedPanel && (extendedValues().order.length > 0 || extendedNoDate.checked);
    }

    /** Ziel der Suche mit den Feldern der erweiterten Suche (ersetzen die bisherigen Felder) */
    function extendedUrl() {
        var url = searchUrl();
        extendedFields().concat(['not_date']).forEach(function (field) {
            url.searchParams.delete(PREFIX + '[q][' + field + ']');
        });
        var fields = extendedValues();
        fields.order.forEach(function (field) {
            url.searchParams.set(PREFIX + '[q][' + field + ']', fields.values[field]);
        });
        if (extendedNoDate.checked) {
            url.searchParams.set(PREFIX + '[q][not_date]', '1');
        }
        return url;
    }

    function updateExtendedState() {
        var max = parseInt(extendedPanel.getAttribute('data-max-rows'), 10) || 5;
        extendedPanel.querySelector('.ctg-hd-extended-add').disabled = extendedRows.children.length >= max;
        extendedToggle.classList.toggle('ctg-hd-extended-active', hasExtendedValues());
        // X der einzigen Zeile: erweiterte Suche leeren und schließen
        var label = extendedPanel.getAttribute(extendedRows.children.length > 1 ? 'data-remove-label' : 'data-close-label') || '';
        extendedRows.querySelectorAll('.ctg-hd-extended-remove').forEach(function (button) {
            button.title = label;
            button.setAttribute('aria-label', label);
        });
    }

    /**
     * Felder anwenden: auf der Trefferliste sofort (beim Tippen verzögert), auf anderen Seiten nur ausdrücklich
     * (Enter, Entfernen, Checkbox), dann mit Wechsel auf die Trefferliste.
     */
    function applyExtended(typing) {
        updateExtendedState();
        if (area) {
            searchWith(extendedUrl(), typing ? typingHistory('extended') : 'push', false, typing);
            if (typing) {
                scrollToHeader();
            }
        } else if (!typing) {
            window.location.assign(extendedUrl().href);
        }
    }

    function setExtendedOpen(open) {
        extendedPanel.hidden = !open;
        extendedToggle.setAttribute('aria-expanded', String(open));
    }

    /** erstes Feld, das noch in keiner Zeile ausgewählt ist */
    function unusedField() {
        var used = Array.prototype.map.call(extendedRows.querySelectorAll('select'), function (select) {
            return select.value;
        });
        var fields = extendedFields();
        for (var i = 0; i < fields.length; i++) {
            if (used.indexOf(fields[i]) === -1) {
                return fields[i];
            }
        }
        return fields[0];
    }

    function addExtendedRow(field, value) {
        var template = extendedPanel.querySelector('.ctg-hd-extended-row-template');
        var row = template.content.querySelector('.ctg-hd-extended-row').cloneNode(true);
        var select = row.querySelector('select');
        var input = row.querySelector('input');
        if (field) {
            select.value = field;
        }
        input.value = value || '';
        var placeholder = function () {
            var option = select.options[select.selectedIndex];
            var date = option && option.hasAttribute('data-date');
            input.placeholder = input.getAttribute(date ? 'data-placeholder-date' : 'data-placeholder') || '';
        };
        placeholder();
        select.addEventListener('change', function () {
            placeholder();
            if ($.trim(input.value)) {
                applyExtended(false);
            }
        });
        input.addEventListener('input', function () {
            window.clearTimeout(extendedTimer);
            extendedTimer = window.setTimeout(function () {
                applyExtended(true);
            }, EXTENDED_DELAY);
        });
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                window.clearTimeout(extendedTimer);
                applyExtended(false);
            }
        });
        row.querySelector('.ctg-hd-extended-remove').addEventListener('click', function () {
            if (extendedRows.children.length === 1) {
                clearExtended();
                return;
            }
            var hadValue = !!$.trim(input.value);
            row.remove();
            extendedRows.querySelector('input').focus();
            if (hadValue) {
                applyExtended(false);
            } else {
                updateExtendedState();
            }
        });
        extendedRows.appendChild(row);
        return row;
    }

    /** Erweiterte Suche leeren (auch "Nur Datensätze ohne Datum") und schließen, Fokus zurück auf den Schalter */
    function clearExtended() {
        var hadValues = hasExtendedValues();
        extendedRows.replaceChildren();
        addExtendedRow(null, '');
        extendedNoDate.checked = false;
        setExtendedOpen(false);
        extendedToggle.focus();
        if (hadValues) {
            applyExtended(false);
        } else {
            updateExtendedState();
        }
    }

    /** Felder aus der URL übernehmen (Laden, Zurück/Vor, Entfernen eines Chips), nicht während der Eingabe */
    function syncExtended(url, initial) {
        if (!extendedPanel) {
            return;
        }
        if (!initial && extendedPanel.contains(document.activeElement)) {
            updateExtendedState();
            return;
        }
        extendedRows.replaceChildren();
        var found = false;
        var list = isListUrl(url);
        if (list) {
            extendedFields().forEach(function (field) {
                var value = url.searchParams.get(PREFIX + '[q][' + field + ']');
                if (value && $.trim(value)) {
                    addExtendedRow(field, value);
                    found = true;
                }
            });
        }
        if (!found) {
            addExtendedRow(null, '');
        }
        extendedNoDate.checked = list && !!url.searchParams.get(PREFIX + '[q][not_date]');
        updateExtendedState();
        if (initial && (found || extendedNoDate.checked)) {
            setExtendedOpen(true);
        }
    }

    function initExtended() {
        extendedToggle = document.querySelector('.ctg-hd-extended-toggle');
        extendedPanel = extendedToggle ? document.getElementById(extendedToggle.getAttribute('aria-controls')) : null;
        if (!extendedPanel) {
            return;
        }
        extendedRows = extendedPanel.querySelector('.ctg-hd-extended-rows');
        extendedNoDate = extendedPanel.querySelector('.ctg-hd-extended-nodate input');

        extendedToggle.addEventListener('click', function () {
            setExtendedOpen(extendedPanel.hidden);
            if (!extendedPanel.hidden) {
                extendedRows.querySelector('input').focus();
            }
        });
        extendedPanel.querySelector('.ctg-hd-extended-add').addEventListener('click', function () {
            addExtendedRow(unusedField(), '').querySelector('input').focus();
            updateExtendedState();
        });
        extendedNoDate.addEventListener('change', function () {
            applyExtended(false);
        });
        syncExtended(new URL(window.location.href), true);
    }

    // Kopf: Bezeichnungen redaktioneller Einstiege

    /** Linktext eines Einstiegs mit tx_find_find[q][raw] merken: Bezeichnung des Chips statt "Auswahl" */
    function rememberRawLabel(event) {
        var link = event.target.closest ? event.target.closest('a[href]') : null;
        if (!link) {
            return;
        }
        var raw = new URL(link.href, window.location.href).searchParams.get(PREFIX + '[q][raw]');
        var image = link.querySelector('img[alt]');
        var label = $.trim((link.textContent || '').replace(/\s+/g, ' ')) || link.getAttribute('title') || (image ? image.alt : '');
        if (raw && label) {
            try {
                window.sessionStorage.setItem(RAW_LABEL_KEY + raw, label);
            } catch (e) {
                // z.B. Speicher gesperrt
            }
        }
    }

    function labelRawChips() {
        document.querySelectorAll('[data-instant-target="toolbar"] .ctg-chip[data-field="raw"]').forEach(function (chip) {
            var label = null;
            try {
                label = window.sessionStorage.getItem(RAW_LABEL_KEY + chip.getAttribute('data-query'));
            } catch (e) {
                return;
            }
            var target = chip.querySelector('.ctg-chip-label');
            if (label && target) {
                target.textContent = label;
            }
        });
    }

    /**
     * Pfeil hoch/runter im Suchschlitz: Scrollen der Seite, sobald der Cursor am Anfang bzw. Ende steht (bei leerem
     * Feld sofort). Mit Zusatztasten oder markiertem Text bleibt das Verhalten des Textfelds.
     */
    function scrollWithArrows(event) {
        var input = event.currentTarget;
        var down = event.key === 'ArrowDown';
        if ((!down && event.key !== 'ArrowUp') || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey
            || (event.originalEvent && event.originalEvent.isComposing) || input.selectionStart !== input.selectionEnd
            || input.selectionStart !== (down ? input.value.length : 0)) {
            return;
        }
        event.preventDefault();
        window.scrollBy(0, down ? ARROW_SCROLL : -ARROW_SCROLL);
    }

    function initHeader() {
        $(TEXT_INPUT).on('keydown', scrollWithArrows);
        var row = document.querySelector('.ctg-hd-extended-item');
        if (!row) {
            return;
        }
        row.hidden = false;
        document.addEventListener('click', rememberRawLabel, true);

        initExtended();

        // ohne Trefferliste: Felder der erweiterten Suche (und auf der Detailseite die Filter der Suche) beim
        // Absenden mitnehmen
        $(document).on('submit', '.searchForm', function (event) {
            if (!area && (hasExtendedValues() || detailContext)) {
                event.preventDefault();
                window.location.assign(extendedUrl().href);
            }
        });
    }

    // Trefferliste

    function bind() {
        // Treffer öffnen: Suche und Position für die Detailseite merken (vor dem Handler unten, der Links zur
        // Trefferliste abfängt)
        document.addEventListener('click', rememberDetail);

        // Links in Treffer- und Facettenspalte und in der Werkzeugzeile (Filter-Chips)
        document.addEventListener('click', function (event) {
            if (!plainClick(event)) {
                return;
            }
            var link = event.target.closest('a[href]');
            if (!link || link.target || link.hasAttribute('download') || link.getAttribute('href').charAt(0) === '#') {
                return;
            }
            if (!area.contains(link) && !link.closest('[data-instant-target="toolbar"]')) {
                return;
            }
            if (navigate(link.href, {scroll: !!link.closest('.ctg-pager-actions')})) {
                event.preventDefault();
            }
        });

        // Mehr laden: Fokus für Tastatur und Screenreader auf den ersten neuen Treffer
        $(document).on('click', '#content-area .ctg-more-button', function () {
            loadMore().then(function (first) {
                var link = first ? first.querySelector('h2 a') : null;
                if (link) {
                    link.focus({preventScroll: true});
                }
            }, function () {
                // Beschriftung "erneut versuchen" setzt loadMore
            });
        });

        // Auf- und Zuklappen einer Facette merken (nach dem Handler in dla-opac-ng.js)
        $(document).on('click', '.ctg-facet-colum [data-facet-toggle]', function () {
            var section = $(this).closest('.ctg-facet[id]');
            if (section.length) {
                facetOpen[section.attr('id')] = section.find('.facetList').first().is(':visible');
            }
        });

        // Suchformular: Absenden ohne Suchbegriff zeigt alle Datensätze (Leeren des Suchfelds den Startzustand)
        $(document).on('submit', '.searchForm', function (event) {
            event.preventDefault();
            window.clearTimeout(extendedTimer);
            typingPushed = false;
            search('push', true, false, true);
        });

        $(document).on('input', TEXT_INPUT, function () {
            searchWhileTyping();
            scrollToHeader();
        });

        // Suchfeld geleert (dla-opac-ng.js); keine Detailansicht bei einem Treffer, meist wird weitergetippt
        $(document).on('dla:search-cleared', TEXT_INPUT, function () {
            typingPushed = false;
            search('push', false);
        });

        window.addEventListener('popstate', function (event) {
            var url = pageUrl(window.location.href);
            // z.B. Zurück über einen Anker derselben Trefferliste; läuft noch eine andere Anfrage, wird sie durch
            // load() abgelöst
            if (urlKey(url) === shownKey && !pendingUrl) {
                return;
            }
            if ((!isListUrl(url) && !(startDocument && isStartState(url))) || !syncFormWithUrl(url)) {
                window.location.reload();
                return;
            }
            typingPushed = false;
            // Startzustand steht als Startseite im Verlauf, die Trefferliste ohne Suchbegriff nur nach dem Absenden
            load(url, {history: 'none', restore: event.state, all: path(url) === listPath});
        });

        // Scrollposition für Zurück (z.B. von einer Detailseite) und Neuladen merken
        window.addEventListener('pagehide', function () {
            saveState({instantScroll: window.scrollY});
        });
    }

    /** Nach Zurück/Vor und beim Folgen eines Links: Text im Suchfeld an die URL anpassen */
    function syncFormWithUrl(url) {
        var query = queryFromForm();
        $(TEXT_INPUT).val($.trim(url.searchParams.get(query.name || PREFIX + '[q][default]') || ''));
        $(TEXT_INPUT).trigger('dla:search-synced');
        return true;
    }

    // Detailseite: Suchkontext

    /** Klick ohne Zusatztasten mit der linken Maustaste (öffnet den Link im selben Fenster) */
    function plainClick(event) {
        return !event.defaultPrevented && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
    }

    /** sessionStorage, falls verfügbar (z.B. nicht bei gesperrtem Speicher) */
    function withStorage(action) {
        try {
            return action(window.sessionStorage);
        } catch (error) {
            return null;
        }
    }

    /** Suchkontext für die Detailseite url übergeben (siehe initDetail) */
    function rememberNavigation(url, list, position, steps) {
        var value = JSON.stringify({path: path(url), list: list, position: position, steps: steps});
        withStorage(function (storage) {
            storage.setItem(DETAIL_NAV_KEY, value);
        });
    }

    /** Trefferliste: Klick auf einen Link zur Detailseite eines Treffers (Titel, Vorschaubild, Details) */
    function rememberDetail(event) {
        if (!plainClick(event)) {
            return;
        }
        var link = event.target.closest('a[href]');
        var item = link ? link.closest('li.ctg-result-item') : null;
        if (!item || link.target || !area.contains(item) || !item.parentElement) {
            return;
        }
        var url = new URL(link.href, window.location.href);
        var id = item.id.replace(/^.*-result-/, '');
        if (!id || url.origin !== window.location.origin || isListUrl(url)
            || decodeURIComponent(url.pathname + url.search).indexOf(id) < 0) {
            return;
        }
        var list = item.parentElement;
        var items = Array.prototype.filter.call(list.children, function (child) {
            return child.matches('li.ctg-result-item');
        });
        var position = (parseInt(list.getAttribute('start'), 10) || 1) + items.indexOf(item);
        rememberNavigation(url, pageUrl(window.location.href).href, position, 1);
    }

    /** URL des Fragments mit der Leiste: diese Detailseite, die Suche der Trefferliste als underlyingQuery */
    function detailFragmentUrl() {
        var url = pageUrl(window.location.href);
        detailContext.list.searchParams.forEach(function (value, key) {
            var match = /^tx_find_find\[(q|facet|sort|count)\]((?:\[[^\]]*\])*)$/.exec(key);
            if (match) {
                url.searchParams.append(PREFIX + '[underlyingQuery][' + match[1] + ']' + match[2], value);
            }
        });
        url.searchParams.set(PREFIX + '[underlyingQuery][position]', String(detailContext.state.position));
        return url;
    }

    /**
     * Suchkontext dieser Detailseite: aus dem History-Eintrag (Neuladen, Zurück/Vor), vom Klick davor oder aus der
     * direkt gerenderten Leiste (ältere Links mit underlyingQuery). steps: Schritte zurück bis zur Trefferliste,
     * 0 = unbekannt (dann gilt der Link "Zurück zur Ergebnisliste" selbst).
     */
    function detailState(nav, target) {
        var state = window.history.state && window.history.state.dlaDetail;
        if (state) {
            return state;
        }
        try {
            nav = nav ? JSON.parse(nav) : null;
        } catch (error) {
            nav = null;
        }
        var back = target.querySelector('.ctg-info-actions [data-detail-back]');
        var current = parseInt(target.getAttribute('data-detail-current') || '', 10);
        if (nav && nav.path === path(window.location) && typeof nav.list === 'string' && nav.position > 0) {
            state = {list: nav.list, position: nav.position, steps: parseInt(nav.steps, 10) || 0};
        } else if (back && current > 0) {
            state = {list: back.href, position: current, steps: 0};
        } else {
            return null;
        }
        saveState({dlaDetail: state});
        return state;
    }

    function initDetail() {
        // nur für die unmittelbar folgende Seite
        var nav = withStorage(function (storage) {
            var value = storage.getItem(DETAIL_NAV_KEY);
            storage.removeItem(DETAIL_NAV_KEY);
            return value;
        });
        var target = document.querySelector('[data-detail-context]');
        var state = target ? detailState(nav, target) : null;
        if (!state) {
            return;
        }
        var list = new URL(state.list, window.location.href);
        if (list.origin !== window.location.origin) {
            return;
        }
        detailContext = {state: state, list: list};
        listPath = path(list);

        // Sprung zu einem Anker der Seite (z.B. Vorschaubild zu #digitales-objekt) legt einen History-Eintrag ohne
        // Suchkontext an: einen Schritt weiter von der Trefferliste entfernt. Bei Zurück/Vor gilt der Eintrag selbst.
        window.addEventListener('hashchange', function () {
            var current = window.history.state && window.history.state.dlaDetail;
            if (!current) {
                var steps = parseInt(state.steps, 10) || 0;
                current = $.extend({}, state, {steps: steps > 0 ? steps + 1 : 0});
                saveState({dlaDetail: current});
            }
            state = current;
            detailContext.state = current;
        });

        // Kopf wie auf der Trefferliste: Suchbegriff und Felder der erweiterten Suche
        syncFormWithUrl(list);
        syncExtended(list, true);

        target.addEventListener('click', function (event) {
            var link = plainClick(event) ? event.target.closest('a[href]') : null;
            if (!link) {
                return;
            }
            // steps 0: Trefferliste im Verlauf unbekannt, auch nicht nach dem Blättern
            var steps = parseInt(state.steps, 10) || 0;
            if (link.hasAttribute('data-detail-back')) {
                // zurück zum History-Eintrag der Trefferliste: mit nachgeladenen Treffern und Scrollposition
                if (steps > 0 && window.history.length > steps) {
                    event.preventDefault();
                    window.history.go(-steps);
                }
            } else if (link.hasAttribute('data-detail-position')) {
                rememberNavigation(new URL(link.href, window.location.href), state.list,
                    parseInt(link.getAttribute('data-detail-position'), 10), steps > 0 ? steps + 1 : 0);
            }
        });

        // direkt gerenderte Leiste (ältere Links mit underlyingQuery)
        if (target.querySelector('.ctg-info-actions')) {
            return;
        }
        fetchFragment(detailFragmentUrl(), DETAIL_TYPE, new AbortController().signal).then(function (doc) {
            var pager = region(doc, 'pager');
            if (!pager || !pager.querySelector('.ctg-info-actions')) {
                return;
            }
            // Ziel ohne JavaScript bzw. für einen neuen Tab: die Trefferliste wie zuletzt angezeigt
            var back = pager.querySelector('[data-detail-back]');
            if (back) {
                back.href = list.href;
            }
            target.replaceChildren(pager);
            target.hidden = false;
        }).catch(function (error) {
            if (window.console) {
                window.console.warn('Instant Search (Detailseite): ' + error.message);
            }
        });
    }

    window.DlaInstantSearch = {navigate: navigate};

    $(function () {
        area = document.querySelector('#content-area[data-instant-search]');
        initHeader();
        initDetail();
        if (!area) {
            return;
        }
        // Scrollposition stellt restorePosition her (erst nach dem Anhängen nachgeladener Seiten)
        if ('scrollRestoration' in window.history) {
            window.history.scrollRestoration = 'manual';
        }
        var url = pageUrl(window.location.href);
        var listUrl = area.getAttribute('data-instant-list-url');
        listPath = path(listUrl ? new URL(listUrl, window.location.href) : url);
        startUrl = area.getAttribute('data-instant-start-url') ? new URL(area.getAttribute('data-instant-start-url'), window.location.href) : null;
        startDocument = !!startUrl && area.hasAttribute('data-instant-start-content');
        saveState({instantSearch: true});
        area.classList.add('instant-more');
        bind();
        initDrawer();
        if (startDocument) {
            moveStartContent();
            initTitle(area.getAttribute('data-instant-start-title') || '');
            initChrome();
            shownKey = urlKey(startUrl);
            setStartState(true);
            loadStartFacets();
            restorePosition(window.history.state);
            return;
        }
        shownKey = urlKey(url);
        shownUrl = url;
        shownTitle = $.trim(area.getAttribute('data-instant-title') || '');
        initTitle(shownTitle);
        shownNumfound = $('.dataservice-search-download').attr('data-numfound') || null;
        updateMore();
        labelRawChips();
        restorePosition(window.history.state);
    });
})(jQuery);
