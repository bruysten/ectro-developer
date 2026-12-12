<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../app/academy-crm-delivery.php';
require_once __DIR__ . '/../app/scim.php';

$workers = [
    'leads' => static fn (): array => academyCrmDeliveryRun(),
    'invitations' => static fn (): array => scim_send_invitations(),
];
$results = [];
$failed = false;
foreach ($workers as $name => $run) {
    try {
        $results[$name] = $run();
        $failed = $failed || !empty($results[$name]['failed']);
    } catch (Throwable) {
        $results[$name] = ['failed' => true];
        $failed = true;
    }
}
echo json_encode($results, JSON_THROW_ON_ERROR) . PHP_EOL;
exit($failed ? 1 : 0);
