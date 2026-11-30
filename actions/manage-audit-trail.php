<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/class.audit-trail.php';
// Public entry point; implementation lives in Controller.
require_once __DIR__ . '/../includes/initialization.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Audit-Presentation: 2');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['ok' => false, 'message' => 'This history is read-only.']);
    exit;
}
if (!auth_user($database)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Your session has expired. Sign in again.']);
    exit;
}
if (!auth_uses_admin_area($database) || !auth_can($database, 'view_audit_logs')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'You do not have permission to view the audit trail.']);
    exit;
}
try {
    $payload = isset($_GET['id']) ? (new AuditTrail($database))->detail((int) $_GET['id']) : (new AuditTrail($database))->listing($_GET);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (DomainException $error) {
    http_response_code(isset($_GET['id']) ? 404 : 422);
    echo json_encode(['ok' => false, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Audit trail read failed: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Audit history could not be loaded. Please retry.']);
}
