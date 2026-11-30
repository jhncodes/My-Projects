<?php

declare (strict_types=1);
require_once __DIR__ . '/../classes/class.rfid-device.php';
require_once __DIR__ . '/../classes/class.event.php';
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../includes/initialization.php';
}
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['ok' => false, 'code' => 'method_not_allowed', 'message' => 'GET is required.']);
    exit;
}
$stage = 'authenticate_scanner';
try {
    $device = (new RfidDevice($database))->authenticate((string) ($_SERVER['HTTP_X_DEVICE_CODE'] ?? ''), (string) ($_SERVER['HTTP_X_DEVICE_KEY'] ?? ''));
    $date = date('Y-m-d');
    $time = date('H:i:s');
    $stage = 'active_event_lookup';
    $event = (new Event($database))->activeForDevice((int) $device['id'], $date, $time);
    $stage = 'schedule_lookup';
    $schedule = ['current_class' => null, 'next_class' => null];
    $scheduleMessage = null;
    if (!$device['room_id']) {
        $scheduleMessage = 'This scanner is not assigned to a room.';
    } elseif ($device['room_status'] !== 'active') {
        $scheduleMessage = 'This scanner is assigned to an inactive room.';
    } else {
        try {
            $schedule = (new RfidDevice($database))->scheduleStatus($device, $date, $time);
        } catch (DomainException $exception) {
            $scheduleMessage = $exception->getMessage();
        }
    }
    $stage = 'encode_response';
    echo json_encode(['ok' => true, 'device' => ['code' => $device['device_code'], 'status' => $device['status'], 'room_assigned' => $device['room_id'] !== null, 'room_code' => $device['room_code']], 'current_event' => $event ? ['id' => (int) $event['id'], 'title' => $event['title'], 'start_time' => substr($event['start_time'], 0, 5), 'end_time' => substr($event['end_time'], 0, 5)] : null, 'current_class' => $event ? null : $schedule['current_class'], 'next_class' => $event ? null : $schedule['next_class'], 'schedule_message' => $scheduleMessage, 'server_time' => date(DATE_ATOM)], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (DomainException $exception) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'code' => 'unauthorized', 'message' => 'Scanner authentication failed.']);
} catch (Throwable $exception) {
    error_log('RFID STATUS FAILURE [' . $stage . '] ' . get_class($exception) . ': ' . $exception->getMessage() . ' in ' . $exception->getFile() . ':' . $exception->getLine());
    http_response_code(500);
    echo json_encode(['ok' => false, 'code' => 'internal_error', 'message' => 'Scanner status is temporarily unavailable.']);
}
// Public entry point; implementation lives in Controller.
