# Kontenfreigaben über SCIM

Unter **Administration → Freigaben → Systemeinstellungen → Kontenfreigaben über SCIM** kann ein Academy-Administrator den Bereitstellungstoken erzeugen oder ersetzen. Die Oberfläche zeigt den Token einmal an. Bei einer Rotation trägt der CRM-Root den neuen Token unter **System → Integrations → ECTRO Academy access** ein und prüft die Verbindung.

Die Verbindung unterstützt die SCIM-2.0-Operationen zum Prüfen der Dienstkonfiguration, zur Suche nach der externen Kennung, zur Anlage und zum bedingten Ändern von Rolle und Kontostatus. CRM-Stakeholder erhalten ausschließlich Lernkonten. Interne Berechtigungen nutzen die bestehenden Academy-Rollen für Lehrende und Administratoren. Die vorhandene Dozentenrolle kann Academy-Projekte gruppenübergreifend öffnen und bearbeiten. Bestehende Academy-Konten werden bei gleicher E-Mail-Adresse nicht automatisch verknüpft.

## Einladungen im laufenden Betrieb

Aktiviere Mailjet mit einer gültigen Academy-Adresse und Versandkonfiguration. Stelle auf dem Academy-Host einen Cronjob im Minutenintervall für `php scripts/delivery-jobs.php` aus dem aktiven Release ein. Wenn bereits `scripts/sync-crm-leads.php` im Cron läuft, ersetze diesen Aufruf durch `scripts/delivery-jobs.php`. Der gemeinsame Job bearbeitet Lead-Zustellungen und Einladungen unabhängig voneinander. Die manuelle Lead-Bestandsübernahme kann weiterhin `scripts/sync-crm-leads.php` verwenden.

Bei einer Freigabe erhält die eingeladene Person an ihre primäre CRM-E-Mail einen Einmal-Link zur Passwortvergabe. Der Link gilt 30 Minuten. Falls er abläuft, kann die Person an der passenden Academy-Anmeldeseite über **Passwort vergessen** einen neuen anfordern. Die Academy verschickt keine CRM-Zugangsdaten. Bei Entzug der Freigabe deaktiviert die Academy das Konto, beendet bestehende Sitzungen und sperrt unbenutzte Einladungslinks. Ein Rollenwechsel beendet bestehende Sitzungen ebenfalls.

Konten bleiben auch nach einem Tokenwechsel an dieselbe externe Kennung gebunden. Die Einrichtung setzt den CRM-Hauptmandanten und den dortigen Berechtigungsabgleich voraus.
