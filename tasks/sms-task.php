<?php

declare (strict_types=1);
require_once __DIR__ . '/../classes/class.attendance-sms.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/initialization.php';
session_write_close();
try {
    $result = (new AttendanceSms($database))->runWorker();
    echo json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "SMS worker failed. Check database, encryption key, and SMS configuration.\n");
    exit(1);
}
