<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../app/academy-crm-delivery.php';

$options = getopt('', ['manifest', 'limit:']);
try {
    if (array_key_exists('manifest', $options)) {
        $result = academyCrmCutoverManifest();
    } else {
        $limit = filter_var($options['limit'] ?? 25, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false) {
            fail(422, 'Verwende ein Limit zwischen 1 und 100.');
        }
        $result = academyCrmDeliveryRun($limit);
    }
    echo json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL;
    exit(empty($result['failed']) ? 0 : 1);
} catch (ApiError $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "Die CRM-Warteschlange konnte nicht verarbeitet werden.\n");
    exit(1);
}
