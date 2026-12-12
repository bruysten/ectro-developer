<?php
declare(strict_types=1);

require_once __DIR__.'/bootstrap.php';

const PUBLIC_FORM_ACTIONS = [
    'academy.contact', 'readiness.preview', 'readiness.report', 'readiness.confirm',
    'password.forgot', 'password.reset', 'login', 'setup',
];

// Challenges contain no form data. The PHP session lock makes consumption atomic.
function issueFormChallenge(string $purpose): array {
    if (!in_array($purpose, PUBLIC_FORM_ACTIONS, true)) fail(422, 'Unbekanntes Formular.');
    rateLimit('form.challenge', 180, 60);
    $active = array_filter($_SESSION['form_checks'] ?? [], static fn($c) => $c['expires'] > time());
    $nonce = id();
    $answer = random_int(0, 4095);
    $active[$nonce] = ['purpose'=>$purpose, 'answer'=>$answer, 'expires'=>time()+120];
    $_SESSION['form_checks'] = array_slice($active, -16, null, true);
    return ['nonce'=>$nonce, 'target'=>hash('sha256', $nonce.'.'.$answer)];
}

function verifyFormChallenge(string $purpose, array $data): void {
    $proof = $data['proof'] ?? null;
    $nonce = $proof['nonce'] ?? null;
    $check = is_string($nonce) ? ($_SESSION['form_checks'][$nonce] ?? null) : null;
    if ($check) unset($_SESSION['form_checks'][$nonce]);
    if (!$check || $check['expires'] <= time() || $check['purpose'] !== $purpose
        || ($proof['answer'] ?? null) !== $check['answer'] || ($data['website_url'] ?? '') !== '') {
        fail(409, 'Die Formularprüfung ist fehlgeschlagen. Bitte erneut versuchen.');
    }
}

// Use keyed, expiring counters, including across sessions. Never store raw addresses or message text here.
function formQuota(string $bucket, int $maximum, int $seconds): void {
    $key = hash_hmac('sha256', 'academy-form:'.$bucket, keyBytes());
    $stmt = query('INSERT INTO rate_limits(key,hits,expires) VALUES(?,1,?)
        ON CONFLICT(key) DO UPDATE SET hits=hits+1 WHERE hits<?', [$key,time()+$seconds,$maximum]);
    if (!$stmt->rowCount()) fail(429,'Zu viele Anfragen. Bitte später erneut versuchen.');
}

function limitContactSubmissions(string $email, string $name, string $company, string $interest, string $message): void {
    transaction(function () use ($email,$name,$company,$interest,$message) {
        query('DELETE FROM rate_limits WHERE expires <= ?', [time()]);
        formQuota("contact-repeat\n$email\n$name\n$company\n$interest\n$message", 1, 120);
        formQuota('contact-address:'.$email, 5, 3600);
    });
}

// The authenticated client API also uses login/setup. Require browser verification on repeated failures.
function accessFormKey(string $action): string {
    return hash_hmac('sha256', 'form-failures:'.$action.':'.($_SERVER['REMOTE_ADDR'] ?? 'local'), keyBytes());
}
function guardAccessForm(string $action, array $data): void {
    $row = one('SELECT hits FROM rate_limits WHERE key=? AND expires>?', [accessFormKey($action),time()]);
    if (($row['hits'] ?? 0) >= 3 || array_key_exists('proof',$data) || ($data['website_url'] ?? '') !== '') {
        verifyFormChallenge($action,$data);
    }
}
function recordAccessFailure(string $action): void {
    query('INSERT INTO rate_limits(key,hits,expires) VALUES(?,1,?)
        ON CONFLICT(key) DO UPDATE SET hits=hits+1', [accessFormKey($action),time()+900]);
}
