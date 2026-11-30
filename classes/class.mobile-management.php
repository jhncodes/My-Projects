<?php

declare (strict_types=1);
require_once __DIR__ . '/class.mobile-data.php';
require_once __DIR__ . '/class.academic-management.php';
require_once __DIR__ . '/class.bulk-deletion.php';
require_once __DIR__ . '/class.user.php';
require_once __DIR__ . '/class.rfid-device.php';
require_once __DIR__ . '/class.room.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.rfid-registration.php';
require_once __DIR__ . '/class.rfid.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/class.audit-trail.php';
require_once __DIR__ . '/class.grade.php';
require_once __DIR__ . '/class.philippine-holiday.php';
require_once __DIR__ . '/class.academic-calendar.php';
require_once __DIR__ . '/class.attendance.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.mobile-compliance.php';
require_once __DIR__ . '/class.violation.php';
require_once __DIR__ . '/class.compliance.php';
const MOBILE_MANAGEMENT_ENTITIES = ['user' => ['users', 'manage_users', 'school_id,first_name,middle_name,last_name,email,status'], 'role' => ['roles', 'manage_roles', 'name,description'], 'department' => ['departments', 'manage_academic_structure', 'code,name'], 'program' => ['programs', 'manage_academic_structure', 'code,name,status'], 'course' => ['courses', 'manage_academic_structure', 'course_code,title,units,status'], 'section' => ['sections', 'manage_academic_structure', 'name,year_level,section_code,status'], 'offering' => ['class_offerings', 'manage_academic_structure', 'course_id,section_id,semester_id,component_type,status'], 'room' => ['rooms', 'manage_rooms', 'room_code,room_name,building,floor,status'], 'device' => ['devices', 'manage_rooms', 'device_code,name,room_id,status,last_seen_at']];
final class MobileManagement
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function entities(int $actor, array $input, bool $write): array
    {
        $entity = (string) ($input['entity'] ?? 'user');
        [$table, $permission, $columns] = MOBILE_MANAGEMENT_ENTITIES[$entity] ?? throw new DomainException('Choose an available record type.');
        (new MobileData($this->database))->permission($permission);
        $id = (int) ($input['id'] ?? 0);
        if (!$write && $entity === 'offering' && ($input['mode'] ?? '') === 'availability') {
            return (new AcademicManagement($this->database))->componentAvailability((int) ($input['course_id'] ?? 0), (int) ($input['section_id'] ?? 0), (int) ($input['semester_id'] ?? 0), $id);
        }
        if ($write) {
            $action = (string) ($input['action'] ?? 'save');
            if ($action === 'delete') {
                return (new BulkDeletion($this->database))->delete($entity, [$id], $actor);
            }
            if ($entity === 'role') {
                return $this->role($id, $input, $actor);
            }
            if ($entity === 'user') {
                if ($action === 'reset_password') {
                    (new User($this->database))->resetPassword($id, (new MobileData($this->database))->password($input, 'password'), $actor);
                    return ['message' => 'Password reset.'];
                }
                $input['user_id'] = $id;
                return $id ? ['record' => (new User($this->database))->update($input, $actor)] : ['id' => (new User($this->database))->create($input, $actor)];
            }
            if (in_array($entity, ['department', 'program', 'course', 'section', 'offering'], true)) {
                if ($entity === 'offering') {
                    (new MobileData($this->database))->permission('manage_teacher_assignments');
                }
                if (empty($input['sync_section_students'])) {
                    unset($input['sync_section_students']);
                }
                return ['record' => $entity === 'offering' && $id === 0 ? (new AcademicManagement($this->database))->createOffering($input, $actor) : (new AcademicManagement($this->database))->save($entity, $input, $actor)];
            }
            if ($entity === 'device') {
                $input['device_id'] = $id;
                if ($action === 'rotate_key') {
                    return (new RfidDevice($this->database))->rotateKey($id, $actor);
                }
                if ($action === 'toggle') {
                    return (new Room($this->database))->toggleDevice($id, $actor);
                }
                return $id ? ['record' => (new Room($this->database))->updateDevice($input, $actor)] : (new Room($this->database))->createDevice($input, $actor);
            }
            $input['room_id'] = $id;
            if ($action === 'toggle') {
                return (new Room($this->database))->toggleRoom($id, $actor);
            }
            if ($id) {
                return ['record' => (new Room($this->database))->updateRoom($input, $actor)];
            }
            $code = strtoupper((new MobileData($this->database))->text($input, 'room_code', 60));
            $name = (new MobileData($this->database))->text($input, 'room_name', 120);
            $building = (new MobileData($this->database))->text($input, 'building', 120, false);
            $floor = (new MobileData($this->database))->text($input, 'floor', 60, false);
            database_query((new MobileData($this->database))->db(), 'INSERT INTO rooms(room_code,room_name,building,floor,status) VALUES(?,?,?,?,"active")', [$code, normalize_title_case($name), normalize_title_case($building), $floor]);
            $id = (int) mysqli_insert_id((new MobileData($this->database))->db());
            (new Audit($this->database))->log($actor, 'create_room', 'room', $id, $code);
            return ['id' => $id];
        }
        if (($input['mode'] ?? '') === 'editor') {
            $options = $this->options($entity);
            if (in_array($entity, ['department', 'program', 'course', 'section', 'offering'], true)) {
                $editor = (new AcademicManagement($this->database))->editor($entity, $id);
                $record = $editor['record'];
                $options = array_merge($options, $editor['options']);
            } elseif ($entity === 'user') {
                $record = $id ? (new User($this->database))->findForManagement($id) ?? throw new DomainException('Account unavailable.') : [];
                unset($record['password_hash']);
            } else {
                $record = $id ? (new MobileData($this->database))->rows('SELECT id,' . $columns . ' FROM ' . $table . ' WHERE id=?', [$id])[0] ?? throw new DomainException('Record unavailable.') : [];
            }
            if ($entity === 'role') {
                $record['permission_ids'] = $id ? array_map('intval', array_column((new MobileData($this->database))->rows('SELECT permission_id FROM role_permissions WHERE role_id=?', [$id]), 'permission_id')) : [];
            }
            return ['entity' => $entity, 'record' => $record, 'options' => $options, 'fields' => $this->fields($entity, $options), 'can_delete' => $id > 0];
        }
        $query = mb_substr(trim((string) ($input['q'] ?? '')), 0, 100);
        $params = [];
        $where = '1=1';
        $projection = $this->entityProjection($entity, $table, $columns);
        if ($query !== '') {
            $where = 'CONCAT_WS(" ",display_title,display_details,' . str_replace(',', ' , ', $columns) . ') LIKE ?';
            $params[] = '%' . $query . '%';
        }
        $base = ' FROM (' . $projection . ') records WHERE ' . $where;
        $total = (int) (new MobileData($this->database))->rows('SELECT COUNT(*) n' . $base, $params)[0]['n'];
        $pages = max(1, (int) ceil($total / 25));
        $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
        return ['entity' => $entity, 'items' => (new MobileData($this->database))->rows('SELECT *' . $base . ' ORDER BY id DESC LIMIT 25 OFFSET ' . ($page - 1) * 25, $params), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }
    private function entityProjection(string $entity, string $table, string $columns): string
    {
        $base = 'SELECT a.id,' . implode(',', array_map(static fn($key) => 'a.' . $key, explode(',', $columns)));
        return match ($entity) {
            'offering' => $base . ',CONCAT(c.course_code," · ",a.component_type," · ",s.name) display_title,CONCAT_WS(CHAR(10),c.title,CONCAT(t.name," · ",y.name),(SELECT GROUP_CONCAT(CONCAT_WS(" ",u.first_name,u.last_name) SEPARATOR ", ") FROM teacher_assignments ta JOIN users u ON u.id=ta.teacher_id WHERE ta.class_offering_id=a.id)) display_details FROM class_offerings a JOIN courses c ON c.id=a.course_id JOIN sections s ON s.id=a.section_id JOIN semesters t ON t.id=a.semester_id JOIN school_years y ON y.id=t.school_year_id',
            'device' => $base . ',CONCAT(a.device_code," · ",a.name) display_title,CONCAT_WS(CHAR(10),COALESCE(CONCAT(r.room_code," · ",r.room_name),"Room not assigned"),IF(a.last_seen_at IS NULL,"No connection recorded",CONCAT("Last connected: ",a.last_seen_at))) display_details FROM devices a LEFT JOIN rooms r ON r.id=a.room_id',
            'user' => $base . ',CONCAT_WS(" ",a.first_name,a.middle_name,a.last_name) display_title,CONCAT_WS(CHAR(10),CONCAT(a.school_id," · ",r.name),a.email) display_details FROM users a JOIN roles r ON r.id=a.role_id',
            'course' => $base . ',CONCAT(a.course_code," · ",a.title) display_title,CONCAT("Units: ",a.units) display_details FROM courses a',
            'room' => $base . ',CONCAT(a.room_code," · ",a.room_name) display_title,CONCAT_WS(" · ",NULLIF(a.building,""),NULLIF(a.floor,"")) display_details FROM rooms a',
            'section' => $base . ',a.name display_title,CONCAT(p.code," · Year ",a.year_level) display_details FROM sections a JOIN programs p ON p.id=a.program_id',
            'program' => $base . ',CONCAT(a.code," · ",a.name) display_title,d.name display_details FROM programs a JOIN departments d ON d.id=a.department_id',
            'department' => $base . ',CONCAT(a.code," · ",a.name) display_title,"Department" display_details FROM departments a',
            'role' => $base . ',a.name display_title,a.description display_details FROM roles a',
        };
    }
    private function options(string $entity): array
    {
        return match ($entity) {
            'user' => ['roles' => (new MobileData($this->database))->rows('SELECT id,name FROM roles ORDER BY name'), 'departments' => (new MobileData($this->database))->rows('SELECT id,name FROM departments ORDER BY name'), 'programs' => (new MobileData($this->database))->rows('SELECT id,department_id,name FROM programs ORDER BY name'), 'sections' => (new MobileData($this->database))->rows('SELECT id,program_id,name FROM sections ORDER BY name')],
            'role' => ['permissions' => (new MobileData($this->database))->rows('SELECT id,code,REPLACE(code,"_"," ") name,description FROM permissions ORDER BY code')],
            'device' => ['rooms' => (new MobileData($this->database))->rows('SELECT id,room_name name FROM rooms WHERE status="active" ORDER BY room_code')],
            'offering' => ['teachers' => (new MobileData($this->database))->rows('SELECT u.id,CONCAT_WS(" ",u.first_name,u.last_name) name FROM users u WHERE u.status="active" AND EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.name="Teacher") ORDER BY u.last_name')],
            default => [],
        };
    }
    private function fields(string $entity, array $options): array
    {
        $definitions = match ($entity) {
            'user' => ['school_id' => 'School ID', 'email' => 'Email', 'phone_number' => 'Phone number', 'first_name' => 'First name', 'middle_name' => 'Middle name', 'last_name' => 'Last name', 'role_id' => 'Primary role', 'department_id' => 'Department', 'program_id' => 'Program', 'section_id' => 'Section', 'status' => 'Status', 'password' => 'Initial password (new accounts only)'],
            'role' => ['name' => 'Role name', 'description' => 'Description'],
            'department' => ['code' => 'Department code', 'name' => 'Department name', 'color_key' => 'Calendar color', 'status' => 'Status'],
            'program' => ['department_id' => 'Department', 'code' => 'Program code', 'name' => 'Program name', 'status' => 'Status'],
            'course' => ['department_id' => 'Department', 'course_code' => 'Subject code', 'title' => 'Subject title', 'units' => 'Units', 'status' => 'Status'],
            'section' => ['program_id' => 'Program', 'year_level' => 'Year level', 'section_code' => 'Section code', 'status' => 'Status'],
            'offering' => ['course_id' => 'Subject', 'program_id' => 'Program', 'section_id' => 'Section', 'school_year_id' => 'School year', 'semester_id' => 'Semester', 'teacher_id' => 'Assigned teacher', 'component_type' => 'Component', 'status' => 'Status', 'sync_section_students' => 'Synchronize section students'],
            'room' => ['room_code' => 'Room code', 'room_name' => 'Room name', 'building' => 'Building', 'floor' => 'Floor'],
            'device' => ['device_code' => 'Scanner code', 'name' => 'Scanner name', 'room_id' => 'Room'],
        };
        $lookup = ['department_id' => 'departments', 'program_id' => 'programs', 'section_id' => 'sections', 'course_id' => 'courses', 'school_year_id' => 'school_years', 'semester_id' => 'semesters', 'teacher_id' => 'teachers', 'room_id' => 'rooms', 'role_id' => 'roles'];
        $fields = [];
        foreach ($definitions as $key => $label) {
            $choices = [];
            if (isset($lookup[$key])) {
                foreach ($options[$lookup[$key]] ?? [] as $row) {
                    $choices[] = ['id' => (string) $row['id'], 'label' => trim(($row['code'] ?? '') . ' ' . ($row['name'] ?? ''))];
                }
            }
            if ($key === 'status') {
                $choices = [['id' => 'active', 'label' => 'Active'], ['id' => 'inactive', 'label' => 'Inactive']];
            }
            if ($key === 'component_type') {
                $choices = [['id' => 'LEC', 'label' => 'Lecture'], ['id' => 'LAB', 'label' => 'Laboratory']];
            }
            if ($entity === 'offering' && $key === 'status') {
                $choices = [['id' => 'active', 'label' => 'Active'], ['id' => 'completed', 'label' => 'Completed'], ['id' => 'cancelled', 'label' => 'Cancelled']];
            }
            if ($key === 'sync_section_students') {
                $choices = [['id' => '0', 'label' => 'Keep existing enrollments'], ['id' => '1', 'label' => 'Add current students from the section']];
            }
            if ($key === 'color_key') {
                $choices = array_map(static fn($color) => ['id' => $color, 'label' => ucfirst($color)], ['green', 'yellow', 'grey', 'blue', 'orange', 'red', 'maroon']);
            }
            if ($entity === 'user' && in_array($key, ['department_id', 'program_id', 'section_id'], true) || $entity === 'device' && $key === 'room_id' || $entity === 'course' && $key === 'department_id') {
                array_unshift($choices, ['id' => '0', 'label' => 'Not assigned']);
            }
            $fields[] = ['key' => $key, 'label' => $label, 'type' => $key === 'password' ? 'secret' : ($key === 'phone_number' ? 'phone' : (isset($lookup[$key]) || in_array($key, ['status', 'component_type', 'color_key', 'sync_section_students'], true) ? 'select' : 'text')), 'options' => $choices, 'required' => !in_array($key, ['description', 'middle_name', 'phone_number', 'department_id', 'program_id', 'section_id', 'building', 'floor', 'room_id', 'units', 'sync_section_students'], true) || $entity === 'offering' && in_array($key, ['program_id', 'section_id'], true)];
        }
        return $fields;
    }
    private function role(int $id, array $input, int $actor): array
    {
        $name = (new MobileData($this->database))->text($input, 'name', 80);
        $description = (new MobileData($this->database))->text($input, 'description', 255, false);
        $pdo = (new MobileData($this->database))->db();
        transaction_begin($pdo);
        try {
            if ($id) {
                $row = (new MobileData($this->database))->rows('SELECT * FROM roles WHERE id=? FOR UPDATE', [$id])[0] ?? throw new DomainException('Role unavailable.');
                if (in_array($row['name'], ['Administrator', 'Teacher', 'Student', 'Staff', 'Event Coordinator'], true) && $name !== $row['name']) {
                    throw new DomainException('Seeded role names must be preserved.');
                }
                database_query($pdo, 'UPDATE roles SET name=?,description=? WHERE id=?', [$name, $description, $id]);
            } else {
                database_query($pdo, 'INSERT INTO roles(name,description) VALUES(?,?)', [$name, $description]);
                $id = (int) mysqli_insert_id($pdo);
            }
            if (isset($input['permission_ids'])) {
                $ids = $input['permission_ids'] === [] ? [] : (new BulkDeletion($this->database))->ids($input['permission_ids']);
                if ($ids) {
                    $valid = (int) (new MobileData($this->database))->rows('SELECT COUNT(*) n FROM permissions WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids)[0]['n'];
                    if ($valid !== count($ids)) {
                        throw new DomainException('Choose existing permissions.');
                    }
                }
                database_query($pdo, 'DELETE FROM role_permissions WHERE role_id=?', [$id]);
                $insert_sql = 'INSERT INTO role_permissions(role_id,permission_id) VALUES(?,?)';
                foreach ($ids as $permission) {
                    $insert = database_query($pdo, $insert_sql, [$id, $permission]);
                }
            }
            transaction_commit($pdo);
        } catch (Throwable $e) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $e;
        }
        (new Audit($this->database))->log($actor, 'update_role', 'role', $id, $name);
        return ['id' => $id, 'message' => 'Role saved.'];
    }
    public function rfid(int $actor, array $input, bool $write): array
    {
        (new MobileData($this->database))->permission('manage_rfid');
        $action = (string) ($input['action'] ?? '');
        $token = (string) ($input['request_token'] ?? $input['token'] ?? '');
        if (!$write && ($input['mode'] ?? '') === 'history') {
            $q = mb_substr(trim((string) ($input['q'] ?? '')), 0, 100);
            $where = '(u.school_id LIKE ? OR CONCAT_WS(" ",u.first_name,u.last_name) LIKE ? OR c.uid LIKE ?)';
            $args = ['%' . $q . '%', '%' . $q . '%', '%' . $q . '%'];
            $base = ' FROM rfid_assignment_history h JOIN rfid_cards c ON c.id=h.rfid_card_id JOIN users u ON u.id=h.user_id WHERE ' . $where;
            $total = (int) (new MobileData($this->database))->rows('SELECT COUNT(*) n' . $base, $args)[0]['n'];
            $pages = max(1, (int) ceil($total / 25));
            $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
            return ['items' => (new MobileData($this->database))->rows('SELECT h.id,h.action,h.notes,h.created_at,c.uid,u.school_id,CONCAT_WS(" ",u.first_name,u.last_name) name' . $base . ' ORDER BY h.id DESC LIMIT 25 OFFSET ' . ($page - 1) * 25, $args), 'total' => $total, 'page' => $page, 'pages' => $pages];
        }
        if (!$write) {
            if ($token !== '') {
                return ['registration' => (new RfidRegistration($this->database))->status($token, $actor)];
            }
            $q = mb_substr((string) ($input['q'] ?? ''), 0, 100);
            return ['users' => strlen($q) >= 2 ? (new MobileData($this->database))->rows('SELECT id,school_id,CONCAT_WS(" ",first_name,last_name) name FROM users WHERE status="active" AND (school_id LIKE ? OR CONCAT_WS(" ",first_name,last_name) LIKE ?) ORDER BY last_name LIMIT 20', ['%' . $q . '%', '%' . $q . '%']) : [], 'devices' => (new MobileData($this->database))->rows('SELECT id,name,device_code,last_seen_at FROM devices WHERE status="active" ORDER BY name'), 'history' => (new MobileData($this->database))->rows('SELECT id,action,created_at,details FROM audit_logs WHERE entity_type="rfid_card" ORDER BY id DESC LIMIT 25')];
        }
        return match ($action) {
            'start' => ['registration' => (new RfidRegistration($this->database))->start((int) ($input['user_id'] ?? 0), (int) ($input['device_id'] ?? 0), $actor)],
            'complete' => ['registration' => (new RfidRegistration($this->database))->complete($token, $actor, !empty($input['allow_reassignment']))],
            'cancel' => $this->cancelRegistration($token, $actor),
            'manual' => $this->manualRfid($actor, $input),
            'unassign' => ['unassigned' => (new Rfid($this->database))->unassign((int) ($input['user_id'] ?? 0), $actor)],
            default => throw new DomainException('Choose a valid RFID action.'),
        };
    }
    private function manualRfid(int $actor, array $input): array
    {
        (new MobileData($this->database))->permission('manage_users');
        $id = (new MobileData($this->database))->integer($input, 'user_id', 0, 1, 2147483647);
        $uid = (new MobileData($this->database))->text($input, 'uid', 60);
        return ['message' => 'Card assigned.', 'uid' => (new Rfid($this->database))->assign($id, $uid, $actor)];
    }
    private function cancelRegistration(string $token, int $actor): array
    {
        (new RfidRegistration($this->database))->cancel($token, $actor);
        return ['message' => 'Registration cancelled.'];
    }
    public function enrollments(int $actor, array $input, bool $write): array
    {
        (new MobileData($this->database))->permission('manage_academic_structure');
        $offering = (int) ($input['offering_id'] ?? 0);
        if ($write) {
            (new AcademicManagement($this->database))->setEnrollment($offering, (int) ($input['student_id'] ?? 0), (string) ($input['status'] ?? ''), $actor);
            return ['message' => 'Subject enrollment updated.'];
        }
        return (new AcademicManagement($this->database))->enrollmentRoster($offering, (string) ($input['q'] ?? ''), max(1, (int) ($input['page'] ?? 1))) + ['subject' => (new AcademicManagement($this->database))->find('offering', $offering)];
    }
    public function terms(int $actor, array $input, bool $write): array
    {
        if (!permission_can_manage_campus_calendar($this->database)) {
            throw new RequestFailure(403, 'forbidden', 'Campus calendar management requires calendar and attendance-policy permissions.');
        }
        $year = (int) ($input['school_year_id'] ?? 0);
        if ($write) {
            $starts = (string) ($input['starts_on'] ?? '');
            $ends = (string) ($input['ends_on'] ?? '');
            $this->validDate($starts);
            $this->validDate($ends);
            if ($year < 1 || $ends < $starts) {
                throw new DomainException('Select a valid school year range.');
            }
            $terms = $input['terms'] ?? [];
            if (!is_array($terms) || count($terms) !== 3) {
                throw new DomainException('Provide all three academic terms.');
            }
            $names = ['First Semester', 'Second Semester', 'Summer Class'];
            $previous = null;
            foreach ($terms as $index => &$term) {
                $a = (string) ($term['starts_on'] ?? '');
                $b = (string) ($term['ends_on'] ?? '');
                $this->validDate($a);
                $this->validDate($b);
                if ($a > $b || $a < $starts || $b > $ends || $previous !== null && $a <= $previous || !in_array($term['status'] ?? '', ['upcoming', 'active', 'closed'], true)) {
                    throw new DomainException('Keep terms chronological, non-overlapping and inside the school year.');
                }
                $term['name'] = $names[$index];
                $previous = $b;
            }
            unset($term);
            $pdo = (new MobileData($this->database))->db();
            transaction_begin($pdo);
            try {
                if (!(new MobileData($this->database))->rows('SELECT id FROM school_years WHERE id=? FOR UPDATE', [$year])) {
                    throw new DomainException('School year unavailable.');
                }
                database_query($pdo, 'UPDATE school_years SET starts_on=?,ends_on=? WHERE id=?', [$starts, $ends, $year]);
                $upsert_sql = 'INSERT INTO semesters(school_year_id,name,starts_on,ends_on,status) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE starts_on=VALUES(starts_on),ends_on=VALUES(ends_on),status=VALUES(status)';
                foreach ($terms as $term) {
                    $upsert = database_query($pdo, $upsert_sql, [$year, $term['name'], $term['starts_on'], $term['ends_on'], $term['status']]);
                }
                transaction_commit($pdo);
            } catch (Throwable $e) {
                if (transaction_active($pdo)) {
                    transaction_rollback($pdo);
                }
                throw $e;
            }
            (new Audit($this->database))->log($actor, 'update_academic_calendar', 'school_year', $year, "{$starts} to {$ends}");
        }
        $years = (new MobileData($this->database))->rows('SELECT id,name,starts_on,ends_on FROM school_years ORDER BY starts_on DESC');
        $year = $year ?: (int) ($years[0]['id'] ?? 0);
        return ['years' => $years, 'year' => (new MobileData($this->database))->rows('SELECT id,name,starts_on,ends_on FROM school_years WHERE id=?', [$year])[0] ?? null, 'terms' => (new MobileData($this->database))->rows('SELECT id,name,starts_on,ends_on,status FROM semesters WHERE school_year_id=? ORDER BY starts_on', [$year])];
    }
    private function validDate(string $value): void
    {
        $date = date_create_immutable_from_format('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new DomainException('Choose valid dates.');
        }
    }
    public function audit(array $input): array
    {
        (new MobileData($this->database))->permission('view_audit_logs');
        return ($input['mode'] ?? '') === 'options' ? (new AuditTrail($this->database))->workspace($input) : (isset($input['id']) ? (new AuditTrail($this->database))->detail((int) $input['id']) : (new AuditTrail($this->database))->listing($input));
    }
    public function bulk(int $actor, array $input, bool $write): array
    {
        if (!$write) {
            throw new DomainException('Select records to inspect their deletion dependencies.');
        }
        $type = (string) ($input['type'] ?? '');
        $ids = (new BulkDeletion($this->database))->ids($input['ids'] ?? []);
        return ($input['action'] ?? 'inspect') === 'delete' ? (new BulkDeletion($this->database))->delete($type, $ids, $actor) : (new BulkDeletion($this->database))->inspect($type, $ids, $actor);
    }
    public function policies(int $actor, array $input, bool $write): array
    {
        $mode = (string) ($input['mode'] ?? 'attendance');
        if ($mode === 'grading') {
            (new MobileData($this->database))->permission('manage_grading_settings');
            if ($write) {
                (new Grade($this->database))->updateSettings($input, $actor);
            }
            return ['settings' => (new Grade($this->database))->settings()];
        }
        if ($mode === 'holidays') {
            if (!permission_can_manage_campus_calendar($this->database)) {
                throw new RequestFailure(403, 'forbidden', 'Campus calendar management requires both calendar and attendance-policy permissions.');
            }
            if ($write) {
                (new PhilippineHoliday($this->database))->save($input, $actor);
            }
            return (new PhilippineHoliday($this->database))->calendar((int) ($input['year'] ?? date('Y')));
        }
        (new MobileData($this->database))->permission('manage_attendance_policies');
        if ($write) {
            if ($mode === 'days-off') {
                if (!permission_can_manage_campus_calendar($this->database)) {
                    throw new RequestFailure(403, 'forbidden', 'Campus calendar management requires both permissions.');
                }
                (new AcademicCalendar($this->database))->setDaysOff((int) ($input['department_id'] ?? 0), $input['days_off'] ?? [], $actor);
            } else {
                (new Attendance($this->database))->updateSettings((new MobileData($this->database))->integer($input, 'early_check_in_minutes', 10, 0, 1440), (new MobileData($this->database))->integer($input, 'grace_period_minutes', 0, 0, 1440), (new MobileData($this->database))->integer($input, 'absent_after_minutes', 30, 1, 1440), (new MobileData($this->database))->integer($input, 'tardies_per_absence', 2, 1, 100), $actor);
            }
        }
        return ['settings' => (new MobileData($this->database))->rows('SELECT * FROM attendance_settings WHERE id=1')[0], 'departments' => (new MobileData($this->database))->rows('SELECT id,name FROM departments ORDER BY name'), 'days_off' => (new AcademicCalendar($this->database))->policies()];
    }
    public function compliance(int $actor, array $input, bool $write): array
    {
        $mode = (string) ($input['mode'] ?? 'list');
        $teacher = ($input['workspace'] ?? '') === 'teacher' || !auth_uses_admin_area($this->database);
        if (($input['workspace'] ?? '') === 'teacher' && !auth_has_role($this->database, 'Teacher')) {
            throw new RequestFailure(403, 'forbidden', 'Assigned-class workspace requires the Teacher role.');
        }
        if (in_array($mode, ['classes', 'events'], true)) {
            (new MobileData($this->database))->permission('manage_reports');
            if ($teacher) {
                throw new RequestFailure(403, 'forbidden', 'Campus reports are not available in the assigned-class workspace.');
            }
            $q = mb_substr(trim((string) ($input['q'] ?? '')), 0, 100);
            $sql = $mode === 'classes' ? 'SELECT c.course_code,s.name section_name,a.status,COUNT(*) total FROM attendance_records a JOIN class_offerings o ON o.id=a.class_offering_id JOIN courses c ON c.id=o.course_id JOIN sections s ON s.id=o.section_id WHERE CONCAT_WS(" ",c.course_code,s.name) LIKE ? GROUP BY c.course_code,s.name,a.status' : 'SELECT e.title,e.event_date,a.status,COUNT(*) total FROM event_attendance a JOIN events e ON e.id=a.event_id WHERE e.title LIKE ? GROUP BY e.id,e.title,e.event_date,a.status';
            $params = ['%' . $q . '%'];
            $total = (int) (new MobileData($this->database))->rows('SELECT COUNT(*) n FROM (' . $sql . ') report_rows', $params)[0]['n'];
            $pages = max(1, (int) ceil($total / 25));
            $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
            return ['items' => (new MobileData($this->database))->rows($sql . ($mode === 'classes' ? ' ORDER BY c.course_code,s.name,a.status' : ' ORDER BY e.event_date DESC,e.title,a.status') . ' LIMIT 25 OFFSET ' . ($page - 1) * 25, $params), 'total' => $total, 'page' => $page, 'pages' => $pages];
        }
        (new MobileData($this->database))->permission(...AUTH_STUDENT_COMPLIANCE_PERMISSIONS);
        if (!$write && $teacher && in_array($mode, ['subjects', 'students', 'student'], true)) {
            require_once __DIR__ . '/class.mobile-compliance.php';
            return (new MobileCompliance($this->database))->read($actor, $input);
        }
        if ($write) {
            (new MobileData($this->database))->permission('manage_compliance');
            return ['id' => (new Violation($this->database))->issue($input, $actor)];
        }
        if ($mode === 'catalog') {
            return ['violations' => (new Violation($this->database))->catalog(), 'today' => date('Y-m-d')];
        }
        if ($mode === 'options') {
            return ['sections' => $teacher ? (new MobileData($this->database))->rows('SELECT DISTINCT s.id,s.name,s.program_id FROM sections s JOIN class_offerings o ON o.section_id=s.id JOIN teacher_assignments t ON t.class_offering_id=o.id WHERE t.teacher_id=? AND s.status="active" ORDER BY s.name', [$actor]) : (new MobileData($this->database))->rows('SELECT id,name,program_id FROM sections WHERE status="active" ORDER BY name'), 'programs' => $teacher ? [] : (new MobileData($this->database))->rows('SELECT id,CONCAT(code," - ",name) name FROM programs WHERE status="active" ORDER BY code'), 'can_export' => auth_can($this->database, 'manage_reports'), 'campus_reports' => !$teacher && auth_can($this->database, 'manage_reports')];
        }
        $q = mb_substr(trim((string) ($input['q'] ?? '')), 0, 100);
        $section = (int) ($input['section_id'] ?? 0) ?: null;
        $program = (int) ($input['program_id'] ?? 0) ?: null;
        if ($mode === 'export') {
            (new MobileData($this->database))->permission('manage_reports');
        }
        if ($teacher) {
            $total = (new Compliance($this->database))->countForTeacher($actor, $section, $q);
            if ($mode === 'export') {
                return ['_export' => ['scope' => 'assigned', 'actor' => $actor, 'section' => $section, 'query' => $q, 'total' => $total]];
            }
            $pages = max(1, (int) ceil($total / 25));
            $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
            return ['items' => (new Compliance($this->database))->forTeacher($actor, $section, $q, 25, ($page - 1) * 25), 'total' => $total, 'page' => $page, 'pages' => $pages, 'scope' => 'assigned'];
        }
        if ($mode === 'export') {
            return ['_export' => ['scope' => 'campus', 'section' => $section, 'program' => $program, 'query' => $q]];
        }
        $total = (new Compliance($this->database))->count($section, $program, $q);
        $pages = max(1, (int) ceil($total / 25));
        $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
        return ['items' => (new Compliance($this->database))->all($section, $program, $q, 25, ($page - 1) * 25), 'total' => $total, 'page' => $page, 'pages' => $pages, 'scope' => 'campus'];
    }
}
