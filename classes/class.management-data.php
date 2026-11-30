<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.dashboard.php';
require_once __DIR__ . '/class.academic-calendar.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.attendance.php';
require_once __DIR__ . '/class.event-access.php';
require_once __DIR__ . '/class.grade.php';
require_once __DIR__ . '/class.audit-trail.php';
require_once __DIR__ . '/class.directory-profile.php';
require_once __DIR__ . '/class.class-roster.php';
require_once __DIR__ . '/class.compliance.php';
require_once __DIR__ . '/class.violation.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/class.academic-management.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/class.deletion-conflict.php';
require_once __DIR__ . '/class.event.php';
require_once __DIR__ . '/class.message.php';
require_once __DIR__ . '/class.recollection.php';
require_once __DIR__ . '/class.room.php';
require_once __DIR__ . '/class.user.php';
require_once __DIR__ . '/../includes/errors.php';
final class ManagementData
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function dataFor(string $page, array $input): array
    {
        $pdo = database_open($this->database);
        if ($page === 'recollections' && (int) ($input['activity_id'] ?? 0) > 0) {
            $roster = new RecollectionRoster($this->database);
            return ['rosterActivity' => $roster->activity((int) $input['activity_id']), 'rosterCanManageStudents' => $roster->canManageStudents()];
        }
        return match ($page) {
            'dashboard' => (new Dashboard($this->database))->admin(),
            'users' => $this->usersData($pdo, $input),
            'academics' => ['courses' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT courses.*, departments.code department_code FROM courses LEFT JOIN departments ON departments.id = courses.department_id ORDER BY course_code'), MYSQLI_ASSOC), 'offerings' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT class_offerings.id, class_offerings.status, class_offerings.component_type, courses.course_code, courses.title, sections.name section_name, semesters.name semester_name,
                        GROUP_CONCAT(DISTINCT CONCAT(users.first_name, " ", users.last_name) ORDER BY users.last_name SEPARATOR ", ") teacher_name,
                        GROUP_CONCAT(DISTINCT CONCAT(class_schedules.day_of_week, " ", TIME_FORMAT(class_schedules.start_time, "%h:%i %p"), "–", TIME_FORMAT(class_schedules.end_time, "%h:%i %p")) ORDER BY FIELD(class_schedules.day_of_week,"Monday","Tuesday","Wednesday","Thursday","Friday","Saturday","Sunday"), class_schedules.start_time SEPARATOR "||") schedule_summary,
                        GROUP_CONCAT(DISTINCT COALESCE(rooms.room_code,"TBA") ORDER BY COALESCE(rooms.room_code,"TBA") SEPARATOR ", ") room_summary
                    FROM class_offerings JOIN courses ON courses.id=class_offerings.course_id JOIN sections ON sections.id=class_offerings.section_id JOIN semesters ON semesters.id=class_offerings.semester_id
                    LEFT JOIN teacher_assignments ON teacher_assignments.class_offering_id=class_offerings.id LEFT JOIN users ON users.id=teacher_assignments.teacher_id
                    LEFT JOIN class_schedules ON class_schedules.class_offering_id=class_offerings.id LEFT JOIN rooms ON rooms.id=COALESCE(class_schedules.room_id,class_offerings.room_id)
                    GROUP BY class_offerings.id,class_offerings.status,class_offerings.component_type,courses.course_code,courses.title,sections.name,semesters.name
                    ORDER BY courses.course_code,class_offerings.component_type'), MYSQLI_ASSOC), 'departments' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM departments ORDER BY code'), MYSQLI_ASSOC), 'programs' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM programs ORDER BY name'), MYSQLI_ASSOC), 'sections' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM sections ORDER BY name'), MYSQLI_ASSOC), 'semesters' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT semesters.*, school_years.name school_year FROM semesters JOIN school_years ON school_years.id = semesters.school_year_id ORDER BY starts_on DESC'), MYSQLI_ASSOC), 'schoolYears' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM school_years ORDER BY starts_on DESC'), MYSQLI_ASSOC), 'rooms' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM rooms WHERE status = "active" ORDER BY room_code'), MYSQLI_ASSOC), 'departmentDayPolicies' => (new AcademicCalendar($this->database))->policies()],
            'rooms' => ['rooms' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT rooms.*, (SELECT GROUP_CONCAT(devices.device_code ORDER BY devices.device_code SEPARATOR ", ") FROM devices WHERE devices.room_id = rooms.id) device_code, (SELECT MAX(devices.last_seen_at) FROM devices WHERE devices.room_id = rooms.id) last_seen_at FROM rooms ORDER BY rooms.room_code'), MYSQLI_ASSOC), 'devices' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT devices.*, rooms.room_code FROM devices LEFT JOIN rooms ON rooms.id = devices.room_id ORDER BY devices.device_code'), MYSQLI_ASSOC)],
            'attendance' => ['offerings' => auth_can($this->database, 'manage_attendance') ? (new Attendance($this->database))->offeringSelectorRows((int) auth_user($this->database)['id']) : [], 'records' => [], 'settings' => mysqli_fetch_assoc(mysqli_query($pdo, 'SELECT * FROM attendance_settings WHERE id = 1')) ?? false, 'departments' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM departments ORDER BY code'), MYSQLI_ASSOC), 'departmentDayPolicies' => (new AcademicCalendar($this->database))->policies(), 'semesters' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT semesters.*, school_years.name school_year FROM semesters JOIN school_years ON school_years.id = semesters.school_year_id ORDER BY starts_on DESC'), MYSQLI_ASSOC), 'schoolYears' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM school_years ORDER BY starts_on DESC'), MYSQLI_ASSOC)],
            'events' => ['events' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT events.*,
                    (SELECT target_type FROM event_target_groups WHERE event_id = events.id LIMIT 1) target_type,
                    (SELECT target_id FROM event_target_groups WHERE event_id = events.id LIMIT 1) target_id,
                    (SELECT GROUP_CONCAT(device_id ORDER BY device_id) FROM event_scanners WHERE event_id = events.id) scanner_ids,
                    COUNT(DISTINCT event_participants.id) participant_count,
                    COUNT(DISTINCT CASE WHEN event_attendance.status IN ("Attended", "Late") THEN event_attendance.id END) attended_count
                    FROM events
                    LEFT JOIN event_participants ON event_participants.event_id = events.id
                    LEFT JOIN event_attendance ON event_attendance.event_id = events.id
                    WHERE ' . (new EventAccess($this->database))->manageCondition((int) auth_user($this->database)['id']) . ' GROUP BY events.id ORDER BY event_date DESC'), MYSQLI_ASSOC), 'sections' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM sections WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC), 'devices' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT devices.id, devices.device_code, devices.name, devices.room_id, rooms.room_code FROM devices LEFT JOIN rooms ON rooms.id = devices.room_id WHERE devices.status = "active" ORDER BY rooms.room_code, devices.device_code'), MYSQLI_ASSOC), 'rooms' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT id, room_code, room_name FROM rooms WHERE status = "active" ORDER BY room_code'), MYSQLI_ASSOC)],
            'recollections' => ['recollections' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT recollections.*, sections.name section_name,
                    COUNT(DISTINCT recollection_participants.id) participant_count,
                    COUNT(DISTINCT CASE WHEN recollection_attendance.status IN ("Attended", "Late") THEN recollection_attendance.id END) attended_count,
                    (SELECT GROUP_CONCAT(roles.name ORDER BY roles.name SEPARATOR ", ") FROM recollection_target_roles JOIN roles ON roles.id = recollection_target_roles.role_id WHERE recollection_target_roles.recollection_id = recollections.id) target_role_names,
                    (SELECT COUNT(*) FROM recollection_target_users WHERE recollection_target_users.recollection_id = recollections.id) target_user_count
                    FROM recollections JOIN sections ON sections.id = recollections.section_id
                    LEFT JOIN recollection_participants ON recollection_participants.recollection_id = recollections.id AND ' . (new RecollectionRoster($this->database))->activeCondition('recollection_participants') . '
                    LEFT JOIN recollection_attendance ON recollection_attendance.recollection_id = recollections.id AND recollection_attendance.user_id = recollection_participants.user_id
                    GROUP BY recollections.id ORDER BY date DESC'), MYSQLI_ASSOC), 'sections' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM sections WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC), 'roles' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT id, name FROM roles ORDER BY name'), MYSQLI_ASSOC)],
            'compliance' => $this->complianceData($pdo, $input),
            'grades' => ['gradeRows' => [], 'offerings' => auth_can($this->database, 'manage_grades') ? (new Grade($this->database))->offeringSelectorRows((int) auth_user($this->database)['id']) : [], 'programs' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM programs WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC), 'sections' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM sections WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC), 'gradingSettings' => (new Grade($this->database))->settings()],
            'messages' => ['messages' => auth_can($this->database, 'view_messages') ? mysqli_fetch_all(mysqli_query($pdo, 'SELECT messages.*, CONCAT(users.first_name, " ", users.last_name) sender_name, COUNT(message_recipients.id) recipient_count FROM messages JOIN users ON users.id = messages.sender_id LEFT JOIN message_recipients ON message_recipients.message_id = messages.id WHERE messages.sender_id=' . (int) auth_user($this->database)['id'] . ' GROUP BY messages.id ORDER BY messages.created_at DESC'), MYSQLI_ASSOC) : [], 'roles' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM roles ORDER BY name'), MYSQLI_ASSOC), 'sections' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM sections WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC)],
            'analytics' => [],
            'audit-trail' => (new AuditTrail($this->database))->workspace($input),
            'profile', 'directory_profile' => ['targetId' => (int) ($input['id'] ?? $input['user_id'] ?? 0), 'viewedProfile' => (int) ($input['id'] ?? $input['user_id'] ?? 0) > 0 ? (new DirectoryProfile($this->database))->profile(auth_user($this->database), (int) ($input['id'] ?? $input['user_id'] ?? 0), $input) : null, 'roles' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM roles ORDER BY name'), MYSQLI_ASSOC), 'departments' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM departments WHERE status = "active" ORDER BY code'), MYSQLI_ASSOC), 'programs' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM programs WHERE status = "active" ORDER BY code'), MYSQLI_ASSOC), 'sections' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM sections WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC)],
            'class-roster' => ['rosterSubject' => (new ClassRoster($this->database))->subject((int) ($input['offering_id'] ?? 0), (int) auth_user($this->database)['id'])],
            default => [],
        };
    }
    private function offerings(mysqli $pdo): array
    {
        return mysqli_fetch_all(mysqli_query($pdo, 'SELECT class_offerings.id, courses.id course_id, courses.course_code, courses.title course_title,
                    programs.id program_id, programs.code program_code, programs.name program_name,
                    sections.id section_id, sections.name section_name, sections.year_level, sections.section_code,
                    school_years.id school_year_id, school_years.name school_year_name,
                    semesters.id semester_id, semesters.name semester_name
             FROM class_offerings
             JOIN courses ON courses.id = class_offerings.course_id
             JOIN sections ON sections.id = class_offerings.section_id
             JOIN programs ON programs.id = sections.program_id
             JOIN semesters ON semesters.id = class_offerings.semester_id
             JOIN school_years ON school_years.id = semesters.school_year_id
             WHERE class_offerings.status = "active"
             ORDER BY courses.course_code, programs.code, sections.year_level, sections.section_code, school_years.starts_on DESC, semesters.starts_on'), MYSQLI_ASSOC);
    }
    private function usersData(mysqli $pdo, array $input): array
    {
        $filters = ['q' => trim((string) ($input['q'] ?? '')), 'role_id' => (int) ($input['role_id'] ?? 0), 'department_id' => (int) ($input['department_id'] ?? 0), 'program_id' => (int) ($input['program_id'] ?? 0), 'section_id' => (int) ($input['section_id'] ?? 0), 'status' => in_array($input['status'] ?? '', ['active', 'inactive'], true) ? $input['status'] : '', 'user_page' => max(1, (int) ($input['user_page'] ?? 1))];
        if ($filters['department_id'] > 0 && $filters['program_id'] > 0) {
            $statement_sql = 'SELECT COUNT(*) FROM programs WHERE id = :program_id AND department_id = :department_id AND status = "active"';
            $statement = database_query($pdo, $statement_sql, ['program_id' => $filters['program_id'], 'department_id' => $filters['department_id']]);
            if (!(bool) mysqli_fetch_column($statement, 0)) {
                $filters['program_id'] = 0;
                $filters['section_id'] = 0;
            }
        }
        if ($filters['program_id'] > 0 && $filters['section_id'] > 0) {
            $statement_sql = 'SELECT COUNT(*) FROM sections WHERE id = :section_id AND program_id = :program_id AND status = "active"';
            $statement = database_query($pdo, $statement_sql, ['section_id' => $filters['section_id'], 'program_id' => $filters['program_id']]);
            if (!(bool) mysqli_fetch_column($statement, 0)) {
                $filters['section_id'] = 0;
            }
        }
        $where = [];
        $params = [];
        if ($filters['q'] !== '') {
            $query = mb_substr($filters['q'], 0, 100) . '%';
            $where[] = '(users.school_id LIKE :query_school_id OR users.email LIKE :query_email OR users.first_name LIKE :query_first_name OR users.last_name LIKE :query_last_name OR CONCAT_WS(" ", users.first_name, users.middle_name, users.last_name) LIKE :query_full_name)';
            $params['query_school_id'] = $query;
            $params['query_email'] = $query;
            $params['query_first_name'] = $query;
            $params['query_last_name'] = $query;
            $params['query_full_name'] = $query;
        }
        if ($filters['role_id'] > 0) {
            $where[] = 'EXISTS(SELECT 1 FROM user_roles filtered_roles WHERE filtered_roles.user_id = users.id AND filtered_roles.role_id = :role_id)';
            $params['role_id'] = $filters['role_id'];
        }
        foreach (['department_id', 'program_id', 'section_id'] as $field) {
            if ($filters[$field] > 0) {
                $where[] = "users.{$field} = :{$field}";
                $params[$field] = $filters[$field];
            }
        }
        if ($filters['status'] !== '') {
            $where[] = 'users.status = :status';
            $params['status'] = $filters['status'];
        }
        $fromSql = ' FROM users
                JOIN roles ON roles.id = users.role_id
                LEFT JOIN departments ON departments.id = users.department_id
                LEFT JOIN programs ON programs.id = users.program_id
                LEFT JOIN sections ON sections.id = users.section_id';
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $countStatement_sql = 'SELECT COUNT(*)' . $fromSql . $whereSql;
        $countStatement = database_query($pdo, $countStatement_sql, $params);
        $total = (int) mysqli_fetch_column($countStatement, 0);
        $perPage = 20;
        $pages = max(1, (int) ceil($total / $perPage));
        $filters['user_page'] = min($filters['user_page'], $pages);
        $offset = ($filters['user_page'] - 1) * $perPage;
        $sql = 'SELECT users.*, roles.name role_name, departments.name department_name, programs.name program_name,
                       sections.name section_name, rfid_cards.uid,
                       (SELECT GROUP_CONCAT(assigned_roles.name ORDER BY (assigned_user_roles.role_id = users.role_id) DESC, assigned_roles.name SEPARATOR "||")
                        FROM user_roles assigned_user_roles JOIN roles assigned_roles ON assigned_roles.id = assigned_user_roles.role_id
                        WHERE assigned_user_roles.user_id = users.id) role_names_csv
                ' . $fromSql . '
                LEFT JOIN rfid_cards ON rfid_cards.user_id = users.id AND rfid_cards.status = "active"' . $whereSql . " ORDER BY users.created_at DESC LIMIT {$perPage} OFFSET {$offset}";
        $statement_sql = $sql;
        $statement = database_query($pdo, $statement_sql, $params);
        $users = array_map(static function (array $person): array {
            $person['role_names_label'] = str_replace('||', ', ', (string) ($person['role_names_csv'] ?? $person['role_name']));
            unset($person['role_names_csv']);
            return $person;
        }, mysqli_fetch_all($statement, MYSQLI_ASSOC));
        $result = ['users' => $users, 'filters' => $filters, 'userPagination' => ['total' => $total, 'page' => $filters['user_page'], 'pages' => $pages, 'from' => $total === 0 ? 0 : $offset + 1, 'to' => min($offset + $perPage, $total)]];
        if (($input['partial'] ?? '') === 'accounts') {
            return $result;
        }
        $rolePermissionMap = [];
        $grants = mysqli_query($pdo, 'SELECT role_id, permission_id FROM role_permissions');
        while ($grant = mysqli_fetch_assoc($grants)) {
            $rolePermissionMap[(int) $grant['role_id']][] = (int) $grant['permission_id'];
        }
        return $result + ['roles' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM roles ORDER BY name'), MYSQLI_ASSOC), 'departments' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM departments WHERE status = "active" ORDER BY code'), MYSQLI_ASSOC), 'programs' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM programs WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC), 'sections' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM sections WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC), 'permissions' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM permissions ORDER BY code'), MYSQLI_ASSOC), 'rolePermissionMap' => $rolePermissionMap, 'rfidDevices' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT devices.id, devices.device_code, devices.name, rooms.room_code
                FROM devices LEFT JOIN rooms ON rooms.id = devices.room_id
                WHERE devices.status = "active" AND devices.api_key_hash IS NOT NULL
                ORDER BY devices.device_code'), MYSQLI_ASSOC)];
    }
    private function complianceData(mysqli $pdo, array $input): array
    {
        $tabs = [];
        if (auth_can_any($this->database, AUTH_STUDENT_COMPLIANCE_PERMISSIONS)) {
            $tabs['students'] = 'Student compliance';
        }
        if (auth_can($this->database, 'manage_reports')) {
            $tabs['classes'] = 'Class attendance';
            $tabs['events'] = 'Event attendance';
        }
        $tab = is_string($input['tab'] ?? null) ? $input['tab'] : (string) array_key_first($tabs);
        $tabPermissions = ['students' => AUTH_STUDENT_COMPLIANCE_PERMISSIONS, 'classes' => ['manage_reports'], 'events' => ['manage_reports']];
        if (!isset($tabPermissions[$tab])) {
            $tab = (string) array_key_first($tabs);
        }
        if (($input['partial'] ?? '') === 'compliance') {
            $tab = 'students';
        }
        $workspace = ['complianceTabs' => $tabs, 'complianceTab' => $tab];
        if ($tab !== 'students') {
            return $workspace + $this->complianceReportData($pdo, $tab);
        }
        $sectionId = (int) ($input['section_id'] ?? 0) ?: null;
        $programId = (int) ($input['program_id'] ?? 0) ?: null;
        $query = (string) ($input['q'] ?? '');
        $total = (new Compliance($this->database))->count($sectionId, $programId, $query);
        $perPage = 50;
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($input['compliance_page'] ?? 1)), $pages);
        $offset = ($page - 1) * $perPage;
        $result = ['compliance' => (new Compliance($this->database))->all($sectionId, $programId, $query, $perPage, $offset), 'compliancePagination' => ['total' => $total, 'page' => $page, 'pages' => $pages, 'from' => $total ? $offset + 1 : 0, 'to' => min($offset + $perPage, $total)], 'canIssueViolations' => auth_can($this->database, 'manage_compliance')];
        if (($input['partial'] ?? '') === 'compliance') {
            return $result;
        }
        return $workspace + $result + ['sections' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM sections WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC), 'programs' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM programs WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC), 'violationCatalog' => (new Violation($this->database))->catalog()];
    }
    private function complianceReportData(mysqli $pdo, string $tab): array
    {
        $data = ['attendanceSummary' => [], 'eventSummary' => [], 'canIssueViolations' => false];
        if ($tab === 'classes') {
            $data['attendanceSummary'] = mysqli_fetch_all(mysqli_query($pdo, 'SELECT courses.course_code, sections.name section_name, attendance_records.status, COUNT(*) total FROM attendance_records JOIN class_offerings ON class_offerings.id = attendance_records.class_offering_id JOIN courses ON courses.id = class_offerings.course_id JOIN sections ON sections.id = class_offerings.section_id GROUP BY courses.course_code, sections.name, attendance_records.status ORDER BY courses.course_code'), MYSQLI_ASSOC);
        }
        if ($tab === 'events') {
            $data['eventSummary'] = mysqli_fetch_all(mysqli_query($pdo, 'SELECT events.title, events.event_date, event_attendance.status, COUNT(*) total FROM event_attendance JOIN events ON events.id = event_attendance.event_id GROUP BY events.id, event_attendance.status ORDER BY events.event_date DESC'), MYSQLI_ASSOC);
        }
        return $data;
    }
}
