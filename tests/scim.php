<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$dir = sys_get_temp_dir() . '/academy-scim-test-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
register_shutdown_function(static function () use ($dir): void {
    foreach (glob($dir . '/*') as $file) {
        unlink($file);
    }
    rmdir($dir);
});
putenv('APP_DATA_DIR=' . $dir);
putenv('APP_ENV=development');
putenv('APP_KEY=' . base64_encode(random_bytes(32)));
require __DIR__ . '/../app/scim.php';

$count = 0;
function check(bool $valid, string $message): void
{
    global $count;
    if (!$valid) {
        throw new RuntimeException($message);
    }
    ++$count;
}
function rejects(int $status, callable $call): void
{
    try {
        $call();
    } catch (ScimError|ApiError $exception) {
        check($exception->status === $status, $exception->getMessage());
        return;
    }
    throw new RuntimeException('Request was accepted unexpectedly');
}

$owner = ['id' => id(), 'role' => 'admin'];
query('INSERT INTO users(id,name,email,password,role,created_at) VALUES(?,?,?,?,?,?)',
    [$owner['id'], 'Fixture Admin', 'admin@fixture.test', 'unavailable', 'admin', now()]);
rejects(403, fn () => scim_rotate(['role' => 'teacher'], ['version' => '']));
rejects(401, fn () => scim_authenticate('Bearer ' . str_repeat('a', 64)));
$setup = scim_rotate($owner, ['version' => '']);
$token = $setup['token'];
$version = scim_authenticate('Bearer ' . $token);
check($version === $setup['version'] && !str_contains(json_encode(scim_admin_state()), $token)
    && scim_credentials()['hash'] === hash('sha256', $token), 'Only creation discloses the SCIM token');
rejects(409, fn () => scim_rotate($owner, ['version' => '']));

$stakeholder = ['schemas' => [SCIM_CORE_USER], 'externalId' => 'stakeholder:12345678-4321-4123-8123-123456789012',
    'userName' => 'Learner@fixture.test', 'displayName' => 'Fixture Learner', 'roles' => [['value' => 'user']], 'active' => true];
$staff = ['externalId' => 'staff:22345678-4321-4123-8123-123456789012', 'userName' => 'staff@fixture.test',
    'displayName' => 'Staff Instructor', 'roles' => [['value' => 'teacher']]] + $stakeholder;
rejects(403, fn () => scim_create(['roles' => [['value' => 'admin']]] + $stakeholder, $version));
rejects(403, fn () => scim_create(['roles' => [['value' => 'user']]] + $staff, $version));
rejects(409, fn () => scim_create(['userName' => 'ADMIN@fixture.test'] + $staff, $version));

$learner = scim_create($stakeholder, $version);
$instructor = scim_create($staff, $version);
check($learner['active'] && $learner['userName'] === 'learner@fixture.test' && $learner['roles'] === [['value' => 'user']]
    && !isset($learner['password']) && !isset($learner['auth_version']), 'Provisioning creates a learner without preexisting credentials');
check($instructor['roles'] === [['value' => 'teacher']], 'A CRM staff identity can be an instructor');
rejects(409, fn () => scim_create($stakeholder, $version));
check((int)one('SELECT COUNT(*) n FROM scim_accounts')['n'] === 2, 'SCIM create retries do not duplicate any people');
check(scim_admin_state()['pending'] === 2, 'Exactly one invitation was queued per account');
check(scim_user($owner['id']) === null && scim_user($stakeholder['externalId'], true)['user_id'] === $learner['id'],
    'SCIM can look up only its own managed accounts');

$patch = static fn (string $path, mixed $value): array => ['schemas' => [SCIM_PATCH], 'Operations' => [['op' => 'replace', 'path' => $path, 'value' => $value]]];
rejects(403, fn () => scim_patch_user($learner['id'], $patch('roles', [['value' => 'teacher']]), $learner['meta']['version'], $version));
rejects(404, fn () => scim_patch_user($owner['id'], $patch('active', false), $learner['meta']['version'], $version));
$promoted = scim_patch_user($instructor['id'], $patch('roles', [['value' => 'admin']]), $instructor['meta']['version'], $version);
check($promoted['roles'] === [['value' => 'admin']] && $promoted['meta']['version'] !== $instructor['meta']['version'], 'A role change advances the version and session credential stamp');
rejects(412, fn () => scim_patch_user($instructor['id'], $patch('active', false), $instructor['meta']['version'], $version));

$cfg = ['enabled' => true, 'version' => 1, 'sender_email' => 'sender@fixture.test', 'sender_name' => 'Academy',
    'app_url' => 'https://academy.example', 'api_key' => encryptSecret(str_repeat('a', 32)), 'api_secret' => encryptSecret(str_repeat('b', 32))];
query("INSERT INTO settings VALUES('mailjet',?)", [json_encode($cfg, JSON_THROW_ON_ERROR)]);
$outbox = [];
$mock = static function (array $mail) use (&$outbox): array {
    $outbox[strtolower($mail['Messages'][0]['To'][0]['Email'])] = $mail['Messages'][0];
    return [200, '{"Messages":[{"Status":"success"}]}'];
};
check(scim_send_invitations($mock)['sent'] === 2 && scim_send_invitations($mock)['sent'] === 0, 'Invitation retries never send a second message for a confirmed delivery');
$learnerMail = $outbox['learner@fixture.test']['TextPart'];
$staffMail = $outbox['staff@fixture.test']['TextPart'];
check(preg_match('/#reset-password=([a-f0-9]{64})/', $learnerMail, $link) === 1
    && str_contains($staffMail, '/admin/#reset-password=') && !str_contains($learnerMail, $token),
    'Invitations carry account-bound reset links, with the Academy admin portal for admins');
check(one('SELECT 1 FROM password_resets WHERE token_hash=?', [hash('sha256', $link[1])]) !== null, 'The invitation token is stored as a digest');

$disabled = scim_patch_user($learner['id'], $patch('active', false), $learner['meta']['version'], $version);
check(!$disabled['active'] && $disabled['meta']['version'] !== $learner['meta']['version']
    && one('SELECT 1 FROM password_resets WHERE user_id=?', [$learner['id']]) === null, 'Revocation invalidates existing sessions and outstanding invitation links');
rejects(422, fn () => resetForgottenPassword(['token' => $link[1], 'password' => 'fixture-password', 'confirmation' => 'fixture-password']));
$restored = scim_patch_user($learner['id'], $patch('active', true), $disabled['meta']['version'], $version);
check($restored['active'] && $restored['id'] === $learner['id'] && scim_admin_state()['pending'] === 1, 'Reactivate the same account and queue a fresh link');

$new = scim_rotate($owner, ['version' => $version]);
rejects(401, fn () => scim_authenticate('Bearer ' . $token));
rejects(401, fn () => scim_patch_user($learner['id'], $patch('active', false), $restored['meta']['version'], $version));
check(scim_authenticate('Bearer ' . $new['token']) === $new['version'], 'Credential rotation rejects old tokens and in-flight writes');
echo "Academy SCIM access: {$count} checks passed.\n";
