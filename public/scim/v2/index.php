<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/scim.php';

secureHeaders();
header('Content-Type: application/scim+json; charset=utf-8');
function scim_output(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $credential = scim_authenticate((string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    $method = $_SERVER['REQUEST_METHOD'];
    $path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($method === 'GET' && $path === '/scim/v2/ServiceProviderConfig') {
        scim_output(200, scim_service_config());
    }
    if ($method === 'GET' && $path === '/scim/v2/Users') {
        $filter = $_GET['filter'] ?? null;
        if (!is_string($filter) || !preg_match('/^externalId eq "([^"]+)"$/D', $filter, $groups)) {
            throw new ScimError(400, 'Filter by externalId to retrieve an account.', 'invalidFilter');
        }
        $row = scim_user(scim_external_id($groups[1]), true);
        $items = $row ? [scim_project_user($row)] : [];
        scim_output(200, ['schemas' => [SCIM_LIST], 'totalResults' => count($items), 'startIndex' => 1,
            'itemsPerPage' => count($items), 'Resources' => $items]);
    }
    $isUser = preg_match('#^/scim/v2/Users/([a-f0-9]{32})$#D', $path, $parts);
    if ($method === 'GET' && $isUser) {
        $row = scim_user($parts[1]);
        if (!$row) {
            throw new ScimError(404, 'User not found.');
        }
        header('ETag: ' . scim_version($row));
        scim_output(200, scim_project_user($row));
    }
    if (($method === 'POST' && $path === '/scim/v2/Users') || ($method === 'PATCH' && $isUser)) {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
        if ($type !== 'application/scim+json') {
            throw new ScimError(415, 'Use application/scim+json.');
        }
        $raw = file_get_contents('php://input', false, null, 0, 16385);
        if ($raw === false || strlen($raw) > 16384) {
            throw new ScimError(413, 'The request exceeds 16 KiB.');
        }
        $data = json_decode($raw, true, 10);
        if (!is_array($data) || array_is_list($data)) {
            throw new ScimError(400, 'Provide a JSON object.', 'invalidSyntax');
        }
        if ($method === 'POST') {
            $user = scim_create($data, $credential);
            header('Location: /scim/v2/Users/' . $user['id']);
            header('ETag: ' . $user['meta']['version']);
            scim_output(201, $user);
        }
        $user = scim_patch_user($parts[1], $data, $_SERVER['HTTP_IF_MATCH'] ?? '', $credential);
        header('ETag: ' . $user['meta']['version']);
        scim_output(200, $user);
    }
    throw new ScimError(404, 'Resource not found.');
} catch (ScimError $error) {
    if ($error->status === 401) {
        header('WWW-Authenticate: Bearer');
    }
    $body = ['schemas' => [SCIM_ERROR], 'status' => (string)$error->status, 'detail' => $error->getMessage()];
    if ($error->type !== null) {
        $body['scimType'] = $error->type;
    }
    scim_output($error->status, $body);
} catch (Throwable) {
    error_log('SCIM provisioning request failed.');
    scim_output(503, ['schemas' => [SCIM_ERROR], 'status' => '503', 'detail' => 'Provisioning is temporarily unavailable.']);
}
