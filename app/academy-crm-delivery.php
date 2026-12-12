<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

const ACADEMY_CRM_INBOX = 'https://crm.bruystenpartners.com/endpoints/leads/receive.php?source=';

function academyCrmIntakeId(string $endpoint): ?string
{
    if (!str_starts_with($endpoint, ACADEMY_CRM_INBOX)) {
        return null;
    }
    $id = substr($endpoint, strlen(ACADEMY_CRM_INBOX));
    return preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $id) ? $id : null;
}

function academyCrmDeliverySettings(): array
{
    $value = one("SELECT value FROM settings WHERE key='academy_crm_delivery'")['value'] ?? null;
    return $value === null ? [] : json_decode($value, true, 6, JSON_THROW_ON_ERROR);
}

function academyCrmDeliveryStatus(): array
{
    $settings = academyCrmDeliverySettings();
    $queue = one('SELECT COUNT(CASE WHEN delivered<version THEN 1 END) pending,
        COUNT(CASE WHEN delivered<version AND revoked=1 THEN 1 END) withdrawals
        FROM academy_crm_outbox');
    return [
        'endpoint' => $settings['endpoint'] ?? '',
        'configured' => isset($settings['token']),
        'endpointLocked' => !empty($settings['routeVerified']),
        'lastTest' => $settings['lastTest'] ?? null,
        'lastDelivery' => $settings['lastDelivery'] ?? null,
        'lastError' => $settings['lastError'] ?? null,
        'pending' => (int)$queue['pending'],
        'withdrawals' => (int)$queue['withdrawals'],
        'legacyRetired' => (bool)($settings['legacyRetired'] ?? false),
    ];
}

function academyCrmDeliveryWrite(array $settings): void
{
    query("INSERT INTO settings(key,value) VALUES('academy_crm_delivery',?)
        ON CONFLICT(key) DO UPDATE SET value=excluded.value",
        [json_encode($settings, JSON_THROW_ON_ERROR)]);
}

function academyCrmSeedOutbox(): void
{
    query("INSERT INTO academy_crm_outbox(lead_id,version,revoked)
        SELECT id,version,status='withdrawn' FROM academy_leads WHERE 1
        ON CONFLICT(lead_id) DO NOTHING");
    foreach (all("SELECT details FROM events WHERE event='lead.deleted'") as $event) {
        $id = json_decode($event['details'], true)['id'] ?? '';
        if (is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id)) {
            query('INSERT INTO academy_crm_outbox(lead_id,version,revoked)
                SELECT ?,1,1 WHERE NOT EXISTS(SELECT 1 FROM academy_leads WHERE id=?)
                ON CONFLICT(lead_id) DO NOTHING', [$id, $id]);
        }
    }
}

function academyCrmDeliverySave(array $admin, array $data): array
{
    if (($admin['role'] ?? '') !== 'admin') {
        fail(403, 'Kein Zugriff.');
    }
    $endpoint = textField($data, 'endpoint', 180);
    if (academyCrmIntakeId($endpoint) === null) {
        fail(422, 'Verwende die vollständige URL der API-Quelle aus dem CRM.');
    }
    $token = $data['token'] ?? '';
    if (!is_string($token) || ($token !== '' && !preg_match('/^[a-f0-9]{64}$/D', $token))) {
        fail(422, 'Der CRM-Quelltoken besteht aus 64 kleingeschriebenen Hexadezimalzeichen.');
    }
    return transaction(function () use ($admin, $endpoint, $token): array {
        $settings = academyCrmDeliverySettings();
        $changed = isset($settings['endpoint']) && $settings['endpoint'] !== $endpoint;
        if ($changed && !empty($settings['routeVerified'])) {
            fail(409, 'Die Quelle ist fest mit ihren Zustellungen und Widerrufen verknüpft. Verwende für einen Tokenwechsel dieselbe URL.');
        }
        if ($token === '' && ($changed || !isset($settings['token']))) {
            fail(422, 'Trage den Token ein, den das CRM für diese Quelle erzeugt hat.');
        }
        if (!isset($settings['endpoint'])) {
            academyCrmSeedOutbox();
        }
        if ($token !== '') {
            $settings['token'] = encryptSecret($token);
            $settings['credentialVersion'] = id();
            unset($settings['lastTest'], $settings['lastError']);
            query('UPDATE academy_crm_outbox SET retry_at=0,attempts=0 WHERE delivered<version');
        }
        $settings['endpoint'] = $endpoint;
        academyCrmDeliveryWrite($settings);
        audit($admin['id'], 'admin.crm.delivery.save');
        return academyCrmDeliveryStatus();
    });
}

function academyCrmDeliveryRequest(array $settings, array $payload, ?callable $transport = null): array
{
    $endpoint = $settings['endpoint'] ?? '';
    if (academyCrmIntakeId($endpoint) === null || !isset($settings['token'])) {
        fail(409, 'Hinterlege zuerst URL und Quelltoken aus dem CRM.');
    }
    $token = decryptSecret($settings['token']);
    $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    if ($transport !== null) {
        [$code, $response] = $transport($endpoint, $token, $body);
    } else {
        if (!function_exists('curl_init')) {
            fail(503, 'Auf dem Academy-Server fehlt PHP cURL.');
        }
        $response = '';
        $curl = curl_init($endpoint);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT_MS => 1000,
            CURLOPT_TIMEOUT_MS => 3000,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$response): int {
                if (strlen($response) + strlen($chunk) > 8192) {
                    return 0;
                }
                $response .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl);
        $code = $ok ? (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE) : 0;
    }
    $result = json_decode($response, true);
    if ($code === 200 && ($result['ok'] ?? false) === true) {
        return $result;
    }
    $message = match ($code) {
        401, 403 => 'Das CRM hat den Quelltoken abgelehnt. Prüfe den Token in der CRM-Quellenverwaltung.',
        409 => 'Das CRM hat die Zustellung abgelehnt. Prüfe die Verfügbarkeit der Quelle und den Status des Leads.',
        422 => 'Das CRM hat das Anfrageformat abgelehnt. Prüfe die installierte CRM-Version.',
        default => 'Das CRM ist für diese Zustellung nicht erreichbar. Die Anfrage bleibt in der Warteschlange.',
    };
    fail(502, $message);
}

function academyCrmVerifyDestination(array $settings, ?callable $transport): string
{
    $result = academyCrmDeliveryRequest($settings, ['operation' => 'ping'], $transport);
    $name = preg_replace('/\s+/u', ' ', (string)($result['receivingCompany'] ?? ''));
    if (strtolower(trim((string)$name)) !== 'intelligence gmbh') {
        fail(409, 'Die API-Quelle muss im CRM intelligence GmbH zugeordnet sein.');
    }
    return (string)($result['sourceState'] ?? '');
}

function academyCrmDeliveryTest(array $admin, ?callable $transport = null): array
{
    if (($admin['role'] ?? '') !== 'admin') {
        fail(403, 'Kein Zugriff.');
    }
    $settings = academyCrmDeliverySettings();
    academyCrmVerifyDestination($settings, $transport);
    return transaction(function () use ($settings): array {
        $current = academyCrmDeliverySettings();
        if ($current['credentialVersion'] !== $settings['credentialVersion']) {
            fail(409, 'Die Verbindung wurde geändert. Teste sie erneut.');
        }
        $current['lastTest'] = now();
        $current['routeVerified'] = true;
        unset($current['lastError']);
        academyCrmDeliveryWrite($current);
        return academyCrmDeliveryStatus();
    });
}

function academyCrmPayload(array $queued): array
{
    if ((int)$queued['revoked'] === 1) {
        return ['operation' => 'revoke', 'externalId' => $queued['lead_id']];
    }
    if (!in_array($queued['consent'], ['contact-request-v1', 'readiness-contact-v1', 'readiness-result-v1'], true)) {
        fail(422, 'Der Anfrage fehlt eine dokumentierte Freigabe zur Übermittlung.');
    }
    return [
        'externalId' => $queued['lead_id'],
        'email' => $queued['email'],
        'name' => $queued['name'],
        'company' => $queued['company'],
        'interest' => $queued['interest'],
        'message' => $queued['message'],
        'kind' => $queued['source'] === 'readiness' ? 'Self-assessment' : 'Contact enquiry',
        'language' => $queued['lang'],
        'createdAt' => $queued['created_at'],
        'status' => $queued['status'],
        'revision' => (int)$queued['version'],
        'consent' => true,
    ];
}

function academyCrmDeliveryRun(int $limit = 25, ?string $only = null, ?callable $transport = null): array
{
    $settings = academyCrmDeliverySettings();
    if (!isset($settings['token'])) {
        return ['configured' => false, 'sent' => 0, 'failed' => 0];
    }
    if (!isset($settings['lastTest'])) {
        return ['configured' => true, 'waitingForTest' => true, 'sent' => 0, 'failed' => 0];
    }
    $lock = @fopen(dataDir() . '/academy-crm-delivery.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('CRM delivery lock is unavailable');
    }
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return ['configured' => true, 'sent' => 0, 'failed' => 0, 'busy' => true];
    }

    $sent = 0;
    $failed = 0;
    try {
        $budget = max(1, min(100, $limit));
        for ($i = 0; $i < $budget; ++$i) {
            $params = [time()];
            if ($only !== null) {
                $params[] = $only;
            }
            $row = one('SELECT q.*, l.email,l.name,l.company,l.interest,l.message,l.source,l.lang,l.created_at,l.status,l.consent
                FROM academy_crm_outbox q LEFT JOIN academy_leads l ON l.id=q.lead_id
                WHERE q.delivered<q.version AND q.retry_at<=?' . ($only !== null ? ' AND q.lead_id=?' : '') .
                ' ORDER BY q.revoked DESC,q.retry_at,q.lead_id LIMIT 1', $params);
            if ($row === null) {
                break;
            }
            $error = null;
            try {
                academyCrmDeliveryRequest($settings, academyCrmPayload($row), $transport);
                ++$sent;
            } catch (ApiError $exception) {
                $error = $exception->getMessage();
                ++$failed;
            }
            $credentialsCurrent = transaction(function () use ($row, $settings, $error): bool {
                $current = academyCrmDeliverySettings();
                if ($current['credentialVersion'] !== $settings['credentialVersion']) {
                    return false;
                }
                if ($error === null) {
                    query('UPDATE academy_crm_outbox SET delivered=version,attempts=0,retry_at=0 WHERE lead_id=? AND version=?', [$row['lead_id'], $row['version']]);
                    $current['lastDelivery'] = now();
                } else {
                    $delay = min(900, 15 * (2 ** min(6, (int)$row['attempts'])));
                    query('UPDATE academy_crm_outbox SET attempts=attempts+1,retry_at=? WHERE lead_id=? AND version=?', [time() + $delay, $row['lead_id'], $row['version']]);
                    $current['lastError'] = $error;
                }
                if (!(int)one('SELECT COUNT(*) n FROM academy_crm_outbox WHERE delivered<version AND attempts>0')['n']) {
                    unset($current['lastError']);
                }
                academyCrmDeliveryWrite($current);
                return true;
            });
            if (!$credentialsCurrent) {
                break;
            }
        }
    } finally {
        fclose($lock);
    }
    return ['configured' => true, 'sent' => $sent, 'failed' => $failed];
}

function academyCrmTryLeadDelivery(string $id, ?callable $transport = null): void
{
    try {
        academyCrmDeliveryRun(1, $id, $transport);
    } catch (Throwable) {
        error_log('Academy CRM delivery paused; the queued state will be retried.');
    }
}

function academyCrmCutoverManifest(): array
{
    return transaction(static function (): array {
        $settings = academyCrmDeliverySettings();
        $source = academyCrmIntakeId($settings['endpoint'] ?? '');
        if ($source === null || !isset($settings['token'], $settings['lastTest'])) {
            fail(409, 'Speichere und teste zuerst die CRM-Verbindung.');
        }
        $lines = [];
        $active = 0;
        $withdrawn = 0;
        foreach (all('SELECT q.lead_id,q.version,q.delivered,q.revoked,l.status FROM academy_crm_outbox q
            LEFT JOIN academy_leads l ON l.id=q.lead_id') as $row) {
            if ((int)$row['version'] !== (int)$row['delivered']) {
                fail(409, 'Die Zustellung läuft noch. Warte, bis die Warteschlange abgearbeitet ist.');
            }
            $revoked = (int)$row['revoked'] === 1;
            $lines[] = hash('sha256', $row['lead_id']) . ':' . ($revoked ? 'withdrawn' : $row['status']);
            if ($revoked) {
                ++$withdrawn;
            } else {
                ++$active;
            }
        }
        sort($lines, SORT_STRING);
        return ['source' => $source, 'digest' => hash('sha256', implode("\n", $lines)), 'active' => $active, 'withdrawn' => $withdrawn];
    });
}

function academyCrmRetireLegacy(array $admin, ?callable $transport = null): array
{
    if (($admin['role'] ?? '') !== 'admin') {
        fail(403, 'Kein Zugriff.');
    }
    academyCrmCutoverManifest();
    $settings = academyCrmDeliverySettings();
    if (academyCrmVerifyDestination($settings, $transport) !== 'enabled') {
        fail(409, 'Schließe zuerst den Wechsel im CRM ab. Die API-Quelle muss im Lead-Eingang sichtbar sein.');
    }
    return transaction(function () use ($admin, $settings): array {
        $current = academyCrmDeliverySettings();
        if ($current['credentialVersion'] !== $settings['credentialVersion']) {
            fail(409, 'Die Verbindung wurde geändert. Prüfe den Zielstatus erneut.');
        }
        $current['legacyRetired'] = true;
        academyCrmDeliveryWrite($current);
        audit($admin['id'], 'admin.crm.delivery.retire_legacy');
        return academyCrmDeliveryStatus();
    });
}
