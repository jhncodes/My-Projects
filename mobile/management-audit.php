<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.mobile-management.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$actor = (int) mobile_user($database)['id'];
$write = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$input = $write ? mobile_write($database, 524288) : $_GET;
if (!$write) {
    mobile_method($database, 'GET');
} else {
    mobile_rate_limit($database, 'management-write', 100, 60);
}
mobile_permission($database, 'view_audit_logs');
mobile_method($database, 'GET');
$data = (new MobileManagement($database))->audit($input);
mobile_respond($database, ['data' => $data]);
