<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = sys_get_temp_dir() . '/academy-crm-delivery-test-' . bin2hex(random_bytes(6));
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Could not set up test data');
}
register_shutdown_function(static function () use ($root): void {
    foreach (glob($root . '/*') as $file) {
        unlink($file);
    }
    rmdir($root);
});
putenv('APP_DATA_DIR=' . $root);
putenv('APP_ENV=development');
putenv('APP_KEY=' . base64_encode(random_bytes(32)));
putenv('ACADEMY_CRM_SECRET=' . bin2hex(random_bytes(32)));

require __DIR__ . '/../app/academy-leads.php';

$checks = 0;
function check(bool $valid, string $message): void
{
    global $checks;
    if (!$valid) {
        throw new RuntimeException($message);
    }
    ++$checks;
}
function rejects(int $status, callable $action): void
{
    try {
        $action();
    } catch (ApiError $exception) {
        check($exception->status === $status, 'Unexpected HTTP status: ' . $exception->getMessage());
        return;
    }
    throw new RuntimeException('Expected an HTTP rejection');
}

$admin = ['id' => id(), 'role' => 'admin'];
query('INSERT INTO users(id,name,email,password,role,created_at) VALUES(?,?,?,?,?,?)',
    [$admin['id'], 'Fixture Admin', 'admin@fixture.test', 'test', 'admin', now()]);
$contact = ['email' => 'buyer@fixture.test', 'name' => 'Buyer', 'company' => 'Fixture Ltd', 'interest' => 'Workshop', 'consent' => true];
$mail = ['enabled' => false];
saveAcademyLead($contact, 'contact', $mail);
$active = one("SELECT * FROM academy_leads WHERE source='contact'");
query("UPDATE academy_leads SET status='contacted',notes='Internal fixture',created_at='2025-02-01T10:00:00Z' WHERE id=?", [$active['id']]);
$oldWithdrawn = id();
$oldDeleted = id();
foreach ([$oldWithdrawn, $oldDeleted] as $lead) {
    query("INSERT INTO academy_leads(id,source,email,interest,lang,created_at,requested_at,consent,status)
        VALUES(?,'readiness','withdrawn@fixture.test','Assessment','de',?,?,'readiness-contact-v1','withdrawn')", [$lead, now(), now()]);
}
query('DELETE FROM academy_leads WHERE id=?', [$oldDeleted]);
audit($admin['id'], 'lead.deleted', ['id' => $oldDeleted, 'status' => 'withdrawn']);
query('DELETE FROM academy_crm_outbox'); // Reproduce a database populated before the delivery queue existed.

$source = 'abcd1234-abcd-4123-8123-1234567890ab';
$endpoint = ACADEMY_CRM_INBOX . $source;
$token = bin2hex(random_bytes(32));
$payload = compact('endpoint', 'token');
rejects(403, fn () => academyCrmDeliverySave(['role' => 'user'], $payload));
rejects(422, fn () => academyCrmDeliverySave($admin, ['endpoint' => 'https://other.invalid/?source=' . $source] + $payload));
rejects(422, fn () => academyCrmDeliverySave($admin, ['endpoint' => $endpoint . '&redirect=elsewhere'] + $payload));
rejects(422, fn () => academyCrmDeliverySave($admin, ['endpoint' => $endpoint]));
$first = academyCrmDeliverySave($admin, $payload);
check($first['pending'] === 3 && $first['withdrawals'] === 2, 'The backlog contains active leads, withdrawals and older audited deletions');
check(!str_contains(json_encode($first), $token) && !str_contains(json_encode(academyCrmDeliverySettings()), $token), 'The token is write-only and encrypted');
check(academyCrmDeliveryRun()['waitingForTest'] === true, 'No records leave the Academy until the receiving company is verified');
rejects(409, fn () => academyCrmCutoverManifest());

$sent = [];
$network = static function (string $url, string $credential, string $json) use ($endpoint, $token, &$sent): array {
    check($url === $endpoint && $credential === $token, 'Every request uses the configured standard URL and token');
    $entry = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
    $sent[] = $entry;
    return [200, json_encode(['ok' => true, 'sourceState' => 'staging', 'receivingCompany' => ' intelligence  GmbH '])];
};
rejects(409, fn () => academyCrmDeliveryTest($admin, fn () => [200, '{"ok":true,"receivingCompany":"Other GmbH"}']));
rejects(502, fn () => academyCrmDeliveryTest($admin, fn () => [403, '{"error":"denied"}']));
check(academyCrmDeliveryStatus()['lastTest'] === null, 'A misrouted or unauthorized ping cannot open delivery');
$tested = academyCrmDeliveryTest($admin, $network);
check($tested['lastTest'] !== null && $tested['endpointLocked'], 'Successful test binds delivery to the verified company and source');
$wrongSource = str_replace($source, str_repeat('1', 8) . substr($source, 8), $endpoint);
rejects(409, fn () => academyCrmDeliverySave($admin, ['endpoint' => $wrongSource] + $payload));

$sync = academyCrmDeliveryRun(25, null, $network);
check($sync['sent'] === 3 && $sync['failed'] === 0, 'Initial delivery drains the durable queue');
check($sent[1]['operation'] === 'revoke' && $sent[2]['operation'] === 'revoke',
    'Stored withdrawals and historical deletions are delivered before active entries');
check(count($sent[1]) === 2 && count($sent[2]) === 2 && !isset($sent[1]['email']), 'Withdrawal payloads carry only their identity');
check($sent[3]['externalId'] === $active['id'] && $sent[3]['status'] === 'contacted' && $sent[3]['createdAt'] === '2025-02-01T10:00:00Z'
    && $sent[3]['consent'] && !isset($sent[3]['notes']), 'Existing entries preserve timestamps and source states with no internal notes');
check(academyCrmDeliveryRun(25, null, $network)['sent'] === 0, 'A dispatched version is not sent again by an ordinary retry');
$lines = [hash('sha256', $oldWithdrawn) . ':withdrawn', hash('sha256', $oldDeleted) . ':withdrawn', hash('sha256', $active['id']) . ':contacted'];
sort($lines, SORT_STRING);
check(academyCrmCutoverManifest() === ['source' => $source, 'digest' => hash('sha256', implode("\n", $lines)), 'active' => 1, 'withdrawn' => 2],
    'The manifest proves external IDs and source states without contact data');
rejects(409, fn () => academyCrmRetireLegacy($admin, $network));
check(strlen(academyCrmConnection()['key']) >= 32, 'The rollback route remains available while the new source is staged');

saveAcademyLead(array_replace($contact, ['email' => 'new@fixture.test']), 'contact', $mail, null, $network);
check(end($sent)['email'] === 'new@fixture.test', 'A new enquiry goes through the same endpoint');
$new = one("SELECT id,version FROM academy_leads WHERE email='new@fixture.test'");
manageAcademyLead($admin, ['id' => $new['id'], 'version' => (int)$new['version'], 'status' => 'withdrawn'],
    fn () => [503, '{"message":"offline"}']);
check(academyCrmDeliveryStatus()['withdrawals'] === 1 && academyLeadList(['search' => 'new@fixture.test'], true)['total'] === 0,
    'An interrupted withdrawal persists for retry and disappears from the old feed immediately');
check(academyCrmDeliveryRun(25, null, $network)['sent'] === 0, 'An offline receiver is retried only once backoff expires');
query('UPDATE academy_crm_outbox SET retry_at=0 WHERE lead_id=?', [$new['id']]);
check(academyCrmDeliveryRun(25, null, $network)['sent'] === 1 && end($sent) === ['operation' => 'revoke', 'externalId' => $new['id']],
    'The worker replays the withdrawal after recovery');

query("UPDATE academy_leads SET status='working',version=version+1 WHERE id=?", [$active['id']]);
$revised = false;
$race = static function (...$args) use ($network, &$revised, $active): array {
    if (!$revised) {
        query("UPDATE academy_leads SET status='closed',version=version+1 WHERE id=?", [$active['id']]);
        $revised = true;
    }
    return $network(...$args);
};
academyCrmDeliveryRun(1, null, $race);
check(academyCrmDeliveryStatus()['pending'] === 1, 'Delivery of an older version does not acknowledge a concurrent new status');
academyCrmDeliveryRun(25, null, $network);
check(end($sent)['status'] === 'closed', 'The concurrent status is delivered separately');

$newToken = bin2hex(random_bytes(32));
academyCrmDeliverySave($admin, ['token' => $newToken] + $payload);
check(academyCrmDeliveryRun()['waitingForTest'] === true, 'Rotating credentials keeps the queue and requires destination verification again');
$live = fn () => [200, '{"ok":true,"sourceState":"enabled","receivingCompany":"intelligence GmbH"}'];
academyCrmDeliveryTest($admin, $live);
check(academyCrmRetireLegacy($admin, $live)['legacyRetired'] === true && academyCrmConnection()['key'] === '', 'After CRM cutover the original URL can no longer read Academy leads');
echo "Academy CRM delivery: {$checks} checks passed.\n";
