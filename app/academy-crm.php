<?php
declare(strict_types=1);

require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/academy-crm-delivery.php';

// A revoked key is a persistent override. Removing it would reactivate a legacy server secret.
function academyCrmConnection(): array {
    if (!empty(academyCrmDeliverySettings()['legacyRetired'])) {
        return ['source'=>'retired', 'version'=>'retired', 'key'=>'', 'changedAt'=>null];
    }
    $row = one("SELECT value FROM settings WHERE key='academy_crm'");
    if (!$row) {
        $key = (string)(getenv('ACADEMY_CRM_SECRET') ?: (config()['academy_crm_secret'] ?? ''));
        $source = $key === '' ? 'none' : 'server';
        $version = hash_hmac('sha256', "academy-crm-server\n".$key, keyBytes());
        return ['source'=>$source, 'version'=>$version, 'key'=>$key, 'changedAt'=>null];
    }
    $stored = json_decode($row['value'], true, 4, JSON_THROW_ON_ERROR);
    $source = $stored['source'];
    $key = '';
    if ($source === 'admin') {
        try {
            $key = decryptSecret($stored['cipher']);
        } catch (ApiError) {
            $source = 'unreadable';
        }
    }
    return ['source'=>$source, 'version'=>$stored['version'], 'key'=>$key, 'changedAt'=>$stored['changedAt']];
}

function academyCrmStatus(): array {
    $connection = academyCrmConnection();
    $configured = strlen($connection['key']) >= 32;
    unset($connection['key']);
    $last = one("SELECT value FROM settings WHERE key='academy_crm_read'");
    $read = $last ? json_decode($last['value'], true) : null;
    $current = $configured && ($read['version'] ?? null) === $connection['version'];
    return $connection + [
        'configured'=>$configured,
        'lastRead'=>$current ? $read['at'] : null,
        'readId'=>$current ? $read['id'] : null,
    ];
}

function changeAcademyCrm(array $admin, array $data): array {
    if (($admin['role'] ?? '') !== 'admin') fail(403, 'Kein Zugriff.');
    return transaction(function () use ($admin, $data) {
        $connection = academyCrmConnection();
        if ($connection['source'] === 'retired') fail(409, 'Der frühere CRM-Abruf ist abgeschaltet.');
        if (($data['version'] ?? null) !== $connection['version']) {
            fail(409, 'Die CRM-Einstellungen haben sich geändert. Bitte die Seite neu laden.');
        }
        $op = $data['operation'] ?? '';
        $existing = !in_array($connection['source'], ['none', 'revoked'], true);
        if (!in_array($op, $existing ? ['rotate','revoke'] : ['create'], true)) {
            fail(422, 'Diese Änderung ist für den aktuellen Zugang nicht möglich.');
        }
        $state = ['version'=>id(), 'changedAt'=>now(), 'source'=>'revoked'];
        $response = [];
        if ($op !== 'revoke') {
            $secret = bin2hex(random_bytes(32));
            $state['source'] = 'admin';
            $state['cipher'] = encryptSecret($secret);
            $response['secret'] = $secret;
        }
        query("INSERT INTO settings(key,value) VALUES('academy_crm',?) ON CONFLICT(key) DO UPDATE SET value=excluded.value",
            [json_encode($state, JSON_THROW_ON_ERROR)]);
        query("DELETE FROM settings WHERE key='academy_crm_read'");
        audit($admin['id'], 'admin.crm.'.$op);
        return $response + ['status'=>academyCrmStatus()];
    });
}

function verifyCrmRead(string $body, string $time, string $nonce, string $signature): string {
    $connection = academyCrmConnection();
    $key = $connection['key'];
    if (strlen($key)<32 || !ctype_digit($time) || abs(time()-(int)$time)>60 || !preg_match('/^[a-f0-9]{32}$/D',$nonce)
        || !hash_equals(hash_hmac('sha256',"academy-leads.v1\n$time\n$nonce\n$body",$key),$signature)) fail(403,'Forbidden');
    $hash=hash('sha256','crm-read:'.$nonce);
    query('DELETE FROM rate_limits WHERE expires < ?',[time()]);
    if(!query('INSERT OR IGNORE INTO rate_limits(key,hits,expires) VALUES(?,1,?)',[$hash,time()+125])->rowCount())fail(403,'Forbidden');
    return $connection['version'];
}

// Only record a signed request once the filters and the actual lead query have succeeded.
function academyCrmRead(array $filters, string $version): array {
    return transaction(function () use ($filters, $version) {
        $current = academyCrmConnection();
        if ($current['version'] !== $version || strlen($current['key']) < 32) fail(403, 'Forbidden');
        $result = academyLeadList($filters, true);
        $read = ['version'=>$version, 'id'=>id(), 'at'=>now()];
        query("INSERT INTO settings(key,value) VALUES('academy_crm_read',?) ON CONFLICT(key) DO UPDATE SET value=excluded.value",
            [json_encode($read, JSON_THROW_ON_ERROR)]);
        return $result;
    });
}
