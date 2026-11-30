<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/class.event-workspace.php';
require_once __DIR__ . '/../includes/page.php';
require_once __DIR__ . '/../includes/initialization.php';
$user = auth_require_login($database);
auth_require_any_permission($database, ['view_events', 'manage_events']);
header('Cache-Control: no-store');
if (str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/admin/') !== auth_uses_admin_area($database)) {
    redirect((auth_uses_admin_area($database) ? '/admin/event.php?id=' : '/event.php?id=') . (int) ($_GET['id'] ?? 0));
}
try {
    $event = (new EventWorkspace($database))->event((int) ($_GET['id'] ?? 0), (int) $user['id']);
    page_render($database, 'shared/event', ['title' => $event['title'] . ' · Events', 'active' => 'events', 'event' => $event]);
} catch (DomainException $e) {
    http_response_code(404);
    page_render($database, 'shared/event-unavailable', ['title' => 'Event unavailable', 'active' => 'events']);
}
