<?php
require_once __DIR__ . '/../app/bootstrap.php';
secureHeaders();
header('Cache-Control: no-store');
// Stable content fingerprints keep a browser from mixing old UI code with a new API.
$english=($_GET['lang'] ?? 'de')==='en';
$styleVersion=substr(hash_file('sha256',__DIR__.'/assets/app.css'),0,16);
$scriptVersion=substr(hash_file('sha256',__DIR__.'/assets/app.js'),0,16);
?><!doctype html>
<html lang="<?= $english ? 'en' : 'de' ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#111213">
  <title>ECTRO Academy · <?= $english ? 'AI training, executive bootcamps &amp; team workshops' : 'KI-Trainings, Executive Bootcamps &amp; Teamworkshops' ?></title>
  <meta name="description" content="<?= $english ? 'Learn to use AI with your team. Explore hands-on workshops, executive bootcamps and learning programmes for your organisation.' : 'Lernen Sie im Team, KI an eigenen Aufgaben einzusetzen. Entdecken Sie Praxisworkshops, Executive Bootcamps und Lernprogramme für Ihre Organisation.' ?>">
  <link rel="icon" href="/assets/brand/logo-icon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="/assets/app.css?v=<?= $styleVersion ?>">
  <?php $pageCss = defined('ACADEMY_ADMIN') ? 'leads' : 'home'; ?>
  <link rel="stylesheet" href="/assets/academy/<?= $pageCss ?>.css?v=<?= filemtime(__DIR__."/assets/academy/$pageCss.css") ?>">
  <script src="/assets/app.js?v=<?= $scriptVersion ?>" type="module"></script>
</head>
<body>
  <div id="app"><div class="boot"><img src="/assets/brand/logo-icon.svg" alt=""><p class="meta">ECTRO ACADEMY</p></div></div>
  <div id="notifications" aria-live="polite" aria-atomic="true"></div>
  <dialog id="modal"></dialog>
  <noscript>Bitte aktivieren Sie JavaScript, um die Entwicklungsumgebung zu verwenden.</noscript>
</body>
</html>
