<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/class.deletion-conflict.php';
require_once __DIR__ . '/../includes/page.php';
// Public entry point; implementation lives in Controller.
require_once __DIR__ . '/../includes/initialization.php';
auth_require_login($database);
try {
    $record = (new DeletionConflict($database))->linkedRecord((string) ($_GET['type'] ?? ''), (int) ($_GET['id'] ?? 0));
    page_render($database, 'admin/deletion_record', ['title' => $record['title'], 'active' => 'compliance', 'record' => $record]);
} catch (DomainException $exception) {
    $status = str_contains(strtolower($exception->getMessage()), 'permission') ? 403 : 404;
    http_response_code($status);
    page_render($database, 'admin/deletion_record', ['title' => 'Linked record unavailable', 'active' => 'compliance', 'record' => null, 'error' => $exception->getMessage()]);
}
