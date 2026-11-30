<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.seat-plan.php';
require_once __DIR__ . '/../classes/class.message.php';
require_once __DIR__ . '/../classes/class.mobile-directory.php';
require_once __DIR__ . '/../classes/class.deletion-conflict.php';
require_once __DIR__ . '/../classes/class.event-access.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$actor = (int) mobile_user($database)['id'];
mobile_method($database, 'GET');
$type = (string) ($_GET['type'] ?? '');
$id = (int) ($_GET['id'] ?? 0);
if (($_GET['mode'] ?? '') === 'record') {
    if ($type === 'preset') {
        mobile_permission($database, 'manage_seat_plans');
        (new SeatPlan($database))->preset($id, $actor);
    }
    // The legacy linked-message browser is broader than personal mailbox access; native never copies that exception.
    if ($type === 'message') {
        mobile_permission($database, 'view_messages');
        (new Message($database))->message($actor, $id);
    }
    (new MobileDirectory($database))->requireLinkedScope($type, $id, $actor);
    mobile_respond($database, ['data' => (new DeletionConflict($database))->linkedRecord($type, $id)]);
}
mobile_permission($database, (new DeletionConflict($database))->permissionFor($type));
if ($type === 'event') {
    (new EventAccess($database))->requireManage($id, $actor);
}
if ($type === 'preset') {
    (new SeatPlan($database))->preset($id, $actor);
}
mobile_respond($database, ['data' => (new DeletionConflict($database))->inspect($type, $id, isset($_GET['group']) ? (string) $_GET['group'] : null, max(1, (int) ($_GET['page'] ?? 1)))]);
