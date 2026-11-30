<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.mobile-directory.php';
require_once __DIR__ . '/../includes/mobile-http.php';
mobile_user($database);
mobile_method($database, 'GET');
mobile_permission($database, 'manage_users', 'manage_rfid', 'manage_academic_structure', 'manage_compliance', 'manage_recollections', 'manage_events');
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
mobile_respond($database, ['data' => (new MobileDirectory($database))->selection($q, (string) ($_GET['role'] ?? ''))]);
