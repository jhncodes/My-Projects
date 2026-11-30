<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.notification.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
mobile_write($database);
try {
    (new Notification($database))->revokeSession();
} catch (Throwable) {
    error_log('Could not revoke push session');
}
$_SESSION = [];
session_regenerate_id(true);
mobile_respond($database, ['data' => ['csrf_token' => mobile_token($database)]]);
$user = mobile_user($database);
$id = (int) $user['id'];
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
