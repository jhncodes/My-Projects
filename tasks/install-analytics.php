<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../database/analytics.php';
require_once __DIR__ . '/../database/audit.php';
require_once __DIR__ . '/../classes/class.analytics-worker.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/initialization.php';
$pdo = database_open($database);
$schema = database_analytics_install($database, $pdo);
$audit = database_audit_install($database, $pdo);
$built = (new AnalyticsWorker($database))->run($pdo, true);
echo json_encode(['schema' => $schema, 'audit' => $audit, 'build' => $built], JSON_THROW_ON_ERROR) . PHP_EOL;
