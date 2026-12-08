/**
 * Wortergänzung im Suchschlitz (Ghost Text, Versuch).
 *
 * Beim Tippen ergänzt ein grauer Text das letzte Wort, z.B. "schachn" → "schachn|ovelle". Tab oder Pfeil rechts
 * (Cursor am Ende) übernimmt die Ergänzung, Escape blendet sie aus. Die Vorschläge liefert das Solr-Wörterbuch
 * "text" (häufige Wörter und Wortfolgen aus den Titeln) über Classes/Ajax/Completion.php.
 *
 * Der graue Text liegt über dem Textfeld (pointer-events: none) und wiederholt die Eingabe unsichtbar, damit die
 * Ergänzung direkt dahinter steht. Screenreader erhalten die Ergänzung über eine Statusmeldung (role="status").
 * Eine Ergänzung gibt es nur, wenn der Cursor am Ende steht, das letzte Wort mindestens MIN_LENGTH Zeichen hat
 * und die Eingabe in das Feld passt.
 */
(function () {
    'use strict';

    var DELAY = 100;
    var MIN_LENGTH = 2;
    // Das Wörterbuch berücksichtigt bis zu drei vorangehende Wörter (ngrams 4 in solrconfig.xml)
    var CONTEXT_WORDS = 4;
    var PARAMETER = 'tx_dlaopacng_completion';
    var LAST_WORD = /[\p{L}\p{N}]{2,}$/u;

    var input = document.querySelector('.searchForm .inputType-text');
    var wrapper = input && input.closest('[data-completion-url]');
    if (!wrapper || !window.fetch) {
        return;
    }

    var url = wrapper.getAttribute('data-completion-url');
    var statusText = wrapper.getAttribute('data-completion-status') || '%s';
    var status = wrapper.querySelector('[role="status"]');

    var ghost = document.createElement('span');
    ghost.className = 'ctg-ghost';
    ghost.setAttribute('aria-hidden', 'true');
    var typed = document.createElement('span');
    typed.className = 'ctg-ghost-typed';
    var rest = document.createElement('span');
    rest.className = 'ctg-ghost-rest';
    ghost.append(typed, rest);
    ghost.hidden = true;
    input.after(ghost);

    var completion = '';
    var timer = null;
    var controller = null;
    var cache = new Map();

    input.addEventListener('input', update);
    input.addEventListener('blur', hide);
    input.addEventListener('click', hide);
    // Text aus der URL übernommen (instant-search.js, per jQuery ausgelöst)
    if (window.jQuery) {
        window.jQuery(input).on('dla:search-synced', hide);
    }
    input.addEventListener('keydown', function (event) {
        if (!completion) {
            return;
        }
        if ((event.key === 'Tab' && !event.shiftKey && !event.altKey && !event.ctrlKey && !event.metaKey)
            || (event.key === 'ArrowRight' && atEnd())) {
            event.preventDefault();
            accept();
        } else if (event.key === 'Escape') {
            // Ergänzung ausblenden, ohne weitere Escape-Aktionen der Seite auszulösen
            event.stopPropagation();
            hide();
        } else if (event.key !== 'Shift') {
            hide();
        }
    });

    function update() {
        hide();
        window.clearTimeout(timer);
        var context = contextOf(input.value);
        if (!context || !atEnd()) {
            return;
        }
        if (cache.has(context)) {
            show(cache.get(context));
            return;
        }
        timer = window.setTimeout(function () {
            if (controller) {
                controller.abort();
            }
            controller = new AbortController();
            var separator = url.indexOf('?') === -1 ? '?' : '&';
            fetch(url + separator + PARAMETER + '=' + encodeURIComponent(context), {signal: controller.signal})
                .then(function (response) {
                    return response.ok ? response.json() : [];
                })
                .then(function (terms) {
                    terms = Array.isArray(terms) ? terms : [];
                    cache.set(context, terms);
                    if (contextOf(input.value) === context && atEnd()) {
                        show(terms);
                    }
                })
                .catch(function () {
                    // abgebrochen oder nicht erreichbar: ohne Ergänzung weiter
                });
        }, DELAY);
    }

    /** Letzte Wörter der Eingabe (kleingeschrieben), wenn sie mit einem Wort aus Buchstaben oder Ziffern endet */
    function contextOf(value) {
        if (!LAST_WORD.test(value)) {
            return '';
        }
        var words = value.toLowerCase().split(/\s+/).filter(Boolean);
        return words.slice(-CONTEXT_WORDS).join(' ');
    }

    function atEnd() {
        return document.activeElement === input
            && input.selectionStart === input.value.length
            && input.selectionEnd === input.value.length;
    }

    /** Erster Vorschlag, der das letzte Wort verlängert; ist das Wort selbst häufiger, keine Ergänzung */
    function pick(terms) {
        var words = contextOf(input.value).split(' ');
        for (var i = 0; i < terms.length; i++) {
            var term = String(terms[i]).toLowerCase();
            // Vorschläge mit mehreren Wörtern (z.B. "rilke kafka") gegen ebenso viele Wörter der Eingabe prüfen
            var count = Math.min(term.split(' ').length, words.length);
            var tail = words.slice(-count).join(' ');
            if (term === tail) {
                return '';
            }
            if (term.indexOf(tail) === 0) {
                return term.slice(tail.length).split(' ')[0];
            }
        }
        return '';
    }

    function show(terms) {
        var value = input.value;
        var addition = pick(terms);
        if (!addition) {
            return;
        }
        // Großbuchstaben übernehmen, wenn das Wort ganz großgeschrieben ist (z.B. "DL" → "DLA")
        var word = LAST_WORD.exec(value)[0];
        if (word === word.toUpperCase() && word !== word.toLowerCase()) {
            addition = addition.toUpperCase();
        }
        var style = window.getComputedStyle(input);
        ['fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'letterSpacing'].forEach(function (property) {
            ghost.style[property] = style[property];
        });
        ghost.style.paddingLeft = style.paddingLeft;
        ghost.style.width = input.offsetWidth + 'px';
        ghost.style.height = input.offsetHeight + 'px';
        ghost.style.lineHeight = input.offsetHeight + 'px';
        ghost.style.left = input.offsetLeft + 'px';
        ghost.style.top = input.offsetTop + 'px';
        typed.textContent = value;
        rest.textContent = addition;
        ghost.hidden = false;
        // passt die Eingabe samt Ergänzung nicht ins Feld, ist der Text verschoben: keine Ergänzung
        if (typed.offsetWidth + rest.offsetWidth > input.clientWidth - parseFloat(style.paddingLeft)
            - parseFloat(style.paddingRight) || input.scrollLeft > 0) {
            hide();
            return;
        }
        completion = addition;
        if (status) {
            status.textContent = statusText.replace('%s', word + addition);
        }
    }

    function hide() {
        completion = '';
        ghost.hidden = true;
        if (status) {
            status.textContent = '';
        }
    }

    function accept() {
        input.value += completion;
        hide();
        // Instant Search und Zurücksetzen-Icon wie beim Tippen
        input.dispatchEvent(new Event('input', {bubbles: true}));
    }
}());
