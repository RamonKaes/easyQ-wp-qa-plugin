# Deutsche Übersetzung (formell, „Sie“) von readme.txt für das Projekt „Stable Readme“ auf translate.wordpress.org.
# Die Texte werden dort String für String eingetragen; diese Datei ist nur die Vorlage dafür.
# Diese Datei muss readme.txt folgen: Ändert sich readme.txt, wird sie gleich mit angepasst.

=== easyQ Fragen und Antworten ===
Contributors: f-25-wordpress-org-username
Tags: questions, answers, q&a, community, forum
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Eine Community für Fragen und Antworten, aus Blöcken gebaut, mit den Funktionen von Question2Answer.

== Beschreibung ==

easyQ Fragen und Antworten ergänzt Ihre WordPress-Website um eine Community für Fragen und Antworten. Besucher stellen Fragen, die Community antwortet, kommentiert und stimmt ab, und der Fragesteller wählt die beste Antwort aus.

easyQ bringt den bewährten Funktionsumfang der Open-Source-Plattform [Question2Answer](https://www.question2answer.org/) zu WordPress, neu gebaut auf WordPress-Art: Jede Q&A-Seite ist ein Template, jeder ihrer Teile ein Block, und Ihr Theme bestimmt, wie sie aussieht.

easyQ ist über translate.wordpress.org ins Deutsche übersetzt, informell und formell; dort können Sie helfen, es in Ihre Sprache zu übersetzen.

= Fragen und Antworten =

* Fragen mit Titel, Text, Kategorie und Schlagwörtern; Antworten und Kommentare zu beiden
* Positive und negative Stimmen, Auswahl der besten Antwort, ähnliche Fragen
* Fragenlisten: neueste, angesagte, unbeantwortete, meiste Stimmen, meiste Antworten, meiste Aufrufe und neueste Aktivität
* Verschachtelte Kategorien, eine Schlagwort-Wolke und eine Volltextsuche mit Sortierung nach Relevanz
* Bearbeiten, Schließen (als Duplikat oder mit Begründung), Ausblenden und Wiederherstellen von Beiträgen

= Community und Moderation =

* Punkte für Fragen, Antworten, Stimmen und beste Antworten, mit Rängen und Benutzertiteln
* Benutzerstufen, die auf WordPress-Rollen und -Berechtigungen abgebildet werden
* Meldungen, eine Freigabe-Warteschlange, Freigabe und Sperren von Benutzern, Limits, gesperrte Wörter
* Ein Text, zu akzeptierende Nutzungsbedingungen und eine Newsletter-Anmeldung im Registrierungsformular; gesperrte Benutzernamen und Limits für Registrierungen und fehlgeschlagene Anmeldungen je IP-Adresse
* Beiträge ohne Benutzerkonto, wenn Sie es erlauben
* Benutzerprofile mit eigenen Feldern, hochgeladenen Avataren und Aktivitätslisten
* Private Nachrichten, eine Pinnwand in jedem Profil, Favoriten für Fragen, Benutzer, Schlagwörter und Kategorien sowie eine Seite mit Neuigkeiten
* E-Mail-Benachrichtigungen mit bearbeitbaren Vorlagen, ein Newsletter mit Bestätigung per E-Mail und ein Feedback-Formular

= Für WordPress gemacht =

* Über 50 Blöcke und Block-Vorlagen, angeordnet und gestaltet im Website-Editor
* Kein eigenes Stylesheet: Der Q&A-Bereich übernimmt das Aussehen Ihres Block-Themes; klassische Themes werden ebenfalls unterstützt
* Abstimmen, Antworten und Kommentieren ohne Neuladen der Seite, gebaut auf der Interactivity API
* RSS-Feeds, XML-Sitemaps, Metadaten für Suchmaschinen und Q&A-Links für den Navigation-Block
* Arbeitet mit WordPress-Benutzern, -Rollen, -Avataren und -Medien, auch in Multisite
* Barrierefreies Markup
* Eine REST-API, dokumentierte Hooks und ein WP-CLI-Befehl für Entwickler

= Wie easyQ entsteht =

easyQ wird mit Hilfe von Claude entwickelt, einem KI-Assistenten von Anthropic. Claude hilft vor allem bei Code-Reviews, Tests und Dokumentation, was die Entwicklung deutlich einfacher und viel schneller macht. Jede Änderung muss, egal wer sie geschrieben hat, vor der Veröffentlichung dieselben Prüfungen bestehen: die WordPress-Coding-Standards, statische Analyse auf der strengsten Stufe, Unit-, Integrations- und End-to-End-Tests mit Prüfungen der Barrierefreiheit sowie den offiziellen Plugin Check.

= Datenschutz =

easyQ selbst stellt keine Anfragen an externe Dienste und verfolgt keine Besucher. Solange die Website Avatare anzeigt (Einstellungen → Diskussion, standardmäßig an), kommen die Profilbilder von Gravatar, so wie Core sie für Kommentare anzeigt; der vorgeschlagene Datenschutztext sagt das dann auch. easyQ schlägt unter Einstellungen → Datenschutz einen Text für Ihre Datenschutzerklärung vor, der Ihren Einstellungen folgt. IP-Adressen werden nur zur Abwehr von Missbrauch gespeichert, auf Wunsch gekürzt, und standardmäßig nach 30 Tagen entfernt. Beiträge ohne Benutzerkonto speichern ein Cookie, damit der Autor den Beitrag später bearbeiten kann; die Formulare verweisen auf Ihre Datenschutzerklärung. Ein Formular, das Besucher absenden können, etwa das Feedback-Formular, setzt ein Sitzungs-Cookie, das es an den Browser bindet, damit andere Websites es nicht im Namen des Besuchers absenden können; nehmen Sie Seiten mit einem solchen Formular aus einem gemeinsamen Seiten-Cache aus. Werkzeuge → Personenbezogene Daten exportieren und Personenbezogene Daten löschen umfassen die Beiträge, Stimmen, Meldungen, Profile, Favoriten, Neuigkeiten, Hinweise, privaten Nachrichten und Pinnwandeinträge sowie die Newsletter-Abonnements von easyQ; gelöschte Beiträge bleiben ohne ihren Autor erhalten oder werden gelöscht, falls niemand sonst geantwortet hat, ganz wie Sie wählen. Wenn neue Benutzer bei der Registrierung Ihre Nutzungsbedingungen akzeptieren, werden Zeitpunkt und Text als Nachweis gespeichert.

= Quellcode und Build =

Der vollständige Quellcode liegt auf GitHub: [RamonKaes/easyQ-wp-qa-plugin](https://github.com/RamonKaes/easyQ-wp-qa-plugin). Das Plugin liefert die lesbaren JavaScript-Quellen in `src/` neben den gebauten Dateien in `build/` mit. Um sie selbst zu bauen, führen Sie `npm ci` und `npm run build` mit Node.js 22.13 oder neuer aus; die Entwickleranleitung steht in der `README.md` des Repositorys.

== Externe Dienste ==

easyQ selbst sendet keine Daten an externe Dienste. Es zeigt Profilbilder über die Avatar-Funktion von WordPress (`get_avatar()`) an, so wie WordPress es für Kommentare tut. Solange Avatare angezeigt werden (Einstellungen → Diskussion, standardmäßig an) und ein Benutzer kein Bild in easyQ hochgeladen hat, lädt WordPress das Bild von Gravatar, einem Dienst von Automattic: Der Browser des Besuchers fordert das Bild mit einem Hash der E-Mail-Adresse des Benutzers von `secure.gravatar.com` an, auf jeder Seite mit dem Avatar eines Benutzers. Es gelten die [Nutzungsbedingungen](https://gravatar.com/legal/terms) und die [Datenschutzerklärung](https://automattic.com/privacy/) von Gravatar. Schalten Sie Avatare unter Einstellungen → Diskussion aus oder wählen Sie einen anderen Standard-Avatar als den von Gravatar, um diese Anfragen zu vermeiden; der vorgeschlagene Datenschutztext von easyQ nennt Gravatar nur, solange Avatare angezeigt werden.

== Installation ==

1. Laden Sie das Plugin nach `/wp-content/plugins/easyq/` hoch oder installieren Sie es über die Plugins-Seite.
2. Aktivieren Sie das Plugin über die Plugins-Seite. In einer Multisite aktivieren Sie es für eine einzelne Website oder das ganze Netzwerk.
3. Rufen Sie `/questions/` auf Ihrer Website auf.
4. Fügen Sie die Q&A-Seiten mit dem Navigation-Block zu Ihrem Menü hinzu und passen Sie ihre Templates unter Design → Editor → Templates an.

== Häufig gestellte Fragen ==

= Funktioniert easyQ mit meinem Theme? =

easyQ ist für Block-Themes gemacht, etwa Twenty Twenty-Five. Klassische Themes zeigen die Q&A-Seiten mit ihrem eigenen Seiten-Template an, mit ihrem Seitentitel, ihren Containern und Seitenleisten.

= Wo ändere ich die Einstellungen? =

Im Admin-Menü unter easyQ → Einstellungen. Die Tabs heißen Allgemein, Berechtigungen, E-Mail (Benachrichtigungen, Feedback-Formular und E-Mail-Vorlagen), Benutzer, Verfassen, Anzeige, Listen, Feeds, Spam und Newsletter. Optionen von Funktionen, die noch kommen, erscheinen zusammen mit ihnen.

= Was machen die Werkzeuge? =

Unter easyQ → Werkzeuge können Sie die Antworten, Stimmen und Meldungen aller Beiträge neu zählen, den Suchindex neu aufbauen, Punkte und Kategorien neu berechnen und neu füllen, was die Neuigkeiten-Seiten der Benutzer zeigen, zum Beispiel nach einem Datenimport. Ein weiteres Werkzeug löscht alle ausgeblendeten Beiträge, die keine eigenen Antworten oder Kommentare haben; es fragt vorher nach, weil sich das nicht rückgängig machen lässt. Jedes Werkzeug läuft in kleinen Schritten mit einem Fortschrittsbalken, daher funktioniert es auch auf großen Websites.

= Wo moderiere ich Beiträge? =

Im Admin-Menü unter easyQ → Beiträge: eine Liste der Fragen, Antworten und Kommentare mit den Ansichten Alle, Ausstehend, Gemeldet, Ausgeblendet und Geschlossen, wie die Kommentare-Seite. Die Anzahl der Beiträge, die auf Freigabe warten, erscheint im Menü und in der Werkzeugleiste. Ein Link an der IP-Adresse eines anonymen Beitrags zeigt alle Beiträge von dieser Adresse und lässt Moderatoren sie sperren.

= Wie ändere ich die Punkte, die Benutzer bekommen? =

Im Admin-Menü unter easyQ → Punkte. Beim Speichern werden die Punkte aller Benutzer auf einmal neu berechnet. Die Titel, die Benutzer mit Punkten erreichen, finden Sie unter easyQ → Benutzertitel und die Felder der Benutzerprofile unter easyQ → Profilfelder.

= Wo verwalte ich die Kategorien? =

Im Admin-Menü unter easyQ → Kategorien, sobald die Website Kategorien verwendet (easyQ → Einstellungen → Allgemein). Ob Fragen eine Kategorie oder eine Unterkategorie brauchen, wird im Tab Verfassen der Einstellungen festgelegt.

= Löscht easyQ meine Daten, wenn ich das Plugin lösche? =

Nur wenn Sie es wollen: Mit „Alle Q&A-Daten löschen, wenn das Plugin gelöscht wird“ unter easyQ → Einstellungen → Allgemein entfernt das Löschen des Plugins die Fragen, Antworten, Kommentare, Stimmen, Einstellungen und Benutzerdaten von easyQ. Ohne diese Option bleiben sie in der Datenbank. In einem Netzwerk entscheidet jede Website über ihre eigenen Daten; in einem großen Netzwerk entfernen Sie die Daten zuerst unter Netzwerkverwaltung → Plugins → Q&A-Daten entfernen, fünf Websites auf einmal, und deaktivieren und löschen danach das Plugin.

= Gibt es easyQ in meiner Sprache? =

easyQ wird auf [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/easyq/) übersetzt; WordPress installiert die Übersetzung für die Sprache Ihrer Website automatisch. Deutsch gibt es in zwei Varianten, informell (Deutsch) und formell (Deutsch (Sie)). Die Fragen und Antworten selbst werden nicht übersetzt: Sie bleiben in der Sprache, in der die Benutzer sie schreiben.

= Hilft easyQ bei der DSGVO? =

easyQ speichert nur, was die Q&A-Funktionen brauchen, entfernt IP-Adressen standardmäßig nach 30 Tagen, nimmt seine Daten in Werkzeuge → Personenbezogene Daten exportieren und Personenbezogene Daten löschen auf, schlägt einen Text für Ihre Datenschutzerklärung vor, der Ihren Einstellungen folgt, und stellt von sich aus keine Anfragen an externe Dienste. Ob Ihre Website dem Gesetz entspricht, hängt davon ab, wie Sie sie betreiben; easyQ gibt Ihnen die Werkzeuge dafür.

= Was brauche ich, um easyQ zu betreiben? =

WordPress 6.7 oder neuer, PHP 8.2 oder neuer, sprechende Permalinks (Einstellungen → Permalinks, alles außer „Einfach“) und am besten ein Block-Theme. Der Website-Zustand sagt Ihnen, wenn die Permalinks oder die Datenbanktabellen von easyQ Aufmerksamkeit brauchen.

== Screenshots ==

1. Die Fragenliste mit Kategorien, Schlagwörtern, Stimmen und Antwortzahlen, in Twenty Twenty-Five.
2. Eine Frage mit ihren Antworten, Stimmen, der besten Antwort und Kommentaren.
3. Das Formular, um eine Frage zu stellen.
4. Ein Benutzerprofil mit Punkten, Titel, Profilfeldern und Aktivität.
5. Die Q&A-Templates im Website-Editor, gebaut aus easyQ-Blöcken mit ihren Einstellungen.
6. Eine Moderationsliste für Fragen, Antworten und Kommentare, wie die Kommentare-Seite.
7. Die Einstellungen von easyQ, auf einer Seite mit Tabs.
8. Das Dashboard des Q&A-Bereichs mit seinen Kennzahlen und den Wartungswerkzeugen.

== Änderungsprotokoll ==

= 1.0.0 =
* Fragen, Antworten, Kommentare, Stimmen, beste Antworten, Kategorien, Schlagwörter und Suche.
* Punkte, Benutzerstufen, Benutzertitel, Moderation, Meldungen, Limits und Benutzerprofile mit eigenen Feldern.
* E-Mails und Benachrichtigungen, private Nachrichten, Pinnwände, Favoriten, die Neuigkeiten-Seite, ein Newsletter und ein Feedback-Formular.
* Templates, über 50 Blöcke, Block-Vorlagen, Feeds, Sitemaps und Links für den Navigation-Block.
* Verwaltungsseiten für Einstellungen, Beiträge, Kategorien, Punkte, Benutzertitel, Profilfelder, E-Mail-Vorlagen und Werkzeuge sowie ein Dashboard.
* Export und Löschung der personenbezogenen Daten von Beiträgen, Stimmen, Meldungen, Profilen, Nachrichten, Favoriten, Neuigkeiten, Hinweisen und dem Newsletter, mit der Wahl, Beiträge ohne ihren Autor zu behalten oder sie zu löschen.
* Vorgeschlagener Text für die Datenschutzerklärung und Entfernen gespeicherter IP-Adressen nach einer festgelegten Anzahl von Tagen.
* Registrierungstext, Nutzungsbedingungen mit gespeicherter Zustimmung, Newsletter-Anmeldung und gesperrte Benutzernamen im Registrierungsformular; Limits für Registrierungen und fehlgeschlagene Anmeldungen je IP-Adresse.
* WP-CLI-Befehl `wp easyq recalc`, der die Wartungswerkzeuge ausführt.
* Tests im Website-Zustand für die Datenbanktabellen, die Permalinks und den Nur-Lesen-Modus sowie ein easyQ-Abschnitt im Tab Bericht.
* Unterstützung für einzelne Websites und Multisite-Netzwerke.

== Upgrade-Hinweis ==

= 1.0.0 =
Die erste Version von easyQ.
