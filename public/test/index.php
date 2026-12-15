<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/bootstrap.php';
secureHeaders();
header('X-Robots-Tag: noindex, nofollow');
$en=($_GET['lang']??'de')==='en';
$t=static fn(string $de,string $english):string=>$en?$english:$de;
$version=static fn(string $name):string=>substr(hash_file('sha256',__DIR__.'/../assets/diagnostics/'.$name),0,12);
?><!doctype html>
<html lang="<?= $en?'en':'de' ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#faf9f8">
<title><?= $t('Technikcheck','Technical check') ?> · ECTRO Academy</title>
<link rel="icon" href="/assets/brand/logo-icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/fonts/fonts.css">
<link rel="stylesheet" href="/assets/diagnostics/check.css?v=<?= $version('check.css') ?>">
<script type="module" src="/assets/diagnostics/check.js?v=<?= $version('check.js') ?>"></script>
</head>
<body>
<header><a class="brand" href="/"><img src="/assets/brand/logo-icon.svg" alt="">ECTRO Academy</a><a class="lang" href="?lang=<?= $en?'de':'en' ?>" lang="<?= $en?'de':'en' ?>"><?= $en?'DE':'EN' ?></a></header>
<main>
  <div class="eyebrow"><?= $t('Technikcheck','Technical check') ?></div>
  <div class="signal" data-state="running" aria-hidden="true"><svg viewBox="0 0 120 120"><circle class="track" cx="60" cy="60" r="52"/><circle class="progress" cx="60" cy="60" r="52"/><path class="tick" d="m40 60 14 14 27-29"/><path class="warning" d="M60 39v27m0 12v2"/></svg><span class="pulse"></span></div>
  <div class="summary" role="status" aria-live="polite" aria-atomic="true"><h1 id="headline"><?= $t('Ein kurzer Systemcheck.','A quick system check.') ?></h1><p id="subtitle"><?= $t('Browser, Verbindung und Labs werden geprüft.','Checking your browser, connection and labs.') ?></p></div>
  <p class="meter" id="meter"><?= $t('Wird gestartet','Starting') ?></p>
  <div class="actions"><a class="primary" href="/" id="enter" hidden><?= $t('Zur Academy','Open Academy') ?><span aria-hidden="true">↗</span></a><button type="button" id="retry" hidden><?= $t('Erneut prüfen','Run again') ?><span aria-hidden="true">↻</span></button></div>
  <noscript><p class="no-script">JavaScript <?= $t('ist deaktiviert. Aktivieren Sie JavaScript und laden Sie die Seite neu.','is disabled. Enable JavaScript and reload this page.') ?></p><style>.signal,.summary,.meter{display:none}</style></noscript>
  <details id="details"><summary><span><?= $t('Prüfergebnisse','Test results') ?></span><span id="detail-count">—</span></summary><ol id="checks"></ol><div class="report-tools"><button type="button" id="copy" disabled><?= $t('Bericht kopieren','Copy report') ?> <span aria-hidden="true">↗</span></button><span id="copied" role="status"></span></div></details>
  <p class="scope"><?= $t('Geprüft wird dieses Gerät an diesem Anschluss. Kontozugänge und externe Dienste wie KI-Anbieter, E-Mail und CRM sind nicht Teil dieses Tests.','Results apply to this device and connection. Account access and external services such as AI providers, email and CRM are outside this test.') ?></p>
</main>
<footer><span>Human learning. Organisational intelligence.</span><a href="/privacy.php?lang=<?= $en?'en':'de' ?>"><?= $t('Datenschutz','Privacy') ?></a></footer>
</body></html>
