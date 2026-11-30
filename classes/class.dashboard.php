<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.compliance.php';
require_once __DIR__ . '/class.attendance.php';
require_once __DIR__ . '/class.academic-calendar.php';
require_once __DIR__ . '/class.event.php';
final class Dashboard
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function admin(): array
    {
        $pdo = database_open($this->database);
        $scalar = static fn(string $sql): int => (int) mysqli_fetch_column(mysqli_query($pdo, $sql), 0);
        $canManageUsers = auth_can($this->database, 'manage_users');
        $canViewEvents = auth_can_any($this->database, ['view_events', 'manage_events']);
        $viewerId = (int) auth_user($this->database)['id'];
        return ['students' => $canManageUsers ? $scalar('SELECT COUNT(DISTINCT users.id) FROM users JOIN user_roles ON user_roles.user_id = users.id AND user_roles.role_id = 3 WHERE users.status = "active"') : null, 'teachers' => $canManageUsers ? $scalar('SELECT COUNT(DISTINCT users.id) FROM users JOIN user_roles ON user_roles.user_id = users.id AND user_roles.role_id = 2 WHERE users.status = "active"') : null, 'staff' => $canManageUsers ? $scalar('SELECT COUNT(DISTINCT users.id) FROM users JOIN user_roles ON user_roles.user_id = users.id AND user_roles.role_id IN (4, 5) WHERE users.status = "active"') : null, 'rfid_cards' => auth_can($this->database, 'manage_rfid') ? $scalar('SELECT COUNT(*) FROM rfid_cards WHERE status = "active"') : null, 'rooms' => auth_can($this->database, 'manage_rooms') ? $scalar('SELECT COUNT(*) FROM rooms WHERE status = "active"') : null, 'upcoming_events' => auth_can($this->database, 'manage_events') ? $scalar('SELECT COUNT(*) FROM events WHERE COALESCE(end_date, event_date) >= CURRENT_DATE AND status NOT IN ("cancelled", "closed")') : null, 'upcoming_recollections' => auth_can($this->database, 'manage_recollections') ? $scalar('SELECT COUNT(*) FROM recollections WHERE COALESCE(end_date,date) >= CURRENT_DATE AND status NOT IN ("cancelled", "closed")') : null, 'deficient_students' => auth_can_any($this->database, AUTH_STUDENT_COMPLIANCE_PERMISSIONS) ? (new Compliance($this->database))->countDeficient() : null, 'recent_attendance' => (new Attendance($this->database))->hasGlobalAccess($viewerId) ? mysqli_fetch_all(mysqli_query($pdo, 'SELECT attendance_records.*, CONCAT(users.first_name, " ", users.last_name) student_name, courses.course_code
                 FROM attendance_records JOIN users ON users.id = attendance_records.student_id
                 JOIN class_offerings ON class_offerings.id = attendance_records.class_offering_id
                 JOIN courses ON courses.id = class_offerings.course_id
                 ORDER BY attendance_records.updated_at DESC LIMIT 8'), MYSQLI_ASSOC) : [], 'calendar_sections' => auth_can($this->database, 'manage_events') ? mysqli_fetch_all(mysqli_query($pdo, 'SELECT id, name FROM sections WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC) : [], 'calendar_devices' => auth_can($this->database, 'manage_events') ? mysqli_fetch_all(mysqli_query($pdo, 'SELECT devices.id, devices.device_code, devices.name, devices.room_id, rooms.room_code FROM devices LEFT JOIN rooms ON rooms.id = devices.room_id WHERE devices.status = "active" ORDER BY rooms.room_code, devices.device_code'), MYSQLI_ASSOC) : [], 'calendar_rooms' => auth_can($this->database, 'manage_events') ? mysqli_fetch_all(mysqli_query($pdo, 'SELECT id, room_code, room_name FROM rooms WHERE status = "active" ORDER BY room_code'), MYSQLI_ASSOC) : [], 'department_day_policies' => (new AcademicCalendar($this->database))->policies(), 'eventFeed' => $canViewEvents ? (new Event($this->database))->feed($viewerId, null, 50) : [], 'categorizedEvents' => $canViewEvents ? (new Event($this->database))->categorized($viewerId) : [], 'sections' => auth_can($this->database, 'manage_events') ? mysqli_fetch_all(mysqli_query($pdo, 'SELECT id, name FROM sections WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC) : []];
    }
}
