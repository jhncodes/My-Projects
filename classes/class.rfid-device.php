<?php

declare (strict_types=1);
require_once __DIR__ . '/class.room.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/class.academic-calendar.php';
require_once __DIR__ . '/class.attendance.php';
final class RfidDevice
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function rotateKey(int $deviceId, int $actorId): array
    {
        $device = (new Room($this->database))->findDevice($deviceId);
        if (!$device) {
            throw new DomainException('The selected scanner could not be found.');
        }
        $key = bin2hex(random_bytes(32));
        database_query(database_open($this->database), 'UPDATE devices SET api_key_hash = :hash WHERE id = :id', ['hash' => password_hash($key, PASSWORD_DEFAULT), 'id' => $deviceId]);
        (new Audit($this->database))->log($actorId, 'rotate_scanner_key', 'device', $deviceId, (string) $device['device_code']);
        return ['device' => (new Room($this->database))->findDevice($deviceId), 'api_key' => $key];
    }
    public function authenticate(string $deviceCode, string $apiKey): array
    {
        $statement_sql = 'SELECT devices.*, rooms.room_code, rooms.room_name, rooms.status room_status
             FROM devices LEFT JOIN rooms ON rooms.id = devices.room_id
             WHERE devices.device_code = :code LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['code' => strtoupper(trim($deviceCode))]);
        $device = mysqli_fetch_assoc($statement) ?? false;
        $valid = $device && $device['api_key_hash'] && password_verify($apiKey, $device['api_key_hash']);
        if (!$valid) {
            throw new DomainException('Scanner authentication failed.');
        }
        if ($device['status'] !== 'active') {
            throw new DomainException('This scanner is not active.');
        }
        (new Audit($this->database))->configure(database_open($this->database), 0, 'Scanner ' . $device['device_code']);
        database_query(database_open($this->database), 'UPDATE devices SET last_seen_at = NOW() WHERE id = :id AND (last_seen_at IS NULL OR last_seen_at < NOW() - INTERVAL 30 SECOND)', ['id' => $device['id']]);
        return $device;
    }
    public function currentOffering(array $device, string $date, string $time, bool $historical = false): int
    {
        $schedule = $this->scheduleStatus($device, $date, $time, $historical);
        if ($schedule['current_class']) {
            return (int) $schedule['current_class']['class_offering_id'];
        }
        if ($schedule['next_class']) {
            $next = $schedule['next_class'];
            throw new ScanRejection("Attendance is not open yet. {$next['course_code']} starts at {$next['start_time']}.", 'window_not_open');
        }
        throw new ScanRejection('No class is scheduled in this room right now.', 'no_scheduled_class');
    }
    public function scheduleStatus(array $device, string $date, string $time, bool $historical = false): array
    {
        if (empty($device['room_id']) || ($device['room_status'] ?? null) !== 'active') {
            throw new ScanRejection('This scanner is not assigned to an active room.', 'room_unavailable');
        }
        $holiday = (new AcademicCalendar($this->database))->campusHoliday($date);
        if ($holiday !== null) {
            throw new ScanRejection("No classes on {$date}: {$holiday}.", 'campus_holiday');
        }
        if (!$historical) (new Attendance($this->database))->autoFinalizeEndedForRoom((int) $device['room_id'], $date, $time);
        $day = (new DateTimeImmutable($date))->format('l');
        $pdo = database_open($this->database);
        $baseQuery = ' FROM class_offerings offerings
             JOIN courses ON courses.id = offerings.course_id
             JOIN semesters ON semesters.id = offerings.semester_id
             JOIN school_years ON school_years.id = semesters.school_year_id
             JOIN class_schedules schedules ON schedules.class_offering_id = offerings.id
             WHERE (offerings.status="active" OR (:historical_status=1 AND offerings.status="completed")) AND :date BETWEEN semesters.starts_on AND semesters.ends_on
               AND :date_year BETWEEN school_years.starts_on AND school_years.ends_on
               AND schedules.day_of_week = :day
               AND COALESCE(schedules.room_id, offerings.room_id) = :room';
        $parameters = ['date' => $date, 'date_year' => $date, 'day' => $day, 'room' => (int) $device['room_id'], 'historical_status'=>(int)$historical];
        $statement_sql = 'SELECT DISTINCT offerings.id class_offering_id, offerings.component_type, courses.course_code,
                    schedules.day_of_week, schedules.start_time, schedules.end_time,
                    (SELECT sessions.finalized_at FROM attendance_sessions sessions
                     WHERE sessions.class_offering_id = offerings.id AND sessions.attendance_date = :session_date LIMIT 1) finalized_at' . $baseQuery . ' AND :scan_time_start >= schedules.start_time AND :scan_time_end < schedules.end_time
              ORDER BY schedules.start_time LIMIT 2';
        $statement = database_query($pdo, $statement_sql, $parameters + ['session_date' => $date, 'scan_time_start' => $time, 'scan_time_end' => $time]);
        $current = mysqli_fetch_all($statement, MYSQLI_ASSOC);
        if (count($current) > 1) {
            throw new ScanRejection('Multiple classes are scheduled in this room. Correct the timetable before scanning.', 'schedule_overlap');
        }
        $nextStatement_sql = 'SELECT DISTINCT offerings.id class_offering_id, offerings.component_type, courses.course_code,
                    schedules.day_of_week, schedules.start_time, schedules.end_time' . $baseQuery . ' AND schedules.start_time > :next_scan_time
              ORDER BY schedules.start_time LIMIT 1';
        $nextStatement = database_query($pdo, $nextStatement_sql, $parameters + ['next_scan_time' => $time]);
        $next = mysqli_fetch_assoc($nextStatement) ?? false ?: null;
        $selected = $current[0] ?? null;
        if (!$historical && $selected && $selected['finalized_at'] !== null) {
            $selected = null;
        }
        if (!$selected && $next) {
            $policy = (new Attendance($this->database))->resolvedPolicy((int) $next['class_offering_id']);
            $opensAt = (new DateTimeImmutable("{$date} {$next['start_time']}"))->modify('-' . (int) ($policy['early_check_in_minutes'] ?? 10) . ' minutes');
            if (new DateTimeImmutable("{$date} {$time}") >= $opensAt) {
                $next['attendance_phase'] = 'early';
                $selected = $next;
                $next = null;
            }
        }
        if ($selected && !isset($selected['attendance_phase'])) {
            $selected['attendance_phase'] = 'active';
        }
        return ['current_class' => $selected ? $this->formatClassSchedule($selected) : null, 'next_class' => $next ? $this->formatClassSchedule($next) : null];
    }
    private function formatClassSchedule(array $schedule): array
    {
        return ['class_offering_id' => (int) $schedule['class_offering_id'], 'course_code' => (string) $schedule['course_code'], 'component_type' => (string) ($schedule['component_type'] ?? 'LEC'), 'attendance_phase' => (string) ($schedule['attendance_phase'] ?? 'scheduled'), 'day' => (string) $schedule['day_of_week'], 'start_time' => substr((string) $schedule['start_time'], 0, 5), 'end_time' => substr((string) $schedule['end_time'], 0, 5)];
    }
    public function log(int $deviceId, ?string $uid, string $outcome, string $message, ?int $offeringId = null, ?int $studentId = null, ?string $reasonCode = null, array $context = []): void
    {
        if ($context) {
            $pdo = database_open($this->database);
            $person = $studentId ? mysqli_fetch_assoc(database_query($pdo, 'SELECT CONCAT_WS(" ",first_name,last_name) name,school_id FROM users WHERE id=?', [$studentId])) : null;
            $class = $offeringId ? mysqli_fetch_assoc(database_query($pdo, 'SELECT CONCAT_WS(" · ",c.course_code,o.component_type,CONCAT(s.year_level,"-",s.section_code)) label FROM class_offerings o JOIN courses c ON c.id=o.course_id JOIN sections s ON s.id=o.section_id WHERE o.id=?', [$offeringId])) : null;
            $event = !empty($context['event_ref']) ? mysqli_fetch_assoc(database_query($pdo, 'SELECT title FROM events WHERE id=?', [$context['event_ref']])) : null;
            $scanner = mysqli_fetch_assoc(database_query($pdo, 'SELECT d.name,r.room_code FROM devices d LEFT JOIN rooms r ON r.id=d.room_id WHERE d.id=?', [$deviceId]));
            database_query($pdo, 'INSERT INTO device_scan_logs(device_id,uid,outcome,message,class_offering_id,student_id,reason_code,scan_event_id,captured_at,received_at,delivery_mode,student_name,student_school_id,class_label,event_title,room_label,device_label,event_ref) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$deviceId,$uid,$outcome,mb_substr($message,0,255),$offeringId,$studentId,$reasonCode,$context['event_id'] ?? null,$context['captured_at'] ?? null,$context['received_at'] ?? null,$context['delivery_mode'] ?? 'legacy',$person['name'] ?? null,$person['school_id'] ?? null,$class['label'] ?? null,$event['title'] ?? null,$scanner['room_code'] ?? null,$scanner['name'] ?? null,$context['event_ref'] ?? null]);
            return;
        }
        if ($reasonCode !== null) {
            static $codes = null;
            $codes ??= (bool) mysqli_fetch_column(mysqli_query(database_open($this->database), 'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="device_scan_logs" AND COLUMN_NAME="reason_code"'), 0);
            if ($codes) {
                database_query(database_open($this->database), 'INSERT INTO device_scan_logs(device_id,uid,outcome,message,class_offering_id,student_id,reason_code) VALUES(?,?,?,?,?,?,?)', [$deviceId, $uid, $outcome, mb_substr($message, 0, 255), $offeringId, $studentId, $reasonCode]);
                return;
            }
        }
        database_query(database_open($this->database), 'INSERT INTO device_scan_logs (device_id, uid, outcome, message, class_offering_id, student_id)
             VALUES (:device, :uid, :outcome, :message, :offering, :student)', ['device' => $deviceId, 'uid' => $uid, 'outcome' => $outcome, 'message' => mb_substr($message, 0, 255), 'offering' => $offeringId, 'student' => $studentId]);
    }
}
