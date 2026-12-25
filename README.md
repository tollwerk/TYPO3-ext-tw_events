# tw_events

`tw_events` ist der Baustein „Veranstaltungen“ des [Attendance Kit](https://code.tollwerk.net/tollwerk/typo3/attendance-kit): Veranstaltungen mit ihrem Programm, den beteiligten Personen und Organisationen und ihrer Dokumentation, für TYPO3 14. Personen sind Website-Benutzer mit den Feldern von [`tw-accounts`](https://code.tollwerk.net/tollwerk/typo3/extensions/tw-accounts). Löscht eine Person ihr Konto, bleibt ihr Profil, wenn sie in einer Session spricht, eine Veranstaltung organisiert oder einen Bericht oder eine Notiz geschrieben hat, auch in versteckten Datensätzen; sonst entfernt `tw_events` die Verweise aus gelöschten Datensätzen. Welche Daten von Personen die Extension zeigt und wie lange, steht in [docs/datenschutz.md](docs/datenschutz.md). Die Planung steht bei der Website des Accessibility Club in [tw-events.md](https://code.tollwerk.net/a11yclub/website/-/blob/main/docs/tw-events.md), das gemeinsame Konzept im [Konzept des Kit](https://code.tollwerk.net/tollwerk/typo3/attendance-kit/-/blob/main/docs/konzept.md).

## Installation

Für TYPO3 14 im Composer-Modus:

```sh
composer require tollwerk/tw-events
```

Die Fassung für ältere Versionen von TYPO3 liegt im Zweig `2.x`.

PHP muss in UTC laufen, sonst bricht `tw_events` beim Start mit einer Erklärung ab:

```php
// config/system/settings.php
'SYS' => ['phpTimeZone' => 'UTC'],
```

Beginn und Ende stehen in der Datenbank als Uhrzeit in der Zeitzone der Veranstaltung, und TYPO3 liest und schreibt sie in der Zeitzone von PHP. In einer Zone mit Sommerzeit verschiebt sich dabei jede Uhrzeit in der Stunde der Umstellung um eine Stunde, auch bei einer Veranstaltung in einer Zone, die diese Stunde hat; UTC hat keine Umstellung.

Nach einem Update speichert der Upgrade-Wizard `twEvents_eventTimes` für bestehende Veranstaltungen, wann sie beginnen und vorbei sind. Die Listen filtern und sortieren danach; DataHandler hält die Werte beim Speichern aktuell. Wer Veranstaltungen an DataHandler vorbei in die Datenbank schreibt, etwa bei einem Import, lässt den Wizard danach erneut laufen.

Nach einem Update gleicht der Upgrade-Wizard `twEvents_translationsFollowDefaultLanguage` bestehende Übersetzungen an: Beginn, Status, Ort, Adressen, Vortragende und andere Werte, die nicht von der Sprache abhängen, kommen dann aus der Standardsprache.

## Benutzung

1. Die Site bindet das Site-Set `tollwerk/tw-events` ein, als Abhängigkeit in `config/sites/<site>/config.yaml`. Es bringt TypoScript, die Routen der Datensätze und die Einstellungen `twEvents.*` mit.
2. Veranstaltungen, Sessions und Organisationen liegen in Ordnern der Site. Die Repositories fragen ohne Einschränkung auf Ordner ab: **Eine Installation trägt eine Site mit Veranstaltungen.** Zwei Sites in einer Installation zeigten jeweils die Veranstaltungen, Personen und Organisationen der anderen und lieferten sie unter ihrer Domain aus. Personen sind Benutzer des Frontends aus `tw_accounts`, in dessen Ordner für Personen.
3. Je eine Seite zeigt Veranstaltungen, Personen und Organisationen. Sie trägt in den Seiteneigenschaften unter „Enthält Erweiterung“ (`pages.module`) den Wert „Veranstaltungen“, „Personen“ oder „Organisationen“. Links auf Datensätze führen dorthin, und nur dort gelten ihre Routen, etwa `/event/meetup-8` und `/event/meetup-8/accessible-forms`. Ohne gekennzeichnete Seite haben die Datensätze keine Adresse.
4. Auf diese Seiten kommen die Plugins:
   - „Events: list“ zeigt bevorstehende, abgesagte oder vergangene Veranstaltungen, auf Wunsch einiger Serien.
   - „Events: event“ zeigt auf der Seite der Veranstaltungen die Veranstaltung der Adresse und ihre Sessions. Eine Veranstaltung kann auch eine eigene Seite haben (Feld „Page of its own“), auf der das Plugin sie zeigt.
   - „Events: people“ und „Events: organisations“ zeigen Listen und Profile.
   - „Events: chosen people“ und „Events: chosen organisations“ zeigen gewählte Datensätze als Karten, auf jeder Seite.
5. Die Einstellungen der Site legen fest, welche Teile eine Veranstaltung je nach Phase zeigt (`twEvents.parts.upcoming`, `running`, `past`) und welche Details die Karten der Organisierenden, Vortragenden und Sponsoren nennen (`twEvents.hosts.*`, `twEvents.speakers.*`, `twEvents.sponsors.*`). Wählt das Plugin „Events: event“ eigene Teile, gilt deren feste Reihenfolge für jede Phase.
6. Eine Veranstaltung hat benannte Zeitpunkte, im Reiter „Points in time“: Ankündigung, Ticketverkauf, Call for Proposals, Call for Workshops und eigene mit Namen. Inhaltselemente auf ihrer eigenen Seite erscheinen im Frontend ab einem Zeitpunkt und verschwinden zu einem anderen, mit den Feldern „Visible from“ und „Visible until“ im Reiter „Access“. Beginn und Ende der Veranstaltung zählen ohne Eintrag; fehlt ihr ein gewählter Zeitpunkt, bleibt ein Element mit „Visible from“ verborgen, „Visible until“ setzt dann keine Grenze. Die Felder speichern die Art des Zeitpunkts, sodass eine kopierte Seite ihre Sichtbarkeit behält. Die Seite bleibt höchstens bis zum nächsten Zeitpunkt im Cache. Die Sichtbarkeit setzt eine erzwungene Query-Restriction auf `tt_content` um, die nur im Frontend wirkt, auch in Containern wie denen von `b13/container`.
7. Zwei Zeitpunkte wirken auf die ganze Veranstaltung. Vor ihrer **Ankündigung** erscheint sie im Frontend nirgends: nicht in Listen, nicht unter ihrer Adresse, ihre eigene Seite samt Unterseiten weder in Menüs noch in der Sitemap noch unter ihrer Adresse, und ihre Sessions und Beteiligungen fehlen ebenso. Der Link zur Anmeldung erscheint nur während des **Ticketverkaufs**; davor nennen die Tickets dessen Beginn, danach, dass die Anmeldung geschlossen ist. Ohne diese Zeitpunkte bleibt alles wie zuvor. Zählt mehr als ein Zeitpunkt derselben Art, gilt der früheste. Die Vorschau der Admin-Leiste zeigt eine Veranstaltung vor ihrer Ankündigung, wenn sie versteckte Datensätze und Seiten zeigt, und mit simulierter Zeit wie zu dieser Zeit.
8. Eine Veranstaltung hat einen oder mehrere Calls für Beiträge, im Reiter „Calls“. Jeder Call nimmt Name, URL-Segment, Art (Vorträge oder Workshops), Auswahl (offen oder anonym mit Jury), die Dauern zur Auswahl, die Frist für die Zusage und seine Informationen aus einer Call-Vorlage, einem Datensatz in einem beliebigen Ordner. Am Call stehen die Vorlage, der Schalter „Aktiv“, ein optionaler Zeitraum, bei anonymer Auswahl die Gruppe der Jury und die Gruppe der Leitung ihrer Sitzung aus `fe_groups` und bei Workshops der Schalter „Remote-Teilnahme möglich“. Die Vorlage eines anonymen Calls nennt die Wörter an den Enden der zwei Achsen, auf denen die Jury einordnet, übersetzbar, etwa „Tech“ und „Non-Tech“. Ein aktiver Call ist in seinem Zeitraum offen, ohne Zeitraum, bis er ausgeschaltet wird, und spätestens mit Beginn der Veranstaltung geschlossen. Die Informationen nennen Daten über die Platzhalter `{event.title}`, `{event.start}`, `{event.end}`, `{call.start}` und `{call.end}`. Der Zeitraum eines aktiven Calls ist der Zeitpunkt „Call for Proposals“ bzw. „Call for Workshops“ der Veranstaltung und ersetzt Zeitpunkte dieser Art. Sessions haben eine Teilnahmeart: nur vor Ort oder vor Ort und remote.
9. Jede Einreichung wird ein Beitragsvorschlag (`tx_twevents_proposal`) im Ordner der Veranstaltung, in jedem Call gleich: Titel, Zusammenfassung, Beschreibung und Dauer wie bei einer Session, eine Notiz an Jury oder Redaktion, bei Workshops die Teilnahmeart und die Angaben zur Abrechnung, und der Zeitpunkt der Zustimmung. Die einreichende Person steht in `tx_twevents_proposal_person`; im anonymen Call nur verschlüsselt mit einem Schlüssel aus dem `encryptionKey` der Installation, gebunden an den Vorschlag. Ein Hash der Person findet ihre eigenen Vorschläge, ohne einen zu entschlüsseln. Damit keine Uhrzeit einen Vorschlag mit einer Person verbindet, speichert der anonyme Call von Vorschlägen und Personen nur den Tag, als 12 Uhr UTC; Einladungen zum Mitvortragen sind geheim (`secret` in `tw_accounts`). Aufgedeckt wird ein anonymer Call mit `Proposals::reveal()`: Es entschlüsselt die Personen, speichert sie im Klartext und setzt `revealed` am Call; danach entsteht nichts mehr verschlüsselt (`Call::conceals()`). Das löst der Abschluss der Jury aus; im Notfall deckt `vendor/bin/typo3 twevents:call:reveal <uid>` einen geschlossenen Call auf. Ändert sich der `encryptionKey`, lassen sich die Personen nicht aufgedeckter Calls nicht mehr entschlüsseln. `Calls` und `Proposals` sind öffentliche Dienste.
10. Ein Call steht unter seiner Veranstaltung mit dem URL-Segment seiner Vorlage, etwa `/event/summit-2027/call-for-presentations`, wie die Sessions auch bei Veranstaltungen mit eigener Seite. Seine Seite nennt die Veranstaltung, ob der Call offen ist und bis wann, und die Informationen der Vorlage in der Sprache der Seite, mit eingesetzten Platzhaltern; sie bleibt im Cache, bis der Call öffnet oder schließt. Der Teil `calls` einer Veranstaltung verlinkt ihre offenen Calls mit Frist und erscheint nur, solange einer offen ist. Ändert sich ein Call im Backend, verlässt die Seite seiner Veranstaltung den Cache.
11. Die Seite eines Calls rendert über `lib.twEventsProposals` das Plugin „Proposals“ ungecacht, mit Veranstaltung und Call als Daten des Content-Objekts. Ohne Anmeldung verlinkt es die Anmeldung (`twAccounts.pages.signIn`), die danach zurückführt; fehlt dem Profil eine Pflichtangabe, bei Workshops auch die Tagline, verlinkt es die Felder im Konto (`twAccounts.pages.account`). Sonst zeigt es das Formular: Titel, Zusammenfassung, Beschreibung in Markdown wie die Biografie, die Dauer, soweit die Vorlage Dauern anbietet, bei Workshops die Teilnahme, soweit der Call Remote-Teilnahme zulässt, und die Angaben zur Abrechnung, die Notiz und die Zustimmung. Der Server prüft jeden Wert; nach dem Einreichen lädt die Seite neu und listet die eigenen Beitragsvorschläge im Call. Dort lässt sich ein eingereichter Vorschlag im selben Formular ändern, ohne erneute Zustimmung, im anonymen Call nur, solange der Call offen ist, und nach einer Rückfrage zurückziehen. Alles geht über POST an die Seite des Calls, ohne JavaScript und ohne cHash.
12. Ein Beitragsvorschlag hat neben der einreichenden Person bis zu zwei weitere Vortragende (`SpeakerInvitations::FURTHER`). Das Formular hat dafür Felder für E-Mail-Adressen, beim Ändern so viele, wie noch Plätze frei sind; offene Einladungen belegen einen Platz. Die Einladungen verschickt `tw_accounts` (Art `tw_events.proposal`, im anonymen Call mit verschlüsseltem Verweis), die eingeladene Person nimmt sie in ihrem Konto an. Annehmen geht nur, solange der Vorschlag eingereicht ist, noch Platz hat und das Profil vollständig ist wie zum Einreichen, bei Workshops mit der Tagline. Bis zur Entscheidung zieht die einreichende Person offene Einladungen zurück und entfernt weitere Vortragende; diese sehen den Vorschlag unter ihren eigenen, ändern ihn nicht und treten selbst zurück. Ein zurückgezogener Vorschlag zieht seine offenen Einladungen zurück. `ProposalSpeakers` verwaltet die weiteren Vortragenden.
13. Nach dem Einreichen geht eine Bestätigung an die Person, mit dem, was sie eingereicht hat, und dem nächsten Schritt: im anonymen Call die Jury nach dem Ende des Calls, sonst die Antwort innerhalb der Frist der Vorlage. Nach dem Zurückziehen bestätigt eine Mail auch das. Die Redaktion erfährt von jedem neuen und jedem zurückgezogenen Beitragsvorschlag an der Adresse der Einstellung `twEvents.calls.editors`, ohne sie an der Kontaktadresse `twBase.mail.contact`; im anonymen Call ohne die Person. Beide Mails stehen in `Configuration/Mails.php` mit Beispielen für die Vorschau von tw_base. Kann eine Mail nicht verschickt werden, wird das protokolliert; der Beitragsvorschlag bleibt.
14. Das Backend-Modul „Proposals“ unter „Content“ listet die Beitragsvorschläge im Ordner einer Veranstaltung, den der Seitenbaum wählt, nach Call: Titel mit Link zum Datensatz, Status, Dauer, Vortragende und Zeitpunkt der Einreichung in der Zeitzone der Veranstaltung. Die Vortragenden erscheinen in offenen und aufgedeckten Calls, die einreichende Person zuerst, jeweils mit Link zum Datensatz; im anonymen Call steht „anonymous“. Ist die Jury eines Calls abgeschlossen, folgt die Liste ihrer Reihenfolge und nennt Platz und mittlere Bewertung; vorher zeigt sie nichts von den Bewertungen. Das Modul braucht Zugriff auf das Modul, Lesezugriff auf den Ordner und auf die Tabelle `tx_twevents_proposal`; wer dort auswählt, braucht dazu Schreibzugriff auf die Tabelle und das Recht, Inhalte des Ordners zu bearbeiten.
15. Die Jury eines anonymen Calls arbeitet auf einer eigenen Seite mit dem Plugin „Jury“ (`JuryController`), ungecacht und ohne JavaScript. Die Einstellung `twEvents.pages.jury` nennt die Seite; die Seite eines Calls verlinkt sie für Mitglieder und Leitung seiner Jury. Die Seite listet die anonymen Calls, in deren Jury oder Leitung die angemeldete Person ist. Ist ein Call geschlossen, bewertet jedes Mitglied jeden Beitragsvorschlag für sich: eine Bewertung von 1 bis 10, die Einordnung auf den zwei Achsen von 1 bis 10 und eine Notiz (`Jury::rate()`, Tabelle `tx_twevents_rating`). Bis es seine Bewertung abschließt, sieht ein Mitglied nur die eigenen Bewertungen; das Abschließen ist endgültig (`JuryMeeting::finish()`, Tabelle `tx_twevents_juror`) und zeigt danach die Bewertungen und Notizen aller, die Rangfolge nach dem Mittel und die Karte der Achsen. Haben alle Mitglieder abgeschlossen oder beginnt die Leitung sie früher, beginnt die Sitzung (`JuryMeeting::start()`, Spalte `meeting` am Call): Die Rangfolge wird zur Reihenfolge der Beitragsvorschläge (`jury_rank`), die Leitung verschiebt sie mit „Nach oben“ und „Nach unten“ (`JuryMeeting::move()`) und schließt die Jury ab (`JuryMeeting::decide()`, Spalte `decided`), was den Call aufdeckt. Danach zeigt die Seite der Jury nur noch die Reihenfolge der Titel. Das Abschließen der Bewertung, der Beginn der Sitzung und der Abschluss der Jury fragen vorher nach; jede Änderung lädt die Seite neu. Die Phase der Jury nennt `Call::juryPhase()`; `Jury` und `JuryMeeting` sind öffentliche Dienste.
16. Die Redaktion wählt im Backend-Modul aus (`Selection`): in einem offenen Call jederzeit, in einem anonymen, sobald seine Jury abgeschlossen ist, der Reihenfolge der Jury nach. „Auswählen“ setzt den Status „ausgewählt“ und die Frist `respond_until`: das Ende des Tages, in der Zeitzone der Veranstaltung, nach den Tagen der Vorlage für die Zusage. Bis dahin sagt die einreichende Person in der Liste ihrer Beitragsvorschläge auf der Seite des Calls zu oder nach einer Rückfrage ab. Ohne Antwort verfällt der Vorschlag (Status „Frist abgelaufen“), und die Redaktion wählt den nächsten aus; das prüft `vendor/bin/typo3 twevents:proposals:expire`, das der Scheduler etwa stündlich ausführt. Im anonymen Call überspringt die Redaktion Vorschläge ohne Mail, im offenen lehnt sie sie mit Mail ab. Läuft keine Frist mehr und ist der Call geschlossen, schließt sie die Auswahl ab (Spalte `selection_closed` am Call): Alle noch eingereichten Vorschläge sind dann nicht ausgewählt. Jede Aufforderung fragt vorher nach, und nichts wird zweimal entschieden.
17. Jede Entscheidung geht als Mail an alle Personen des Vorschlags (`tw_events.proposal-decision`): ausgewählt, abgelehnt, nicht ausgewählt, zu spät, zugesagt und abgesagt. Die einreichende Person wird gebeten zuzusagen, die weiteren Vortragenden erfahren, dass sie es tut. Zusage, Absage und abgelaufene Frist meldet `tw_events.proposal-notice` auch der Redaktion. Die Mails stehen in der Sprache der Seite, auf der eingereicht wurde (Spalte `language`), und nennen einen festen Text; die Vorlage des Calls fügt im Reiter „Mails“ je einen übersetzbaren Absatz für ausgewählt, abgelehnt und nicht ausgewählt hinzu, etwa den Hinweis auf ein BarCamp. Kann eine Mail nicht verschickt werden, wird das protokolliert; die Entscheidung bleibt. `Selection` ist ein öffentlicher Dienst.
18. Mit der Zusage wird der Beitragsvorschlag eine versteckte Session seiner Veranstaltung (`Takeover`): vom Typ der Art des Calls, mit Titel, Zusammenfassung, Beschreibung, Dauer und Teilnahmeart des Vorschlags, einem URL-Segment aus dem Titel, ohne Beginn und mit allen Personen des Vorschlags als Vortragenden, die einreichende Person zuerst. Der Beitragsvorschlag nennt seine Session (Spalte `session`), sodass nichts zweimal übernommen wird. Die Redaktion gibt der Session Beginn und Raum und schaltet sie frei; erst dann erscheinen die Vortragenden öffentlich. Notiz und Angaben zur Abrechnung bleiben am Beitragsvorschlag. Das Backend-Modul verlinkt die Session eines zugesagten Vorschlags; fehlt sie, weil die Übernahme scheiterte, legt die Redaktion sie dort an.
19. Die Konto-Seite von `tw_accounts` zeigt die eigenen Beitragsvorschläge in einem eigenen Teil (`AccountProposals`, über `AccountPartsEvent`): Titel, Call und Veranstaltung mit Link zur Seite des Calls, Stand und, wer mitvorträgt, diese Rolle. Die einreichende Person eines ausgewählten Vorschlags sagt dort bis zur Frist zu oder nach einer Rückfrage ab; ändern, zurückziehen und zurücktreten geht auf der Seite des Calls. Ohne Beitragsvorschläge fehlt der Teil. Ist eine Veranstaltung vorbei (`Call::isEventOver()`), zeigen weder das Konto noch die Seite des Calls ihre Beitragsvorschläge, und ihre Jury ist auch für die Mitglieder geschlossen; die Daten bleiben in der Datenbank, und das Backend zeigt sie weiter.

Änderungen zwischen den Versionen stehen im [CHANGELOG](CHANGELOG.md).

## Feed

Das Site-Set liefert unter `/events.jsonld` an der Basis der Site, bei weiteren Sprachen unter deren Basis, einen öffentlichen Feed der laufenden und bevorstehenden Veranstaltungen als JSON-LD. Andere Websites sammeln daraus Veranstaltungen, ohne `tw_events` zu installieren. Der Feed ist ein Seitentyp der Startseite (`twevents_feed`, `typeNum` 1798186624) mit einer Route im `PageTypeSuffix` des Site-Sets und antwortet auf GET ohne Anmeldung und ohne Cookies mit `application/ld+json; charset=utf-8`.

```json
{
  "@context": "https://schema.org",
  "@type": "ItemList",
  "numberOfItems": 1,
  "itemListElement": [
    {
      "@type": "ListItem",
      "position": 1,
      "item": {
        "@type": "Event",
        "@id": "https://example.org/event/summit-2099#event",
        "name": "Summit 2099",
        "url": "https://example.org/event/summit-2099",
        "description": "Two days of talks.",
        "startDate": "2099-06-01T09:00:00+02:00",
        "endDate": "2099-06-02T18:00:00+02:00",
        "eventStatus": "https://schema.org/EventScheduled",
        "eventAttendanceMode": "https://schema.org/MixedEventAttendanceMode",
        "location": [
          {
            "@type": "Place",
            "name": "tollwerk",
            "address": {
              "@type": "PostalAddress",
              "streetAddress": "Klingenhofstraße 5",
              "postalCode": "90411",
              "addressLocality": "Nürnberg",
              "addressCountry": "DE"
            }
          },
          { "@type": "VirtualLocation", "url": "https://stream.example.org" }
        ],
        "organizer": [
          { "@type": "Person", "name": "Ada Lovelace", "url": "https://example.org/people/ada-lovelace" },
          { "@type": "Organization", "name": "tollwerk", "url": "https://tollwerk.de" }
        ]
      }
    }
  ]
}
```

| Eigenschaft | Inhalt |
| --- | --- |
| `@id`, `name`, `url` | immer; `url` ist die absolute Adresse der Veranstaltung, `@id` dieselbe wie im JSON-LD ihrer Seite |
| `startDate`, `endDate` | ISO 8601 mit dem Zeitversatz der Veranstaltung; `endDate` fehlt ohne Ende |
| `eventStatus`, `eventAttendanceMode` | immer, als volle Adresse wie `https://schema.org/EventCancelled` |
| `description` | Kurzfassung als reiner Text, falls vorhanden |
| `location` | ein `Place` mit `name` und `address`, ein `VirtualLocation` mit `url` oder eine Liste aus beiden; fehlt ohne Ort und Livestream. Der Livestream zählt nur bei Teilnahme online, der Ort nicht bei einer ins Netz verlegten Veranstaltung. Ohne gepflegte Anschrift fehlt `address`, ohne gepflegte Stadt `addressLocality` |
| `organizer` | Liste aus `Person` und `Organization` (Rolle „Initiator“) mit `name` und `url`, falls vorhanden. `url` ist bei Personen das Profil, bei Organisationen ihre Website, sonst ihr Profil; ohne Seite für Profile fehlt sie |

- **Auswahl:** alle Veranstaltungen, die nicht vorbei sind, auch abgesagte, nach Beginn sortiert. Ohne Ende ist eine Veranstaltung um Mitternacht nach ihrem Beginn vorbei. Verborgene und noch nicht angekündigte Veranstaltungen fehlen, ebenso solche ohne Beginn oder ohne Adresse, weil beides im Feed Pflicht ist.
- **Ausgeschrieben:** Orte und Organisierende stehen vollständig bei jeder Veranstaltung, nie nur als Verweis über `@id`. Sessions, Vortragende, Sponsoren, Bilder, Mailadressen und Telefonnummern enthält der Feed nicht.
- **Leer:** Ohne Veranstaltungen antwortet der Feed mit Status 200, `"numberOfItems": 0` und leerer Liste.
- **Cache:** Der Feed bleibt höchstens bis zum nächsten Ende einer Veranstaltung oder bis zur nächsten Ankündigung im Cache und verlässt ihn, sobald sich eine Veranstaltung, eine Organisation, eine Beteiligung oder eine Person im Backend ändert.

Dieselbe Beschreibung steht im JSON-LD der Listen auf den Seiten: Der ViewHelper `events:structuredData.itemList` ergänzt Name und Adresse eines Eintrags um die Eigenschaft `item`, solange die Veranstaltung nicht vorbei ist. Vergangene Veranstaltungen und solche ohne Beginn behalten nur Name und Adresse, damit lange Listen klein bleiben.

## Komponenten

Die Oberfläche besteht aus Fluid-Komponenten, die `tw_events` unter `Tollwerk\Components` mit der **Priorität 40** anmeldet. Die Templates der Plugins setzen die strukturierten Daten und lesen die Details der Karten aus den Site-Einstellungen `twEvents.speakers`, `twEvents.hosts` und `twEvents.sponsors`; alles Markup steht in den Komponenten. Sie bekommen die Models von Extbase und bauen Links mit den ViewHelpers `events:uri.*`. Eine Website ändert das Markup, indem sie eine Komponente unter demselben Namen mit einer Priorität ab 100 ersetzt.

Zu jeder Komponente gehören Beispiele mit den Datensätzen aus den Fixtures der Tests; `ComponentExamplesTest` rendert jedes im Frontend einer Site.

| Komponente | Zweck |
| --- | --- |
| `twc:event.list` | Liste von Veranstaltungen, mit einem Text, wenn es keine gibt |
| `twc:event.teaser` | Veranstaltung in einer Liste |
| `twc:event.event` | Veranstaltung mit den gewählten Teilen |
| `twc:event.part.*` | Teile einer Veranstaltung: `basics`, `tickets`, `livestream`, `description`, `schedule`, `speakers`, `organizers`, `participations`, `location`, `downloads` und `coverage` |
| `twc:event.session` | Seite einer Session mit Sprechenden, Berichten und Notizen |
| `twc:event.session.item` | Session im Programm |
| `twc:event.person` | Profil einer Person |
| `twc:event.person.list` | Personen mit den gewählten Details, auf Wunsch mit Ankern |
| `twc:event.person.card` | Person mit den gewählten Details |
| `twc:event.organization` | Profil einer Organisation |
| `twc:event.organization.list` | Organisationen als Karten oder als Veranstaltungsorte |
| `twc:event.organization.card` | Organisation mit den gewählten Details |
| `twc:event.organization.venue` | Organisation als Veranstaltungsort |
| `twc:event.organization.address` | Adresse mit Link zur Karte |
| `twc:event.contacts` | Adressen einer Person oder Organisation in der gewählten Reihenfolge |
| `twc:event.coverage` | Berichte, Folien und Aufzeichnungen |
| `twc:event.dateRange` | Beginn und Ende in der Zeitzone der Veranstaltung |
| `twc:event.jury.scale` | Wahl einer Zahl von 1 bis 10 in einer Reihe, nur mit den Zahlen beschriftet, zwischen zwei Wörtern |
| `twc:event.jury.map` | Beitragsvorschläge auf den zwei Achsen der Jury, nach ihren Mitteln |

Die beiden Komponenten der Jury bringen ein eigenes Stylesheet unter `Resources/Public/Components` mit, das tw_base mit ihnen lädt: die Reihe der Zahlen und die Karte brauchen es, um überhaupt zu funktionieren.

## Entwicklung

```sh
composer install
composer check
```

`composer check` führt alle Prüfungen der [tollwerk guidelines](https://code.tollwerk.net/tollwerk/guidelines) aus, wie die Pipeline. Die Functional-Tests bauen eine leere Instanz von TYPO3 auf SQLite und brauchen dafür `pdo_sqlite`.

## Lizenz

GPL-2.0-or-later, siehe [LICENSE.md](LICENSE.md).
