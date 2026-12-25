# Datenschutz

`tw_events` speichert selbst keine Konten. Personen sind Website-Benutzer aus [`tw-accounts`](https://code.tollwerk.net/tollwerk/typo3/extensions/tw-accounts); `tw_events` verknüpft sie mit Veranstaltungen und veröffentlicht ihre Profile. Was `tw-accounts` über eine Person speichert und wie es Konten löscht, steht in dessen `docs/datenschutz.md`.

## Verknüpfungen mit Personen

- **Vortragende** einer Session (`tx_twevents_session_speaker_mm`) und **Organisierende** einer Veranstaltung (`tx_twevents_event_organizer_mm`), von der Redaktion im Backend gesetzt.
- **Autorinnen und Autoren** von Berichten (`tx_twevents_coverage`) und Notizen (`tx_twevents_note`): ein Verweis auf die Person oder ein Name als Text in `author_name`.
- **Organisationen** (`tx_twevents_organization`) mit Name, Anschrift, Koordinaten, Website, Mailadresse, Telefonnummer und Profilen in sozialen Netzwerken. Das sind meist Firmen und Vereine; ist eine Organisation eine Einzelperson, sind es ihre Daten.

## Beitragsvorschläge

Wer in einem Call einreicht, hinterlässt einen Beitragsvorschlag (`tx_twevents_proposal`) mit Titel, Texten, Dauer, Teilnahmeart, den Angaben zur Abrechnung bei Workshops, einer Notiz an Jury oder Redaktion und dem Zeitpunkt der Zustimmung. Die Personen, die einreichen und mitvortragen, verbindet `tx_twevents_proposal_person` mit dem Vorschlag; eingeladene Adressen stehen in den Einladungen von `tw-accounts`. Zweck ist die Auswahl des Programms. Die Bestätigung an die Person und die Nachricht an die Redaktion nennen den Inhalt des Vorschlags; die Nachricht an die Redaktion nennt im anonymen Call keine Person.

Im **anonymen Call** sieht die Jury nur die Inhalte. Die Personen stehen nur verschlüsselt in der Datenbank, mit einem Schlüssel aus dem `encryptionKey` der Installation, und ein Hash mit Schlüssel findet die eigenen Vorschläge einer Person. Einladungen zum Mitvortragen enthalten Adresse, Konto und einladende Person nur verschlüsselt. Von Vorschlägen, ihren Personen und den Einladungen speichert die Datenbank nur den Tag, damit keine Uhrzeit sie verbindet. Das schützt die Personen vor Jury, Redaktion und Backend und vor Kopien der Datenbank, etwa in Backups, aber nicht vollständig: Die Reihenfolge der Datensätze und Spuren wie Sitzungen können in einer Kopie Hinweise geben, und wer den `encryptionKey` des Servers hat, kann entschlüsseln. Backups bleiben deshalb vertraulich. Schließt die Leitung die Jury ab, wird der Call aufgedeckt: Die Personen stehen dann im Klartext, und die Liste im Backend nennt sie.

## Jury

Die Jury eines anonymen Calls sind die Website-Benutzer in der Gruppe der Jury. Jedes Mitglied speichert zu jedem Beitragsvorschlag eine Bewertung, die Einordnung auf zwei Achsen und eine Notiz (`tx_twevents_rating`, mit dem Mitglied), und wann es seine Bewertung abschließt (`tx_twevents_juror`). Zweck ist die Auswahl des Programms. Bis es abschließt, sieht ein Mitglied nur die eigenen Bewertungen; danach sieht es die Bewertungen aller Mitglieder und ihre Notizen mit Namen, wie alle in der Sitzung. Die Leitung sieht vor der Sitzung nur, wie viele Mitglieder abgeschlossen haben. Das Backend nennt nach dem Abschluss der Jury nur Platz und mittlere Bewertung je Beitragsvorschlag, keine einzelnen Bewertungen. Bewertungen bleiben, wie die Beitragsvorschläge, auch nach dem Löschen eines Kontos bestehen, damit sich die Auswahl nachvollziehen lässt.

## Auswahl

Ein Beitragsvorschlag speichert die Sprache der Seite, auf der er eingereicht wurde, damit die Mails zur Auswahl in dieser Sprache gehen, und nach der Auswahl die Frist für die Zusage. Die Mails zur Auswahl gehen an alle Personen des Vorschlags und nennen den Titel und die einreichende Person; im anonymen Call ist der Call dann schon aufgedeckt. Die Redaktion erfährt von Zusage, Absage und abgelaufener Frist mit dem Namen der einreichenden Person.

## Nach der Veranstaltung

Ist eine Veranstaltung vorbei, zeigen weder das Konto noch die Seite eines Calls die Beitragsvorschläge zu ihr, und ihre Jury ist auch für die Mitglieder geschlossen. Beitragsvorschläge, ihre Personen und die Bewertungen bleiben in der Datenbank, damit sich die Auswahl nachvollziehen lässt. Im Backend sieht sie weiter, wer die Tabellen lesen darf; dass sie nach der Veranstaltung nur noch die Administration sieht, wie es [G6 im Konzept des Attendance Kit](https://code.tollwerk.net/tollwerk/typo3/attendance-kit/-/blob/main/docs/konzept.md#g6--datenschutz) vorsieht, setzt `tw_events` noch nicht um.

## Was öffentlich wird

Eine Person hat eine öffentliche Profilseite und steht in der Liste der Personen, wenn sie in einer sichtbaren Session spricht, eine sichtbare Veranstaltung organisiert oder in `tw-accounts` „Öffentliches Profil“ gewählt hat. Dann zeigen die Seiten ihren Namen und, je nach den Einstellungen der Site (`twEvents.hosts.*`, `twEvents.speakers.*`), ihr Foto, ihre Texte und die Links zu Website und sozialen Netzwerken, nie ihre Mailadresse. Das JSON-LD der Seiten nennt Name, Adresse der Profilseite, Kurzbeschreibung, Foto und dieselben Links (`sameAs`). Der öffentliche Feed unter `/events.jsonld` nennt die Organisierenden laufender und bevorstehender Veranstaltungen mit Namen und Adresse ihrer Profilseite; andere Websites können ihn lesen und die Angaben übernehmen. Berichte und Notizen nennen ihre Autorin oder ihren Autor mit Namen. Frühere Adressen eines öffentlichen Profils, die `tw-accounts` nach einer Änderung des Namens aufhebt, leiten auf die aktuelle Adresse weiter; bei einem privaten Profil antworten sie mit 404, damit der alte Name nicht zum neuen führt. Organisationen zeigen die Angaben, die die Einstellungen `twEvents.sponsors.*` vorsehen.

Zweck ist das Programm einer Veranstaltung: wer spricht, wer organisiert, wer berichtet. Die Redaktion entscheidet, wen sie verknüpft; die Person selbst entscheidet in `tw-accounts` über die Inhalte ihres Profils.

## Löschen

Löscht eine Person ihr Konto, fragt `tw-accounts` mit dem Event `KeepProfileEvent`, ob ihr Profil bleibt. `tw_events` behält es, solange die Person in einer Session spricht, eine Veranstaltung organisiert oder einen Bericht oder eine Notiz geschrieben hat, auch in versteckten Datensätzen; dann bleibt das Profil ohne Konto. Sonst löscht `tw-accounts` das Profil, und `tw_events` entfernt mit `AccountDeletedEvent` die Verweise aus gelöschten Datensätzen: die Verknüpfungen als Vortragende und Organisierende und den Verweis auf die Autorin oder den Autor. Weitergehende Löschwünsche, etwa das Entfernen aus einem vergangenen Programm, erfüllt die Redaktion im Backend. Beitragsvorschläge und die Verbindungen zu ihren Personen bleiben beim Löschen eines Kontos bestehen, damit sich die Auswahl nachvollziehen lässt, wie es [G6 im Konzept des Attendance Kit](https://code.tollwerk.net/tollwerk/typo3/attendance-kit/-/blob/main/docs/konzept.md#g6--datenschutz) vorsieht.

## Log

`tw_events` schreibt keine personenbezogenen Daten in das Log.
