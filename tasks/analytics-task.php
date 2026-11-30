<?php

declare (strict_types=1);
require_once __DIR__ . '/../classes/class.analytics-worker.php';
require_once __DIR__ . '/../config/database.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/initialization.php';
session_write_close();
echo json_encode((new AnalyticsWorker($database))->run(database_open($database), in_array('--rebuild', $argv, true)), JSON_THROW_ON_ERROR) . PHP_EOL;
