<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.rfid-registration.php';
require_once __DIR__ . '/class.rfid-device.php';
require_once __DIR__ . '/class.event.php';
require_once __DIR__ . '/class.attendance.php';
require_once __DIR__ . '/class.scan-delivery.php';

final class RfidScan
{
    private $database;
    public function __construct(&$database = null) { $this->database =& $database; }

    public function process(array $device, string $uid, array $input = []): array
    {
        $delivery = (new ScanDelivery())->parse($input);
        $pdo = database_open($this->database);
        $owns = !transaction_active($pdo);
        if ($owns) transaction_begin($pdo);
        try {
            // Serialize retransmissions. Receipt, outcome, and attendance commit together.
            $fingerprint = hash('sha256', json_encode([$uid, $input['scanned_at'] ?? null, $input['capture_network'] ?? 'unknown'], JSON_THROW_ON_ERROR));
            if ($delivery['event_id'] !== null) {
                database_query($pdo, 'INSERT IGNORE INTO scan_receipts(device_id,event_id,fingerprint,received_at) VALUES(?,?,?,?)',
                    [$device['id'], $delivery['event_id'], $fingerprint, $delivery['received_at']]);
                $receipt = mysqli_fetch_assoc(database_query($pdo,
                    'SELECT fingerprint,response_json FROM scan_receipts WHERE device_id=? AND event_id=? FOR UPDATE', [$device['id'], $delivery['event_id']]));
                if (!$receipt || !hash_equals($receipt['fingerprint'], $fingerprint)) throw new RequestFailure(409, 'event_id_conflict', 'This scan identifier was already used for different scan data.');
                if ($receipt['response_json'] !== null) {
                    $response = json_decode($receipt['response_json'], true, 16, JSON_THROW_ON_ERROR);
                    if ($owns) transaction_commit($pdo);
                    return $response + ['duplicate' => true];
                }
            }
            mysqli_query($pdo, 'SAVEPOINT scan_attendance');
            $user = null; $offeringId = null; $eventId = null;
            try {
                try { $user = (new Rfid($this->database))->userForUid($uid, $delivery['captured_at']); } catch (DomainException) {}
                if ($delivery['review_reason']) throw new ScanRejection('The original scan time is unavailable or ahead of the server clock. Attendance needs review.', $delivery['review_reason']);
                // Never assign a delayed card to a newly-opened registration request.
                $registration = ($delivery['delay_seconds'] ?? 0) <= 15 && $delivery['delivery_mode'] !== 'offline_queue'
                    ? (new RfidRegistration($this->database))->capture((int) $device['id'], $uid) : null;
                if ($registration) {
                    $response = ['ok' => true, 'accepted' => true] + $registration;
                    $outcome = 'registration_captured';
                } else {
                    $date = substr($delivery['captured_at'], 0, 10); $time = substr($delivery['captured_at'], 11);
                    $historical = ($delivery['delay_seconds'] ?? 0) > 15 || $delivery['delivery_mode'] === 'offline_queue';
                    $event = (new Event($this->database))->activeForDevice((int) $device['id'], $date, $time, $historical);
                    if ($event) {
                        $eventId = (int) $event['id'];
                        $eventStatus=mysqli_fetch_column(database_query($pdo,'SELECT status FROM events WHERE id=?',[$eventId]),0);
                        if ($eventStatus==='closed') throw new ScanRejection('The event is already closed. This queued scan needs review.', 'event_closed');
                        $user = (new Event($this->database))->recordRfidScan($eventId, $uid, null, $delivery['captured_at']);
                        $response = ['ok' => true, 'accepted' => true, 'mode' => 'event_attendance', 'message' => 'Event attendance recorded.',
                            'event' => ['id' => $eventId, 'title' => $event['title']], 'status' => 'Attended', 'date' => $date, 'time' => $time];
                        $outcome = 'event_attendance_recorded';
                    } else {
                        $offeringId = (new RfidDevice($this->database))->currentOffering($device, $date, $time, $historical);
                        $scan = (new Attendance($this->database))->recordRfidScan($offeringId, $uid, null, $date, $time, (int) $device['id']);
                        $user = $scan['user'];
                        $response = ['ok' => true, 'accepted' => true, 'mode' => 'attendance', 'message' => 'Class attendance recorded.',
                            'status' => $scan['status'], 'date' => $scan['date'], 'time' => $scan['time']];
                        $outcome = 'attendance_recorded';
                    }
                }
            } catch (DomainException $error) {
                mysqli_query($pdo, 'ROLLBACK TO SAVEPOINT scan_attendance');
                $reason = $error instanceof ScanRejection ? $error->reasonCode : 'validation_rejected';
                $outcome = in_array($reason, ['capture_time_unknown', 'capture_time_future', 'session_finalized', 'event_closed'], true) ? 'needs_review' : 'not_recorded';
                $response = ['ok' => true, 'accepted' => false, 'mode' => 'scan_result', 'outcome' => $outcome, 'code' => $reason, 'message' => $error->getMessage()];
            }
            if ($user) {
                $response['student'] = ['name' => trim($user['first_name'] . ' ' . $user['last_name']), 'school_id' => $user['school_id']];
                $response['name'] = $response['student']['name'];
            }
            $response += ['event_id' => $delivery['event_id'], 'captured_at' => $delivery['captured_at'], 'received_at' => $delivery['received_at'],
                'delivery_mode' => $delivery['delivery_mode'], 'queue_acknowledged' => true];
            (new RfidDevice($this->database))->log((int) $device['id'], $uid, $outcome, $response['message'] ?? 'Scan processed.',
                $offeringId, $user ? (int) $user['id'] : null, $response['code'] ?? null, $delivery + ['event_ref' => $eventId]);
            if ($delivery['event_id'] !== null) database_query($pdo, 'UPDATE scan_receipts SET response_json=? WHERE device_id=? AND event_id=?',
                [json_encode($response, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $device['id'], $delivery['event_id']]);
            if ($owns) transaction_commit($pdo);
            return $response;
        } catch (Throwable $error) {
            if ($owns && transaction_active($pdo)) transaction_rollback($pdo);
            throw $error;
        }
    }
}
