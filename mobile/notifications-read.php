<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.notification.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
try {
    $user = mobile_user($database);
    $data = mobile_write($database);
    $items = $data['items'] ?? [];
    if (!is_array($items)) {
        throw new DomainException('Invalid notifications.');
    }
    (new Notification($database))->read((int) $user['id'], $items);
    mobile_respond($database, ['data' => ['saved' => true]]);
} catch (RequestFailure $e) {
    mobile_respond($database, ['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]], $e->status);
} catch (DomainException $e) {
    mobile_respond($database, ['error' => ['code' => 'validation', 'message' => $e->getMessage()]], 422);
} catch (Throwable) {
    mobile_respond($database, ['error' => ['code' => 'unavailable', 'message' => 'Could not mark notifications as read.']], 503);
}
