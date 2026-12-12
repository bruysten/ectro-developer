<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/team-check.php';

secureHeaders();
$en = teamCheckLanguage();
$lang = $en ? 'en' : 'de';
$t = static fn(string $de,string $english): string => $en ? $english : $de;
$h = static fn(string $value): string => htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$here = '/teamcheck/?lang='.$lang;
$join = ($_GET['join'] ?? '') === '1';
$landing = $join && ($_GET['resume'] ?? '') !== '1' && in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true);
$joinPage = $here.'&join=1&resume=1';
$requested = $_GET['round'] ?? '';
$requested = is_string($requested) && preg_match('/\A[a-f0-9]{32}\z/',$requested) ? $requested : '';
$error = '';
$user = null;
$teacher = false;
$pending = false;
$groups = $rounds = $participant = [];
$round = $report = $mail = null;
$comparison = null;
$otherRounds = [];
$mailReady = false;
$csrfToken = '';
$redirect = static function (string $url): never {
    header('Location: '.$url,true,303);
    exit;
};

if (!$landing) {
    try {
        keyBytes();
        $user = currentUser();
        $csrfToken = $_SESSION['csrf'];
        $challenge = $_SESSION['team_check_pending'] ?? null;
        $pending = is_array($challenge) && $challenge['until']>time();
        $method = $_SERVER['REQUEST_METHOD'];
        if (!in_array($method,['GET','HEAD','POST'],true)) {
            header('Allow: GET, HEAD, POST');
            fail(405,$t('Diese Methode ist nicht verfügbar.','This method is unavailable.'));
        }
        if ($method==='POST') {
            if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>8192) fail(413,$t('Die Anfrage ist zu groß.','The request is too large.'));
            $submitted = $_POST['csrf'] ?? '';
            if (!is_string($submitted) || !hash_equals($csrfToken,$submitted)) fail(403,$t('Die Sitzung wurde geändert. Laden Sie die Seite neu.','Your session changed. Reload the page.'));
            $action = $_POST['action'] ?? '';
            if ($action==='stage') {
                $token = $_POST['invite'] ?? '';
                if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/',$token)) {
                    fail(422,$t('Der Einladungslink ist unvollständig.','The invitation link is incomplete.'));
                }
                $_SESSION['team_check_pending'] = ['hash'=>hash('sha256',$token),'until'=>time()+1800];
                $redirect($joinPage);
            }
            if ($action==='switch') {
                if (!$join || !$pending) fail(409,$t('Öffnen Sie den Link aus der Einladungsmail erneut.','Open the link from your invitation email again.'));
                session_regenerate_id(true);
                $_SESSION = ['team_check_pending'=>$challenge,'csrf'=>bin2hex(random_bytes(32))];
                $redirect($joinPage);
            }
            if (!$user) fail(401,$t('Bitte melden Sie sich an.','Please sign in.'));
            if ($user['must_change_password']) fail(403,$t('Ändern Sie zuerst Ihr vorläufiges Passwort in der Academy.','Change your temporary password in the Academy first.'));
            if ($action==='accept') {
                if (!$join || !$pending) fail(409,$t('Öffnen Sie den Link aus der Einladungsmail erneut.','Open the link from your invitation email again.'));
                $id = teamCheckAccept($user,$challenge['hash']);
                unset($_SESSION['team_check_pending']);
                $_SESSION['team_check_round'] = $id;
                $redirect('/readiness/?group=1&round='.$id.'&lang='.$lang);
            }
            if (!teamCheckManageAllowed($user)) fail(403,$t('Runden können nur Lehrkräfte verwalten.','Only instructors can manage rounds.'));
            if ($action==='create') {
                $group = $_POST['group'] ?? '';
                $title = $_POST['title'] ?? '';
                $language = $_POST['language'] ?? '';
                if (!is_string($group) || !preg_match('/\A[a-f0-9]{32}\z/',$group) || !is_string($title) || trim($title)==='' || mb_strlen(trim($title))>100
                    || preg_match('/[\x00-\x1f\x7f]/',$title) || !is_string($language)) {
                    fail(422,$t('Wählen Sie ein Team und geben Sie einen Titel mit bis zu 100 Zeichen ein.','Choose a team and enter a title of up to 100 characters.'));
                }
                $id = teamCheckCreate($user,$group,trim($title),$language);
                $redirect($here.'&round='.$id.'#invitations');
            }
            $postedRound = $_POST['round'] ?? '';
            if (!is_string($postedRound) || !preg_match('/\A[a-f0-9]{32}\z/',$postedRound)) {
                fail(422,$t('Wählen Sie eine Runde.','Choose a round.'));
            }
            $requested = $postedRound;
            if ($action==='send') {
                // The Mailjet request may take several seconds. Other tabs can keep using the Academy.
                session_write_close();
                $counts = teamCheckMailBatch($user,$requested,mailConfig());
                if (($_SERVER['HTTP_ACCEPT'] ?? '')==='application/json') jsonOut(['mail'=>$counts]);
                $redirect($here.'&round='.$requested.'#invitations');
            }
            match ($action) {
                'retry' => teamCheckRetryMail($user,$requested),
                'close' => teamCheckClose($user,$requested),
                'publish' => teamCheckPublish($user,$requested),
                default => fail(422,$t('Diese Aktion ist nicht verfügbar.','This action is unavailable.')),
            };
            $redirect($here.'&round='.$requested.($action==='retry'?'#invitations':''));
        }
    } catch (ApiError $e) {
        if (($_SERVER['HTTP_ACCEPT'] ?? '')==='application/json') jsonOut(['error'=>$e->getMessage()],$e->status);
        http_response_code($e->status);
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Team self-assessment action failed ('.get_class($e).')');
        $error = $t('Der Team-Selbstcheck ist vorübergehend nicht verfügbar.','The team self-assessment is temporarily unavailable.');
        if (($_SERVER['HTTP_ACCEPT'] ?? '')==='application/json') jsonOut(['error'=>$error],503);
        http_response_code(503);
    }

    try {
        if ($user && !$join && !$user['must_change_password']) {
            $teacher = teamCheckManageAllowed($user);
            if ($teacher) {
                $groups = teamCheckGroups($user);
                $rounds = all('SELECT r.id,r.title,r.state,g.name AS team_name FROM team_check_rounds r JOIN groups g ON g.id=r.group_id
                    JOIN group_members leader ON leader.group_id=g.id AND leader.user_id=r.owner_id
                    WHERE r.owner_id=? ORDER BY r.created_at DESC,r.id',[$user['id']]);
                if ($requested) {
                    $round = teamCheckManagedRound($user,$requested);
                    if ($round['state']==='open') {
                        $mail = teamCheckMailStatus($requested);
                        $mailReady = teamCheckMailReady(mailConfig());
                    }
                }
            } else {
                $participant = teamCheckParticipantRounds($user);
                foreach ($participant as $entry) {
                    if ($entry['id']===$requested) { $round = $entry; break; }
                }
                if ($requested && !$round) fail(404,$t('Runde nicht gefunden.','Round not found.'));
            }
            if ($round && $round['state']==='published') {
                $report = teamCheckReport($requested);
                // Only compare already released bands. Never pool members or recompute subgroups.
                if ($teacher) foreach ($rounds as $entry) {
                    if ($entry['id']===$requested || $entry['state']!=='published') continue;
                    $otherRounds[] = $entry;
                    if ($entry['id']===($_GET['compare']??'')) {
                        $bands = teamCheckReport($entry['id']);
                        if ($bands) $comparison = $entry + ['bands'=>$bands];
                    }
                }
            }
        }
    } catch (ApiError $e) {
        if (!$error) { http_response_code($e->status); $error = $e->getMessage(); }
    } catch (Throwable $e) {
        error_log('Team self-assessment view failed ('.get_class($e).')');
        http_response_code(503);
        $error = $t('Der Team-Selbstcheck ist vorübergehend nicht verfügbar.','The team self-assessment is temporarily unavailable.');
    }
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
}
$stateLabels = ['open'=>$t('Offen','Open'),'closed'=>$t('Geschlossen','Closed'),'published'=>$t('Veröffentlicht','Published')];
$statusDetails = ['few'=>$t('Eher selten bestätigt','Confirmed less often'),'mixed'=>$t('Unterschiedlich eingeschätzt','Mixed assessments'),
    'many'=>$t('Eher häufig bestätigt','Confirmed more often'),'withheld'=>$t('Geschützt','Protected')];
$modeQuery = $join ? '&join=1&resume=1' : ($requested?'&round='.$requested:'');
if ($comparison) $modeQuery .= '&compare='.$comparison['id'];
$dashboardLogin = '/?lang='.$lang.'&teamcheck=dashboard#login-form';
$joinLogin = '/?lang='.$lang.'&teamcheck=join#login-form';
$asset = static fn(string $file): string => substr(hash_file('sha256',__DIR__.'/../assets/academy/'.$file),0,12);
$formFields = static function (string $action,string $roundId='') use ($h,$csrfToken): string {
    return '<input type="hidden" name="csrf" value="'.$h($csrfToken).'"><input type="hidden" name="action" value="'.$h($action).'">'.
        ($roundId!==''?'<input type="hidden" name="round" value="'.$h($roundId).'">':'');
};
?><!doctype html>
<html lang="<?= $lang ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#faf9f7">
  <title><?= $t('Team-Selbstcheck','Team self-assessment') ?> · ECTRO Academy</title>
  <link rel="icon" href="/assets/brand/logo-icon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="/assets/fonts/fonts.css">
  <link rel="stylesheet" href="/assets/academy/check.css?v=<?= $asset('check.css') ?>">
  <link rel="stylesheet" href="/assets/academy/teamcheck.css?v=<?= $asset('teamcheck.css') ?>">
  <script defer src="/assets/academy/teamcheck.js?v=<?= $asset('teamcheck.js') ?>"></script>
</head>
<body>
  <header class="site-header">
    <div class="shell masthead">
      <a class="brand" href="/?lang=<?= $lang ?>"><img alt="" src="/assets/brand/logo-icon.svg" width="32" height="32">ECTRO Academy</a>
      <nav class="languages" aria-label="Sprache / Language">
        <a href="?lang=de<?= $h($modeQuery) ?>" hreflang="de" lang="de" <?= !$en?'aria-current="true"':'' ?> aria-label="Deutsch">DE</a>
        <a href="?lang=en<?= $h($modeQuery) ?>" hreflang="en" lang="en" <?= $en?'aria-current="true"':'' ?> aria-label="English">EN</a>
      </nav>
    </div>
  </header>
  <main class="shell tc-main">
    <div class="tc-header">
      <?php if ($user && !$join): ?><a class="quiet-link tc-back" href="/#labs">← <?= $t('Zu den Laboren','Back to labs') ?></a><?php endif; ?>
      <h1><?= $t('Team-Selbstcheck','Team self-assessment') ?><span class="accent">.</span></h1>
      <?php if ($teacher): ?><p><?= $t('Ein Team einladen, Einschätzungen sammeln und das gemeinsame Ergebnis freigeben.','Invite a team, collect their assessments and share the team result.') ?></p><?php endif; ?>
    </div>
    <?php if ($error): ?><p class="tc-notice tc-error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($landing): ?>
      <section class="tc-card tc-narrow">
        <h2><?= $t('Einladung öffnen','Open an invitation') ?></h2>
        <p data-tc-invite-status data-error="<?= $h($t('Der Einladungslink konnte nicht geöffnet werden. Öffnen Sie ihn erneut aus der E-Mail.','The invitation link could not be opened. Open it again from your email.')) ?>" role="status"><?= $t('Ihre Einladung wird vorbereitet.','Preparing your invitation.') ?></p>
        <form data-tc-invite method="post" action="<?= $h($joinPage) ?>" hidden>
          <?= $formFields('stage') ?><input type="hidden" name="invite">
        </form>
        <noscript><p><?= $t('Aktivieren Sie JavaScript, und öffnen Sie den Einladungslink erneut.','Enable JavaScript and reopen the invitation link.') ?></p></noscript>
      </section>
    <?php elseif ($join): ?>
      <section class="tc-card tc-narrow">
        <h2><?= $t('Sie sind eingeladen.','You’re invited.') ?></h2>
        <?php if (!$pending): ?>
          <p><?= $t('Öffnen Sie Ihren persönlichen Link aus der Einladungsmail, um fortzufahren.','Open the personal link in your invitation email to continue.') ?></p>
          <p><a class="quiet-link" href="<?= $h($here) ?>"><?= $t('Zu meinen Runden','Go to my rounds') ?></a></p>
        <?php elseif (!$user || $user['must_change_password']): ?>
          <p><?= $t('Melden Sie sich mit dem Academy-Konto an, dessen E-Mail-Adresse die Einladung erhalten hat.','Sign in with the Academy account whose email address received the invitation.') ?></p>
          <a class="button primary" href="<?= $h($joinLogin) ?>"><?= $t('In der Academy anmelden','Sign in to the Academy') ?> <span aria-hidden="true">↗</span></a>
        <?php else: ?>
          <p><?= $t('Eingeloggt als ','Signed in as ') ?><strong><?= $h($user['email']) ?></strong></p>
          <p><?= $t('Beantworten Sie zehn Aussagen unabhängig. Über Ihren Beitrag zur Teamauswertung entscheiden Sie am Ende.','Answer ten statements independently. At the end you decide whether to contribute to the team result.') ?></p>
          <div class="tc-actions">
            <form method="post" action="<?= $h($joinPage) ?>"><?= $formFields('accept') ?><button class="button primary"><?= $t('Einladung annehmen','Accept invitation') ?> <span aria-hidden="true">→</span></button></form>
            <form method="post" action="<?= $h($joinPage) ?>"><?= $formFields('switch') ?><button class="button secondary"><?= $t('Konto wechseln','Switch accounts') ?></button></form>
          </div>
        <?php endif; ?>
      </section>
    <?php elseif (!$user || $user['must_change_password']): ?>
      <section class="tc-card tc-narrow"><h2><?= $t('Mit Ihrem Academy-Konto','Use your Academy account') ?></h2>
        <p><?= $t('Nach der Anmeldung sehen Sie Ihre Runden. Öffnen Sie für eine neue Einladung den Link aus Ihrer E-Mail.','Sign in to see your rounds. To accept a new invitation, open the link in your email.') ?></p>
        <a class="button primary" href="<?= $h($dashboardLogin) ?>"><?= $t('In der Academy anmelden','Sign in to the Academy') ?> <span aria-hidden="true">↗</span></a>
      </section>
    <?php elseif ($teacher): ?>
      <?php require __DIR__.'/../../app/team-check-instructor-view.php'; ?>
    <?php else: ?>
      <section class="tc-card"><h2><?= $t('Meine Runden','My rounds') ?></h2>
        <?php if (!$participant): ?><p class="muted"><?= $t('Hier erscheinen angenommene Einladungen und freigegebene Teamergebnisse.','Accepted invitations and published team results appear here.') ?></p><?php endif; ?>
        <?php if ($participant): ?><ul class="tc-round-list">
        <?php foreach ($participant as $entry): ?>
          <li><div><strong><?= $h($entry['title']) ?></strong><span><?= $h($entry['team_name']) ?></span></div>
          <?php if ($entry['state']==='open'): ?><a class="button secondary" href="/readiness/?group=1&amp;round=<?= $h($entry['id']) ?>&amp;lang=<?= $lang ?>"><?= $t('Zum Selbstcheck','Open self-assessment') ?> →</a>
          <?php else: ?><a class="button secondary" href="<?= $h($here.'&round='.$entry['id']) ?>" <?= $requested===$entry['id']?'aria-current="page"':'' ?>><?= $t('Ergebnis ansehen','View result') ?> →</a><?php endif; ?></li>
        <?php endforeach; ?></ul><?php endif; ?>
      </section>
    <?php endif; ?>
    <?php if ($report!==null && $round): require __DIR__.'/../../app/team-check-report-view.php'; endif; ?>
  </main>
  <footer class="site-footer"><div class="shell footer-row"><span class="footer-signature">ECTRO Academy</span><nav><a href="/privacy.php?lang=<?= $lang ?>"><?= $t('Datenschutz','Privacy') ?></a></nav></div></footer>
</body>
</html>
