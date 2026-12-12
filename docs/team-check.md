# Team-Selbstcheck

Lehrkräfte öffnen **Labore → Team-Selbstcheck**. Eine Runde gehört zu einer aktiven Academy-Lerngruppe, der die Lehrkraft zugeordnet ist. Beim Anlegen werden die aktiven Lernenden der Gruppe als Einladungsbereich festgelegt. Eine Gruppe benötigt dafür mindestens fünf Lernende. Jede Gruppe kann eine offene Runde haben. Eine neue Runde erhält eigene Einladungen und eine unabhängige Auswertung.

1. Lerngruppe, Titel und Einladungssprache wählen.
2. **Einladungen versenden** auswählen. Die Academy nutzt den eingerichteten [Mailjet-Versand](mailjet.md) und verarbeitet auch größere Gruppen in Blöcken zu 40 individuellen Nachrichten. Der Versand setzt eine bestätigte Absenderadresse und eine HTTPS-Adresse der Academy voraus.
3. Teilnehmende öffnen den persönlichen Link aus ihrer Mail und melden sich mit dem zugehörigen Academy-Konto an. Der Link gilt 14 Tage. Nach Annahme können sie die offene Runde unter `/teamcheck/` wiederfinden und ihre Einschätzung genau einmal freiwillig beitragen.
4. **Runde schließen** beendet Annahme und Teilnahme. Ab fünf Beiträgen ist **Ergebnis veröffentlichen** verfügbar. Die veröffentlichte Auswertung liegt für die Lehrkraft und die eingeladenen, weiterhin berechtigten Gruppenmitglieder unter `/teamcheck/`.

Einzelne Mailjet-Adressen sehen Lehrkräfte hier nicht. **Von Mailjet angenommen** beschreibt den Versandauftrag. Abgelehnte Nachrichten lassen sich nach Prüfung der Verbindung erneut vormerken. Bei unklarem Status bleiben bereits verschickte Links gültig. Mailjet liefert die Versandhistorie, und die Academy wiederholt solche Aufträge nicht automatisch. [Mailjet Send API v3.1](https://dev.mailjet.com/docs/email-api/send-api-v3/send-api-v3-to-31)

## Auswertung und Speicherung

Der Versandstatus enthält keine Angaben über Öffnen, Annahme oder Teilnahme. Zum Schutz der Einzelbeiträge zeigt die Oberfläche keine Zwischenergebnisse, Antwortquoten, Teilnehmerlisten, Untergruppen oder exakten Verteilungen. Nach Freigabe zeigt die Auswertung pro Thema einen groben Bereich für die Bestätigung der Aussage. Themen mit weniger als zwei Bestätigungen oder weniger als zwei übrigen Antworten bleiben ausgeblendet. Aussagen mit „Teilweise“, „Nein“ und „Weiß ich nicht“ bilden gemeinsam den übrigen Bereich. Bei fünf Beiträgen können zwei und drei Bestätigungen so ein verschiedenes Signal liefern, ohne anzuzeigen, wer welche Antwort gegeben hat.

Die Academy speichert keine einzelnen Antwortbögen. Eine Transaktion erhöht die verschlüsselte Teilsumme und sperrt eine Wiederholung für das eingeladene Konto. Das Schließen erstellt die geschützte Zusammenfassung einmalig und entfernt die Teilsumme, gültige Einladungs-Hashes und Teilnahmemerkmale aus der aktiven Datenbank. Die Zuordnung eingeladener Konten bleibt für die Berechtigungsprüfung des veröffentlichten Ergebnisses bestehen. Teamantworten gelangen weder in die Lead-Verwaltung noch ins CRM.

## Prüfung

`php tests/team-check.php` prüft Rollen und Kohorten, Mailjet-Blöcke und Wiederholung, persönliche Links, Ablauf, einmalige Beiträge und geschützte Ergebnisse. `python3 tests/team-check-http.py` prüft die Annahme mit einer echten Academy-Sitzung, die freiwillige Freigabe, Schließen und Veröffentlichung. Beide Prüfungen simulieren Mailjet.

## Entwicklung vergleichen

Eine Lehrkraft kann im freigegebenen Ergebnis eine weitere eigene, bereits freigegebene Runde auswählen. Die Ansicht zeigt die geschützten Themen beider Runden nebeneinander, auch für verschiedene Teams. Der Vergleich nutzt ausschließlich bereits freigegebene Zusammenfassungen. Teilnehmende haben nur Zugriff auf die eigenen freigegebenen Runden.

Für die öffentliche Einzelperspektive gibt es unter `/readiness/` drei eigenständige Modelle. Für den zeitlichen Vergleich können Gäste die Wertespanne mit Datum und optionalem Kurznamen im eigenen Browser speichern und wieder löschen. Die Perspektiven bleiben getrennt. Nur eine ausdrücklich gewünschte und per E-Mail bestätigte Kontaktaufnahme erzeugt einen Lead. Eine zusätzliche, separat bestätigte Freigabe übermittelt den Gesamtwert im Feld `message`. Die Einzelantworten und Entscheidungen der Übungen gelangen nicht ins CRM.
