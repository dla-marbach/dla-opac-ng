# Basiskonfiguration des Such-Plugins (ehemals Extension dla/find, Fork von subugoe/typo3-find)
@import 'EXT:dla_opac_ng/Configuration/TypoScript/Find/setup.typoscript'

# CSS
page.includeCSS.nouislider = EXT:dla_opac_ng/Resources/Public/CSS/nouislider.css
page.includeCSS.opac-ng = EXT:dla_opac_ng/Resources/Public/CSS/opac-ng.css
page.includeCSS.belugino = EXT:dla_opac_ng/Resources/Public/CSS/belugino.css
page.includeCSS.catalog = EXT:dla_opac_ng/Resources/Public/CSS/catalog.css
page.includeCSS.videojs = EXT:dla_opac_ng/Resources/Public/CSS/video.js/video-js.min.css

# JavaScript-Basisbliotheken im Header laden wegen inline-<script>-Blöcken in Templates
page.includeJS.jquery = EXT:dla_opac_ng/Resources/Public/JavaScript/jquery-3.6.0.js
page.includeJS.videojs = EXT:dla_opac_ng/Resources/Public/JavaScript/video.js/video.min.js
page.includeJS.jquery-save = EXT:dla_opac_ng/Resources/Public/JavaScript/jquery-save.js
page.includeJS.nouislider = EXT:dla_opac_ng/Resources/Public/JavaScript/nouislider.js
page.includeJS.chart = EXT:dla_opac_ng/Resources/Public/JavaScript/Chart-2.7.2.min.js
page.includeJS.find = EXT:dla_opac_ng/Resources/Public/JavaScript/find.js

# Eigene jQuery-Instanz wiederherstellen, falls die Website im Footer ein anderes jQuery lädt
page.includeJSFooter.jquery-restore = EXT:dla_opac_ng/Resources/Public/JavaScript/jquery-restore.js
page.includeJSFooter.jquery-restore.forceOnTop = 1

# Weitere JavaScript-Bibliotheken im Footer laden
page.includeJSFooter.jscookie = EXT:dla_opac_ng/Resources/Public/JavaScript/js.cookie.min.js
page.includeJSFooter.jspdf = EXT:dla_opac_ng/Resources/Public/JavaScript/jspdf.min.js
page.includeJSFooter.dla_slideshow = EXT:dla_opac_ng/Resources/Public/JavaScript/dla-slideshow.js
page.includeJSFooter.dla_mediaplayer = EXT:dla_opac_ng/Resources/Public/JavaScript/dla-mediaplayer.js

# Projektspezifisches JavaScript ebenfalls im Footer
page.includeJSFooter.dla_opac_ng = EXT:dla_opac_ng/Resources/Public/JavaScript/dla-opac-ng.js
page.includeJSFooter.decisiontree = EXT:dla_opac_ng/Resources/Public/JavaScript/decisiontree.js
# Instant Search: Trefferliste und Facetten ohne Neuladen der Seite austauschen (nur auf der Trefferliste aktiv)
page.includeJSFooter.instant_search = EXT:dla_opac_ng/Resources/Public/JavaScript/instant-search.js
# Wortergänzung im Suchschlitz (Ghost Text, Versuch)
page.includeJSFooter.search_completion = EXT:dla_opac_ng/Resources/Public/JavaScript/search-completion.js

# Generell wird die gesamte Konfiguration in "plugin.tx_find" gebündelt
plugin.tx_find {

    # Der Abschnitt "view" verweist auf die zu verwendenden Designtemplates und ViewHelper-Partials
    # (siehe [[Definition eigener Designtemplates für die Ausgabe in Trefferliste und Detailanzeige]])
    view {
        templateRootPaths.10 = EXT:dla_opac_ng/Resources/Private/Templates/
        partialRootPaths.10 =  EXT:dla_opac_ng/Resources/Private/Partials/
    }

    # Der Abschnitt "settings" enthält die Konfiguration der Plugin-Instanz
    settings {

        dataserviceUrl = https://dataservice.dla-marbach.de/

        # Optionale URL zum Datendienst. Wird als Icon-Link unterhalb der Format-Buttons angezeigt.
        dataserviceInfoUrl = https://www.dla-marbach.de/katalog/datendienst/

        # Die Verbindung zum Solr-Server wird über die Umgebungsvariablen SOLR_HOST und SOLR_CORE
        # konfiguriert (siehe Classes/Service/SolrConnection.php).

        mainQueryOperator = AND

        # Der Abschnitt "languageRootPath" definiert, wo die Übersetzungsdateien zu finden sind.
        languageRootPath = EXT:dla_opac_ng/Resources/Private/Language/

        # Der Anschnitt "defaultQuery" legt fest, welche Suche initial ausgeführt werden soll, wenn
        # ein Nutzer den Katalog aufruft. Da kein Trefferset erscheinen soll, ist hier eine Suche
        # definiert, die garantiert keine Treffer erzeugt.
        defaultQuery = *:*

        orderlink = https://cww-test.dla-marbach.de/cgi-bin/aDISCGI/kallias_intra_test/lib/ng-ausleihe.html

        luceneMatchVersionNumber = 8
        features.eDisMax = 0

        escapechar = \,+,-,&,|,!,{,},[,],?,:
        escapechardate = \,+,&,|,!,{,},[,],?,:

        redirectAllOneHitToDetail = 1

        # Startseite des Katalogs (Seite mainPageUid mit dem Plugin DlaStart, z.B. /katalog): Selektor der
        # redaktionellen Inhalte (Inhaltselemente unter dem Plugin), die instant-search.js in den Startzustand
        # übernimmt. Die Trefferliste (indexPageUid) ohne Parameter leitet auf mainPageUid weiter.
        startContentSelector = section.content-index

        # Erweiterte Suche unter dem Suchschlitz (Partials/Form/Form.html, instant-search.js): Felder aus
        # queryFields (Beschriftung search.fieldselector.<id>), die als Filter wirken und als Chips erscheinen.
        # date = 1: Beispiel für die Eingabe eines Datums als Platzhalter. Ohne Datum: queryFields not_date.
        extendedSearch {
            maxRows = 5
            fields {
                10.id = author
                20.id = author_von
                30.id = author_an
                40.id = author_ueber
                50.id = author_unter
                60.id = title
                70.id = title_ueber
                80 {
                    id = date
                    date = 1
                }
                90 {
                    id = date_von
                    date = 1
                }
                100 {
                    id = date_bis
                    date = 1
                }
                110 {
                    id = new_von
                    date = 1
                }
                120 {
                    id = new_bis
                    date = 1
                }
                130.id = place
                140.id = numbers
                150.id = id
                160.id = classification
                170.id = signatur
                180.id = exemplar
                190.id = searchall
            }
        }

        # Der Abschnitt "queryFields" definiert die zur Verfügung stehenden Suchfelder.
        # Der Index "0" beschreibt den Standardsuchschlitz, weitere Indizes zusätzliche Suchfelder, die als
        # Filter (fq) wirken (z.B. Verknüpfungen der Detailansicht).
        # Zur Erläuterung der Parameter siehe die typo3-find-Dokumentation auf GitHub.
        #
        # Verknüpfungen der Normdaten-Detailseiten (detail_…): Wo sich eine Verknüpfung genau mit Facetten abbilden
        # lässt, verlinken die Detailseiten die Trefferliste mit diesen Facetten (dla:searchLink, Filter-Chips wie
        # "Von: Schiller, Friedrich von (1759-1805)" und "Medientyp: Gedrucktes"). Ältere Links mit dem Suchfeld
        # leitet SearchController::redirectFacetQueryFields() auf die Facetten um, die "facets" angibt
        # (Facetten-ID = Wert oder Liste von Werten, Platzhalter %1$s wie in "query"). Die übrigen Suchfelder
        # bleiben Abfragen; die Bezeichnung ihres Filter-Chips steht in den Sprachdateien unter
        # search.fieldselector.<id>, der Wert ist der Name des Normdatums.
        queryFields {
            0 {
                # definiert das Solr-Feld für die Standardsuche
                id = default
                # Suchtext ohne Maskierung als q an den Solr-Handler /instant (SolrServiceProvider::SEARCH_HANDLER);
                # Namen und Werke sucht die Facette Normdatum über die ID. query nur noch für den Export über den
                # Datendienst (buildDataserviceQuery in dla-opac-ng.js)
                query = %s
            }
            # {0:'parent_id_mv:(\'{id}\') AND parent_type_mv:(\'Einzelbestandteil \/ unselbständiges Werk\')', 1:1}
            96 {
                # search for relation article
                id = relation_article
                #query = parent_id_mv:("%1$s") AND parent_type_mv:("Einzelbestandteil / unselbständiges Werk")
                query = parent_id_mv:("%1$s") AND parent_type_mv:("Teil einer fortlaufenden Zusammenstellung, Aufsatz (z.B. Zeitschrift)" OR "Teil einer monografischen Zusammenstellung, unselbständiges Stück" OR "Fortlaufende Ressource / Serie, Reihe")
                noescape = 1
            }
            #{0:'parent_id_mv:\'{id}\' AND (\'Mehrteilige Monografie \/ nicht Teil eines Gesamtwerks\' OR \'Mehrteilige Monografie / Teil eines Gesamtwerks\' OR \'Fortlaufende Ressource / Serie, Reihe\')', 1:1}
            97 {
            # search for relation bände
                id = relation_volume
                query = parent_id_mv:("%1$s") AND NOT parent_type_mv:("Teil einer fortlaufenden Zusammenstellung, Aufsatz (z.B. Zeitschrift)" OR "Teil einer monografischen Zusammenstellung, unselbständiges Stück" OR "Begleitmaterial / Beilage")
                noescape = 1
            }

            98 {
            # search for relation rezensionen
                id = relation_review
                query = relation_id_mv:("%1$s") AND relation_type_mv:("Rezension von")
                noescape = 1
            }

            99 {
            # search for relation volume and booklet
                id = relation_volume_and_booklet
                query = parent_id_mv:("%1$s") AND NOT parent_type_mv:("Teil einer fortlaufenden Zusammenstellung, Aufsatz (z.B. Zeitschrift)" OR "Teil einer monografischen Zusammenstellung, unselbständiges Stück" OR "Begleitmaterial / Beilage")
                noescape = 1
            }

            100 {
                id = relation_subinventory
                query = (parent_id_mv:"%1$s" AND source:BF) OR (collection_id_mv:"%1$s" AND source:BI)
                noescape = 1
            }

            105 {
                id = relation_subinventory_hs
                query = collection_id_mv:("%1$s") OR item_collection_id_mv:(*%1$s*)
                noescape = 1
            }

            106 {
            # Einzelobjekte eines Bestands: Exemplare (source:AU) sowie Handschriften und Bilder, die direkt verknüpft sind
                id = relation_subinventory_objects
                query = collection_id_mv:("%1$s")
                noescape = 1
            }

            110 {
                id = relation_inside_biokey
                query = parent_id_mv:("%1$s")
                noescape = 1
            }

            ## Personen ##
            111 {
                id = detail_von_gedrucktes
                # query = personBy_id_mv:("%1$s") AND NOT category:("Werktitel" OR "Ton- und Bildträger") AND NOT personBy_role_mv:("Widmungsempfänger" OR "Adressat" OR "Gefeierter") AND
                query = (filterAuthorityRelation_mv:("%1$s") AND filterType_mv:("Gedrucktes"))
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    Medientypen = Gedrucktes
                }
            }
            112 {
                id = detail_von_handschriften
                # query = personBy_id_mv:("%1$s") AND source:("HS")
                query = (filterAuthorityRelation_mv:("%1$s") AND filterType_mv:("Handschriften"))
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    Medientypen = Handschriften
                }
            }
            113 {
                id = detail_von_bundo
                # query = personBy_id_mv:("%1$s") AND source:("BI")
                query = (filterAuthorityRelation_mv:("%1$s") AND filterType_mv:("Bilder und Objekte"))
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    Medientypen = Bilder und Objekte
                }
            }
            114 {
                id = detail_von_aundv
                # query = personBy_id_mv:("%1$s") AND category:("Ton- und Bildträger") AND NOT personBy_role_mv:("Widmungsempfänger" OR "Adressat" OR "Gefeierter")
                query = (filterAuthorityRelation_mv:("%1$s") AND (filterType_mv:("Audio") OR filterType_mv:("Video")))

                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    MedientypenHidden {
                        10 = Audio
                        20 = Video
                    }
                }
            }
            1141 {
                id = detail_daten
                query = (filterAuthorityRelation_mv:("%1$s") AND filterType_mv:("Daten"))
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    Medientypen = Daten
                }
            }
            115 {
                id = detail_an_gedrucktes
                # query = personBy_id_mv:("%1$s") AND NOT category:("Werktitel" OR "Ton- und Bildträger") AND personBy_role_mv:("Widmungsempfänger" OR "Adressat" OR "Gefeierter")
                query = (filterAuthorityRelation_mv:("%1$s") AND filterType_mv:("Gedrucktes"))
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    Medientypen = Gedrucktes
                }
            }
            116 {
                id = detail_an_handschriften
                query = (personTo_id_mv:("%1$s") AND source:("HS")) OR (filterAuthorityRelation_mv:("%2$s") AND source:("AK"))
                # Geht nicht, findet Widmungen nicht, vgl. #1794:
                # query = (filterAuthorityRelation_mv:("%1$s") AND filterType_mv:("Handschriften"))
                noescape = 1
            }
            117 {
                id = detail_an_bundo
                # query = personTo_id_mv:("%1$s") AND source:("BI")
                query = (filterAuthorityRelation_mv:("%1$s") AND filterType_mv:("Bilder und Objekte"))
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    Medientypen = Bilder und Objekte
                }
            }
            118 {
                id = detail_an_aundv
                # query = personBy_id_mv:("%1$s") AND category:("Ton- und Bildträger") AND personBy_role_mv:("Widmungsempfänger" OR "Adressat" OR "Gefeierter")
                query = (filterAuthorityRelation_mv:("%1$s") AND (filterType_mv:("Audio") OR filterType_mv:("Video")))
                noescape = 1 
                facets {
                    filterAuthorityRelation_mv = %1$s
                    MedientypenHidden {
                        10 = Audio
                        20 = Video
                    }
                }
            }
            119 {
                id = detail_ueber_gedrucktes
                query = (filterAuthorityRelation_mv:("%1$s") AND filterType_mv:("Gedrucktes") AND source:("AK"))
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    Medientypen = Gedrucktes
                    Datenbestand = Bibliotheksmaterialien
                }
            }
            120 {
                id = detail_ueber_handschriften
                query = (filterAuthorityRelation_mv:("%1$s") AND source:("HS"))
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    Medientypen = Handschriften
                    Datenbestand = Handschriften Einzelnachweise
                }
            }
            121 {
                id = detail_ueber_bundo
                query = (filterAuthorityRelation_mv:("%1$s") AND source:("BI"))
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    Medientypen = Bilder und Objekte
                }
            }
            122 {
                id = detail_ueber_aundv
                query = (filterAuthorityRelation_mv:("%1$s") AND (filterType_mv:("Audio") OR filterType_mv:("Video")))
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    MedientypenHidden {
                        10 = Audio
                        20 = Video
                    }
                }
            }
            123 {
                id = detail_ueber_bestaende
                query = personAbout_id_mv:("%1$s") AND source:("BF")
                noescape = 1
            }
            124 {
                id = detail_unter_bestaende
                query = personAt_id_mv:("%1$s") AND source:("BF")
                noescape = 1
            }
            125 {
                id = detail_unter_bundo
                # query = personAt_id_mv:("%1$s") AND source:("BI")
                query = (filterAuthorityRelation_mv:("%1$s") AND filterType_mv:("Bilder und Objekte"))
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    Medientypen = Bilder und Objekte
                }
            }
            126 {
                id = detail_unter_exemplare
                query = filterAuthorityRelation_mv:("%1$s") AND source:("AK")
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    Datenbestand = Bibliotheksmaterialien
                }
            }

            127 {
                id = detail_weitere_gedrucktes
                query = NOT personBy_id_mv:("%1$s") AND NOT category:("Werktitel" OR "Ton- und Bildträger") AND filterAuthority_mv:("%2$s") AND source:("AK")
                noescape = 1
            }
            128 {
                id = detail_weitere_handschriften
                query = NOT personBy_id_mv:("%1$s") AND NOT personTo_id_mv:("%1$s") AND filterAuthority_mv:("%2$s") AND source:("HS")
                noescape = 1
            }
            129 {
                id = detail_weitere_bundo
                query = NOT personBy_id_mv:("%1$s") AND NOT personTo_id_mv:("%1$s") AND filterAuthority_mv:("%2$s") AND source:("BI")
                noescape = 1
            }
            130 {
                id = detail_weitere_aundv
                query = NOT personBy_id_mv:("%1$s") AND filterAuthority_mv:("%2$s") AND category:("Ton- und Bildträger")
                noescape = 1
            }

            131 {
                id = detail_all
                query = personBy_id_mv:("%1$s") OR personTo_id_mv:("%1$s") OR personAbout_id_mv:("%1$s") OR personAt_id_mv:("%1$s")
                noescape = 1
            }

            132 {
                id = detail_weitere_daten
                query = NOT personBy_id_mv:("%1$s") AND NOT personTo_id_mv:("%1$s") AND filterAuthority_mv:("%2$s") AND filterType_mv:("Daten")
                noescape = 1
            }

            133 {
                id = detail_weitere_bestaende
                query = NOT personBy_id_mv:("%1$s") AND NOT personTo_id_mv:("%1$s") AND filterAuthority_mv:("%2$s") AND source:("BF")
                noescape = 1
            }

            ## Werke ##

            140 {
                id = detail_werke_in_gedrucktes
                query = (work_id_mv:("%1$s") OR workCompilation_id_mv:("%1$s")) AND NOT category:("Werktitel" OR "Ton- und Bildträger") AND source:("AK")
                noescape = 1
            }
            141 {
                id = detail_werke_in_handschriften
                query = work_id_mv:("%1$s") AND source:("HS")
                noescape = 1
                facets {
                    Normdatum = %1$s
                    Medientypen = Handschriften
                }
            }
            142 {
                id = detail_werke_in_aundv
                query = (work_id_mv:("%1$s") OR workCompilation_id_mv:("%1$s")) AND category:("Ton- und Bildträger")
                noescape = 1
            }

            143 {
                id = detail_werke_translation_gedrucktes
                # query = (work_id_mv:("%1$s") OR workCompilation_id_mv:("%1$s")) AND NOT category:("Werktitel" OR "Ton- und Bildträger") AND filterFormContent_mv:("Übersetzung" OR "Übersetzung, deutsch" OR "Übersetzung, fremdsprachig") AND source:("AK")
                query = (%1$s) AND NOT category:("Werktitel" OR "Ton- und Bildträger") AND filterFormContent_mv:("Übersetzung" OR "Übersetzung, deutsch" OR "Übersetzung, fremdsprachig") AND source:("AK")
                noescape = 1
            }
            144 {
                id = detail_werke_translation_handschriften
                query = work_id_mv:("%1$s") AND source:("HS") AND filterFormContent_mv:("Übersetzung" OR "Übersetzung, deutsch" OR "Übersetzung, fremdsprachig")
                noescape = 1
            }
            145 {
                id = detail_werke_translation_aundv
                query = (work_id_mv:("%1$s") OR workCompilation_id_mv:("%1$s")) AND category:("Ton- und Bildträger") AND filterFormContent_mv:("Übersetzung" OR "Übersetzung, deutsch" OR "Übersetzung, fremdsprachig")
                noescape = 1
            }

            146 {
                id = detail_werke_ueber_gedrucktes
                query = workAbout_id_mv:("%1$s") AND NOT category:("Werktitel" OR "Ton- und Bildträger")
                noescape = 1
            }
            147 {
                id = detail_werke_ueber_handschriften
                query = work_id_mv:("%1$s") AND source:("HS")
                noescape = 1
                facets {
                    Normdatum = %1$s
                    Medientypen = Handschriften
                }
            }
            149 {
                id = detail_werke_ueber_bundo
                query = work_id_mv:("%1$s") AND source:("BI")
                noescape = 1
                facets {
                    Normdatum = %1$s
                    Medientypen = Bilder und Objekte
                }
            }
            150 {
                id = detail_werke_ueber_aundv
                query = workAbout_id_mv:("%1$s") AND category:("Ton- und Bildträger")
                noescape = 1
            }
            151 {
                id = detail_werke_weitere_gedrucktes
                query = (NOT work_id_mv:("%1$s") OR NOT workCompilation_id_mv:("%1$s")) AND (titleMain_text:("%2$s") OR titleOther_text_mv:("%2$s")) AND creator_id_mv:("%3$s") AND NOT category:("Werktitel" OR "Ton- und Bildträger")
                noescape = 1
            }
            152 {
                id = detail_werke_weitere_handschriften
                query = NOT work_id_mv:("%1$s") AND titleMain_text:("%2$s") AND personBy_id_mv:("%3$s") AND source:("HS")
                noescape = 1
            }
            153 {
                id = detail_werke_weitere_aundv
                query = (NOT work_id_mv:("%1$s") OR NOT workCompilation_id_mv:("%1$s")) AND category:("Ton- und Bildträger") AND (titleMain_text:("%2$s") OR titleOther_text_mv:("%2$s")) AND creator_id_mv:("%3$s")
                noescape = 1
            }
            154 {
                id = detail_werke_all
                query = work_id_mv:("%1$s") OR workCompilation_id_mv:("%1$s") OR work_id_mv:("%1$s") OR workAbout_id_mv:("%1$s")
                noescape = 1
            }
            155 {
                id = detail_werke_rezension_gedrucktes
                query = (%1$s) AND filterFormContent_mv:("Rezension") AND source:("AK") AND NOT category:("Werktitel" OR "Ton- und Bildträger")
                noescape = 1
            }
            156 {
                id = detail_werke_rezension_handschriften
                query = (%1$s) AND filterFormContent_mv:("Rezension") AND source:("HS")
                noescape = 1
            }            
            157 {
                id = detail_werke_rezension_aundv
                query = (%1$s) AND filterFormContent_mv:("Rezension") AND category:("Ton- und Bildträger")
                noescape = 1
            }            

            ### Köperschaften ###

            160 {
                id = detail_ks_von_gedrucktes
                query = (corporationBy_id_mv:("%1$s") OR publisher_id_mv:("%1$s")) AND NOT category:("Werktitel" OR "Ton- und Bildträger") AND NOT personBy_role_mv:("Widmungsempfänger" OR "Adressat" OR "Gefeierter") AND source:("AK")
                noescape = 1
            }
            161 {
                id = detail_ks_von_handschriften
                query = corporationBy_id_mv:("%1$s") AND source:("HS")
                noescape = 1
            }
            162 {
                id = detail_ks_von_bundo
                query = corporationBy_id_mv:("%1$s") AND source:("BI")
                noescape = 1
            }
            163 {
                id = detail_ks_von_aundv
                query = (corporationBy_id_mv:("%1$s") OR publisher_id_mv:("%1$s")) AND category:("Ton- und Bildträger") AND NOT personBy_role_mv:("Widmungsempfänger" OR "Adressat" OR "Gefeierter")
                noescape = 1
            }

            164 {
                id = detail_ks_an_gedrucktes
                query = corporationBy_id_mv:("%1$s") AND NOT category:("Werktitel" OR "Ton- und Bildträger") AND personBy_role_mv:("Widmungsempfänger" OR "Adressat" OR "Gefeierter")
                noescape = 1
            }
            165 {
                id = detail_ks_an_handschriften
                query = (corporationTo_id_mv:("%1$s") AND source:("HS")) OR (filterAuthorityRelation_mv:("%2$s") AND source:("AK"))
                noescape = 1
                # Altlinks: zweiter Wert ist Name␝An
                facets {
                    filterAuthorityRelation_mv = %2$s
                    Medientypen = Handschriften
                }
            }
            166 {
                id = detail_ks_an_bundo
                query = corporationTo_id_mv:("%1$s") AND source:("BI")
                noescape = 1
            }
            167 {
                id = detail_ks_an_aundv
                query = corporationBy_id_mv:("%1$s") AND category:("Ton- und Bildträger") AND personBy_role_mv:("Widmungsempfänger" OR "Adressat" OR "Gefeierter")
                noescape = 1
            }
            168 {
                id = detail_ks_ueber_gedrucktes
                query = corporationAbout_id_mv:("%1$s") AND NOT category:("Werktitel" OR "Ton- und Bildträger") AND source:("AK")
                noescape = 1
            }
            169 {
                id = detail_ks_ueber_handschriften
                query = corporationAbout_id_mv:("%1$s") AND source:("HS")
                noescape = 1
            }
            170 {
                id = detail_ks_ueber_bundo
                query = corporationAbout_id_mv:("%1$s") AND source:("BI")
                noescape = 1
            }
            171 {
                id = detail_ks_ueber_aundv
                query = corporationAbout_id_mv:("%1$s") AND category:("Ton- und Bildträger")
                noescape = 1
            }
            172 {
                id = detail_ks_ueber_bestaende
                query = corporationAbout_id_mv:("%1$s") AND source:("BF")
                noescape = 1
            }
            173 {
                id = detail_ks_unter_bestaende
                query = corporationAt_id_mv:("%1$s") AND source:("BF")
                noescape = 1
            }
            174 {
                id = detail_ks_unter_bundo
                query = corporationAt_id_mv:("%1$s") AND source:("BI")
                noescape = 1
            }
            175 {
                id = detail_ks_unter_exemplare
                query = filterAuthorityRelation_mv:("%1$s") AND source:("AK")
                noescape = 1
                facets {
                    filterAuthorityRelation_mv = %1$s
                    Datenbestand = Bibliotheksmaterialien
                }
            }

            176 {
                id = detail_ks_weitere_gedrucktes
                query = NOT corporationBy_id_mv:("%1$s") AND NOT category:("Werktitel" OR "Ton- und Bildträger") AND filterAuthority_mv:("%2$s") AND source:("AK")
                noescape = 1
            }
            177 {
                id = detail_ks_weitere_handschriften
                query = NOT corporationBy_id_mv:("%1$s") AND NOT corporationTo_id_mv:("%1$s") AND filterAuthority_mv:("%2$s") AND source:("HS")
                noescape = 1
            }
            178 {
                id = detail_ks_weitere_bundo
                query = NOT corporationBy_id_mv:("%1$s") AND NOT corporationTo_id_mv:("%1$s") AND filterAuthority_mv:("%2$s") AND source:("BI")
                noescape = 1
            }
            179 {
                id = detail_ks_weitere_aundv
                query = NOT corporationBy_id_mv:("%1$s") AND category:("Werktitel" OR "Ton- und Bildträger") AND filterAuthority_mv:("%2$s")
                noescape = 1
            }

            180 {
                id = detail_ks_all
                query = corporationBy_id_mv:("%1$s") OR corporationTo_id_mv:("%1$s") OR corporationAbout_id_mv:("%1$s") OR corporationAt_id_mv:("%1$s")
                noescape = 1
            }

            181 {
                id = detail_ks_weitere_bestaende
                query = NOT corporationBy_id_mv:("%1$s") AND NOT corporationTo_id_mv:("%1$s") AND filterAuthority_mv:("%2$s") AND source:("BF")
                noescape = 1
            }

            182 {
                id = detail_ks_weitere_daten
                query = NOT corporationBy_id_mv:("%1$s") AND NOT corporationTo_id_mv:("%1$s") AND filterAuthority_mv:("%2$s") AND filterType_mv:("Daten")
                noescape = 1
            }


            190 {
                id = detail_sb_schlagwort_gedrucktes
                query = subject_id_mv:("%1$s") AND NOT category:("Werktitel" OR "Ton- und Bildträger") AND source:("AK")
                noescape = 1
            }

            191 {
                id = detail_sb_schlagwort_bundo
                query = (subject_id_mv:("%1$s") OR subjectLocation_id_mv:("%1$s")) AND source:("BI")
                noescape = 1
            }

            192 {
                id = detail_sb_schlagwort_handschriften
                query = subject_id_mv:("%1$s") AND source:("HS")
                noescape = 1
            }

            193 {
                id = detail_sb_schlagwort_aundv
                query = subject_id_mv:("%1$s") AND category:("Ton- und Bildträger") AND source:("AK")
                noescape = 1
            }

            194 {
                id = detail_sb_schlagwort_bestaende
                query = subject_id_mv:("%1$s") AND source:("BF")
                noescape = 1
            }

            195 {
                id = detail_sb_all
                query = subject_id_mv:("%1$s") AND source:("AK" OR "BI" OR "HS" OR "BF")
                noescape = 1
            }

            200 {
                id = detail_kette_gedrucktes
                query = classification_id_mv:("%1$s") AND NOT category:("Werktitel" OR "Ton- und Bildträger") AND source:("AK")
                noescape = 1
            }

            203 {
                id = detail_kette_aundv
                query = classification_id_mv:("%1$s") AND category:("Ton- und Bildträger") AND source:("AK")
                noescape = 1
            }

            204 {
                id = detail_kette_exemplare
                query = item_classification_id_mv:(*%1$s*)
                noescape = 1
            }

            205 {
                id = detail_kette_all
                query = searchClassification_id_mv:("%1$s")
                noescape = 1
            }

            220 {
                id = detail_fs_systematikketten
                query = (classificationSubject_id_mv:("%1$s") OR classificationForm_id_mv:("%1$s")) AND category:("Kette Bibliothek") AND source:("SE")
                noescape = 1
            }

            221 {
                id = detail_fs_pnormdaten
                query = classificationOther_text_mv:("%1$s") AND source:("PE")
                noescape = 1
            }

            222 {
                id = detail_fs_ksnormdaten
                query = classificationOther_text_mv:("%1$s") AND source:("KS")
                noescape = 1
            }

            223 {
                id = detail_fs_autorenschemaketten
                query = classificationAuthor_id_mv:("%1$s")
                noescape = 1
            }

            224 {
                id = detail_fs_bibliographieketten
                query = classificationSubject_id_mv:("%1$s") AND category:("Bibliographie-Kette") AND source:("SE")
                noescape = 1
            }

            225 {
                id = detail_fs_all
                query = (classificationSubject_id_mv:("%1$s") OR classificationForm_id_mv:("%1$s") OR item_id_mv:("%1$s")) OR (classificationOther_text_mv:("%2$s") AND source:("KS" OR "PE"))
                noescape = 1
            }




            ### Right column search ###
            300 {
                id = detail_ks_rightcolumn
                query = corporationBy_id_mv:("%1$s") source:("AK") AND category:("Werktitel")
                noescape = 1
            }

            310 {
                id = detail_pe_rightcolumn
                query = personBy_id_mv:("%1$s") source:("AK") AND category:("Werktitel")
                noescape = 1
            }


            ###### EXTENDED SEARCH #######
            # OR-Queries in diesem Block immer mit äußerer Klammer schreiben,
            # da alle queryFields global per AND zusammengebaut werden.
            # Person/Körperschaft
            500 {
                id = author
                query = searchName_mv:(%1$s)
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Person/Körperschaft VON
            501 {
                id = author_von
                query = searchNameBy_mv:(%1$s)
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Person/Körperschaft AN
            502 {
                id = author_an
                query = searchNameTo_mv:(%1$s)
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Person/Körperschaft ÜBER
            503 {
                id = author_ueber
                query = searchNameAbout_mv:(%1$s)
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Person/Körperschaft UNTER
            504 {
                id = author_unter
                query = searchNameAt_mv:(%1$s)
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Titel
            505 {
                id = title
                query = ((display:(%1$s) AND source:(AK OR BI OR BF OR HS OR dbis OR ezb)) OR (work_display_mv:(%1$s) AND source:(AK OR BI OR HS)) OR titleOther_text_mv:(%1$s) OR titleMain_comment:(%1$s) OR titleOther_comment_mv:(%1$s) OR titleOriginal:(%1$s))                        
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Titel ÜBER
            506 {
                id = title_ueber
                query = (workAbout_titleOther_text_mv:(%1$s) OR (relation_text_mv:(%1$s) AND source:(AK)) OR (work_display_mv:(%1$s) AND source:(BI OR HS)))
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Jahr/Datum
            507 {
                id = date
                query = (filterDateRange_mv:(%1$s))
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechardate
            }
            # Zeit/Datum Von
            508 {
                id = date_von
                query = (filterDateRange_mv:[%1$s TO *])
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechardate
            }
            # Zeit/Datum Bis
            509 {
                id = date_bis
                query = (filterDateRange_mv:[* TO %1$s])
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechardate
            }
            # Neu erfasst von
            510 {
                id = new_von
                query = (filterRecent:[%1$s TO *])
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Neu erfasst bis
            511 {
                id = new_bis
                query = (filterRecent:[* TO %1$s])
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Entstehungsort/Erscheinungsort
            512 {
                id = place
                query = (place_mv:(%1$s) OR publisherOriginalLocation_mv:(%1$s))
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Nummern
            513 {
                id = numbers
                query = (accessionNumber:(%1$s) OR acronym_mv:(%1$s) OR id:(%1$s) OR identifier_id_mv:(%1$s) OR inventoryNumber:(%1$s) OR isbn_mv:(%1$s) OR ismn_mv:(%1$s) OR issn_mv:(%1$s) OR item_accessionNumber_mv:(%1$s) OR item_callNumberReadingRoom_mv:(%1$s) OR mediaNumber:(%1$s) OR microform_mv:(%1$s) OR photoNegativeNumber_mv:(%1$s))
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Bestandssignatur
            514 {
                id = signatur
                query = ((title:(%1$s) AND source:("BF")) OR item_callNumberCollection_mv:(%1$s) OR collection_display_mv:(%1$s))
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Provenienzmerkmale (Exemplar)
            515 {
                id = exemplar
                query = (item_note_mv:(%1$s) OR item_noteOther_mv:(%1$s) OR item_classification_display_mv:(%1$s) OR item_virtualRecording_mv:(%1$s))
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Freie Suche
            516 {
                id = searchall
                query = (%1$s)
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Nur ohne Datum
            517 {
                id = not_date
                query = (*:* AND -filterDateRange_mv:*)
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }
            # Identnummer
            518 {
                id = id
                query = (id:(%1$s))
                noescape = 2
                escapechar < plugin.tx_find.settings.escapechar
            }

            ### Systematikverlinkung ###

            # Systematik (Identnummer)
            610 {
                id = classification
                query = (searchClassification_id_mv:(%1$s))
                noescape = 1
            }

            700 {
                id = k10plus
                query = vendor_id_mv:(%1$s)
                noescape = 1
                redirectToDetail = 1
            }


        }
        # Der Abschnitt "additionalFilters" definiert globale Suchfilter
        additionalFilters {
            1 = NOT source:(AU OR BE OR MM)
        }

        # Der Abschnitt "standardFields" definiert die in der Trefferliste anzuzeigenden Felder in der Form
        # {$Partialsvariable} = {$Solrfeld}
        standardFields {
            title = display
            filterType_mv = filterType_mv
            displayName = displayName
            display = display
            displayAddition1 = displayAddition1
            displayAddition2 = displayAddition2
        }

        # Der Abschnitt "dataFields" bestimmt, welche Felder in den jeweiligen Ansichten geladen werden sollen.
        dataFields {
            default {
                default {
                    f0 = id
                }
            }
            index {
                default {
                    # Kernanzeige
                    f0 = id
                    f1 = display
                    f2 = displayAddition1
                    f3 = displayAddition2
                    f4 = displayName

                    # Medientyp / Icon-Logik
                    f5 = filterType_mv
                    f6 = filterMultipart
                    f7 = filterDigital

                    # Vorschaubilder
                    f8 = digitalObject_thumbnail_mv

                    # Aufklappbereich: Medium & Nutzung
                    f9 = filterMedium_mv
                    f10 = usageRestrictionNote

                    # Aufklappbereich: Webseiten
                    f11 = website_url_mv
                    f12 = website_description_mv

                    # Aufklappbereich: Digitale Objekte
                    f13 = digitalObject_id_mv
                    f14 = digitalObject_display_mv
                    f15 = digitalObject_hyperlink_mv
                    f16 = digitalObject_accessLevel_mv
                    f17 = digitalObject_fileExtension_mv

                    # Aufklappbereich: Provenienz
                    f18 = item_provenance_mv

                    # Aufklappbereich: Normdaten
                    f19 = filterSource
                    f20 = gnd_id_mv
                }
            }
            detail {
                default {
                    f0 = *
                }
            }
        }

        highlight {
            default {
                fields {
                    f0 = display
                    f1 = displayAddition1
                    f2 = displayAddition2
                    f3 = displayName
                }
            }
        }

        # Der Abschnitt "sort" definiert die Sortierung der Trefferliste und die Nutzeroptionen.
        sort {
            1 {
                id = default
                sortCriteria = score desc
            }
            2 {
                id = Jahr aufsteigend
                sortCriteria = filterDatePoint_mv asc
            }
            3 {
                id = Jahr absteigend
                sortCriteria = filterDatePoint_mv desc
            }

            5 {
                id = Titel (A-Z)
                sortCriteria = display asc
            }

            6 {
                id = Titel(Z-A)
                sortCriteria = display desc
            }

            # is used as a static parameter in "Namen und Werke"
            7 {
                id = Normdaten absteigend
                sortCriteria = searchEntityScore desc
            }
        }

        # Der Abschnitt "facets" definiert die angebotenen Suchfacetten. Hier können auch Tabs konfiguriert werden.
        # Zur Erläuterung der Parameter siehe die typo3-find-Dokumentation auf GitHub.
        facets {
            10 {
                id = Digital
                field = filterDigital
                # Beschriftung des Filter-Chips
                text = nur digitale Medien
                query = filterDigital:true
                # ersetzt durch die Facette "Digitale Medien" (Zugang), bleibt für bestehende Links erhalten;
                # nur Filter, keine Zählung in Solr
                hidden = 1
                filterOnly = 1
            }
            11 {
                id = Medientypen
                label = Medientyp
                field = filterType_mv
                # Icons mit Trefferzahl, drei pro Zeile (Partials/Facets/Facet/Tiles.html); "Sonstiges" entfällt,
                # Audio und Video sind über MedientypenHidden oder-verknüpft zusammengefasst
                type = Tiles
                sortOrder = count
                query = filterType_mv:("%s")
                reverseFacet = 1
                tiles {
                    10 {
                        term = Gedrucktes
                        icon = bel-mag
                    }
                    20 {
                        term = Handschriften
                        icon = bel-schreiben
                    }
                    30 {
                        term = Bilder und Objekte
                        icon = bel-foto
                    }
                    40 {
                        term = Audio,Video
                        label = Audio & Video
                        icon = bel-mkombo06
                        combinedFacet = MedientypenHidden
                    }
                    50 {
                        term = Normdaten
                        icon = bel-idkarte
                    }
                    60 {
                        term = Daten
                        icon = bel-daten
                    }
                }
            }

            # Digitale Medien nach Zugang zum digitalen Objekt (statt des Schalters "nur digitale Medien"):
            # vor Ort im Lesesaal (campus, sandbox) oder weltweit (public). Datensätze ohne Zugangsstufe
            # (z.B. Online-Ressourcen) gehören bewusst nicht dazu.
            12 {
                id = Zugang
                label = Digitale Medien
                type = Pills
                excludeOwnFilter = 1
                facetQuery {
                    10 {
                        id = local
                        query = digitalObject_accessLevel_mv:(campus OR sandbox)
                    }
                    20 {
                        id = worldwide
                        query = digitalObject_accessLevel_mv:public
                    }
                }
                showmissing = 0
            }

            15 {
                id = FormUndInhalt
                field = filterFormContent_mv
                query = filterFormContent_mv:("%s")
                label = Form und Inhalt
                # Shows a facet value which includes all "not known" items
                showMissing = 1
                labelMissing = nicht bestimmt
                reverseFacet = 1
                displayDefault = 6
            }

            20 {
                id = Medium
                field = filterMedium_mv
                sortOrder = count
                query = filterMedium_mv:("%s")
                # Shows a facet value which includes all "not known" items
                showMissing = 1
                labelMissing = nicht bestimmt
                reverseFacet = 1
                displayDefault = 6
            }

            25 {
                id = Personen
                label = Personen & Körperschaften
                type = Decisiontree
                field = filterAuthority_mv
                query = filterAuthority_mv:("%s")
                reverseFacet = 1
                relationField1 = filterAuthorityRelation_mv
                relationField2 = filterAuthorityRole_mv
            }

            30 {
                id = Zeit
                label = Zeit
                type = Histogramslider
                field = filterDateRange_mv
                statsfield = filterDatePoint_mv
                facettype = date_range
                start = NOW/YEAR-35YEARS
                end = NOW
                gap = +1YEAR
                displayDateFormat = Y
                collapse = 1
            }

            35 {
                id = Thema
                field = filterSubject_mv
                query = filterSubject_mv:("%s")
                collapse = 1
                # Shows a facet value which includes all "not known" items
                showMissing = 1
                labelMissing = nicht bestimmt
                reverseFacet = 1
                displayDefault = 6
            }

            40 {
                id = NeuImKatalog
                label = Neu im Katalog

                excludeOwnFilter = 1

                facetQuery {

                    10 {
                        id = Woche
                        query = filterRecent:[NOW/DAY-7DAYS TO NOW/DAY+1DAY]
                    }

                    20 {
                        id = Monat
                        query = filterRecent:[NOW/DAY-1MONTH TO NOW/DAY+1DAY]
                    }

                    30 {
                        id = Quartal
                        query = filterRecent:[NOW/DAY-3MONTHS TO NOW/DAY+1DAY]
                    }

                    40 {
                        id = Halbjahr
                        query = filterRecent:[NOW/DAY-6MONTHS TO NOW/DAY+1DAY]
                    }

                    50 {
                        id = Jahr
                        query = filterRecent:[NOW/DAY-1YEAR TO NOW/DAY+1DAY]
                    }
                }
                showmissing = 0

                collapse = 1
                displayDefault = 6
            }

            #45 {
            #    id = Sprache
            #    field = filterLanguage_mv
            #    query = filterLanguage_mv:("%s")
            #    collapse = 1
            #    # Shows a facet value which includes all "not known" items
            #    showMissing = 1
            #    labelMissing = nicht bestimmt
            #    reverseFacet = 1
            #}

            46 {
                id = Sprache
                label = Sprache
                type = Decisiontree
                field = filterLanguage_mv
                query = filterLanguage_mv:("%s")
                reverseFacet = 1
                relationField1 = filterLanguageType_mv
                collapse = 1
            }

            47 {
                id = filterLanguageType_mv
                type = List
                field = filterLanguageType_mv
                query = filterLanguageType_mv:("%s")
                hidden = 1
                # nur Filter (Entscheidungsbaum lädt die Werte per Ajax), keine Zählung in Solr
                filterOnly = 1
            }

            #50 {
            #    id = Ort
            #    field = filterLocation_mv
            #    query = filterLocation_mv:("%s")
            #    collapse = 1
            #    # Shows a facet value which includes all "not known" items
            #    showMissing = 1
            #    labelMissing = nicht bestimmt
            #    reverseFacet = 1
            #}

            51 {
                id = Ort
                label = Ort
                type = Decisiontree
                field = filterLocation_mv
                query = filterLocation_mv:("%s")
                reverseFacet = 1
                relationField1 = filterLocationType_mv
                collapse = 1
            }

            52 {
                id = filterLocationType_mv
                type = List
                field = filterLocationType_mv
                query = filterLocationType_mv:("%s")
                hidden = 1
                # nur Filter (Entscheidungsbaum lädt die Werte per Ajax), keine Zählung in Solr
                filterOnly = 1
            }

            53 {
                id = Sammlung
                field = filterCollection_mv
                query = filterCollection_mv:("%s")
                collapse = 1
                # Shows a facet value which includes all "not known" items
                showMissing = 1
                labelMissing = nicht bestimmt
                reverseFacet = 1
            }

            65 {
                id = Datenbestand
                field = filterSource
                query = filterSource:("%s")
                collapse = 1
                # Shows a facet value which includes all "not known" items
                showMissing = 1
                labelMissing = nicht bestimmt
                reverseFacet = 1
                displayDefault = 6
            }

            66 {
                id = Bibliographie
                field = filterBibliography_mv
                query = filterBibliography_mv:("%s")
                collapse = 1
                # Shows a facet value which includes all "not known" items
                showMissing = 1
                labelMissing = nicht bestimmt
                reverseFacet = 1
                displayDefault = 6
            }

            # Mehrfachfacetten (oder-verknüpft): MedientypenHidden für die Kachel Audio & Video, DatenbestandHidden
            # aus der früheren Vorfilterzeile (Namen & Werke), bleibt für bestehende Links erhalten
            70 {
                id = DatenbestandHidden
                facettype = multi_select_facet
                field = filterSource
                query = filterSource:("%s")
                hidden = 1
                fetchMinimum = 0
            }

            77 {
                id = MedientypenHidden
                facettype = multi_select_facet
                field = filterType_mv
                sortOrder = count
                query = filterType_mv:("%s")
            }

            89 {
                id = filterAuthorityRole_mv
                type = List
                field = filterAuthorityRole_mv
                query = filterAuthorityRole_mv:("%s")
                hidden = 1
                # nur Filter (Entscheidungsbaum lädt die Werte per Ajax), keine Zählung in Solr
                filterOnly = 1
            }

            90 {
                id = filterAuthorityRelation_mv
                type = List
                field = filterAuthorityRelation_mv
                query = filterAuthorityRelation_mv:("%s")
                hidden = 1
                # nur Filter (Entscheidungsbaum lädt die Werte per Ajax), keine Zählung in Solr
                filterOnly = 1
            }

            # Suche nach einem Namen oder Werk über die ID (Button in "Tipp: Relevante Namen & Werke", Filter-Chip
            # mit dem aufgelösten Namen). Ersetzt die früheren Token searchEntity_id_mv:<ID> im Suchschlitz, alte
            # Links leitet SearchController::redirectEntityTokens() hierher um.
            98 {
                id = Normdatum
                field = searchEntity_id_mv
                query = searchEntity_id_mv:("%s")
                hidden = 1
                filterOnly = 1
            }

            # Relevante Namen und Werke zum aktuellen Trefferset (FeaturedNormdataViewHelper): die häufigsten
            # Namen (Personen und Körperschaften) und Werke, nicht als Facette angezeigt. Eigene Felder aus der
            # Datentransformation (Teilmengen von searchEntity_id_mv): Solr liest so nur die IDs der jeweiligen Art
            # statt aller IDs je Facette. Je Spalte erscheinen bis zu 10 (ein Wert mehr für Platzhalter wie
            # "Unbekannt"). Im Startzustand ohne Suche und Filter zeigt die Startseite keine Trefferliste:
            # skipInStartState spart dort die teuerste Zählung.
            99 {
                id = entitiesName
                field = searchEntityName_id_mv
                fetchMaximum = 11
                hidden = 1
                skipInStartState = 1
            }
            100 {
                id = entitiesWork
                field = searchEntityWork_id_mv
                fetchMaximum = 11
                hidden = 1
                skipInStartState = 1
            }

        }

        # Der Abschnitt "paging" definiert die Anzahl der Treffer pro Seite sowie das Navigieren durch das
        # Trefferset in der Detailanzeige.
        paging {
            perPage = 25
            menu {
                25 = 25
                50 = 50
                100 = 100
            }
            maximumPerPage = 100
            detailPagePaging = 1
        }

        indexPageUid = 3

        citation {
            Bibtex {
                formatMapping {
                    field = source
                    id = id
                    fileext = bib
                    mapping {
                        AK = @article
                        BI = @proceedings
                        default = @misc
                    }
                }
                fieldMapping {
                    author = author
                    title = display
                    edition = id
                    publisher = id
                    isbn = id
                    issn = id
                    keywords = id
                    year = id
                    abstract = id
                    booktitle = id
                    address = id
                }
            }
            Ris {
                formatMapping {
                    field = source
                    id = id
                    fileext = ris
                    mapping {
                        AK = MGZN
                        BI = BOOK
                        default = GEN
                    }
                }
                fieldMapping {
                    AU = id
                    TI = id
                    ET = id
                    PB = id
                    SN = id
                    SN = id
                    KW = id
                    PY = id
                    N2 = id
                    N2 = id
                    BT = id
                    CY = id
                    UR = id
                    ER = id

                }
            }
            Endnote {
                formatMapping {
                    field = source
                    id = id
                    fileext = enw
                    mapping {
                        AK = Journal Article
                        BI = Audiovisual Material
                        default = Generic
                    }
                }
                fieldMapping {
                    T = id
                    A = id
                    7 = id
                    I = id
                    K = id
                    D = id
                    X = id
                    X = id
                    C = id
                    U = id

                }
            }
        }
    }
}


# Localization:
    config {
    linkVars = L
    sys_language_uid = 0
    sys_language_overlay = 1
    sys_language_mode = content_fallback
    language = de
    locale_all = de_DE.UTF-8
    htmlTag_setParams = lang="de" dir="ltr" class="no-js"
}
[siteLanguage("locale") == "en_US.UTF-8"]
config {
    sys_language_uid = 1
    language = en
    locale_all = en_US.UTF-8
    htmlTag_setParams = lang="en" dir="ltr" class="no-js"
}
[END]

page.config.contentObjectExceptionHandler = 0

# Seitentitel der Trefferliste und der Detailansicht (Suchbegriff und Filter bzw. Titel des Datensatzes statt des
# Titels der Seite), gesetzt von dla:pageTitle; vor dem Titel des Seitendatensatzes und dem SEO-Titel
config.pageTitleProviders.dlaOpacNg {
    provider = Dla\DlaOpacNg\PageTitle\CatalogPageTitleProvider
    before = record, seo
}

# Name der Website im Seitentitel (wie ihn TYPO3 ergänzt), für die Instant Search (data-instant-site-title)
lib.dlaWebsiteTitle = TEXT
lib.dlaWebsiteTitle.data = siteLanguage:websiteTitle // site:websiteTitle

# Instant Search: Fragmente der Trefferliste als eigene Seitentypen der Seite mit dem Such-Plugin
# (z.B. /find?type=2026120401&tx_find_find[q][default]=Kafka). Gerendert werden dieselben Partials wie in der
# Trefferliste, jeweils in <template data-instant-region="…">-Blöcken, die das JavaScript austauscht.
# Die Seitentypen stehen auch in Classes/Middleware/InstantFragmentMiddleware.php (PAGE_TYPES) und
# Resources/Public/JavaScript/instant-search.js.
#  - 2026120401: Trefferliste ohne Facetten (Solr zählt keine Facetten, schnell)
#  - 2026120402: Facetten und Relevante Namen und Werke ohne Treffer (rows=0)
tx_find_instant_results = PAGE
tx_find_instant_results {
    typeNum = 2026120401
    10 < tt_content.find_find.20
    10.settings.fragment = results
    10.view.templateRootPaths.20 = EXT:dla_opac_ng/Resources/Private/Templates/Fragment/Results/
    config {
        disableAllHeaderCode = 1
        additionalHeaders {
            10.header = Content-Type: text/html; charset=utf-8
            20.header = X-Robots-Tag: noindex, nofollow
        }
    }
}

tx_find_instant_facets < tx_find_instant_results
tx_find_instant_facets {
    typeNum = 2026120402
    10.settings.fragment = facets
    10.view.templateRootPaths.20 = EXT:dla_opac_ng/Resources/Private/Templates/Fragment/Facets/
}
