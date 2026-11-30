<?php

declare (strict_types=1);
require_once __DIR__ . '/../classes/class.rfid-device.php';
require_once __DIR__ . '/../classes/class.rfid.php';
require_once __DIR__ . '/../classes/class.rfid-scan.php';
require_once __DIR__ . '/../includes/errors.php';
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../includes/initialization.php';
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/class.attendance.php';
require_once __DIR__ . '/../classes/class.event.php';
require_once __DIR__ . '/../classes/class.rfid-registration.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Scan-Protocol: 2');
function device_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}
function device_rate_limit(): void
{
    $directory = BASE_PATH . '/storage/device-rate-limits';
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Rate-limit storage unavailable.');
    }
    $path = $directory . '/' . hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')) . '.json';
    $file = fopen($path, 'c+');
    if (!$file || !flock($file, LOCK_EX)) {
        throw new RuntimeException('Rate-limit storage unavailable.');
    }
    try {
        $state = json_decode(stream_get_contents($file), true) ?: ['started' => time(), 'count' => 0];
        if (time() - (int) $state['started'] >= 60) {
            $state = ['started' => time(), 'count' => 0];
        }
        if ((int) $state['count'] >= 120) {
            device_json(['ok' => false, 'code' => 'rate_limited', 'message' => 'Too many scanner requests.'], 429);
        }
        $state['count']++;
        rewind($file);
        ftruncate($file, 0);
        fwrite($file, json_encode($state));
    } finally {
        flock($file, LOCK_UN);
        fclose($file);
    }
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    device_json(['ok' => false, 'code' => 'method_not_allowed', 'message' => 'POST is required.'], 405);
}
device_rate_limit();
if (!str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
    device_json(['ok' => false, 'code' => 'json_required', 'message' => 'Send a JSON request.'], 415);
}
$raw = file_get_contents('php://input', false, null, 0, 2049);
if (strlen($raw) > 2048) {
    device_json(['ok' => false, 'code' => 'request_too_large', 'message' => 'Request is too large.'], 413);
}
try {
    $input = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($input)) {
        throw new JsonException('Object required');
    }
} catch (JsonException) {
    device_json(['ok' => false, 'code' => 'invalid_json', 'message' => 'Request could not be read.'], 400);
}
$device = null;
$uid = null;
try {
    $device = (new RfidDevice($database))->authenticate((string) ($_SERVER['HTTP_X_DEVICE_CODE'] ?? ''), (string) ($_SERVER['HTTP_X_DEVICE_KEY'] ?? ''));
    $uid = (new Rfid($database))->normalizeUid((string) ($input['uid'] ?? ''));
    device_json((new RfidScan($database))->process($device, $uid, $input));
} catch (RequestFailure $exception) {
    device_json(['ok' => false, 'code' => $exception->errorCode, 'message' => $exception->getMessage()], $exception->status);
} catch (DomainException $exception) {
    if ($device) {
        try {
            (new RfidDevice($database))->log((int) $device['id'], $uid, 'rejected', $exception->getMessage(), null, null, $exception instanceof ScanRejection ? $exception->reasonCode : 'validation_rejected');
        } catch (Throwable) {
        }
    }
    $authenticationFailure = $exception->getMessage() === 'Scanner authentication failed.';
    device_json(['ok' => false, 'code' => $authenticationFailure ? 'unauthorized' : 'scan_rejected', 'message' => $exception->getMessage()], $authenticationFailure ? 401 : 422);
} catch (Throwable $exception) {
    error_log('RFID device scan: ' . $exception->getMessage());
    device_json(['ok' => false, 'code' => 'service_unavailable', 'message' => 'The scanner service is temporarily unavailable.'], 503);
}
// Public entry point; implementation lives in Controller.
