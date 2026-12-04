/**
 * Instant Search für die Trefferliste.
 *
 * Aktiv nur, wenn #content-area das Attribut data-instant-search trägt (TypoScript
 * plugin.tx_find.settings.instantSearch, gesetzt über die Umgebungsvariable opacInstantSearch=1).
 *
 * Statt die ganze Seite neu zu laden, werden Trefferliste und Facetten über zwei Fragment-Seitentypen
 * nachgeladen (siehe Configuration/TypoScript/setup.ts, tx_find_instant_results und tx_find_instant_facets):
 *   1. Treffer (schnell, Solr zählt keine Facetten): Trefferzahl, Trefferspalte
 *   2. Facetten und Relevante Namen und Werke (rows=0)
 * Die URL im Browser wird per History API mitgeführt, Zurück/Vor lädt die jeweilige Suche.
 *
 * Abgefangen werden:
 *   - Links in Treffer- und Facettenspalte, die auf die Trefferliste dieser Seite führen (Facetten, Blättern)
 *   - Sortierung und Trefferzahl pro Seite (über dlaNavigate in dla-opac-ng.js)
 *   - das einfache Suchformular: Absenden, Eingabe (verzögert), Hinzufügen/Entfernen von Namen und Werken
 *   - die Reiter für den Medientyp über dem Suchfeld
 * Bei Fehlern (z.B. 403 ohne Proof-of-Work-Cookie, Solr nicht erreichbar) wird die Seite normal geladen.
 */
(function ($) {
    'use strict';

    // Seitentypen der Fragmente, siehe setup.ts und Classes/Middleware/InstantFragmentMiddleware.php
    var RESULTS_TYPE = '2026120401';
    var FACETS_TYPE = '2026120402';
    var PREFIX = 'tx_find_find';
    var TYPING_DELAY = 300;

    var area = null;
    var controller = null;
    // zuletzt angezeigte Trefferliste (siehe urlKey)
    var shownKey = null;
    // Ziel eines laufenden Ladevorgangs: Grundlage für weitere Änderungen, bevor die URL umgestellt ist
    var pendingUrl = null;
    var pendingOptions = null;
    // Trefferzahl der angezeigten Liste
    var shownNumfound = null;
    var typingTimer = null;
    // Während einer Eingabe nur einen History-Eintrag anlegen, danach ersetzen
    var typingPushed = false;
    // Von Hand auf- oder zugeklappte Facetten (id => sichtbar), bleiben beim Austausch erhalten
    var facetOpen = {};
    // Trennzeichen der Namen und Werke im Suchfeld, wie tokenDelimiter in jquery.tokeninput.js
    var TOKEN_DELIMITER = ' ';

    // Medientyp-Reiter über dem Suchfeld und die Facette, die sie jeweils aktiv markiert (siehe Form.html)
    var TABS = {
        gedrucktes: ['Medientypen', 'Gedrucktes'],
        handschriften: ['Medientypen', 'Handschriften'],
        picsandobjects: ['Medientypen', 'Bilder und Objekte'],
        audio: ['MedientypenHidden', 'Video'],
        normdaten: ['DatenbestandHidden', null]
    };

    /** Pfad ohne abschließenden Schrägstrich (/find/ und /find sind dieselbe Seite) */
    function path(url) {
        return url.pathname.replace(/\/+$/, '');
    }

    /** URL auf die Trefferliste dieser Seite (gleicher Pfad, nur Parameter des Such-Plugins, keine Detailansicht)? */
    function isListUrl(url) {
        if (url.origin !== window.location.origin || path(url) !== path(window.location)) {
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
            } else if (/^tx_find_find\[(id|extended|extSearch|underlyingQuery)\]/.test(key)) {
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

    function fragmentUrl(url, type) {
        var fragment = new URL(url.href);
        fragment.hash = '';
        fragment.searchParams.delete('cHash');
        fragment.searchParams.set('type', type);
        return fragment.href;
    }

    function fetchFragment(url, type, signal) {
        if (signal.aborted) {
            return Promise.reject(new Error('aborted'));
        }
        return fetch(fragmentUrl(url, type), {
            credentials: 'same-origin',
            signal: signal,
            headers: {'Accept': 'text/html'}
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            return response.text();
        }).then(function (html) {
            // Antwort einer inzwischen abgelösten Anfrage nicht mehr anzeigen
            if (signal.aborted) {
                throw new Error('aborted');
            }
            return new DOMParser().parseFromString(html, 'text/html');
        });
    }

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

    /** Medientyp-Reiter über dem Suchfeld als aktiv markieren (sonst nur beim Laden der Seite gesetzt) */
    function updateTabs(url) {
        var args = pluginArguments(url);
        var facets = args.facet || Object.create(null);
        var anyActive = false;
        Object.keys(TABS).forEach(function (id) {
            var facet = facets[TABS[id][0]];
            var active = !!facet && (TABS[id][1] === null ? Object.keys(facet).length > 0 : !!facet[TABS[id][1]]);
            anyActive = anyActive || active;
            $('#' + id).toggleClass('ctg-hd-active', active);
        });
        var hiddenActive = ['Medientypen', 'MedientypenHidden', 'DatenbestandHidden'].some(function (id) {
            return facets[id] && Object.keys(facets[id]).length > 0;
        });
        $('#gesamtbestand').toggleClass('ctg-hd-active', !hiddenActive && !anyActive);
    }

    function applyResults(doc, url) {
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

        var countTemplate = doc.querySelector('template[data-instant-region="count"]');
        var count = region(doc, 'count');
        if (count) {
            $('.ctg-info-text').empty().append(count);
            $('.dataservice-search-download').attr('data-numfound', countTemplate.getAttribute('data-numfound'))
                .removeData('numfound');
        }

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

        updateUnderlyingQuery(url);
        updateTabs(url);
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

    function setInert(selector, inert) {
        var element = area.querySelector(selector);
        if (element) {
            element.inert = inert;
        }
    }

    function updateHistory(url, mode) {
        if (mode === 'push') {
            window.history.pushState({instantSearch: true}, '', url.href);
        } else if (mode === 'replace') {
            window.history.replaceState({instantSearch: true}, '', url.href);
        }
    }

    /**
     * Trefferliste für url laden und austauschen.
     *
     * @param {URL} url Ziel (ohne Anker)
     * @param {object} options history: push|replace|none, scroll: Trefferliste in den sichtbaren Bereich holen,
     *                         single: bei genau einem Treffer wie bisher die Detailansicht öffnen
     *                         (redirectAllOneHitToDetail, die Weiterleitung übernimmt der Server)
     */
    function load(url, options) {
        var mode = options.history || 'push';
        // eine noch ausstehende Tipp-Suche würde diese Navigation (z.B. Zurück auf Seite 2) wieder ablösen
        if (!options.typing) {
            window.clearTimeout(typingTimer);
        }
        pendingUrl = url;
        pendingOptions = options;
        if (controller) {
            controller.abort();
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
            applyResults(doc, url);
            shownNumfound = countTemplate ? countTemplate.getAttribute('data-numfound') : null;
            updateHistory(url, mode);
            historyUpdated = true;
            if (options.typing) {
                // erst nach dem pushState: weitere Eingaben ersetzen diesen Eintrag
                typingPushed = true;
            }
            shownKey = urlKey(url);
            pendingUrl = null;
            pendingOptions = null;
            area.classList.remove('instant-loading');
            if (options.scroll && area.getBoundingClientRect().top < 0) {
                area.scrollIntoView();
            }
            return fetchFragment(url, FACETS_TYPE, signal);
        }).then(function (doc) {
            if (!doc) {
                return;
            }
            applyFacets(doc);
            area.classList.remove('instant-loading-facets');
            area.removeAttribute('aria-busy');
        }).catch(function (error) {
            if (signal.aborted) {
                return;
            }
            pendingUrl = null;
            pendingOptions = null;
            // z.B. Proof of Work erforderlich oder Fehler im Solr: Seite normal laden
            if (window.console) {
                window.console.warn('Instant Search: ' + error.message);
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

    // Suchformular

    function tokenInput() {
        return $('.searchForm .inputType-text').first();
    }

    function queryFromForm() {
        var hidden = tokenInput();
        var tokens = hidden.data('tokenInputObject') ? $.map(hidden.tokenInput('get'), function (token) {
            return token.id;
        }).join(TOKEN_DELIMITER) : '';
        var text = $.trim($('.searchForm .token-input-input-token input').val() || '');
        return {name: hidden.attr('name'), value: $.trim(tokens + ' ' + text), tokens: tokens};
    }

    /** URL der aktuellen Trefferliste mit neuer Suchanfrage (Facetten, Sortierung, Trefferzahl bleiben, Seite 1) */
    function searchUrl() {
        var query = queryFromForm();
        var url = new URL((pendingUrl || window.location).href);
        url.hash = '';
        if (!isListUrl(url)) {
            // z.B. erster Aufruf ohne Parameter: Ziel des Formulars verwenden
            url = new URL($('.searchForm').attr('action') || window.location.href, window.location.href);
            url.hash = '';
        }
        var remove = [];
        url.searchParams.forEach(function (value, key) {
            if (key.indexOf(PREFIX + '[q]') === 0 || key === PREFIX + '[page]' || key === 'cHash') {
                remove.push(key);
            }
        });
        remove.forEach(function (key) {
            url.searchParams.delete(key);
        });
        url.searchParams.set(query.name || PREFIX + '[q][default]', query.value);
        return url;
    }

    /**
     * @param {string} historyMode push|replace
     * @param {boolean} single bei genau einem Treffer die Detailansicht öffnen (nicht beim Tippen)
     * @param {boolean} typing Suche während der Eingabe
     */
    function search(historyMode, single, typing) {
        window.clearTimeout(typingTimer);
        var url = searchUrl();
        if (path(url) !== path(window.location)) {
            window.location.assign(url.href);
            return;
        }
        var current = pendingUrl || new URL(window.location.href);
        if (urlKey(url) === urlKey(current)) {
            // Absenden derselben Suche: nur noch prüfen, ob sie genau einen Treffer hat
            if (single && pendingOptions && pendingUrl) {
                pendingOptions.single = true;
            } else if (single && shownNumfound === '1') {
                window.location.assign(url.href);
            }
            return;
        }
        load(url, {history: historyMode, single: single, typing: !!typing});
    }

    function searchWhileTyping() {
        window.clearTimeout(typingTimer);
        typingTimer = window.setTimeout(function () {
            search(typingPushed ? 'replace' : 'push', false, true);
        }, TYPING_DELAY);
    }

    /**
     * Versteckte Facettenfelder des Suchformulars (Form.html: Medientyp-Reiter und Facetten mit fixed = 1) an die
     * aktuelle Trefferliste anpassen, bevor das Formular normal abgeschickt wird (erweiterte Suche). Sie werden
     * beim Laden der Seite erzeugt und wären nach einem Wechsel per Instant Search veraltet.
     */
    function syncFormFacets(form) {
        var ids = ['Medientypen', 'MedientypenHidden', 'DatenbestandHidden']
            .concat(($(form).attr('data-fixed-facets') || '').split(/\s+/).filter(Boolean));
        var isFormFacet = function (key) {
            return ids.some(function (id) {
                return key.indexOf(PREFIX + '[facet][' + id + '][') === 0;
            });
        };
        $(form).find('input[type="hidden"]').filter(function () {
            return isFormFacet(this.name || '');
        }).remove();
        var current = new URL((pendingUrl || window.location).href);
        current.searchParams.forEach(function (value, key) {
            if (isFormFacet(key)) {
                $('<input type="hidden">').attr('name', key).val('1').prependTo(form);
            }
        });
    }

    function extendedSearchActive() {
        return $('.extended-search').is(':visible');
    }

    function bind() {
        // Links in Treffer- und Facettenspalte
        document.addEventListener('click', function (event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }
            var link = event.target.closest('a[href]');
            if (!link || link.target || link.hasAttribute('download') || link.getAttribute('href').charAt(0) === '#') {
                return;
            }
            var inColumns = area.contains(link);
            var tab = !inColumns && (TABS.hasOwnProperty(link.id) || link.id === 'gesamtbestand');
            if (!inColumns && !tab) {
                return;
            }
            var url = new URL(link.href, window.location.href);
            url.hash = '';
            if (tab) {
                // Reiter wurden beim Laden der Seite mit der damaligen Suchanfrage erzeugt: Suchanfrage aus dem
                // Suchfeld übernehmen
                var query = queryFromForm();
                var remove = [];
                url.searchParams.forEach(function (value, key) {
                    if (key.indexOf(PREFIX + '[q]') === 0) {
                        remove.push(key);
                    }
                });
                remove.forEach(function (key) {
                    url.searchParams.delete(key);
                });
                url.searchParams.set(query.name || PREFIX + '[q][default]', query.value);
                // ebenso die aktuelle Trefferzahl pro Seite (wie Form.html beim Laden der Seite)
                var count = new URL((pendingUrl || window.location).href).searchParams.get(PREFIX + '[count]');
                url.searchParams.delete(PREFIX + '[count]');
                if (count !== null) {
                    url.searchParams.set(PREFIX + '[count]', count);
                }
            }
            if (!isListUrl(url)) {
                return;
            }
            event.preventDefault();
            typingPushed = false;
            load(url, {history: 'push', scroll: inColumns && !!link.closest('.ctg-pager-actions'), single: true});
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
            if (extendedSearchActive()) {
                // normales Absenden, mit den Facetten der aktuellen Trefferliste
                syncFormFacets(this);
                return;
            }
            event.preventDefault();
            // jquery.tokeninput.js hängt beim Absenden den Text an das versteckte Feld an und sperrt weitere
            // Absendungen: beides zurücksetzen, die Anfrage wird hier aus Token und Text gebildet
            $(this).removeData('submitted');
            var query = queryFromForm();
            var hidden = tokenInput();
            if (hidden.data('tokenInputObject')) {
                hidden.val(query.tokens);
            }
            typingPushed = false;
            search('push', true);
        });

        $(document).on('input', '.searchForm .token-input-input-token input', function () {
            if (!extendedSearchActive()) {
                searchWhileTyping();
            }
        });

        // Namen und Werke hinzugefügt oder entfernt (jquery.tokeninput.js löst change am versteckten Feld aus);
        // keine Detailansicht bei einem Treffer, meist wird weitergetippt
        $(document).on('change', '.searchForm .inputType-text', function () {
            if (!extendedSearchActive()) {
                typingPushed = false;
                search('push', false);
            }
        });

        // Suchvorschlag ohne Normdaten übernommen: jquery.tokeninput.js setzt bei mousedown nur den Text, ohne
        // input-Ereignis, und entfernt danach die Einträge. Deshalb vorher in der Capture-Phase erfassen.
        document.addEventListener('mousedown', function (event) {
            if (event.button !== 0 || !event.target.closest || !event.target.closest('.token-input-dropdown li')) {
                return;
            }
            window.setTimeout(function () {
                if (!extendedSearchActive()) {
                    searchWhileTyping();
                }
            }, 0);
        }, true);

        window.addEventListener('popstate', function () {
            var url = new URL(window.location.href);
            url.hash = '';
            // z.B. Zurück über einen Anker derselben Trefferliste; läuft noch eine andere Anfrage, wird sie durch
            // load() abgelöst
            if (urlKey(url) === shownKey && !pendingUrl) {
                return;
            }
            if (!isListUrl(url) || !syncFormWithUrl(url)) {
                window.location.reload();
                return;
            }
            typingPushed = false;
            load(url, {history: 'none'});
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
        if (!area) {
            return;
        }
        window.history.replaceState({instantSearch: true}, '', window.location.href);
        shownKey = urlKey(new URL(window.location.href));
        shownNumfound = $('.dataservice-search-download').attr('data-numfound') || null;
        bind();
    });
})(jQuery);
