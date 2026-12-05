

$( document ).ready(function() {
        activateNormdataAutocomplete();
});

/**
 * Name oder Werk als Chip: Icon nach Typ (Person, Werk, sonst Körperschaft o.ä.) und Text, bei Werken
 * ("Name (Lebensdaten). Titel") der Titel mit Nachnamen. Für die Vorschläge unter dem Suchschlitz
 * (instant-search.js) und die ausgewählten Token im Suchschlitz.
 */
var DlaNormdataChip = {
    icon: function (id) {
        var type = String(id).replace(/^searchEntity_id_mv:/, '').substring(0, 2);
        return {PE: 'bel-nutzer', AK: 'bel-buch'}[type] || 'bel-idkarte';
    },

    /** Text der Autovervollständigung (mit HTML-Entities) als reiner Text */
    term: function (item) {
        var text = String(item.normalized || item.term || '');
        return new DOMParser().parseFromString(text, 'text/html').documentElement.textContent;
    },

    /** Icon und Text an element anhängen; gibt den vollständigen Text zurück (z.B. für title) */
    fill: function (element, item) {
        var term = this.term(item);
        var work = term.match(/^(.*?\(\d{0,4}-?\d{0,4}\))\. (.+)$/);
        var icon = document.createElement('span');
        icon.className = 'icon ' + this.icon(item.id);
        icon.setAttribute('aria-hidden', 'true');
        var text = document.createElement('span');
        text.textContent = work ? work[2] : term;
        element.append(icon, text);
        if (work) {
            var sub = document.createElement('span');
            sub.className = 'ctg-hd-suggest-sub';
            sub.textContent = ' · ' + work[1].replace(/\s*\(.*$/, '').replace(/,.*$/, '');
            element.appendChild(sub);
        }
        return term;
    }
};

function activateNormdataAutocomplete() {

    $( document ).ready(function() {

        // Mit Vorschlagszeile (.ctg-hd-suggest) nur noch Anzeige der ausgewählten Namen und Werke im Suchschlitz:
        // Vorschläge zeigt instant-search.js als Chips unter dem Suchschlitz (eigene Anfragen an /?autocomplete=1),
        // die Liste hier bleibt aus. Ohne Vorschlagszeile (settings.searchOnly) bleibt die bisherige Liste.
        $(".inputType-text").tokenInput("/?autocomplete=1", {
            minChars: document.querySelector('.ctg-hd-suggest') ? Infinity : 1,
            propertyToSearch: "term",
            resultsFormatter: function(item){
                // if (item.term != item.normalized && item.term != item.id) {
                //     var output = '<li class="autocomplete-list-li">' +
                //         "<div style='display: inline-block; padding-left: 30px;'><div class='normalized'>" + item.term + " → siehe " + item.normalized + " </div>";
                //
                //     // output += "<div class='term'>Pseudonym: " + item.term + "</div></div></li>";
                // } else {
                if (item.autocomplete == '1') {
                    var output = '<li class="autocomplete-list-li">' + "<div style='display: inline-block; padding-left: 10px;'><div class='normalized'>" + item.normalized + "</div>";
                } else {
                    var output = '<li class="autocomplete-list-li normdata-autocomplete">' + "<div style='display: inline-block; padding-left: 10px;'><div class='normalized'>" + item.normalized + "</div>";
                }

                // }
                output += "</li>";
                return output;
            },
            // ausgewählte Namen und Werke im Suchschlitz wie die Vorschläge darunter (DlaNormdataChip)
            tokenFormatter: function(item) {
                var li = document.createElement('li');
                var chip = document.createElement('p');
                chip.className = 'ctg-token-chip';
                li.title = DlaNormdataChip.fill(chip, item);
                li.appendChild(chip);
                return li;
            }
        });
        // das sichtbare Eingabefeld legt jquery.tokeninput.js an: Beschriftung vom ursprünglichen Feld übernehmen
        $(".inputType-text").each(function () {
            $('#token-input-' + this.id).attr('aria-label', this.getAttribute('aria-label'));
        });
    });
}

function createCookie(name, value, days) {
    var expires;

    if (days) {
        var date = new Date();
        date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
        expires = "; expires=" + date.toGMTString();
    } else {
        expires = "";
    }
    document.cookie = encodeURIComponent(name) + "=" + encodeURIComponent(value) + expires + "; path=/";
}

function readCookie(name) {
    var nameEQ = encodeURIComponent(name) + "=";
    var ca = document.cookie.split(';');
    for (var i = 0; i < ca.length; i++) {
        var c = ca[i];
        while (c.charAt(0) === ' ')
            c = c.substring(1, c.length);
        if (c.indexOf(nameEQ) === 0)
            return decodeURIComponent(c.substring(nameEQ.length, c.length));
    }
    return null;
}

function eraseCookie(name) {
    createCookie(name, "", -1);
}