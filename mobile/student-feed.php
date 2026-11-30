<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.event.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$user = mobile_user($database);
$id = (int) $user['id'];
$id = (int) $user['id'];
mobile_permission($database, 'view_events', 'manage_events');
mobile_method($database, 'GET');
$items = (new Event($database))->feed($id, null, 50);
foreach ($items as &$item) {
    $item['images'] = array_map(function (...$args) use (&$database) {
        return mobile_asset($database, ...$args);
    }, $item['images']);
    $item['banner_url'] = mobile_asset($database, $item['banner_image_path'] ?? null);
    $item['poster']['avatar'] = mobile_asset($database, $item['poster']['avatar']);
}
unset($item);
mobile_respond($database, ['data' => ['items' => $items]]);
$page = max(1, min(1000000, (int) ($_GET['page'] ?? 1)));
$query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
