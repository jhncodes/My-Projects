<?php

declare (strict_types=1);
require_once __DIR__ . '/class.mobile-data.php';
require_once __DIR__ . '/class.shared-grade.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.event-access.php';
require_once __DIR__ . '/class.recollection.php';
require_once __DIR__ . '/class.grade.php';
require_once __DIR__ . '/class.compliance.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/errors.php';
final class MobileStudent
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function profile(int $id): array
    {
        $profile = (new MobileData($this->database))->rows('SELECT u.id,u.school_id,u.first_name,u.middle_name,u.last_name,u.email,u.status,u.profile_image_path,u.profile_visibility,r.name AS primary_role,d.name AS department,p.name AS program,s.name AS section FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN departments d ON d.id=u.department_id LEFT JOIN programs p ON p.id=u.program_id LEFT JOIN sections s ON s.id=u.section_id WHERE u.id=?', [$id])[0];
        $profile['id'] = (int) $profile['id'];
        $profile['roles'] = array_column((new MobileData($this->database))->rows('SELECT roles.name FROM user_roles JOIN roles ON roles.id=user_roles.role_id WHERE user_id=? ORDER BY roles.name', [$id]), 'name');
        $profile['is_profile_public'] = $profile['profile_visibility'] === 'public';
        unset($profile['profile_visibility']);
        $profile['profile_image_url'] = (new MobileData($this->database))->asset($profile['profile_image_path']);
        unset($profile['profile_image_path']);
        $card = (new MobileData($this->database))->rows('SELECT uid,status FROM rfid_cards WHERE user_id=? LIMIT 1', [$id])[0] ?? null;
        $profile['rfid'] = $card ? ['masked_uid' => '•••• ' . substr($card['uid'], -4), 'status' => $card['status']] : null;
        return $profile;
    }
    public function portal(int $id, bool $teacher = false): array
    {
        $courseSql = 'SELECT o.id,o.course_id,o.section_id,o.semester_id,shared.id shared_subject_id,o.component_type,c.course_code,c.title,s.name AS section,sem.name AS semester,sem.starts_on,sem.ends_on,sy.name school_year,o.status,g.id grade_id,g.prelim,g.midterm,g.final,g.overall,g.status AS grade_status,g.updated_at AS grade_updated_at FROM class_enrollments e JOIN class_offerings o ON o.id=e.class_offering_id JOIN courses c ON c.id=o.course_id JOIN sections s ON s.id=o.section_id JOIN semesters sem ON sem.id=o.semester_id JOIN school_years sy ON sy.id=sem.school_year_id JOIN ' . (new SharedGrade($this->database))->subjects() . ' shared ON ' . (new SharedGrade($this->database))->same('o', 'shared') . ' LEFT JOIN ' . (new SharedGrade($this->database))->grades() . ' g ON g.class_offering_id=shared.id AND g.student_id=e.student_id WHERE e.student_id=? AND e.status="enrolled" AND o.status="active" ORDER BY c.course_code,o.component_type';
        if ($teacher) {
            $courseSql = str_replace(['class_enrollments e', 'g.student_id=e.student_id', 'e.student_id=? AND e.status="enrolled"'], ['teacher_assignments e', 'g.student_id=0', 'e.teacher_id=?'], $courseSql);
        }
        $courses = (new MobileData($this->database))->rows($courseSql, [$id]);
        $origin=new GradeOrigin($this->database);
        foreach ($courses as &$course) {
            $course=$origin->annotate($course);
            $course['id'] = (int) $course['id'];
            $course['course_id'] = (int) $course['course_id'];
            foreach (['prelim', 'midterm', 'final', 'overall'] as $term) {
                $course[$term] = $course[$term] === null ? null : (float) $course[$term];
            }
            $course['time_off'] = (new MobileData($this->database))->rows('SELECT t.starts_on,t.ends_on,t.reason,CONCAT_WS(" ",u.first_name,u.last_name) teacher FROM teacher_time_off t JOIN teacher_assignments a ON a.teacher_id=t.teacher_id JOIN users u ON u.id=t.teacher_id WHERE a.class_offering_id=? AND t.status="active" ORDER BY t.starts_on', [$course['id']]);
            $course['days_off'] = array_column((new MobileData($this->database))->rows('SELECT d.day_of_week FROM department_days_off d JOIN programs p ON p.department_id=d.department_id JOIN sections s ON s.program_id=p.id JOIN class_offerings o ON o.section_id=s.id WHERE o.id=?', [$course['id']]), 'day_of_week');
            $course['teachers'] = (new MobileData($this->database))->rows('SELECT u.id,CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) AS name FROM teacher_assignments t JOIN users u ON u.id=t.teacher_id WHERE t.class_offering_id=? ORDER BY u.last_name', [$course['id']]);
            $course['meetings'] = (new MobileData($this->database))->rows('SELECT cs.id,cs.day_of_week,cs.start_time,cs.end_time,r.room_name AS room,r.building,r.floor,r.room_code FROM class_schedules cs JOIN class_offerings o ON o.id=cs.class_offering_id LEFT JOIN rooms r ON r.id=COALESCE(cs.room_id,o.room_id) WHERE cs.class_offering_id=? ORDER BY FIELD(cs.day_of_week,"Monday","Tuesday","Wednesday","Thursday","Friday","Saturday","Sunday"),cs.start_time', [$course['id']]);
        }
        unset($course);
        $attendance = (new MobileData($this->database))->rows('SELECT a.id,a.class_offering_id,o.component_type,c.course_code,c.title,a.attendance_date,a.time_in,a.time_out,a.status,a.source FROM attendance_records a JOIN class_offerings o ON o.id=a.class_offering_id JOIN courses c ON c.id=o.course_id WHERE a.student_id=? ORDER BY a.attendance_date DESC,a.id DESC LIMIT 100', [$id]);
        $counts = (new MobileData($this->database))->rows('SELECT status,COUNT(*) AS total FROM attendance_records WHERE student_id=? GROUP BY status', [$id]);
        $events = auth_can_any($this->database, ['view_events', 'manage_events']) ? (new MobileData($this->database))->rows('SELECT e.*,ea.status AS attendance_status,COALESCE(ep.is_required,e.attendance_required) is_required FROM events e LEFT JOIN event_participants ep ON ep.event_id=e.id AND ep.user_id=? LEFT JOIN event_attendance ea ON ea.event_id=e.id AND ea.user_id=? WHERE ' . (new EventAccess($this->database))->visibleCondition($id, 'e') . ' ORDER BY e.event_date DESC LIMIT 50', [$id, $id]) : [];
        $activities = [];
        foreach ($events as $event) {
            $images = array_map(fn($r) => (new MobileData($this->database))->asset($r['image_path']), (new MobileData($this->database))->rows('SELECT image_path FROM event_images WHERE event_id=? ORDER BY display_order,id', [$event['id']]));
            $activities[] = ['id' => 'event-' . $event['id'], 'title' => $event['title'], 'kind' => $event['is_announcement'] ? 'Announcement' : 'Event', 'date' => $event['event_date'], 'end_date' => $event['end_date'], 'start_time' => $event['start_time'], 'end_time' => $event['end_time'], 'venue' => $event['venue'], 'description' => $event['description'] ?? '', 'attendance' => $event['attendance_status'], 'status' => $event['status'], 'required' => (bool) $event['is_required'], 'image_url' => (new MobileData($this->database))->asset($event['banner_image_path']), 'images' => $images];
        }
        $formation = auth_can_any($this->database, ['view_recollections', 'manage_recollections']) ? (new MobileData($this->database))->rows('SELECT recollections.*,ra.status AS attendance_status FROM recollections LEFT JOIN recollection_attendance ra ON ra.recollection_id=recollections.id AND ra.user_id=? WHERE ' . (new Recollection($this->database))->involvementCondition($id) . ' ORDER BY recollections.date DESC LIMIT 50', [$id]) : [];
        foreach ($formation as $item) {
            $activities[] = ['id' => 'formation-' . $item['id'], 'title' => $item['title'], 'kind' => $item['type'], 'date' => $item['date'], 'end_date' => $item['end_date'], 'start_time' => $item['start_time'], 'end_time' => $item['end_time'], 'venue' => $item['venue'], 'description' => ($item['facilitator'] ? 'Facilitator: ' . $item['facilitator'] : '') . "\nSection: " . ((new MobileData($this->database))->rows('SELECT name FROM sections WHERE id=?', [$item['section_id']])[0]['name'] ?? ''), 'attendance' => $item['attendance_status'], 'status' => $item['status'], 'required' => (bool) $item['attendance_required'], 'image_url' => null, 'images' => []];
        }
        $messages = auth_can($this->database, 'view_messages') ? (new MobileData($this->database))->rows('SELECT m.id,m.sender_id,m.subject,m.body,m.created_at,mr.read_at,CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) AS sender FROM message_recipients mr JOIN messages m ON m.id=mr.message_id JOIN users u ON u.id=m.sender_id WHERE mr.user_id=? AND mr.deleted_at IS NULL ORDER BY m.created_at DESC LIMIT 20', [$id]) : [];
        $grading = (new Grade($this->database))->settings();
        unset($grading['updated_by']);
        if (!auth_can_any($this->database, ['view_schedule', 'view_grades', 'manage_grades', 'view_attendance', 'manage_attendance', 'correct_class_attendance', 'assign_class_seats', 'view_class_rosters'])) {
            $courses = [];
        }
        if (!auth_can_any($this->database, ['view_grades', 'manage_grades'])) {
            foreach ($courses as &$course) {
                foreach (['prelim', 'midterm', 'final', 'overall', 'grade_status', 'grade_updated_at','grade_id','data_origin','is_simulated','simulation_batch'] as $key) {
                    $course[$key] = null;
                }
            }
        }
        unset($course);
        if (!auth_can_any($this->database, ['view_attendance', 'manage_attendance', 'correct_class_attendance'])) {
            $attendance = [];
            $counts = [];
        }
        if (!auth_can($this->database, 'view_schedule')) {
            foreach ($courses as &$course) {
                $course['schedules'] = [];
                $course['time_off'] = [];
                $course['days_off'] = [];
            }
        }
        unset($course);
        $compliance = auth_can_any($this->database, AUTH_STUDENT_COMPLIANCE_PERMISSIONS);
        return ['student' => $this->profile($id), 'courses' => $courses, 'attendance' => $attendance, 'attendance_counts' => $counts, 'attendance_window_days' => 0, 'activities' => $activities, 'messages' => $messages, 'grading' => $grading, 'compliance' => $compliance ? (new Compliance($this->database))->forStudent($id) : [], 'subject_compliance' => $compliance ? (new Compliance($this->database))->bySubjectForStudent($id) : [], 'timezone' => (require BASE_PATH . '/config/app.php')['timezone'], 'permissions' => auth_permissions($this->database), 'limits' => ['attendance' => 100, 'activities_per_kind' => 50, 'messages' => 20]];
    }
    public function loginCandidate(string $identifier): ?array
    {
        return (new MobileData($this->database))->rows('SELECT * FROM users WHERE school_id=? OR email=? LIMIT 1', [$identifier, $identifier])[0] ?? null;
    }
    public function loginRoles(array $user): array
    {
        return (new MobileData($this->database))->rows('SELECT roles.name FROM user_roles JOIN roles ON roles.id=user_roles.role_id WHERE user_id=?', [$user['id']]);
    }
    public function register(array $fields, string $password, ?string $ip): int
    {
        $role = (new MobileData($this->database))->rows('SELECT id FROM roles WHERE name=?', ['Student'])[0]['id'] ?? null;
        if (!$role) {
            throw new RuntimeException('Student role unavailable');
        }
        $db = (new MobileData($this->database))->db();
        transaction_begin($db);
        try {
            $query_sql = 'INSERT INTO users (school_id,first_name,middle_name,last_name,email,password_hash,role_id,status,profile_image_path) VALUES (?,?,?,?,?,?,?,"inactive","/assets/images/default-avatar.svg")';
            $query = database_query($db, $query_sql, [$fields['school_id'], $fields['first_name'], $fields['middle_name'], $fields['last_name'], strtolower($fields['email']), password_hash($password, PASSWORD_DEFAULT), $role]);
            $id = (int) mysqli_insert_id($db);
            database_query($db, 'INSERT INTO user_roles (user_id,role_id) VALUES (?,?)', [$id, $role]);
            database_query($db, 'INSERT INTO audit_logs (user_id,action,entity_type,entity_id,details,ip_address) VALUES (NULL,"mobile_registration","user",?,"Student self-registration; pending administrator activation",?)', [(string) $id, $ip]);
            transaction_commit($db);
        } catch (Throwable $error) {
            if (transaction_active($db)) {
                transaction_rollback($db);
            }
            if ($error instanceof mysqli_sql_exception && (int) ($error->getCode() ?? 0) === 1062) {
                throw new RequestFailure(409, 'account_exists', 'The school ID or email is already registered. Sign in or contact the school office.');
            }
            throw $error;
        }
        return $id;
    }
    public function hasMessageRecipient(int $messageId, int $id): bool
    {
        return (bool) (new MobileData($this->database))->rows('SELECT id FROM message_recipients WHERE message_id=? AND user_id=?', [$messageId, $id]);
    }
    public function updateEmail(int $id, string $email): void
    {
        database_query((new MobileData($this->database))->db(), 'UPDATE users SET email=? WHERE id=?', [$email, $id]);
    }
    public function setVisibility(int $id, string $visibility): void
    {
        database_query((new MobileData($this->database))->db(), 'UPDATE users SET profile_visibility=? WHERE id=?', [$visibility, $id]);
    }
    public function updatePassword(int $id, string $hash): void
    {
        database_query((new MobileData($this->database))->db(), 'UPDATE users SET password_hash=? WHERE id=?', [$hash, $id]);
    }
    public function isEnrolled(int $id, int $offering): bool
    {
        return (bool) (new MobileData($this->database))->rows('SELECT 1 FROM class_enrollments WHERE student_id=? AND class_offering_id=? AND status="enrolled"', [$id, $offering]);
    }
    public function requiredEvents(int $id, array $eventIds): array
    {
        return (new MobileData($this->database))->rows('SELECT event_id,is_required FROM event_participants WHERE user_id=? AND event_id IN (' . implode(',', array_fill(0, count($eventIds), '?')) . ')', [$id, ...$eventIds]);
    }
}
