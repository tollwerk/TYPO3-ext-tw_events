# Changelog

Alle nennenswerten Änderungen an der Extension. Das Format folgt [Keep a Changelog](https://keepachangelog.com/de/1.1.0/), und das Projekt nutzt [semantische Versionen](https://semver.org/lang/de/); die Hauptversion folgt der von TYPO3.

## Unreleased

### Hinzugefügt

- Calls für Beiträge an einer Veranstaltung (`tx_twevents_call`) mit Vorlagen (`tx_twevents_call_template`): Die Vorlage trägt Name, URL-Segment, Art (`CallKind`), Auswahl (`CallSelection`), Dauern zur Auswahl, Frist für die Zusage und die übersetzbaren Informationen, der Call Vorlage, Schalter „Aktiv“, optionalen Zeitraum, Jury und bei Workshops die Remote-Teilnahme. Der Zeitraum eines aktiven Calls ergibt den Zeitpunkt seiner Art; `MilestoneRecords` liest die Zeitpunkte aus Datensätzen und Calls. Sessions haben die Teilnahmeart `attendance_mode`.
- Beitragsvorschläge (`tx_twevents_proposal`) mit ihren Personen (`tx_twevents_proposal_person`), im anonymen Call verschlüsselt (`Identities`); `Calls` liest Calls mit den Einstellungen ihrer Vorlage, `Proposals` reicht ein, ändert, zieht zurück und findet die eigenen Vorschläge.
- Seite eines Calls unter seiner Veranstaltung (`Event::call`, Route `/{event}/{call}` mit dem URL-Segment der Vorlage) mit den Informationen der Vorlage (`CallTexts`), Teil `calls` der Veranstaltung mit dem View-Helper `events:event.calls`; `DateFormatter` formatiert Daten für View-Helper und Platzhalter. Calls einer abgesagten Veranstaltung sind geschlossen.
- Benannte Zeitpunkte einer Veranstaltung in der Tabelle `tx_twevents_milestone`: Ankündigung, Ticketverkauf, Call for Proposals, Call for Workshops und eigene mit Namen, mit Beginn und Ende in Ortszeit. Inhaltselemente auf der Seite einer Veranstaltung erscheinen im Frontend ab einem Zeitpunkt und verschwinden zu einem anderen (`tt_content.tx_twevents_visible_from` und `tx_twevents_visible_until`), über die erzwungene Query-Restriction `MilestoneRestriction`. Der Listener `CacheUntilNextMilestone` hält die Seite höchstens bis zum nächsten Zeitpunkt im Cache.
- Hat eine Veranstaltung eine Ankündigung, erscheint sie im Frontend erst ab diesem Zeitpunkt: in Listen, unter ihrer Adresse und mit ihren Sessions, Beteiligungen und Personen über die erzwungene Restriction `EventAnnouncementRestriction`, ihre eigene Seite in Menüs und Sitemap über `PageAnnouncementRestriction` und unter ihrer Adresse, samt Unterseiten, über die Middleware `UnannouncedPages`. Die Vorschau mit versteckten Datensätzen bzw. Seiten zeigt sie.
- Hat eine Veranstaltung einen Ticketverkauf, zeigen die Tickets den Link zur Anmeldung nur von dessen Beginn bis zu dessen Ende. Davor nennen sie den Beginn (`event.tickets.closed.upcoming`), danach sagen sie, dass die Anmeldung geschlossen ist (`event.tickets.closed.ended`). Das Angebot im JSON-LD nennt `validFrom` und `validThrough`. Neu sind `Event::getTicketSalesStart()`, `getTicketSalesEnd()` und `getNextChange()`.
- Veranstaltungen speichern zusätzlich `announce_at`, `sales_start_at` und `sales_end_at`, aus der frühesten Ankündigung und dem frühesten Ticketverkauf. DataHandler aktualisiert sie auch, wenn Zeitpunkte gespeichert, kopiert, gelöscht oder wiederhergestellt werden; der Upgrade-Wizard `twEvents_eventTimes` speichert sie für bestehende Veranstaltungen. Keine Seite bleibt länger im Cache als bis zur nächsten Ankündigung oder zum nächsten Beginn oder Ende eines Ticketverkaufs.
- Frühere Adressen eines öffentlichen Profils leiten mit 301 auf die aktuelle weiter: Die Middleware `FormerProfileAddresses` sucht ein unbekanntes Segment unter der Seite der Personen in `tx_twaccounts_former_slugs` von `tw_accounts`. Ein privates Profil verrät seinen neuen Namen nicht.
- `docs/datenschutz.md` nennt die Verknüpfungen mit Personen, was davon öffentlich wird und was beim Löschen eines Kontos geschieht.
- Das Site-Set beschriftet sich und seine Einstellungen in `labels.xlf`, englisch und deutsch.
- Deutsche Übersetzungen für das Frontend, das Backend und die Plugins.
- Fluid-Komponenten unter `twc:event.*` mit der Priorität 40 und Beispielen für jede; die Templates der Plugins setzen sie zusammen, die Partials entfallen. Eine Website ersetzt das Markup jetzt je Komponente statt je Template.
- Der ViewHelper `events:structuredData` nimmt mit `main="0"` einen Datensatz in das JSON-LD auf, ohne ihn zur Main Entity der Seite zu machen, etwa Personen im Fußbereich. `events:structuredData.itemList` listet auch Sessions, mit der Adresse ihrer Veranstaltung, wenn sie keine eigene Seite haben, und Beteiligungen als ihre Veranstaltung.
- Löscht eine Person ihr Konto in `tw_accounts`, bleibt ihr Profil über `KeepProfileEvent`, wenn sie in einer Session spricht, eine Veranstaltung organisiert oder einen Bericht oder eine Notiz geschrieben hat; über `AccountDeletedEvent` verschwinden die Verweise einer gelöschten Person aus gelöschten Datensätzen.

### Geändert

- PHP muss in UTC laufen (`$GLOBALS['TYPO3_CONF_VARS']['SYS']['phpTimeZone'] = 'UTC'`); sonst bricht `tw_events` beim Start mit einer `TimeZoneException` ab. Sonst verschob TYPO3 Uhrzeiten in der Stunde der Umstellung auf Sommerzeit der Zone des Servers.
- Veranstaltungen speichern beim Speichern über DataHandler in `start_at` und `over_at`, wann sie beginnen und vorbei sind, als Zeitpunkte. Die Listen filtern und sortieren danach, auch Veranstaltungen in verschiedenen Zeitzonen, sowie die Sessions und Beteiligungen auf den Profilen. Der Upgrade-Wizard `twEvents_eventTimes` speichert sie für bestehende Veranstaltungen.
- Eine Veranstaltung ohne Ende läuft bis Mitternacht nach ihrem Beginn in ihrer Zone, statt mit dem Beginn zu enden: Livestream, Tickets, Phase, Listen und Cache folgen dem.
- Eine Veranstaltung ohne Beginn und Ende gilt als bevorstehend und steht am Ende der Liste, statt in keiner Liste.
- Phase, Tickets, Livestream und Listen rechnen mit der Zeit des Context, sodass die Vorschau mit simulierter Zeit sie zeigt wie zu dieser Zeit.
- Zeitzonen, die es nur noch als Verweis auf eine andere gibt, etwa `Europe/Kiev`, gelten weiter, statt auf `Europe/Berlin` zu fallen.
- Ein Zeitraum über die Umstellung der Sommerzeit nennt die Abkürzung der Zone bei Beginn und Ende.
- Basics, Teaser und die Seite einer Session nennen jeden Status außer „scheduled“ mit eigenem Text: verlegt, verschoben, ins Netz verlegt, abgesagt. Der Schlüssel `event.cancelled` heißt jetzt `event.status.cancelled`, dazu `event.status.rescheduled`, `event.status.postponed` und `event.status.moved_online`. Eine ins Netz verlegte Veranstaltung nennt ihren Ort nicht mehr, auch nicht im Teil „Location“ und im JSON-LD (`Event::getVenue()`). Fehlt der freigegebene Link zur Anmeldung, sagen die Tickets warum: verschoben oder schon begonnen.
- Daten und Uhrzeiten stehen in der Sprache der Seite und in der Zone der Veranstaltung, etwa „15. Mai 2019, 18:30“ auf Deutsch und „May 15, 2019, 6:30 PM“ auf Englisch. Der ViewHelper `events:format.date` formatiert mit den Mustern von ICU aus `format.date`, `format.time` und `format.day` in `locallang.xlf`.
- Notizen einer Session sind kein Zitat mehr: ein `div` mit dem Text und danach „By …“ statt `blockquote` mit der Autorin darin.
- Das Feld „Parts to show“ erklärt, dass ohne Auswahl die Einstellungen der Site für die Phase gelten, statt nur „Description“ zu sagen.
- Die README sagt, wie eine Website die Extension benutzt, und hält fest, dass eine Installation eine Site mit Veranstaltungen trägt.
- Der Ablauf gliedert nach Tagen, sobald die Sessions an mehr als einem Tag liegen, auch ohne Ende der Veranstaltung; Sessions ohne Beginn stehen immer unter „Not scheduled yet“.

- Werte, die nicht von der Sprache abhängen, gelten in allen Übersetzungen wie in der Standardsprache (`l10n_mode` `exclude`): Beginn, Ende, Zeitzone, Hauptsprache, Status, Serie, Ort, Organisierende, eigene Seite, Website, Hashtag und Tickets einer Veranstaltung; Typ, Sprache, Beginn, Dauer und Vortragende einer Session; Adresse, Koordinaten und Kontakte einer Organisation; Organisation und Rolle einer Beteiligung; Typ, Adresse und Autorin oder Autor von Berichten und Notizen. Der Upgrade-Wizard `twEvents_translationsFollowDefaultLanguage` gleicht bestehende Übersetzungen an.
- Eine übersetzte Organisation zeigt in ihrer Sprache weiter die Veranstaltungen an ihrem Ort und die, die sie unterstützt hat.
- Die Felder für Ort, Organisation und Serie und die Auswahl der Plugins bieten nur Datensätze der Standardsprache an, nicht ihre Übersetzungen.
- Die Hauptsprache einer Veranstaltung ist ohne Angabe die Sprache der Site, statt Englisch; Sessions in ihr tragen kein `lang`.
- Das JSON-LD nennt das Foto einer Person im Zuschnitt `square`, Logo und Fotos eines Orts im Zuschnitt `default`, wie die Seiten sie zeigen; das ganze Bild nur ohne Zuschnitt.
- Ein Angebot für Tickets steht nur im JSON-LD, wenn es eine Adresse oder eine Beschreibung hat, nicht mehr als leeres `{"@type": "Offer"}`.
- Die Website einer Veranstaltung steht in den Basics als Link mit `u-url` und im JSON-LD als `sameAs`, nur als Adresse ins Web.
- Die Templates der Listen und der Auswahl beschreiben ihre Datensätze mit `events:structuredData.itemList` im JSON-LD. Sessions auf dem Profil einer Person und Beteiligungen auf dem Profil einer Organisation tragen `h-event` mit `p-name`, `u-url` und `dt-start`.
- Eine Veranstaltung lebt auf ihrer eigenen Seite nur, solange Besucher der Site sie in der Sprache öffnen können und die Seite diese Veranstaltung zeigt. Ordner, Abstandhalter, Bereiche für Backend-Benutzer, Seiten anderer Sites, Seiten ohne Übersetzung in einer Sprache ohne Fallback und die Seite einer anderen Veranstaltung zählen nicht; die Veranstaltung steht dann auf der Seite der Veranstaltungen. `RecordUris::ownPage()` nimmt dafür den Request, `ownPageByUid()` ersetzt `reachablePage()`.
- Als Seite der Plugins zählen über „Enthält Erweiterung“ nur Seiten, die Besucher öffnen können, keine Ordner.
- Eine kopierte Veranstaltung übernimmt die eigene Seite nicht; die Seite bleibt beim Original.
- Links auf Veranstaltungen, Sessions, Personen und Organisationen baut in Plugins der Linkbuilder von TYPO3. Eine Seite, die die eigene Seite einer Veranstaltung verlinkt oder sie nicht verlinkt, weil Besucher sie nicht öffnen können, bleibt nur im Cache, bis sich diese Seite ändert, beginnt oder endet.
- Die Liste der Personen bleibt nur im Cache, bis sich Sessions oder Veranstaltungen ändern; die Auswahl-Plugins, bis sich einer der gewählten Datensätze ändert, auch einer, der beim Rendern versteckt war.
- Eine Adresse mit Parametern für eine Veranstaltung, Session, Person oder Organisation, die fehlt oder versteckt ist, antwortet mit der Fehlerseite und 404 statt mit einer leeren Seite oder einer Ausnahme.
- Die guidelines auf c1f5694 und weiter auf 9f231dc nachgezogen: phpcs, PHPStan, Rector und PHP-CS-Fixer prüfen auch `ext_localconf.php` und die Beispiele der Komponenten.
- Neu geschrieben für TYPO3 14, bisher als Pfad-Paket in der Website des Accessibility Club entwickelt. Die Fassung davor liegt im Zweig `2.x`.
- Das Foto einer Person zeigt den Zuschnitt `square` aus `tw_accounts`, die ganze Fotografie nur ohne Zuschnitt.
- Die IDs von Listen und Datensätzen ohne eigene Seite im JSON-LD gehen von der Adresse aus, die `PageUri` von `tw_base` mit dem Router baut, wie die IDs der Templates; so passen sie zueinander, auch wenn die erste Anfrage nach dem Leeren des Caches einen Schrägstrich am Ende oder `?id=` hatte.
- Personen haben keine Mailadresse als Kontakt mehr: Die Adresse eines Kontos in `tw_accounts` ist die, mit der sich die Person anmeldet. Organisationen behalten sie.
- Die Regel für ein öffentliches Profil gilt an einer Stelle, `PersonRepository::hasPublicProfile()`: Profilseite, Links auf Profile und das JSON-LD folgen ihr. Ohne öffentliches Profil nennt das JSON-LD nur den Namen, und Karten verlinken nicht.
- Kontakte geben Adressen und Linkziele maskiert aus und verlinken Websites und Profile nur ins Web; Telefonnummern verlinken ihre Ziffern.
- Ein Bericht, dessen Link TYPO3 nicht auflösen kann, fehlt in der Liste wie im JSON-LD, statt als leerer Link zu erscheinen.
