<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/public-readiness.php';

secureHeaders();
header('Cache-Control: no-store');
sessionStart();
$csrfToken = $_SESSION['csrf'];
$groupMode = ($_GET['group']??'')==='1';
$lang = ($_GET['lang'] ?? '') === 'en' ? 'en' : 'de';
$group = null;
if ($groupMode) {
    require_once __DIR__.'/../../app/team-check.php';
    $group = teamCheckContext();
    if (!$group && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: /teamcheck/?lang='.$lang, true, 303);
        exit;
    }
}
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

        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) fail(413, 'Request too large');
        $data = input();
        if ($groupMode) {
            if (!$group || ($data['round']??null)!==$group['roundId'] || ($data['share']??null)!==true) fail(403,'Invalid invitation');
            if (!is_array($data['answers']??null)) fail(422,'Missing answers');
            teamCheckSubmit($data['answers'],$group['roundId']);
            session_write_close();
            jsonOut(['submitted'=>true]);
        }
        if (isset($data['round']) || isset($data['share'])) fail(400,'Wrong endpoint');
        $purpose = isset($data['confirm']) ? 'readiness.confirm' :
            (($data['preview'] ?? false) === true ? 'readiness.preview' : 'readiness.report');
        verifyFormChallenge($purpose,$data);
        session_write_close();
        // Shared classroom networks need room for previews. Mail has its own address limit.
        if (($data['preview']??false)===true && !isset($data['confirm'])) rateLimit('readiness-preview', 300, 3600);
        else rateLimit('readiness', 30, 3600);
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

$scope = $groupMode ? 'team' : (in_array($_GET['scope']??'',CHECK_SCOPES,true) ? $_GET['scope'] : '');
$view = ['lang'=>$lang, 'csrf'=>$csrfToken, 'delivery'=>$delivery, 'scope'=>$scope, 'group'=>$group];
if ($scope !== '') {
    foreach (['de','en'] as $language) {
        $en = $language==='en';
        $catalogue = checkCatalogue($en,$scope);
        $catalogue['criteria'] = array_map(static fn(array $item) => $item[0], $catalogue['criteria']);
        unset($catalogue['stages']);
        $view['catalogues'][$language] = $catalogue;
        $view['scenarios'][$language] = checkScenarios($en,$scope);
        if (!$groupMode) {
            $example = [];
            $pattern = ['yes','partial','yes','partial','partial','yes','partial','partial','no','partial'];
            foreach ($catalogue['questions'] as $i=>$question) {
                foreach ($question['criteria'] as $j=>$id) $example[$id] = $pattern[($i+$j)%10];
            }
            $view['example'][$language] = checkReport($example,$en,$scope);
        }
    }
}
$version = static fn(string $name): string => substr(hash_file('sha256', __DIR__.'/../assets/academy/'.$name), 0, 12);
?><!doctype html>
<html lang="<?= $lang ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#faf9f7">
  <meta name="description" content="<?= $lang === 'en' ? 'Explore digital skills and AI in your work, your team or your organisation. Try two real-world decisions and find your next step.' : 'Wo stehen Sie, Ihr Team oder Ihre Organisation bei Digitalisierung und KI? Treffen Sie zwei Praxisentscheidungen und entdecken Sie Ihren nächsten Schritt.' ?>">
  <title><?= $lang === 'en' ? 'Self-assessment' : 'Selbstcheck' ?> – ECTRO Academy</title>
  <link rel="icon" href="/assets/brand/logo-icon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="/assets/fonts/fonts.css">
  <link rel="stylesheet" href="/assets/academy/check.css?v=<?= $version('check.css') ?>">
  <script type="module" src="/assets/academy/check.js?v=<?= $version('check.js') ?>"></script>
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
