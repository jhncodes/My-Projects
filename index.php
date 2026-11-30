<?php

declare (strict_types=1);
require_once __DIR__ . '/includes/initialization.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/classes/class.user-preference.php';
$requestPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (str_starts_with($requestPath, '/admin/')) {
    require_once __DIR__ . '/includes/management-page.php';
    management_handle($database, (string) ($_GET['page'] ?? 'dashboard'));
} elseif (str_starts_with($requestPath, '/index/')) {
    require_once __DIR__ . '/includes/member-page.php';
    member_handle($database, (string) ($_GET['page'] ?? 'dashboard'));
} else {
    $user = auth_user($database);
    if (!$user) {
        redirect('/auth/login.php');
    }
    redirect((new UserPreference($database))->landingUrl((int) $user['id'], auth_uses_admin_area($database)));
}
