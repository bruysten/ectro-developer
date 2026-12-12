<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/password-recovery.php';

const SCIM_CORE_USER = 'urn:ietf:params:scim:schemas:core:2.0:User';
const SCIM_PATCH = 'urn:ietf:params:scim:api:messages:2.0:PatchOp';
const SCIM_ERROR = 'urn:ietf:params:scim:api:messages:2.0:Error';
const SCIM_LIST = 'urn:ietf:params:scim:api:messages:2.0:ListResponse';

final class ScimError extends RuntimeException
{
    public function __construct(public readonly int $status, string $message, public readonly ?string $type = null)
    {
        parent::__construct($message);
    }
}

function scim_credentials(): array
{
    $stored = one("SELECT value FROM settings WHERE key='scim_credentials'")['value'] ?? null;
    return $stored === null ? [] : json_decode($stored, true, 4, JSON_THROW_ON_ERROR);
}

function scim_admin_state(): array
{
    $account = scim_credentials();
    $queue = one("SELECT COUNT(CASE WHEN invitation='pending' THEN 1 END) pending,
        COUNT(CASE WHEN invitation='uncertain' THEN 1 END) uncertain FROM scim_accounts");
    return [
        'configured' => isset($account['hash']),
        'version' => $account['version'] ?? '',
        'changedAt' => $account['changedAt'] ?? null,
        'mailReady' => passwordRecoveryReady(),
        'pending' => (int)$queue['pending'],
        'uncertain' => (int)$queue['uncertain'],
    ];
}

function scim_rotate(array $admin, array $data): array
{
    if (($admin['role'] ?? '') !== 'admin') {
        fail(403, 'Kein Zugriff.');
    }
    return transaction(function () use ($admin, $data): array {
        $current = scim_credentials();
        if (($data['version'] ?? null) !== ($current['version'] ?? '')) {
            fail(409, 'Die SCIM-Verbindung wurde inzwischen geändert. Lade die Seite neu.');
        }
        $token = bin2hex(random_bytes(32));
        $state = ['version' => id(), 'hash' => hash('sha256', $token), 'changedAt' => now()];
        query("INSERT INTO settings(key,value) VALUES('scim_credentials',?)
            ON CONFLICT(key) DO UPDATE SET value=excluded.value", [json_encode($state, JSON_THROW_ON_ERROR)]);
        audit($admin['id'], 'admin.scim.rotate');
        return scim_admin_state() + ['token' => $token];
    });
}

function scim_authenticate(string $authorization): string
{
    $credential = scim_credentials();
    if (!isset($credential['hash']) || !preg_match('/^Bearer ([a-f0-9]{64})$/Di', $authorization, $match)
        || !hash_equals($credential['hash'], hash('sha256', $match[1]))) {
        throw new ScimError(401, 'Invalid provisioning credential.');
    }
    return $credential['version'];
}

function scim_user(string $value, bool $external = false): ?array
{
    $column = $external ? 'acct.external_id' : 'acct.user_id';
    return one("SELECT acct.*,u.name,u.email,u.role,u.active,u.auth_version,u.created_at
        FROM scim_accounts acct JOIN users u ON u.id=acct.user_id WHERE $column=?", [$value]);
}

function scim_external_id(mixed $value): string
{
    if (!is_string($value) || !preg_match('/^(?:stakeholder|staff):[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $value)) {
        throw new ScimError(400, 'A stable CRM subject identifier is required.', 'invalidValue');
    }
    return $value;
}

function scim_role(string $externalId, mixed $raw): string
{
    if (!is_array($raw) || count($raw) !== 1 || !isset($raw[0]['value'])) {
        throw new ScimError(400, 'Provide one supported role.', 'invalidValue');
    }
    $role = $raw[0]['value'];
    if (!in_array($role, str_starts_with($externalId, 'stakeholder:') ? ['user'] : ['teacher', 'admin'], true)) {
        throw new ScimError(403, 'The role is forbidden for this type of subject.');
    }
    return $role;
}

function scim_version(array $row): string
{
    return 'W/"' . $row['version'] . ':' . $row['auth_version'] . '"';
}

function scim_project_user(array $row): array
{
    return [
        'schemas' => [SCIM_CORE_USER], 'id' => $row['user_id'], 'externalId' => $row['external_id'],
        'userName' => $row['email'], 'displayName' => $row['name'], 'active' => (bool)$row['active'],
        'roles' => [['value' => $row['role']]],
        'meta' => ['resourceType' => 'User', 'created' => $row['created_at'], 'version' => scim_version($row)],
    ];
}

function scim_create(array $body, string $credentialVersion): array
{
    if (!in_array(SCIM_CORE_USER, (array)($body['schemas'] ?? []), true)) {
        throw new ScimError(400, 'Use the SCIM User schema.', 'invalidSyntax');
    }
    $externalId = scim_external_id($body['externalId'] ?? null);
    $role = scim_role($externalId, $body['roles'] ?? null);
    $email = $body['userName'] ?? null;
    $name = $body['displayName'] ?? '';
    $active = $body['active'] ?? null;
    if (!is_string($email) || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || !is_string($name) || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > 254 || !is_bool($active)) {
        throw new ScimError(400, 'Provide a valid email address, name and active state.', 'invalidValue');
    }
    $email = strtolower($email);
    $name = trim($name) ?: $email;
    $password = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    return transaction(function () use ($credentialVersion, $externalId, $role, $email, $name, $password, $active): array {
        scim_require_current($credentialVersion);
        if (scim_user($externalId, true) || one('SELECT 1 FROM users WHERE lower(email)=?', [$email])) {
            throw new ScimError(409, 'This identity already exists.', 'uniqueness');
        }
        $uid = id();
        query('INSERT INTO users(id,name,email,password,role,active,created_at) VALUES(?,?,?,?,?,?,?)',
            [$uid, $name, $email, $password, $role, $active ? 1 : 0, now()]);
        query('INSERT INTO scim_accounts(external_id,user_id,invitation) VALUES(?,?,?)', [$externalId, $uid, $active ? 'pending' : 'none']);
        audit($uid, 'scim.account.created', ['role' => $role, 'active' => $active]);
        return scim_project_user(scim_user($uid));
    });
}

function scim_require_current(string $version): void
{
    if ((scim_credentials()['version'] ?? null) !== $version) {
        throw new ScimError(401, 'The provisioning credential changed.');
    }
}

function scim_patch_user(string $id, array $data, string $etag, string $credentialVersion): array
{
    $ops = $data['Operations'] ?? null;
    if (!in_array(SCIM_PATCH, (array)($data['schemas'] ?? []), true) || !is_array($ops) || !array_is_list($ops) || !$ops || count($ops) > 2) {
        throw new ScimError(400, 'Use SCIM PatchOp to replace active or roles.', 'invalidSyntax');
    }
    return transaction(function () use ($id, $ops, $etag, $credentialVersion): array {
        scim_require_current($credentialVersion);
        $row = scim_user($id);
        if (!$row) {
            throw new ScimError(404, 'User not found.');
        }
        if ($etag !== scim_version($row)) {
            throw new ScimError(412, 'The user version changed.');
        }
        $active = (bool)$row['active'];
        $role = $row['role'];
        foreach ($ops as $op) {
            if (!is_array($op) || !is_string($op['op'] ?? null) || strtolower($op['op']) !== 'replace') {
                throw new ScimError(400, 'Use replace for account changes.', 'invalidSyntax');
            }
            $value = $op['value'] ?? null;
            if (($op['path'] ?? '') === 'active' && is_bool($value)) {
                $active = $value;
            } elseif (($op['path'] ?? '') === 'roles') {
                $role = scim_role($row['external_id'], $value);
            } else {
                throw new ScimError(400, 'Use active or roles in account changes.', 'invalidPath');
            }
        }
        if ($active !== (bool)$row['active'] || $role !== $row['role']) {
            query('UPDATE users SET role=?,active=?,auth_version=auth_version+1 WHERE id=?', [$role, $active ? 1 : 0, $id]);
            query('DELETE FROM password_resets WHERE user_id=?', [$id]);
            $invitation = !$active ? 'none' : ((bool)$row['active'] ? $row['invitation'] : 'pending');
            query('UPDATE scim_accounts SET version=version+1,invitation=?,retry_at=0 WHERE user_id=?', [$invitation, $id]);
            audit($id, 'scim.account.changed', ['role' => $role, 'active' => $active]);
        }
        return scim_project_user(scim_user($id));
    });
}

function scim_service_config(): array
{
    return [
        'schemas' => ['urn:ietf:params:scim:schemas:core:2.0:ServiceProviderConfig'],
        'patch' => ['supported' => true], 'bulk' => ['supported' => false, 'maxOperations' => 0, 'maxPayloadSize' => 0],
        'filter' => ['supported' => true, 'maxResults' => 1], 'changePassword' => ['supported' => false],
        'sort' => ['supported' => false], 'etag' => ['supported' => true],
        'authenticationSchemes' => [['type' => 'oauthbearertoken', 'name' => 'Bearer token',
            'description' => 'A provisioning token issued by an Academy administrator.']],
    ];
}

function scim_send_invitations(?callable $transport = null): array
{
    if (!passwordRecoveryReady()) {
        return ['sent' => 0, 'mailReady' => false];
    }
    $lock = @fopen(dataDir() . '/scim-invitations.lock', 'c');
    if (!$lock) {
        throw new RuntimeException('Invitation delivery lock is unavailable');
    }
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return ['sent' => 0, 'busy' => true];
    }

    $sent = 0;
    try {
        $pending = all("SELECT u.id,u.email,u.auth_version FROM scim_accounts a JOIN users u ON u.id=a.user_id
            WHERE a.invitation='pending' AND a.retry_at<=? AND u.active=1 ORDER BY a.retry_at,a.user_id LIMIT 10", [time()]);
        foreach ($pending as $user) {
            $job = preparePasswordRecovery(['email' => $user['email']], true);
            if ($job === null || $job['user_id'] !== $user['id']) {
                query("UPDATE scim_accounts SET retry_at=? WHERE user_id=? AND invitation='pending'", [time() + 120, $user['id']]);
                continue;
            }
            $result = deliverPasswordRecovery($job, $transport);
            $state = in_array($result, ['sent', 'uncertain'], true) ? $result : 'pending';
            $sent += $state === 'sent' ? 1 : 0;
            query("UPDATE scim_accounts SET invitation=?,retry_at=? WHERE user_id=? AND invitation='pending'
                AND EXISTS (SELECT 1 FROM users WHERE id=? AND active=1 AND auth_version=?)",
                [$state, $state === 'pending' ? time() + 120 : 0, $user['id'], $user['id'], $user['auth_version']]);
        }
    } finally {
        fclose($lock);
    }
    return ['sent' => $sent, 'mailReady' => true];
}
