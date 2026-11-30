<?php

declare (strict_types=1);
require_once __DIR__ . '/../classes/class.notification-schedule.php';
require_once __DIR__ . '/../classes/class.web-push.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/initialization.php';
session_write_close();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/class.notification.php';
try {
    $sent = (new NotificationSchedule($database))->run();
    if ($sent === null) {
        exit;
    }
    echo 'Sent: ' . $sent . PHP_EOL;
    if (!(new WebPush($database))->configured()) {
        echo "In-app notifications generated; Web Push is not configured.\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
