<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.mobile-directory.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$user = mobile_user($database);
$id = (int) $user['id'];
$id = (int) $user['id'];
mobile_permission($database, 'view_people', 'manage_users');
mobile_method($database, 'GET');
$page = max(1, min(1000000, (int) ($_GET['page'] ?? 1)));
$query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
if (mb_strlen($query) < 2) {
    mobile_respond($database, ['data' => ['items' => [], 'page' => 1, 'pages' => 1, 'total' => 0]]);
}
mobile_respond($database, ['data' => (new MobileDirectory($database))->people($id, $query, $page, (string) ($_GET['role'] ?? ''))]);
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
