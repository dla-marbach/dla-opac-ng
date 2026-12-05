/**
 * Instant Search für den Katalog.
 *
 * Kopf (alle Seiten mit dem Suchformular, Partials/Form/Form.html):
 *   - Namen und Werke als Chips unter dem Suchschlitz (Vorschläge von /?autocomplete=1; die Liste von
 *     jquery.tokeninput.js bleibt aus). Tastatur: Pfeil nach unten vom Suchschlitz in die Chips, Pfeiltasten
 *     zwischen den Chips, Pfeil nach oben oder Escape zurück in den Suchschlitz.
 *   - Erweiterte Suche: Felder (q[author] usw.) wirken als Filter und erscheinen als Chips in der Werkzeugzeile;
 *     auf der Trefferliste sofort, auf anderen Seiten mit Enter bzw. beim Absenden des Suchformulars.
 *   - Linktexte redaktioneller Einstiege (tx_find_find[q][raw]) werden als Bezeichnung des Filter-Chips gemerkt.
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
 *     - das Suchformular: Absenden, Eingabe (verzögert), Hinzufügen/Entfernen von Namen und Werken, Leeren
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
 *   das Aufheben aller Filter auf die Startseite (data-instant-start-url).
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
    var PREFIX = 'tx_find_find';
    var TYPING_DELAY = 300;
    var SUGGEST_DELAY = 150;
    var EXTENDED_DELAY = 400;
    // Trennzeichen der Namen und Werke im Suchfeld, wie tokenDelimiter in jquery.tokeninput.js
    var TOKEN_DELIMITER = ' ';
    // sessionStorage: Linktext eines redaktionellen Einstiegs zur Abfrage q[raw]
    var RAW_LABEL_KEY = 'dla-instant-raw:';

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

    // Kopf
    var suggestList = null;
    var suggestTimer = null;
    var suggestController = null;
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

    /** Merkliste: Treffer in root markieren (markWatchlistButtons in dla-opac-ng.js schaltet um, nur für alle) */
    function markWatchlist(root) {
        var list = window.Cookies ? window.Cookies.get('list') : null;
        if (!list) {
            return;
        }
        list.split(',').forEach(function (id) {
            root.querySelectorAll('.add-watchlist-button[data-docid="' + CSS.escape(id) + '"]').forEach(function (button) {
                button.classList.add('add-watchlist-button-marked');
            });
        });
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

    /** Suchanfrage für das Blättern in der Detailansicht (find.js, wie FrontendUtility::addQueryInformationAsJavaScript) */
    function updateUnderlyingQuery(url) {
        if (typeof window.underlyingQuery === 'undefined') {
            return;
        }
        var args = pluginArguments(url);
        var query = Object.create(null);
        query.q = args.q || Object.create(null);
        ['facet', 'count', 'sort'].forEach(function (key) {
            if (typeof args[key] !== 'undefined') {
                query[key] = args[key];
            }
        });
        window.underlyingQuery = query;
    }

    function applyResults(doc, url) {
        if (area.classList.contains('instant-start')) {
            setStartState(false);
        }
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
        if (results && column) {
            // Relevante Namen und Werke bis zum Facetten-Fragment stehen lassen
            var oldNormdata = column.querySelector('[data-instant-target="normdata"]');
            var newNormdata = results.querySelector('[data-instant-target="normdata"]');
            if (oldNormdata && newNormdata) {
                newNormdata.replaceWith(oldNormdata);
            }
            disposeContent(column);
            column.replaceChildren(results);
            initContent(column);
        }
        updateMore();

        updateUnderlyingQuery(url);
        if (typeof markWatchlistButtons === 'function') {
            markWatchlistButtons();
        }
    }

    function applyFacets(doc) {
        var facets = region(doc, 'facets');
        var aside = area.querySelector('.ctg-facet-colum');
        if (facets && aside) {
            // Diagramm der Facette Zeit (Histogramslider.html) vor dem Ersetzen entfernen
            if (window.myChart && typeof window.myChart.destroy === 'function') {
                window.myChart.destroy();
            }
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
            disposeContent(target);
            target.replaceChildren(normdata);
            initContent(target);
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
        var toggle = document.querySelector('.ctg-filter-toggle');
        if (toggle) {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        updateDrawer();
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
        if (isStartState(url)) {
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
        pendingUrl = url;
        pendingOptions = options;
        if (controller) {
            controller.abort();
        }
        if (moreController) {
            moreController.abort();
        }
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
            pendingUrl = null;
            pendingOptions = null;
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
            pendingUrl = null;
            pendingOptions = null;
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
        var url = new URL(href, window.location.href);
        url.hash = '';
        if (!isListUrl(url)) {
            return false;
        }
        typingPushed = false;
        load(url, $.extend({history: 'push', scroll: true, single: true}, options || {}));
        return true;
    }

    // Startseite

    /** Startzustand anzeigen: redaktionelle Inhalte und Facetten aller Datensätze statt Trefferliste */
    function showStart(mode, options) {
        window.clearTimeout(typingTimer);
        if (controller) {
            controller.abort();
        }
        if (moreController) {
            moreController.abort();
        }
        pendingUrl = null;
        pendingOptions = null;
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
            title: document.title,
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

    function updateChrome(start) {
        if (!chrome) {
            return;
        }
        // Seitentitel der Startseite im Dokumenttitel ersetzen (letztes Vorkommen, der Name der Website kann ihn
        // ebenfalls enthalten)
        var at = chrome.title.lastIndexOf(chrome.startTitle);
        if (chrome.startTitle && chrome.listTitle && at > -1) {
            document.title = start ? chrome.title
                : chrome.title.substring(0, at) + chrome.listTitle + chrome.title.substring(at + chrome.startTitle.length);
        }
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

        return fetchFragment(url, RESULTS_TYPE, signal).then(function (doc) {
            var results = region(doc, 'results');
            var items = results ? results.querySelectorAll('ol.ctg-result-list > li.ctg-result-item') : [];
            var first = items.length ? items[0] : null;
            Array.prototype.forEach.call(items, function (item) {
                info.list.appendChild(item);
                initContent(item);
                markWatchlist(item);
            });
            area.classList.remove('instant-loading-more');
            button.disabled = false;
            button.textContent = button.getAttribute('data-label');
            saveState({instantMore: info.nextPage});
            updateMore();
            return first;
        }, function (error) {
            area.classList.remove('instant-loading-more');
            button.disabled = false;
            button.textContent = signal.aborted ? button.getAttribute('data-label') : info.box.getAttribute('data-retry');
            throw error;
        });
    }

    // Suchformular

    function tokenInput() {
        return $('.searchForm .inputType-text').first();
    }

    function textInput() {
        return document.querySelector('.searchForm .token-input-input-token input');
    }

    function queryFromForm() {
        var hidden = tokenInput();
        var tokens = hidden.data('tokenInputObject') ? $.map(hidden.tokenInput('get'), function (token) {
            return token.id;
        }).join(TOKEN_DELIMITER) : '';
        var text = $.trim($('.searchForm .token-input-input-token input').val() || '');
        return {name: hidden.attr('name'), value: $.trim(tokens + ' ' + text), tokens: tokens};
    }

    /**
     * URL der aktuellen Trefferliste mit neuer Suchanfrage im Suchschlitz: Facetten, übrige Suchfelder (erweiterte
     * Suche, redaktionelle Einstiege), Sortierung und Trefferzahl bleiben, Seite 1.
     */
    function searchUrl() {
        var query = queryFromForm();
        var name = query.name || PREFIX + '[q][default]';
        var url = new URL((pendingUrl || window.location).href);
        url.hash = '';
        if (!isListUrl(url)) {
            // z.B. erster Aufruf ohne Parameter oder Detailseite: Ziel des Formulars verwenden
            url = new URL($('.searchForm').attr('action') || window.location.href, window.location.href);
            url.hash = '';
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
     */
    function searchWith(url, historyMode, single, typing) {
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
        load(url, {history: same ? 'replace' : historyMode, single: single, typing: !!typing});
    }

    function search(historyMode, single, typing) {
        searchWith(targetUrl(), historyMode, single, typing);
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

    // Kopf: Namen und Werke

    function tokenIds() {
        var hidden = tokenInput();
        return hidden.data('tokenInputObject') ? $.map(hidden.tokenInput('get'), function (token) {
            return token.id;
        }) : [];
    }

    function clearSuggestions() {
        // Hinweis aus data-empty-text per CSS
        suggestList.replaceChildren();
    }

    function renderSuggestions(items) {
        var tokens = tokenIds();
        var entities = items.filter(function (item) {
            return isEntitySuggestion(item) && tokens.indexOf(item.id) === -1;
        });
        if (!entities.length) {
            var none = document.createElement('span');
            none.className = 'ctg-hd-suggest-hint';
            none.textContent = suggestList.getAttribute('data-none-text') || '';
            suggestList.replaceChildren(none);
            return;
        }
        var addTitle = suggestList.getAttribute('data-add-title') || '%s';
        suggestList.replaceChildren.apply(suggestList, entities.map(function (item, index) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'ctg-hd-suggest-chip';
            // nur der erste Chip per Tab erreichbar, weiter mit den Pfeiltasten
            button.tabIndex = index === 0 ? 0 : -1;
            // Icon und Text wie die Token im Suchschlitz (autocomplete.js)
            button.title = addTitle.replace('%s', DlaNormdataChip.fill(button, item));
            button.addEventListener('click', function () {
                addEntity(item);
            });
            return button;
        }));
    }

    function requestSuggestions() {
        window.clearTimeout(suggestTimer);
        if (suggestController) {
            suggestController.abort();
            suggestController = null;
        }
        var input = textInput();
        var text = input ? $.trim(input.value) : '';
        if (!text) {
            clearSuggestions();
            return;
        }
        // Mehrere Wörter: parallel auch nur das letzte Wort abfragen ("rilke kaf" -> Kafka); der ganze Text hat
        // Vorrang, wenn er Namen und Werke liefert ("thomas mann")
        var words = text.split(/\s+/);
        var lastWord = words.length > 1 ? words[words.length - 1] : '';
        suggestTimer = window.setTimeout(function () {
            suggestController = new AbortController();
            var signal = suggestController.signal;
            var requests = [fetchSuggestions(text, signal)];
            if (lastWord.length > 1) {
                requests.push(fetchSuggestions(lastWord, signal));
            }
            Promise.all(requests)
                .then(function (results) {
                    if (signal.aborted) {
                        return;
                    }
                    var items = results[0];
                    if (results[1] && !items.some(isEntitySuggestion)) {
                        items = results[1];
                    }
                    renderSuggestions(items);
                })
                .catch(function () {
                    // Vorschläge sind optional
                });
        }, SUGGEST_DELAY);
    }

    /** Vorschläge der Autovervollständigung (Begriffe und Namen und Werke); bei Fehlern eine leere Liste */
    function fetchSuggestions(text, signal) {
        var url = new URL('/', window.location.href);
        url.searchParams.set('autocomplete', '1');
        url.searchParams.set('q', text.toLowerCase());
        return fetch(url.href, {credentials: 'same-origin', signal: signal, headers: {'Accept': 'application/json'}})
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            })
            .then(function (items) {
                return Array.isArray(items) ? items : [];
            }, function (error) {
                if (signal.aborted) {
                    throw error;
                }
                return [];
            });
    }

    function isEntitySuggestion(item) {
        return Boolean(item) && item.autocomplete === '0' && /^searchEntity_id_mv:/.test(item.id);
    }

    /** Namen oder Werk in den Suchschlitz übernehmen (auf der Trefferliste sucht die Instant Search neu) */
    function addEntity(item) {
        var hidden = tokenInput();
        if (!hidden.data('tokenInputObject')) {
            return;
        }
        hidden.tokenInput('add', item);
        hidden.trigger('change');
        clearSuggestions();
        var input = textInput();
        if (input) {
            input.focus();
        }
    }

    /** Pfeiltasten gehören dem Suchschlitz und den Chips (vor jquery.tokeninput.js, Capture-Phase) */
    function onHeaderKeydown(event) {
        var input = textInput();
        var target = event.target;
        if (input && target === input) {
            // ohne Text wählen die Pfeiltasten wie bisher Namen und Werke im Suchschlitz aus
            if (!input.value) {
                return;
            }
            if (event.key === 'ArrowDown') {
                var chips = suggestList.querySelectorAll('.ctg-hd-suggest-chip');
                event.preventDefault();
                event.stopPropagation();
                if (chips.length) {
                    // immer beim ersten Chip beginnen
                    chips.forEach(function (chip, index) {
                        chip.tabIndex = index === 0 ? 0 : -1;
                    });
                    chips[0].focus();
                }
            } else if (event.key === 'ArrowUp') {
                event.stopPropagation();
            }
            return;
        }
        if (!target.classList || !target.classList.contains('ctg-hd-suggest-chip')) {
            return;
        }
        var chips = Array.prototype.slice.call(suggestList.querySelectorAll('.ctg-hd-suggest-chip'));
        var index = chips.indexOf(target);
        var next = null;
        if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
            next = chips[index + 1];
        } else if (event.key === 'ArrowLeft') {
            next = chips[index - 1];
        } else if (event.key === 'Home') {
            next = chips[0];
        } else if (event.key === 'End') {
            next = chips[chips.length - 1];
        } else if ((event.key === 'ArrowUp' || event.key === 'Escape') && input) {
            event.preventDefault();
            input.focus();
            return;
        }
        if (next) {
            event.preventDefault();
            target.tabIndex = -1;
            next.tabIndex = 0;
            next.focus();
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
            var hadValue = !!$.trim(input.value);
            row.remove();
            if (!extendedRows.children.length) {
                addExtendedRow(null, '');
            }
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
        if (isListUrl(url)) {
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
        extendedNoDate.checked = isListUrl(url) && !!url.searchParams.get(PREFIX + '[q][not_date]');
        updateExtendedState();
        if (initial && (found || extendedNoDate.checked)) {
            setExtendedOpen(true);
        }
    }

    function initExtended() {
        extendedToggle = document.querySelector('.ctg-hd-extended-toggle');
        extendedPanel = extendedToggle ? document.getElementById(extendedToggle.getAttribute('aria-controls')) : null;
        if (!extendedPanel) {
            extendedPanel = null;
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
        extendedPanel.querySelector('.ctg-hd-extended-clear').addEventListener('click', function () {
            var hadValues = hasExtendedValues();
            extendedRows.replaceChildren();
            addExtendedRow(null, '');
            extendedNoDate.checked = false;
            extendedRows.querySelector('input').focus();
            if (hadValues) {
                applyExtended(false);
            } else {
                updateExtendedState();
            }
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

    function initHeader() {
        var row = document.querySelector('.ctg-hd-suggest');
        if (!row) {
            return;
        }
        suggestList = row.querySelector('.ctg-hd-suggest-list');
        row.hidden = false;

        $(document).on('input', '.searchForm .token-input-input-token input', requestSuggestions);
        // Vorschläge zum Suchtext einer geladenen Suche beim ersten Fokus
        $(document).on('focusin', '.searchForm .token-input-input-token input', function () {
            if (!suggestList.children.length && $.trim(this.value)) {
                requestSuggestions();
            }
        });
        // Namen und Werke hinzugefügt oder entfernt, Suchfeld geleert
        $(document).on('change', '.searchForm .inputType-text', requestSuggestions);
        document.addEventListener('keydown', onHeaderKeydown, true);
        document.addEventListener('click', rememberRawLabel, true);

        initExtended();

        // ohne Trefferliste: Felder der erweiterten Suche beim Absenden mitnehmen
        $(document).on('submit', '.searchForm', function (event) {
            if (!area && hasExtendedValues()) {
                event.preventDefault();
                window.location.assign(extendedUrl().href);
            }
        });
    }

    // Trefferliste

    function bind() {
        // Links in Treffer- und Facettenspalte und in der Werkzeugzeile (Filter-Chips)
        document.addEventListener('click', function (event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }
            var link = event.target.closest('a[href]');
            if (!link || link.target || link.hasAttribute('download') || link.getAttribute('href').charAt(0) === '#') {
                return;
            }
            if (!area.contains(link) && !link.closest('[data-instant-target="toolbar"]')) {
                return;
            }
            var url = new URL(link.href, window.location.href);
            url.hash = '';
            if (!isListUrl(url)) {
                return;
            }
            event.preventDefault();
            typingPushed = false;
            load(url, {history: 'push', scroll: !!link.closest('.ctg-pager-actions'), single: true});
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

        // Suchformular
        $(document).on('submit', '.searchForm', function (event) {
            event.preventDefault();
            // jquery.tokeninput.js hängt beim Absenden den Text an das versteckte Feld an und sperrt weitere
            // Absendungen: beides zurücksetzen, die Anfrage wird hier aus Token und Text gebildet
            $(this).removeData('submitted');
            var query = queryFromForm();
            var hidden = tokenInput();
            if (hidden.data('tokenInputObject')) {
                hidden.val(query.tokens);
            }
            window.clearTimeout(extendedTimer);
            typingPushed = false;
            search('push', true);
        });

        $(document).on('input', '.searchForm .token-input-input-token input', function () {
            searchWhileTyping();
            scrollToHeader();
        });

        // Namen und Werke hinzugefügt oder entfernt (jquery.tokeninput.js löst change am versteckten Feld aus),
        // Suchfeld geleert (dla-opac-ng.js); keine Detailansicht bei einem Treffer, meist wird weitergetippt
        $(document).on('change', '.searchForm .inputType-text', function () {
            typingPushed = false;
            search('push', false);
        });

        window.addEventListener('popstate', function (event) {
            var url = new URL(window.location.href);
            url.hash = '';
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
            load(url, {history: 'none', restore: event.state});
        });

        // Scrollposition für Zurück (z.B. von einer Detailseite) und Neuladen merken
        window.addEventListener('pagehide', function () {
            saveState({instantScroll: window.scrollY});
        });
    }

    /**
     * Nach Zurück/Vor: Text im Suchfeld an die URL anpassen. false, wenn sich die Namen und Werke (Token)
     * unterscheiden; die Seite wird dann neu geladen, damit jquery.tokeninput.js sie wiederherstellt.
     */
    function syncFormWithUrl(url) {
        var query = queryFromForm();
        var value = url.searchParams.get(query.name || PREFIX + '[q][default]') || '';
        // wie jquery.tokeninput.js beim Laden der Seite
        var entities = value.match(/searchEntity_id_mv:\w*/g) || [];
        if (entities.join(TOKEN_DELIMITER) !== query.tokens) {
            return false;
        }
        var text = value;
        entities.forEach(function (entity) {
            text = text.replace(entity, '');
        });
        $('.searchForm .token-input-input-token input').val($.trim(text));
        return true;
    }

    window.DlaInstantSearch = {navigate: navigate};

    $(function () {
        area = document.querySelector('#content-area[data-instant-search]');
        initHeader();
        if (!area) {
            return;
        }
        // Scrollposition stellt restorePosition her (erst nach dem Anhängen nachgeladener Seiten)
        if ('scrollRestoration' in window.history) {
            window.history.scrollRestoration = 'manual';
        }
        var url = new URL(window.location.href);
        url.hash = '';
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
            initChrome();
            shownKey = urlKey(startUrl);
            setStartState(true);
            loadStartFacets();
            restorePosition(window.history.state);
            return;
        }
        shownKey = urlKey(url);
        shownUrl = url;
        shownNumfound = $('.dataservice-search-download').attr('data-numfound') || null;
        updateMore();
        labelRawChips();
        restorePosition(window.history.state);
    });
})(jQuery);
