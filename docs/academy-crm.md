# Academy-Anfragen im CRM

Die Academy sendet Kontaktanfragen und bestätigte Anfragen aus dem Selbstcheck an die allgemeine Schnittstelle des CRM-Lead-Eingangs. Die Academy-ID bleibt die externe ID im CRM. Neue Anfragen, der Quellenstatus sowie Widerrufe und Löschungen werden über dieselbe Quelle übertragen. Interne Academy-Notizen und Benachrichtigungsdaten bleiben in der Academy.

## Standardverbindung einrichten

1. Im CRM als Root **System → Integrations → Lead sources → Add API source** öffnen. **ECTRO Academy** als Namen und **intelligence GmbH** als empfangende Firma wählen. Einen Quelltoken erzeugen und vor dem Speichern kopieren. Für den Umstieg eines bestehenden Lead-Eingangs **Staging (hidden from inbox)** wählen. Bei einer Neuinstallation ohne bisherigen CRM-Eingang kann die Quelle direkt aktiviert werden.
2. In der Academy **Administration → Integrationen → CRM → CRM-Lead-Quelle** öffnen. Die URL aus der CRM-Quellenkarte und den Quelltoken eintragen, speichern und **Verbindung testen** wählen. Die Academy akzeptiert dafür die kanonische HTTPS-Adresse des CRM unter `crm.bruystenpartners.com`. Der Test bestätigt Token und empfangende Firma. Der Token wird in der Academy verschlüsselt gespeichert und bei einem Wechsel auf derselben Quelle ersetzt.
3. Auf dem Academy-Server PHP cURL bereitstellen und `php scripts/sync-crm-leads.php` dauerhaft im Minutenintervall aus dem aktiven Release starten. In der Hetzner-Struktur ist das Arbeitsverzeichnis `<Academy-Basispfad>/current`. Für den Cronjob kann die reguläre Ausgabe nach `/dev/null` umgeleitet werden. Der Worker verarbeitet offene Zustellungen und wiederholt fehlgeschlagene Versuche. Neue Anfragen, Statusänderungen und Widerrufe lösen zusätzlich einen direkten Zustellversuch aus.

Die CRM-Quellenkarte enthält ein eigenes Token für genau diese Quelle. Der frühere Academy-Schlüssel dient ausschließlich der Übergangsphase des bisherigen signierten Abrufs.

## Bestehenden Abruf umstellen

Zuerst die CRM-Version mit Staging und dem Übernahmewerkzeug bereitstellen, dann diese Academy-Version. Der bisherige Abruf bleibt bis zur Übernahme sichtbar. Die API-Quelle muss mit **Staging** eingerichtet werden, damit die beiden Feeds während des Bestandsabgleichs nicht doppelt erscheinen.

1. Nach dem Verbindungstest die Warteschlange auf dem Academy-Server abarbeiten. Bei größeren Beständen kann `php scripts/sync-crm-leads.php --limit=100` wiederholt ausgeführt werden. Die Warteschlange enthält auch frühere Widerrufe und bekannte Löschungen aus dem Academy-Protokoll. Wenn sie leer ist, `php scripts/sync-crm-leads.php --manifest` ausführen. Die Ausgabe enthält die Quellen-ID, eine Prüfsumme und Anzahlen. Sie enthält keine Kontaktdaten.
2. Auf dem **CRM-Server** aus dem CRM-Anwendungsverzeichnis die Vorschau ausführen, mit der Quellen-ID und der Prüfsumme aus der Ausgabe der Academy.

   ```sh
   php admin/tools/academy-lead-cutover.php --source=QUELLEN_ID --digest=PRUEFSUMME
   ```

3. Wenn der Abgleich erfolgreich ist, denselben Aufruf mit `--apply` ausführen. Der Wechsel veröffentlicht die API-Quelle und entfernt gleichzeitig den bisherigen Abruf aus dem CRM-Eingang. CRM-Status und Zuordnungen gehen mit. Gibt es zwischenzeitlich neue Daten, kann die Prüfung einen neueren Stand verlangen. Dann den Abgleich erneut durchführen.
4. Im CRM die neue Quelle und ihre Anfragen prüfen. In der Academy **Alten Abruf abschalten** wählen. Die Academy prüft zuvor erneut, dass die neue Quelle im CRM aktiv und der Bestand zugestellt ist.

Bei einer Störung vor dem Wechsel bleibt der alte Abruf im Einsatz. Nach dem Wechsel werden fehlgeschlagene Zustellungen und Widerrufe in der Academy weitergeführt. Ein Widerruf entfernt die Anfragedaten im CRM und sperrt dieselbe externe ID für spätere Wiederholungen.

## Prüfen

`php tests/academy-crm-delivery.php` prüft den Bestandsabgleich, die feste Firmenzuordnung, verschlüsselte Zugangsdaten, Warteschlange, Wiederholung, parallele Änderungen, Widerrufe und die Stilllegung. `php tests/academy-crm.php` prüft zusätzlich den signierten Übergangsabruf und die Einwilligung im Selbstcheck. Diese Prüfungen nutzen temporäre Daten und gemockte Zustellungen.
