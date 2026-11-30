<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/initialization.php';
require_once __DIR__ . '/../classes/class.attendance-worker.php';
session_write_close();
try {
    $result = (new AttendanceWorker($database))->run(null, 100, in_array('--dry-run', $argv, true));
    echo json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL;
    exit(!empty($result['failed']) ? 1 : 0);
} catch (Throwable) {
    fwrite(STDERR, "Attendance worker failed. Check database and worker health.\n");
    exit(1);
}
