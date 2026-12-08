/**
 * Hierarchische Facetten (Partial Facets/Facet/Decisiontree.html, z.B. Personen und Körperschaften, Sprache, Ort):
 * Ein Klick auf einen Wert lädt dessen Unterwerte (Ajax/Decisiontree.php, bis zu zwei Felder, z.B. Beziehung und
 * Rolle) und zeigt sie darunter als eigene Liste an. Bäume mit aktiver Auswahl klappen beim Laden der Seite bzw.
 * nach dem Austausch der Facetten durch die Instant Search (Ereignis dla:facets-updated) von selbst auf.
 */
(function ($) {
    'use strict';

    var PREFIX = 'tx_find_find[facet]';
    var SEPARATOR = '␝';

    function currentUrl() {
        var url = new URL(window.location.href);
        url.searchParams.delete('cHash');
        url.hash = '';
        return url;
    }

    function parameter(field, term) {
        return PREFIX + '[' + field + '][' + term + ']';
    }

    /** Wert des Baums, Parameter für "Alle" und Felder der Unterwerte (data-field1/2) */
    function treeInfo(link) {
        var value = String(link.closest('li').attr('data-value'));
        return {
            value: value,
            origin: parameter(link.data('fieldorigin'), value),
            fields: [link.data('field1'), link.data('field2')].filter(function (field) {
                return typeof field !== 'undefined' && field !== '';
            })
        };
    }

    /** Auswahlkreis und Text als Link; aktive Werte mit Haken, ein Klick hebt die Auswahl auf */
    function item(href, label, count, active, term) {
        var attributes = {href: href, rel: 'nofollow'};
        if (term !== undefined) {
            attributes['data-completefacet'] = term;
        }
        // der Kreis wiederholt nur den Textlink daneben: für Screenreader und Tastatur ausgeblendet
        var icon = $('<a>', $.extend({'aria-hidden': 'true', tabindex: '-1'}, attributes)).toggleClass('activeFacet', active)
            .append($('<span>').addClass('icon ' + (active ? 'bel-ok01' : 'bel-kreis01')));
        var text = $('<a>', attributes).toggleClass('activeFacet', active)
            .append(document.createTextNode(label + ' '))
            .append($('<em>').text(count));
        return $('<li>').append(icon, text);
    }

    function loadTree(link) {
        var container = link.parent('div');
        if (container.children('ul.rolerelation').length || link.data('loading')) {
            return;
        }
        link.data('loading', true);

        var tree = treeInfo(link);
        var fields = tree.fields;

        $.ajax({url: link.data('url'), dataType: 'json'}).done(function (data) {
            var list = $('<ul class="rolerelation"></ul>');
            var base = currentUrl();

            // "Alle": der Wert selbst ohne Unterauswahl
            var allActive = base.searchParams.get(tree.origin) === '1';
            var allHref = link.siblings('a.link-action-all').prop('href');
            if (allActive) {
                var withoutAll = new URL(base);
                withoutAll.searchParams.delete(tree.origin);
                allHref = withoutAll.href;
            }
            list.append(item(allHref, link.data('all') || 'Alle', link.children('em').text(), allActive));

            $.each(data, function (index, values) {
                var field = fields[index];
                if (!field) {
                    return;
                }
                for (var i = 0; i < values.length; i += 2) {
                    var term = String(values[i]);
                    var key = parameter(field, term);
                    var url = new URL(base);
                    var active = url.searchParams.get(key) === '1';
                    if (active) {
                        url.searchParams.delete(key);
                    } else {
                        url.searchParams.append(key, '1');
                    }
                    if (index === 1 && i === 0) {
                        list.append('<li class="rolerelation-separator" aria-hidden="true"></li>');
                    }
                    list.append(item(url.href, term.split(SEPARATOR)[1] || term, values[i + 1], active, term));
                }
            });
            container.append(list);
        }).always(function () {
            link.removeData('loading');
        });
    }

    /** Bäume aufklappen, in denen ein Unterwert oder "Alle" ausgewählt ist */
    function openActiveTrees(root) {
        var keys = Array.from(currentUrl().searchParams.keys());
        $(root).find('a.decisiontree').each(function () {
            var link = $(this);
            var tree = treeInfo(link);
            // Unterwerte: Parameter beginnt mit dem Wert und dem Trennzeichen
            var prefixes = tree.fields.map(function (field) {
                return PREFIX + '[' + field + '][' + tree.value + SEPARATOR;
            });
            var active = keys.some(function (key) {
                return key === tree.origin || prefixes.some(function (prefix) {
                    return key.indexOf(prefix) === 0;
                });
            });
            if (active) {
                loadTree(link);
            }
        });
    }

    // delegiert, damit der Handler auch nach dem Austausch der Facetten durch die Instant Search greift
    $(document).on('click', '.decisiontree', function (event) {
        event.preventDefault();
        var link = $(this);
        var list = link.parent('div').children('ul.rolerelation');
        if (list.length) {
            list.toggle();
        } else {
            loadTree(link);
        }
    });

    $(function () {
        openActiveTrees(document);
    });
    document.addEventListener('dla:facets-updated', function (event) {
        openActiveTrees(event.target);
    });
}(jQuery));
