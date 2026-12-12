<?php
require_once __DIR__.'/../app/bootstrap.php';
secureHeaders();
$en=($_GET['lang']??'de')==='en';
$lang=$en?'en':'de';
?><!doctype html>
<html lang="<?= $lang ?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>ECTRO Academy · <?= $en?'Privacy and legal notice':'Datenschutz und Impressum' ?></title>
<link rel="stylesheet" href="/assets/fonts/fonts.css">
<style>
body{margin:0 auto;padding:36px 6vw 96px;max-width:760px;font:400 17px/1.65 Geist,sans-serif;color:#212123;background:#fbfafb}
nav{display:flex;justify-content:space-between}a{color:#b2026c;overflow-wrap:anywhere}h1,h2{font:500 clamp(32px,5vw,52px)/1.1 'Space Grotesk',sans-serif;letter-spacing:-.04em;margin-top:1.6em}
h2{font-size:27px}small{font-size:14px}
</style></head>
<body><nav><a href="/?lang=<?= $lang ?>">← ECTRO Academy</a><a href="?lang=<?= $en?'de':'en' ?>"><?= $en?'DE':'EN' ?></a></nav>
<?php if($en): ?>
<h1>Privacy</h1>
<p>intelligence GmbH is responsible for this website, the public self-assessment and enquiries. Our contact details are below.</p>
<h2>Visiting this site</h2>
<p>Our server processes technical request data including your IP address to deliver the site and prevent abuse. A necessary session cookie protects forms and sign-in. We use short-lived, keyed hashes for request limits. Our legitimate interest is the secure operation of this service (Article 6(1)(f) GDPR).</p>
<h2>Self-assessment</h2>
<p>You can answer the questions without identifying your organisation. For the preview, we send your answers to our server to calculate your score without an email address. We do not save individual answers as leads. When you request delivery by email, Mailjet processes your address and report for delivery. You can view the preview without requesting the full report.</p>
<p>Requesting a personal follow-up is optional. Only after you confirm your request via email within 24 hours do we record your email, perspective, recommended format, language, source and confirmation times for this purpose. Your self-assessment does not determine your access to any service.</p>
<p>With your separate permission, the overall score or range is included with your confirmed enquiry in the Academy and intelligence GmbH’s CRM. The individual answers and exercises stay out of the CRM. If you choose to save your progress, the date, score range and optional label stay in this browser until you delete them under “My progress” or clear your site data.</p>
<h2>Team self-assessment</h2>
<p>Instructors invite active members of their Academy learning groups. Mailjet handles delivery to your Academy email address. The personal link is valid for 14 days. The account and invitation are checked to prevent access by others and duplicate submissions. You choose whether to contribute your assessment at the end of the questionnaire.</p>
<p>Submitted answers update protected team totals. The Academy stores no individual response record. The system clears the totals, unused links and participation markers when the instructor closes the round. After at least five contributions and a separate release by the instructor, invited accounts in the group can view a summary with broad bands. Small response groups remain concealed. Team contributions do not enter the CRM.</p>
<h2>Enquiries</h2>
<p>We process your contact details, selected interest and any message to respond to you and prepare a proposal. Authorised staff can access your enquiry in Academy and in the intelligence GmbH workspace in our CRM. We use Mailjet for email notifications. We process enquiries to take steps at your request before a contract (Article 6(1)(b) GDPR) or to respond to business contacts (Article 6(1)(f)). Email delivery on request and optional follow-up rely on your consent (Article 6(1)(a)).</p>
<h2>Your choices</h2>
<p>We retain enquiries while handling them and as required by statutory retention obligations. You may withdraw consent at any time for the future by emailing us. You can request access, correction, erasure, restriction or portability and object to processing based on legitimate interests. You can lodge a complaint with a data protection authority, for example the LDI NRW.</p>
<?php else: ?>
<h1>Datenschutz</h1>
<p>Die intelligence GmbH ist für diese Website, den öffentlichen Selbstcheck und die Bearbeitung Ihrer Anfragen verantwortlich. Unsere Kontaktdaten finden Sie unten.</p>
<h2>Besuch der Website</h2>
<p>Unser Server verarbeitet technische Anfragedaten einschließlich Ihrer IP-Adresse, um die Seite bereitzustellen und Missbrauch zu verhindern. Ein notwendiges Sitzungscookie schützt Formulare und Anmeldung. Um die Zahl der Anfragen zu begrenzen, verwenden wir kurzzeitig mit einem Schlüssel erzeugte Prüfwerte. Unser berechtigtes Interesse liegt im sicheren Betrieb der Website (Art. 6 Abs. 1 lit. f DSGVO).</p>
<h2>Selbstcheck</h2>
<p>Sie können alle Fragen ohne Angabe Ihres Unternehmens beantworten. Für die Vorschau übermitteln wir Ihre Antworten ohne E-Mail-Adresse an unseren Server und berechnen dort Ihren Reifegrad. Die Einzelantworten werden nicht als Kontaktdaten gespeichert. Wenn Sie den Versand per E-Mail anfordern, verarbeitet Mailjet Ihre Adresse und die Auswertung zur Zustellung. Die Vorschau können Sie auch ohne Anforderung des Berichts ansehen.</p>
<p>Eine persönliche Kontaktaufnahme ist freiwillig. Erst wenn Sie Ihre Anfrage über den Link in der E-Mail innerhalb von 24 Stunden bestätigen, erfassen wir dafür Ihre E-Mail-Adresse, die Perspektive, das empfohlene Format, Sprache, Herkunft und Bestätigungszeitpunkte. Die Selbsteinschätzung entscheidet nicht über den Zugang zu Angeboten.</p>
<p>Nur mit Ihrer zusätzlichen Zustimmung speichern wir auch Ihren Gesamtwert oder Ihre Spanne bei der bestätigten Anfrage in der Academy und im CRM der intelligence GmbH. Einzelantworten und Übungen bleiben außen vor. Wenn Sie Ihren Verlauf speichern, verbleiben Datum, Wert und optionaler Kurzname in diesem Browser, bis Sie sie unter „Meine Entwicklung“ löschen oder die Websitedaten entfernen.</p>
<h2>Team-Selbstcheck</h2>
<p>Lehrkräfte laden aktive Mitglieder ihrer Academy-Lerngruppen ein. Mailjet versendet die Einladung an Ihre Academy-E-Mail-Adresse. Der persönliche Link ist 14 Tage gültig. Die Academy prüft Konto und Einladung, um Zugriff durch Dritte und doppelte Beiträge zu verhindern. Am Ende des Fragebogens entscheiden Sie selbst, ob Sie Ihre Einschätzung beitragen.</p>
<p>Eingereichte Antworten fließen in geschützte Teilsummen ein. Die Academy speichert keine einzelnen Antwortbögen. Beim Schließen der Runde löscht das System die Teilsummen, ungenutzte Links und Teilnahmemerkmale. Ab fünf Beiträgen und nach separater Freigabe durch die Lehrkraft können eingeladene Konten in der Gruppe eine Auswertung in groben Abstufungen sehen. Kleine Antwortgruppen bleiben verdeckt. Teambeiträge gelangen nicht ins CRM.</p>
<h2>Kontaktanfragen</h2>
<p>Wir bearbeiten Ihre Kontaktdaten, Ihr Interesse und Ihre Nachricht, um Ihre Fragen zu beantworten und ein Angebot vorzubereiten. Berechtigte Mitarbeitende sehen Ihre Anfrage in der Academy und im Bereich der intelligence GmbH unseres CRM. Für Benachrichtigungen per E-Mail nutzen wir Mailjet. Rechtsgrundlage sind vorvertragliche Maßnahmen auf Ihre Anfrage (Art. 6 Abs. 1 lit. b DSGVO) oder das berechtigte Interesse an der Beantwortung geschäftlicher Anfragen (lit. f). Der angeforderte Ergebnisversand und die freiwillige persönliche Kontaktaufnahme zum Selbstcheck beruhen auf Ihrer Einwilligung (lit. a).</p>
<h2>Ihre Rechte</h2>
<p>Wir bewahren Anfragen für die Dauer der Bearbeitung sowie im Rahmen gesetzlicher Aufbewahrungspflichten auf. Ihre Einwilligung können Sie jederzeit per E-Mail mit Wirkung für die Zukunft widerrufen. Sie können Auskunft, Berichtigung, Löschung, Einschränkung oder Übertragung Ihrer Daten verlangen und einer Verarbeitung auf Grundlage berechtigter Interessen widersprechen. Sie können sich bei einer Datenschutzaufsichtsbehörde beschweren, etwa bei der LDI NRW.</p>
<?php endif; ?>
<h1 id="imprint"><?= $en?'Legal notice':'Impressum' ?></h1>
<p>intelligence GmbH<br>Grafenberger Allee 128<br>40237 Düsseldorf · <?= $en?'Germany':'Deutschland' ?><br>
<a href="mailto:hello@intelligence-gmbh.com">hello@intelligence-gmbh.com</a></p>
<p><?= $en?'Managing director':'Geschäftsführer' ?> · Prof. Tim Bruysten<br>Amtsgericht Düsseldorf · HRB 72984</p>
</body></html>
