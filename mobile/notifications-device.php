<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.notification.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
try {
    $user = mobile_user($database);
    $data = mobile_write($database);
    mobile_rate_limit($database, 'notification-device', 60, 3600);
    mobile_permission($database, 'manage_own_notifications');
    if (!is_array($data['subscription'] ?? null)) {
        throw new DomainException('Enable UnifiedPush in the updated app.');
    }
    (new Notification($database))->device((int) $user['id'], $data['subscription'], ($data['enabled'] ?? true) === true, 'unifiedpush', mobile_text($database, $data, 'public_key', 100));
    mobile_respond($database, ['data' => ['registered' => true, 'account_id' => (string) $user['id']]]);
} catch (RequestFailure $e) {
    mobile_respond($database, ['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]], $e->status);
} catch (DomainException $e) {
    mobile_respond($database, ['error' => ['code' => 'validation', 'message' => $e->getMessage()]], 422);
} catch (Throwable) {
    mobile_respond($database, ['error' => ['code' => 'unavailable', 'message' => 'Could not register this device for push notifications.']], 503);
}
