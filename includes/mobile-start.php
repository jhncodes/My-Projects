<?php

declare (strict_types=1);
$database ??= null;
require_once __DIR__ . '/errors.php';
require_once __DIR__ . '/mobile-http.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
ini_set('display_errors', '0');
set_exception_handler(static function (Throwable $error) use (&$database): void {
    if ($error instanceof RequestFailure) {
        if ($error->status === 401 && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        mobile_respond($database, ['error' => ['code' => $error->errorCode, 'message' => $error->getMessage()]], $error->status);
    }
    if ($error instanceof DeletionConflictException) {
        mobile_respond($database, ['error' => ['code' => 'deletion_conflict', 'message' => $error->getMessage(), 'details' => $error->payload()]], 409);
    }
    if ($error instanceof DomainException) {
        mobile_respond($database, ['error' => ['code' => 'validation', 'message' => $error->getMessage()]], 422);
    }
    if ($error instanceof mysqli_sql_exception && (int) ($error->getCode() ?? 0) === 1062) {
        mobile_respond($database, ['error' => ['code' => 'record_exists', 'message' => 'A record with these details already exists. Choose a unique identifier, code, email or name.']], 409);
    }
    error_log('CampusTrack API: ' . get_class($error) . ' ' . $error->getMessage());
    mobile_respond($database, ['error' => ['code' => 'service_unavailable', 'message' => 'The campus service is temporarily unavailable. Please try again.']], 503);
});
$local = PHP_SAPI === 'cli-server' || (
    in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && in_array((require __DIR__ . '/../config/app.php')['mode'], ['development', 'testing'], true)
    && in_array(strtolower((string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)), ['localhost', '127.0.0.1', '[::1]'], true)
);
if (!$local && empty($_SERVER['HTTPS']) && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') !== 'https') {
    throw new RequestFailure(400, 'https_required', 'Use the secure campus service URL.');
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_maxlifetime', '28800');
session_name('campustrack_mobile');
$cookiePath = '/controller/mobile/http/';
session_set_cookie_params(['lifetime' => 28800, 'path' => $cookiePath, 'secure' => !$local, 'httponly' => true, 'samesite' => 'Strict']);
session_start();
if (isset($_SESSION['expires_at']) && $_SESSION['expires_at'] < time()) {
    $_SESSION = [];
    session_regenerate_id(true);
}
require_once __DIR__ . '/initialization.php';
// Production JSON responses never inherit display_errors from a local app configuration.
ini_set('display_errors', '0');
