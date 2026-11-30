<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/class.deletion-conflict.php';
// Public entry point; implementation lives in Controller.
require_once __DIR__ . '/../includes/initialization.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function deletion_conflict_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}
try {
    $user = auth_user($database);
    if (!$user) {
        deletion_conflict_json(['ok' => false, 'message' => 'Your session has expired. Sign in again.'], 401);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        deletion_conflict_json(['ok' => false, 'message' => 'Method not allowed.'], 405);
    }
    $type = (string) ($_GET['type'] ?? '');
    if (!auth_can($database, (new DeletionConflict($database))->permissionFor($type))) {
        deletion_conflict_json(['ok' => false, 'message' => 'You do not have permission to inspect these linked records.'], 403);
    }
    (new DeletionConflict($database))->restriction($type, (int) ($_GET['id'] ?? 0), (int) $user['id']);
    deletion_conflict_json(['ok' => true] + (new DeletionConflict($database))->inspect($type, (int) ($_GET['id'] ?? 0), isset($_GET['group']) ? (string) $_GET['group'] : null, (int) ($_GET['page'] ?? 1)));
} catch (DomainException $exception) {
    deletion_conflict_json(['ok' => false, 'message' => $exception->getMessage()], 422);
} catch (Throwable $exception) {
    error_log('Deletion conflict lookup failed: ' . $exception->getMessage());
    deletion_conflict_json(['ok' => false, 'message' => 'The linked records could not be loaded.'], 500);
}
