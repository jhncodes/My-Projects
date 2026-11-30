<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.notification.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
try {
    mobile_method($database, 'GET');
    $user = mobile_user($database);
    (new Notification($database))->syncUser((int) $user['id']);
    (new Notification($database))->dispatchAfterResponse();
    mobile_respond($database, ['data' => (new Notification($database))->inbox((int) $user['id'], max(0, (int) ($_GET['before'] ?? 0)))]);
} catch (RequestFailure $e) {
    mobile_respond($database, ['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]], $e->status);
} catch (Throwable $e) {
    error_log('Mobile notifications: ' . get_class($e));
    mobile_respond($database, ['error' => ['code' => 'unavailable', 'message' => 'Notifications are temporarily unavailable.']], 503);
}
