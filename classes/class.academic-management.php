<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/class.deletion-conflict.php';
require_once __DIR__ . '/class.shared-grade.php';
require_once __DIR__ . '/class.attendance-alert.php';
require_once __DIR__ . '/class.academic-calendar.php';
const ACADEMIC_MANAGEMENT_ENTITIES = ['department', 'program', 'course', 'section', 'offering'];
final class AcademicManagement
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function editor(string $entity, int $id = 0): array
    {
        $this->assertEntity($entity);
        $pdo = database_open($this->database);
        $record = $id > 0 ? $this->find($entity, $id) : $this->blank($entity);
        if (!$record) {
            throw new DomainException('The selected record could not be found.');
        }
        $options = match ($entity) {
            'program', 'course' => ['departments' => $this->rows($pdo, 'SELECT id, code, name FROM departments WHERE status = "active" OR id = ' . (int) ($record['department_id'] ?? 0) . ' ORDER BY code')],
            'section' => ['programs' => $this->rows($pdo, 'SELECT id, code, name FROM programs WHERE status = "active" OR id = ' . (int) ($record['program_id'] ?? 0) . ' ORDER BY code')],
            'offering' => ['courses' => $this->rows($pdo, 'SELECT id, course_code code, title name FROM courses WHERE status = "active" OR id = ' . (int) ($record['course_id'] ?? 0) . ' ORDER BY course_code'), 'programs' => $this->rows($pdo, 'SELECT id, code, name FROM programs WHERE status = "active" ORDER BY code'), 'sections' => $this->rows($pdo, 'SELECT id, program_id, year_level, section_code, name FROM sections WHERE status = "active" OR id = ' . (int) ($record['section_id'] ?? 0) . ' ORDER BY name'), 'school_years' => $this->rows($pdo, 'SELECT id, name FROM school_years ORDER BY starts_on DESC'), 'semesters' => $this->rows($pdo, 'SELECT id, school_year_id, name FROM semesters ORDER BY starts_on DESC'), 'rooms' => $this->rows($pdo, 'SELECT id, room_code code, room_name name FROM rooms WHERE status = "active" OR id = ' . (int) ($record['room_id'] ?? 0) . ' ORDER BY room_code')],
            default => [],
        };
        return ['entity' => $entity, 'record' => $record, 'options' => $options];
    }
    public function save(string $entity, array $data, int $actorId): array
    {
        $this->assertEntity($entity);
        return match ($entity) {
            'department' => $this->saveDepartment($data, $actorId),
            'program' => $this->saveProgram($data, $actorId),
            'course' => $this->saveCourse($data, $actorId),
            'section' => $this->saveSection($data, $actorId),
            'offering' => $this->saveOffering($data, $actorId),
        };
    }
    public function createOffering(array $data, int $actorId): array
    {
        $courseId = (int) ($data['course_id'] ?? 0);
        $programId = (int) ($data['offering_program_id'] ?? $data['program_id'] ?? 0);
        $sectionId = (int) ($data['section_id'] ?? 0);
        $schoolYearId = (int) ($data['offering_school_year_id'] ?? $data['school_year_id'] ?? 0);
        $semesterId = (int) ($data['semester_id'] ?? 0);
        $teacherId = (int) ($data['teacher_id'] ?? 0);
        $componentType = strtoupper(trim((string) ($data['component_type'] ?? 'LEC')));
        $this->validateOfferingReferences($courseId, $programId, $sectionId, $schoolYearId, $semesterId, $teacherId, $componentType);
        $pdo = database_open($this->database);
        $existing_sql = 'SELECT id,status FROM class_offerings WHERE course_id=:course AND section_id=:section AND semester_id=:semester AND component_type=:component LIMIT 1';
        $existing = database_query($pdo, $existing_sql, ['course' => $courseId, 'section' => $sectionId, 'semester' => $semesterId, 'component' => $componentType]);
        $existingOffering = mysqli_fetch_assoc($existing) ?? false;
        $offeringId = (int) ($existingOffering['id'] ?? 0);
        if ($offeringId > 0) {
            throw new DomainException('That component already exists for this course, section, and semester. Edit the existing offering to change its meetings.');
        }
        $schedules = $this->validatedSchedules($data, $sectionId, $semesterId, $teacherId, $offeringId);
        $created = $offeringId < 1;
        transaction_begin($pdo);
        try {
            if ($created) {
                database_query($pdo, 'INSERT INTO class_offerings (course_id,section_id,semester_id,component_type,room_id) VALUES (:course,:section,:semester,:component,:room)', ['course' => $courseId, 'section' => $sectionId, 'semester' => $semesterId, 'component' => $componentType, 'room' => $schedules[0]['room_id']]);
                $offeringId = (int) mysqli_insert_id($pdo);
                database_query($pdo, 'INSERT INTO teacher_assignments (class_offering_id,teacher_id) VALUES (:offering,:teacher)', ['offering' => $offeringId, 'teacher' => $teacherId]);
                database_query($pdo, 'INSERT INTO class_enrollments (class_offering_id,student_id)
                               SELECT :offering,users.id FROM users
                               WHERE users.section_id=:section AND users.status="active"
                                 AND EXISTS(SELECT 1 FROM user_roles WHERE user_roles.user_id=users.id AND user_roles.role_id=3)', ['offering' => $offeringId, 'section' => $sectionId]);
            }
            $inserted = $this->insertSchedules($pdo, $offeringId, $schedules);
            (new Audit($this->database))->log($actorId, $created ? 'create_class_offering' : 'add_class_schedules', 'class_offering', $offeringId, json_encode(['schedule_count' => $inserted], JSON_THROW_ON_ERROR));
            transaction_commit($pdo);
        } catch (Throwable $exception) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            if ($exception instanceof mysqli_sql_exception) {
                $this->duplicate($exception, 'That course, section, semester, and component already exists. Refresh the component choices.');
            }
            throw $exception;
        }
        return ['record' => $this->find('offering', $offeringId) ?? throw new DomainException('Unable to reload the offering.'), 'created' => $created, 'schedule_count' => $inserted];
    }
    public function componentAvailability(int $course, int $section, int $semester, int $exclude = 0): array
    {
        if (min($course, $section, $semester) < 1) {
            throw new DomainException('Choose a course, section, and semester first.');
        }
        $q_sql = 'SELECT id,component_type,status FROM class_offerings WHERE course_id=? AND section_id=? AND semester_id=? AND id<>? ORDER BY component_type';
        $q = database_query(database_open($this->database), $q_sql, [$course, $section, $semester, $exclude]);
        return ['components' => array_map(static fn($r) => ['id' => (int) $r['id'], 'component' => $r['component_type'], 'status' => $r['status'], 'url' => url('/admin/?page=academics&manage=offering&entity_id=' . (int) $r['id'])], mysqli_fetch_all($q, MYSQLI_ASSOC))];
    }
    public function delete(string $entity, int $id, int $actorId): array
    {
        $this->assertEntity($entity);
        $record = $this->find($entity, $id);
        if (!$record) {
            throw new DomainException('The selected record could not be found.');
        }
        $pdo = database_open($this->database);
        (new DeletionConflict($this->database))->assertClear($entity, $id);
        $table = match ($entity) {
            'department' => 'departments',
            'program' => 'programs',
            'course' => 'courses',
            'section' => 'sections',
            'offering' => 'class_offerings',
        };
        $label = match ($entity) {
            'department', 'program' => $record['code'] . ' — ' . $record['name'],
            'course' => $record['course_code'] . ' — ' . $record['title'],
            'section' => $record['name'],
            'offering' => $record['course_code'] . ' — ' . $record['program_code'] . ' ' . $record['section_name'],
        };
        try {
            database_query($pdo, "DELETE FROM {$table} WHERE id = :id", ['id' => $id]);
        } catch (mysqli_sql_exception $exception) {
            if ((int) ($exception->getCode() ?? 0) === 1451) {
                (new DeletionConflict($this->database))->assertClear($entity, $id);
                throw new DomainException('This record was linked elsewhere while deletion was in progress. Refresh and try again.');
            }
            throw $exception;
        }
        (new Audit($this->database))->log($actorId, 'delete_' . ($entity === 'offering' ? 'class_offering' : $entity), $entity === 'offering' ? 'class_offering' : $entity, $id, $label);
        return ['id' => $id, 'label' => $label];
    }
    public function enrollmentRoster(int $offeringId, string $query = '', int $page = 1): array
    {
        $this->requireExisting('class_offerings', $offeringId);
        $query = mb_substr(trim($query), 0, 100);
        $page = max(1, $page);
        $perPage = 20;
        $params = ['offering' => $offeringId];
        $where = 'class_enrollments.class_offering_id = :offering';
        if ($query !== '') {
            $where .= ' AND (users.school_id LIKE :school OR users.first_name LIKE :first OR users.last_name LIKE :last OR CONCAT_WS(" ",users.first_name,users.middle_name,users.last_name) LIKE :full)';
            $prefix = $query . '%';
            $params += ['school' => $prefix, 'first' => $prefix, 'last' => $prefix, 'full' => $prefix];
        }
        $pdo = database_open($this->database);
        $count_sql = 'SELECT COUNT(*) FROM class_enrollments JOIN users ON users.id=class_enrollments.student_id WHERE ' . $where;
        $count = database_query($pdo, $count_sql, $params);
        $total = (int) mysqli_fetch_column($count, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $statement_sql = 'SELECT class_enrollments.student_id, class_enrollments.status, users.school_id, CONCAT_WS(" ",users.first_name,users.middle_name,users.last_name) student_name FROM class_enrollments JOIN users ON users.id=class_enrollments.student_id WHERE ' . $where . ' ORDER BY users.last_name,users.first_name LIMIT ' . $perPage . ' OFFSET ' . $offset;
        $statement = database_query($pdo, $statement_sql, $params);
        return ['students' => mysqli_fetch_all($statement, MYSQLI_ASSOC), 'pagination' => ['page' => $page, 'pages' => $pages, 'total' => $total, 'from' => $total ? $offset + 1 : 0, 'to' => min($offset + $perPage, $total)]];
    }
    public function setEnrollment(int $offeringId, int $studentId, string $status, int $actorId): void
    {
        if (!in_array($status, ['enrolled', 'dropped', 'completed'], true)) {
            throw new DomainException('Select a valid enrollment status.');
        }
        $this->requireExisting('class_offerings', $offeringId);
        $student_sql = 'SELECT 1 FROM users WHERE id=:id AND status="active" AND EXISTS(SELECT 1 FROM user_roles WHERE user_id=users.id AND role_id=3)';
        $student = database_query(database_open($this->database), $student_sql, ['id' => $studentId]);
        if (!mysqli_fetch_column($student, 0)) {
            throw new DomainException('Select an active student.');
        }
        $pdo = database_open($this->database);
        $owns = !transaction_active($pdo);
        if ($owns) {
            transaction_begin($pdo);
        }
        try {
            (new SharedGrade($this->database))->lock($offeringId);
            (new AttendanceAlert($this->database))->trackEnrollment($pdo, $offeringId, $studentId);
            if ($status === 'dropped') {
                $s = (new SharedGrade($this->database))->subject($offeringId);
                $q_sql = 'UPDATE class_enrollments e JOIN class_offerings o ON o.id=e.class_offering_id SET e.status="dropped" WHERE e.student_id=? AND o.course_id=? AND o.section_id=? AND o.semester_id=?';
                $q = database_query($pdo, $q_sql, [$studentId, $s['course_id'], $s['section_id'], $s['semester_id']]);
            } else {
                database_query($pdo, 'INSERT INTO class_enrollments (class_offering_id,student_id,status) VALUES (:offering,:student,:status) ON DUPLICATE KEY UPDATE status=VALUES(status)', ['offering' => $offeringId, 'student' => $studentId, 'status' => $status]);
            }
            (new AttendanceAlert($this->database))->trackEnrollment($pdo, $offeringId, $studentId);
            (new Audit($this->database))->log($actorId, 'update_class_enrollment', 'class_offering', $offeringId, "Student {$studentId}: {$status}" . ($status === 'dropped' ? ' (whole subject)' : ''));
            if ($owns) {
                transaction_commit($pdo);
            }
        } catch (Throwable $e) {
            if ($owns && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $e;
        }
    }
    public function find(string $entity, int $id): ?array
    {
        $this->assertEntity($entity);
        $pdo = database_open($this->database);
        $sql = match ($entity) {
            'department' => 'SELECT * FROM departments WHERE id = :id',
            'program' => 'SELECT programs.*, departments.code department_code, departments.name department_name FROM programs JOIN departments ON departments.id = programs.department_id WHERE programs.id = :id',
            'course' => 'SELECT courses.*, departments.code department_code, departments.name department_name FROM courses LEFT JOIN departments ON departments.id = courses.department_id WHERE courses.id = :id',
            'section' => 'SELECT sections.*, programs.code program_code, programs.name program_name FROM sections JOIN programs ON programs.id = sections.program_id WHERE sections.id = :id',
            'offering' => 'SELECT class_offerings.*, sections.program_id, sections.name section_name, programs.code program_code, programs.name program_name,
                    semesters.school_year_id, courses.course_code, courses.title course_title,
                    rooms.room_code, rooms.room_name,
                    assignments.teacher_id, CONCAT(users.first_name, " ", users.last_name) teacher_name, users.school_id teacher_school_id
                FROM class_offerings
                JOIN courses ON courses.id = class_offerings.course_id
                JOIN sections ON sections.id = class_offerings.section_id
                JOIN programs ON programs.id = sections.program_id
                JOIN semesters ON semesters.id = class_offerings.semester_id
                LEFT JOIN rooms ON rooms.id = class_offerings.room_id
                LEFT JOIN teacher_assignments assignments ON assignments.class_offering_id = class_offerings.id
                LEFT JOIN users ON users.id = assignments.teacher_id
                WHERE class_offerings.id = :id ORDER BY assignments.id LIMIT 1',
        };
        $statement_sql = $sql;
        $statement = database_query($pdo, $statement_sql, ['id' => $id]);
        $record = mysqli_fetch_assoc($statement) ?? false ?: null;
        if ($record && $entity === 'offering') {
            $schedules_sql = 'SELECT id,room_id,day_of_week,start_time,end_time FROM class_schedules WHERE class_offering_id=:id ORDER BY FIELD(day_of_week,"Monday","Tuesday","Wednesday","Thursday","Friday","Saturday","Sunday"),start_time,id';
            $schedules = database_query($pdo, $schedules_sql, ['id' => $id]);
            $record['schedules'] = mysqli_fetch_all($schedules, MYSQLI_ASSOC);
        }
        return $record;
    }
    private function saveDepartment(array $data, int $actorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        $name = normalize_title_case($data['name'] ?? '');
        $color = (string) ($data['color_key'] ?? 'grey');
        $status = $this->status($data);
        if ($code === '' || $name === '') {
            throw new DomainException('Enter a department code and name.');
        }
        $this->length('Department code', $code, 30);
        $this->length('Department name', $name, 150);
        if (!in_array($color, ['green', 'yellow', 'grey', 'blue', 'orange', 'red', 'maroon'], true)) {
            throw new DomainException('Select a valid department color.');
        }
        $pdo = database_open($this->database);
        try {
            if ($id > 0) {
                $this->requireExisting('departments', $id);
                database_query($pdo, 'UPDATE departments SET code=:code,name=:name,color_key=:color,status=:status WHERE id=:id', compact('code', 'name', 'color', 'status', 'id'));
            } else {
                database_query($pdo, 'INSERT INTO departments (code,name,color_key,status) VALUES (:code,:name,:color,:status)', compact('code', 'name', 'color', 'status'));
                $id = (int) mysqli_insert_id($pdo);
            }
        } catch (mysqli_sql_exception $exception) {
            $this->duplicate($exception, 'That department code is already in use.');
        }
        (new Audit($this->database))->log($actorId, $data['id'] ?? 0 ? 'update_department' : 'create_department', 'department', $id, $code);
        return $this->find('department', $id) ?? throw new DomainException('Unable to reload the department.');
    }
    private function saveProgram(array $data, int $actorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $departmentId = (int) ($data['department_id'] ?? 0);
        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        $name = normalize_title_case($data['name'] ?? '');
        $status = $this->status($data);
        if ($departmentId < 1 || $code === '' || $name === '') {
            throw new DomainException('Select a department and enter the program code and name.');
        }
        $this->requireActive('departments', $departmentId, 'Select an active department.');
        $this->length('Program code', $code, 30);
        $this->length('Program name', $name, 150);
        $pdo = database_open($this->database);
        try {
            if ($id > 0) {
                $this->requireExisting('programs', $id);
                database_query($pdo, 'UPDATE programs SET department_id=:department,code=:code,name=:name,status=:status WHERE id=:id', ['department' => $departmentId, 'code' => $code, 'name' => $name, 'status' => $status, 'id' => $id]);
            } else {
                database_query($pdo, 'INSERT INTO programs (department_id,code,name,status) VALUES (:department,:code,:name,:status)', ['department' => $departmentId, 'code' => $code, 'name' => $name, 'status' => $status]);
                $id = (int) mysqli_insert_id($pdo);
            }
        } catch (mysqli_sql_exception $exception) {
            $this->duplicate($exception, 'That program code is already in use.');
        }
        (new Audit($this->database))->log($actorId, $data['id'] ?? 0 ? 'update_program' : 'create_program', 'program', $id, $code);
        return $this->find('program', $id) ?? throw new DomainException('Unable to reload the program.');
    }
    private function saveCourse(array $data, int $actorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $departmentId = (int) ($data['department_id'] ?? 0) ?: null;
        $code = strtoupper(trim((string) ($data['course_code'] ?? '')));
        $title = normalize_title_case($data['title'] ?? '');
        $units = (float) ($data['units'] ?? 0);
        $status = $this->status($data);
        if ($id < 1 || $code === '' || $title === '' || $units < 0.5 || $units > 9) {
            throw new DomainException('Enter valid course details and units.');
        }
        if ($departmentId) {
            $this->requireActive('departments', $departmentId, 'Select an active department.');
        }
        $this->length('Course code', $code, 30);
        $this->length('Course title', $title, 150);
        $this->requireExisting('courses', $id);
        try {
            database_query(database_open($this->database), 'UPDATE courses SET department_id=:department,course_code=:code,title=:title,units=:units,status=:status WHERE id=:id', ['department' => $departmentId, 'code' => $code, 'title' => $title, 'units' => $units, 'status' => $status, 'id' => $id]);
        } catch (mysqli_sql_exception $exception) {
            $this->duplicate($exception, 'That course code is already in use.');
        }
        (new Audit($this->database))->log($actorId, 'update_course', 'course', $id, $code);
        return $this->find('course', $id) ?? throw new DomainException('Unable to reload the course.');
    }
    private function saveSection(array $data, int $actorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $programId = (int) ($data['program_id'] ?? 0);
        $year = (int) ($data['year_level'] ?? 0);
        $code = strtoupper(trim((string) ($data['section_code'] ?? '')));
        $status = $this->status($data);
        if ($id < 1 || $programId < 1 || $year < 1 || $year > 4 || !preg_match('/^[A-Z][A-Z0-9]{0,9}$/', $code)) {
            throw new DomainException('Select a program and year, then enter a valid section code.');
        }
        $this->requireActive('programs', $programId, 'Select an active program.');
        $this->requireExisting('sections', $id);
        $statement_sql = 'SELECT code FROM programs WHERE id=:id';
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $programId]);
        $name = (string) mysqli_fetch_column($statement, 0) . ' ' . $year . $code;
        try {
            database_query(database_open($this->database), 'UPDATE sections SET program_id=:program,name=:name,year_level=:year,section_code=:code,status=:status WHERE id=:id', ['program' => $programId, 'name' => $name, 'year' => $year, 'code' => $code, 'status' => $status, 'id' => $id]);
        } catch (mysqli_sql_exception $exception) {
            $this->duplicate($exception, 'That year and section already exists in the selected program.');
        }
        (new Audit($this->database))->log($actorId, 'update_section', 'section', $id, $name);
        return $this->find('section', $id) ?? throw new DomainException('Unable to reload the section.');
    }
    private function saveOffering(array $data, int $actorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $courseId = (int) ($data['course_id'] ?? 0);
        $programId = (int) ($data['program_id'] ?? 0);
        $sectionId = (int) ($data['section_id'] ?? 0);
        $schoolYearId = (int) ($data['school_year_id'] ?? 0);
        $semesterId = (int) ($data['semester_id'] ?? 0);
        $teacherId = (int) ($data['teacher_id'] ?? 0);
        $status = (string) ($data['status'] ?? 'active');
        $componentType = strtoupper((string) ($data['component_type'] ?? 'LEC'));
        if ($id < 1 || min($courseId, $programId, $sectionId, $schoolYearId, $semesterId, $teacherId) < 1) {
            throw new DomainException('Complete all required offering fields.');
        }
        if (!in_array($status, ['active', 'completed', 'cancelled'], true)) {
            throw new DomainException('Select a valid offering status.');
        }
        $pdo = database_open($this->database);
        $this->requireExisting('class_offerings', $id);
        $this->validateOfferingReferences($courseId, $programId, $sectionId, $schoolYearId, $semesterId, $teacherId, $componentType);
        $schedules = $this->validatedSchedules($data, $sectionId, $semesterId, $teacherId, $id);
        $owns = !transaction_active($pdo);
        if ($owns) {
            transaction_begin($pdo);
        }
        try {
            (new SharedGrade($this->database))->lock($id);
            $current = $this->find('offering', $id);
            if ((int) $current['course_id'] !== $courseId || (int) $current['section_id'] !== $sectionId || (int) $current['semester_id'] !== $semesterId) {
                $linked_sql = 'SELECT 1 FROM grades g JOIN class_offerings o ON o.id=g.class_offering_id JOIN class_offerings r ON ' . (new SharedGrade($this->database))->same('o', 'r') . ' WHERE r.id=? LIMIT 1';
                $linked = database_query($pdo, $linked_sql, [$id]);
                if (mysqli_fetch_column($linked, 0)) {
                    throw new DomainException('This subject has shared grades. Keep its course, section, and semester unchanged; create a new offering for a different subject group.');
                }
            }
            database_query($pdo, 'UPDATE class_offerings SET course_id=:course,section_id=:section,semester_id=:semester,component_type=:component,room_id=:room,status=:status WHERE id=:id', ['course' => $courseId, 'section' => $sectionId, 'semester' => $semesterId, 'component' => $componentType, 'room' => $schedules[0]['room_id'], 'status' => $status, 'id' => $id]);
            database_query($pdo, 'DELETE FROM teacher_assignments WHERE class_offering_id=:id', ['id' => $id]);
            database_query($pdo, 'INSERT INTO teacher_assignments (class_offering_id,teacher_id) VALUES (:id,:teacher)', ['id' => $id, 'teacher' => $teacherId]);
            database_query($pdo, 'DELETE FROM class_schedules WHERE class_offering_id=:id', ['id' => $id]);
            $this->insertSchedules($pdo, $id, $schedules);
            if (isset($data['sync_section_students'])) {
                database_query($pdo, 'INSERT INTO class_enrollments (class_offering_id,student_id,status) SELECT :offering,users.id,"enrolled" FROM users WHERE users.section_id=:section AND users.status="active" AND EXISTS(SELECT 1 FROM user_roles WHERE user_roles.user_id=users.id AND user_roles.role_id=3) ON DUPLICATE KEY UPDATE status=IF(class_enrollments.status="dropped",class_enrollments.status,"enrolled")', ['offering' => $id, 'section' => $sectionId]);
            }
            (new Audit($this->database))->log($actorId, 'update_class_offering', 'class_offering', $id, json_encode(['course' => $courseId, 'section' => $sectionId, 'teacher' => $teacherId], JSON_THROW_ON_ERROR));
            if ($owns) {
                transaction_commit($pdo);
            }
        } catch (mysqli_sql_exception $exception) {
            if ($owns && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            $this->duplicate($exception, 'That course, section, semester, and component offering already exists.');
        } catch (Throwable $exception) {
            if ($owns && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $exception;
        }
        return $this->find('offering', $id) ?? throw new DomainException('Unable to reload the offering.');
    }
    private function validateOfferingReferences(int $courseId, int $programId, int $sectionId, int $schoolYearId, int $semesterId, int $teacherId, string $componentType): void
    {
        if (min($courseId, $programId, $sectionId, $schoolYearId, $semesterId, $teacherId) < 1) {
            throw new DomainException('Complete all required offering fields.');
        }
        if (!in_array($componentType, ['LEC', 'LAB'], true)) {
            throw new DomainException('Select Lecture or Laboratory as the class component.');
        }
        $pdo = database_open($this->database);
        $this->requireActive('courses', $courseId, 'Select an active course.');
        $link_sql = 'SELECT 1 FROM sections WHERE id=:section AND program_id=:program';
        $link = database_query($pdo, $link_sql, ['section' => $sectionId, 'program' => $programId]);
        if (!mysqli_fetch_column($link, 0)) {
            throw new DomainException('The selected section does not belong to that program.');
        }
        $term_sql = 'SELECT 1 FROM semesters WHERE id=:semester AND school_year_id=:year';
        $term = database_query($pdo, $term_sql, ['semester' => $semesterId, 'year' => $schoolYearId]);
        if (!mysqli_fetch_column($term, 0)) {
            throw new DomainException('The selected semester does not belong to that school year.');
        }
        $teacher_sql = 'SELECT 1 FROM users WHERE id=:id AND status="active" AND EXISTS(SELECT 1 FROM user_roles WHERE user_id=users.id AND role_id=2)';
        $teacher = database_query($pdo, $teacher_sql, ['id' => $teacherId]);
        if (!mysqli_fetch_column($teacher, 0)) {
            throw new DomainException('Select an active teacher.');
        }
    }
    private function validatedSchedules(array $data, int $sectionId, int $semesterId, int $teacherId, int $excludeOfferingId = 0): array
    {
        $raw = $data['schedules'] ?? null;
        if (!is_array($raw)) {
            $raw = [['room_id' => $data['room_id'] ?? '', 'day_of_week' => $data['day_of_week'] ?? '', 'start_time' => $data['start_time'] ?? '', 'end_time' => $data['end_time'] ?? '']];
        }
        if (!$raw || count($raw) > 14) {
            throw new DomainException('Add between 1 and 14 meeting schedules.');
        }
        $schedules = [];
        foreach (array_values($raw) as $index => $row) {
            if (!is_array($row)) {
                throw new DomainException('Enter valid meeting schedule details.');
            }
            $day = (string) ($row['day_of_week'] ?? '');
            $roomId = (int) ($row['room_id'] ?? 0) ?: null;
            if (!in_array($day, ACADEMIC_CALENDAR_DAYS, true)) {
                throw new DomainException('Select a valid day for meeting ' . ($index + 1) . '.');
            }
            if ($roomId) {
                $this->requireActive('rooms', $roomId, 'Select an active room for meeting ' . ($index + 1) . '.');
            }
            (new AcademicCalendar($this->database))->assertScheduleAllowed($sectionId, $day);
            $start = normalize_time($row['start_time'] ?? '');
            $end = normalize_time($row['end_time'] ?? '');
            if ($end <= $start) {
                throw new DomainException('Meeting ' . ($index + 1) . ' must end after it starts.');
            }
            foreach ($schedules as $existing) {
                if ($existing['day_of_week'] === $day) {
                    throw new DomainException("Add only one meeting schedule for {$day}.");
                }
            }
            $this->assertNoScheduleConflict($semesterId, $sectionId, $teacherId, $roomId, $day, $start, $end, $excludeOfferingId);
            $schedules[] = ['room_id' => $roomId, 'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end];
        }
        return $schedules;
    }
    private function assertNoScheduleConflict(int $semesterId, int $sectionId, int $teacherId, ?int $roomId, string $day, string $start, string $end, int $excludeOfferingId): void
    {
        $statement_sql = 'SELECT offerings.section_id,courses.course_code,sections.name section_name,
                EXISTS(SELECT 1 FROM teacher_assignments conflict_teacher WHERE conflict_teacher.class_offering_id=offerings.id AND conflict_teacher.teacher_id=:teacher) teacher_conflict,
                COALESCE(schedules.room_id,offerings.room_id) conflict_room
            FROM class_schedules schedules
            JOIN class_offerings offerings ON offerings.id=schedules.class_offering_id
            JOIN courses ON courses.id=offerings.course_id JOIN sections ON sections.id=offerings.section_id
            WHERE offerings.semester_id=:semester AND offerings.id<>:exclude AND offerings.status="active"
              AND schedules.day_of_week=:day AND schedules.start_time<:ends AND schedules.end_time>:starts
              AND (offerings.section_id=:section OR EXISTS(SELECT 1 FROM teacher_assignments conflict_assignment WHERE conflict_assignment.class_offering_id=offerings.id AND conflict_assignment.teacher_id=:teacher_filter)
                   OR (:room_gate=1 AND COALESCE(schedules.room_id,offerings.room_id)=:room)) LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['teacher' => $teacherId, 'semester' => $semesterId, 'exclude' => $excludeOfferingId, 'day' => $day, 'ends' => $end, 'starts' => $start, 'section' => $sectionId, 'teacher_filter' => $teacherId, 'room_gate' => $roomId ? 1 : 0, 'room' => $roomId]);
        $conflict = mysqli_fetch_assoc($statement) ?? false;
        if (!$conflict) {
            return;
        }
        $reasons = [];
        if ((int) $conflict['section_id'] === $sectionId) {
            $reasons[] = 'section';
        }
        if ((bool) $conflict['teacher_conflict']) {
            $reasons[] = 'teacher';
        }
        if ($roomId && $conflict['conflict_room'] !== null && (int) $conflict['conflict_room'] === $roomId) {
            $reasons[] = 'room';
        }
        throw new DomainException('The ' . implode(', ', $reasons) . ' already has an overlapping class on ' . $day . ' (' . $conflict['course_code'] . ' · ' . $conflict['section_name'] . ').');
    }
    private function insertSchedules(mysqli $pdo, int $offeringId, array $schedules): int
    {
        $insert_sql = 'INSERT INTO class_schedules (class_offering_id,room_id,day_of_week,start_time,end_time) VALUES (:offering,:room,:day,:start,:end)';
        $count = 0;
        foreach ($schedules as $schedule) {
            $insert = database_query($pdo, $insert_sql, ['offering' => $offeringId, 'room' => $schedule['room_id'], 'day' => $schedule['day_of_week'], 'start' => $schedule['start_time'], 'end' => $schedule['end_time']]);
            $count += mysqli_affected_rows($pdo);
        }
        return $count;
    }
    private function blank(string $entity): array
    {
        return ['id' => 0, 'status' => 'active'] + ($entity === 'department' ? ['color_key' => 'grey'] : []);
    }
    private function assertEntity(string $entity): void
    {
        if (!in_array($entity, ACADEMIC_MANAGEMENT_ENTITIES, true)) {
            throw new DomainException('That academic entity is not manageable.');
        }
    }
    private function status(array $data): string
    {
        $status = (string) ($data['status'] ?? 'active');
        if (!in_array($status, ['active', 'inactive'], true)) {
            throw new DomainException('Select a valid status.');
        }
        return $status;
    }
    private function length(string $label, string $value, int $max): void
    {
        if (mb_strlen($value) > $max) {
            throw new DomainException("{$label} cannot exceed {$max} characters.");
        }
    }
    private function rows(mysqli $pdo, string $sql): array
    {
        return mysqli_fetch_all(mysqli_query($pdo, $sql), MYSQLI_ASSOC);
    }
    private function requireExisting(string $table, int $id): void
    {
        $statement_sql = "SELECT 1 FROM {$table} WHERE id=:id";
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $id]);
        if (!mysqli_fetch_column($statement, 0)) {
            throw new DomainException('The selected record could not be found.');
        }
    }
    private function requireActive(string $table, int $id, string $message): void
    {
        $statement_sql = "SELECT 1 FROM {$table} WHERE id=:id AND status=\"active\"";
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $id]);
        if (!mysqli_fetch_column($statement, 0)) {
            throw new DomainException($message);
        }
    }
    private function duplicate(mysqli_sql_exception $exception, string $message): never
    {
        if ((int) ($exception->getCode() ?? 0) === 1062) {
            throw new DomainException($message);
        }
        throw $exception;
    }
}
