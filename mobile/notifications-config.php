<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.web-push.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
try {
    mobile_method($database, 'GET');
    $user = mobile_user($database);
    mobile_permission($database, 'manage_own_notifications');
    mobile_respond($database, ['data' => ['config' => (new WebPush($database))->publicConfig(), 'account_id' => (string) $user['id']]]);
} catch (RequestFailure $e) {
    mobile_respond($database, ['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]], $e->status);
} catch (Throwable) {
    mobile_respond($database, ['error' => ['code' => 'unavailable', 'message' => 'Push setup is temporarily unavailable.']], 503);
}
