<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/public-readiness.php';

secureHeaders();
header('Cache-Control: no-store');
sessionStart();
$csrfToken = $_SESSION['csrf'];
session_write_close();
$cfg = config() + [
    'readiness_privacy_url' => 'https://ectro-academy.de/privacy.php',
    'readiness_contact' => ACADEMY_CONTACT,
];
try {
    $mail = mailConfig();
} catch (Throwable $e) {
    error_log('Self-assessment mail settings unavailable ('.get_class($e).')');
    $mail = ['enabled'=>false];
}
$delivery = checkDelivery($mail, $cfg);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        csrf();
        session_write_close();
        rateLimit('readiness', 30, 3600);
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) fail(413, 'Request too large');
        $data = input();
        $result = checkSubmit($data, $mail, $cfg);
        if (isset($result['preview'])) $result['delivery']=$delivery;
        jsonOut($result);
    } catch (ApiError $e) {
        jsonOut(['error'=>'readiness_request'], $e->status);
    } catch (Throwable $e) {
        error_log('Readiness request failed ('.get_class($e).')');
        jsonOut(['error'=>'readiness_unavailable'], 503);
    }
}
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'], true)) {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}

$lang = ($_GET['lang'] ?? '') === 'en' ? 'en' : 'de';
$catalogues = ['de'=>checkCatalogue(false),'en'=>checkCatalogue(true)];
foreach ($catalogues as $language => $catalogue) {
    $catalogues[$language]['criteria'] = array_map(static fn(array $item) => $item[0], $catalogue['criteria']);
    unset($catalogues[$language]['stages']);
}
$example = [];
$pattern = [
    ['yes','yes','partial'], ['yes','yes','yes'], ['partial','no','partial'],
    ['partial','yes','no'], ['yes','partial','no'], ['partial','yes','no'],
    ['partial','yes','no'], ['partial','no','no'], ['no','no','partial'], ['no','no','no'],
];
foreach ($catalogues['de']['questions'] as $i=>$question) {
    foreach ($question['criteria'] as $j=>$id) $example[$id] = $pattern[$i][$j];
}
$view = [
    'lang'=>$lang, 'csrf'=>$csrfToken, 'delivery'=>$delivery, 'catalogues'=>$catalogues,
    'example'=>['de'=>checkReport($example, false),'en'=>checkReport($example, true)],
];
$version = static fn(string $name): string => substr(hash_file('sha256', __DIR__.'/../assets/academy/'.$name), 0, 12);
?><!doctype html>
<html lang="<?= $lang ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#faf9f7">
  <meta name="description" content="<?= $lang === 'en' ? 'Assess your organisation’s digital foundations and use of AI in ten steps and identify what to work on next.' : 'Schätzen Sie in zehn Schritten die digitalen Grundlagen und den KI-Einsatz Ihrer Organisation ein und finden Sie konkrete nächste Schritte.' ?>">
  <title><?= $lang === 'en' ? 'Self-assessment' : 'Selbstcheck' ?> – ECTRO Academy</title>
  <link rel="icon" href="/assets/brand/logo-icon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="/assets/fonts/fonts.css">
  <link rel="stylesheet" href="/assets/academy/check.css?v=<?= $version('check.css') ?>">
  <script defer src="/assets/academy/check.js?v=<?= $version('check.js') ?>"></script>
</head>
<body>
  <header class="site-header">
    <div class="shell masthead">
      <a class="brand" id="brand" href="/?lang=<?= $lang ?>"><img alt="" src="/assets/brand/logo-icon.svg" width="32" height="32">ECTRO Academy</a>
      <nav class="languages" aria-label="Sprache / Language">
        <a href="?lang=de" hreflang="de" lang="de" data-language="de" <?= $lang === 'de' ? 'aria-current="true"' : '' ?> aria-label="Deutsch">DE</a>
        <a href="?lang=en" hreflang="en" lang="en" data-language="en" <?= $lang === 'en' ? 'aria-current="true"' : '' ?> aria-label="English">EN</a>
      </nav>
    </div>
  </header>
  <main id="main" class="shell">
    <noscript><p><?= $lang === 'en' ? 'Enable JavaScript to complete the self-assessment.' : 'Aktivieren Sie JavaScript, um den Selbstcheck zu nutzen.' ?></p></noscript>
  </main>
  <footer class="site-footer">
    <div class="shell footer-row">
      <span class="footer-signature">Human learning. Organisational intelligence.</span>
      <nav id="footer-links"></nav>
    </div>
  </footer>
  <script id="check-data" type="application/json"><?= json_encode($view, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
</body>
</html>
