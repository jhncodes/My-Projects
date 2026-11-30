<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/class.attendance.php';
require_once __DIR__ . '/class.academic-calendar.php';
require_once __DIR__ . '/class.academic-management.php';
require_once __DIR__ . '/class.audit-trail.php';
require_once __DIR__ . '/class.class-roster.php';
require_once __DIR__ . '/class.compliance.php';
require_once __DIR__ . '/class.dashboard.php';
require_once __DIR__ . '/class.deletion-conflict.php';
require_once __DIR__ . '/class.directory-profile.php';
require_once __DIR__ . '/class.event.php';
require_once __DIR__ . '/class.grade.php';
require_once __DIR__ . '/class.message.php';
require_once __DIR__ . '/class.recollection.php';
require_once __DIR__ . '/class.room.php';
require_once __DIR__ . '/class.user.php';
require_once __DIR__ . '/class.violation.php';
require_once __DIR__ . '/../includes/errors.php';
final class ManagementActions
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function update_role_permissions(array $input, int $actorId, array $user = [], array $files = []): string
    {
        $pdo = database_open($this->database);
        try {
            if (!auth_can($this->database, 'manage_roles')) {
                throw new DomainException('You do not have permission to manage roles.');
            }
            $roleId = (int) $input['role_id'];
            if ($roleId === 1) {
                throw new DomainException('Administrator permissions are fixed to full access.');
            }
            $rawPermissions = $input['permission_ids'] ?? [];
            if (!is_array($rawPermissions)) {
                throw new DomainException('Invalid permission selection.');
            }
            $permissionIds = array_values(array_unique(array_filter(array_map('intval', $rawPermissions), static fn(int $id): bool => $id > 0)));
            $validIds = array_map('intval', array_column(mysqli_fetch_all(mysqli_query($pdo, 'SELECT id FROM permissions'), MYSQLI_NUM), 0));
            if (array_diff($permissionIds, $validIds)) {
                throw new DomainException('One of the selected permissions is no longer available. Refresh the page.');
            }
            $roleCheck_sql = 'SELECT 1 FROM roles WHERE id=?';
            $roleCheck = database_query($pdo, $roleCheck_sql, [$roleId]);
            if (!mysqli_fetch_column($roleCheck, 0)) {
                throw new DomainException('That role is no longer available.');
            }
            transaction_begin($pdo);
            database_query($pdo, 'DELETE FROM role_permissions WHERE role_id = :role', ['role' => $roleId]);
            $insert_sql = 'INSERT INTO role_permissions (role_id, permission_id) VALUES (:role, :permission)';
            foreach ($permissionIds as $permissionId) {
                $insert = database_query($pdo, $insert_sql, ['role' => $roleId, 'permission' => $permissionId]);
            }
            transaction_commit($pdo);
            (new Audit($this->database))->log($actorId, 'update_role_permissions', 'role', $roleId, implode(',', $permissionIds));
            return 'Role permissions updated.';
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function update_role_metadata(array $input, int $actorId, array $user = [], array $files = []): string
    {
        $pdo = database_open($this->database);
        try {
            if (!auth_can($this->database, 'manage_roles')) {
                throw new DomainException('You do not have permission to manage roles.');
            }
            $roleId = (int) ($input['role_id'] ?? 0);
            $roleName = normalize_title_case($input['name'] ?? '');
            $roleDescription = trim((string) ($input['description'] ?? ''));
            if ($roleId === 1) {
                throw new DomainException('The Administrator role metadata is fixed.');
            }
            if ($roleId < 1 || mb_strlen($roleName) < 2 || mb_strlen($roleName) > 80 || mb_strlen($roleDescription) > 255) {
                throw new DomainException('Enter a role name between 2 and 80 characters and a description up to 255 characters.');
            }
            $duplicateRole_sql = 'SELECT 1 FROM roles WHERE LOWER(name) = LOWER(:name) AND id <> :id LIMIT 1';
            $duplicateRole = database_query($pdo, $duplicateRole_sql, ['name' => $roleName, 'id' => $roleId]);
            if (mysqli_fetch_column($duplicateRole, 0)) {
                throw new DomainException('A role with that name already exists.');
            }
            $roleUpdate_sql = 'UPDATE roles SET name = :name, description = :description WHERE id = :id';
            $roleUpdate = database_query($pdo, $roleUpdate_sql, ['name' => $roleName, 'description' => $roleDescription !== '' ? $roleDescription : null, 'id' => $roleId]);
            if (mysqli_affected_rows($pdo) === 0) {
                $roleExists_sql = 'SELECT 1 FROM roles WHERE id = :id';
                $roleExists = database_query($pdo, $roleExists_sql, ['id' => $roleId]);
                if (!mysqli_fetch_column($roleExists, 0)) {
                    throw new DomainException('The selected role could not be found.');
                }
            }
            (new Audit($this->database))->log($actorId, 'update_role_metadata', 'role', $roleId, $roleName);
            return 'Role details updated.';
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function create_role(array $input, int $actorId, array $user = [], array $files = []): array
    {
        $pdo = database_open($this->database);
        try {
            if (!auth_can($this->database, 'manage_roles')) {
                throw new DomainException('You do not have permission to create roles.');
            }
            $roleName = normalize_title_case($input['name'] ?? '');
            $roleDescription = trim((string) ($input['description'] ?? ''));
            if (mb_strlen($roleName) < 2 || mb_strlen($roleName) > 80) {
                throw new DomainException('Role name must contain between 2 and 80 characters.');
            }
            if (mb_strlen($roleDescription) > 255) {
                throw new DomainException('Role description cannot exceed 255 characters.');
            }
            $duplicateRole_sql = 'SELECT 1 FROM roles WHERE LOWER(name) = LOWER(:name) LIMIT 1';
            $duplicateRole = database_query($pdo, $duplicateRole_sql, ['name' => $roleName]);
            if (mysqli_fetch_column($duplicateRole, 0)) {
                throw new DomainException('A role with that name already exists.');
            }
            database_query($pdo, 'INSERT INTO roles (name, description) VALUES (:name, :description)', ['name' => $roleName, 'description' => $roleDescription !== '' ? $roleDescription : null]);
            $newRoleId = (int) mysqli_insert_id($pdo);
            (new Audit($this->database))->log($actorId, 'create_role', 'role', $newRoleId, $roleName);
            return ['id' => $newRoleId, 'message' => "Role {$roleName} created. Configure its permissions below."];
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function create_room(array $input, int $actorId, array $user = [], array $files = []): string
    {
        $pdo = database_open($this->database);
        try {
            database_query($pdo, 'INSERT INTO rooms (room_code, room_name, building, floor) VALUES (:code, :name, :building, :floor)', ['code' => strtoupper(trim((string) ($input['room_code'] ?? ''))), 'name' => normalize_title_case($input['room_name'] ?? ''), 'building' => normalize_title_case($input['building'] ?? ''), 'floor' => normalize_title_case($input['floor'] ?? '')]);
            (new Audit($this->database))->log($actorId, 'create_room', 'room', mysqli_insert_id($pdo), $input['room_code']);
            return 'Room created.';
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function toggle_room(array $input, int $actorId, array $user = [], array $files = []): string
    {
        $pdo = database_open($this->database);
        try {
            database_query($pdo, 'UPDATE rooms SET status = IF(status = "active", "inactive", "active") WHERE id = :id', ['id' => $input['room_id']]);
            (new Audit($this->database))->log($actorId, 'toggle_room', 'room', (int) $input['room_id']);
            return 'Room status updated.';
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function toggle_device(array $input, int $actorId, array $user = [], array $files = []): string
    {
        $pdo = database_open($this->database);
        try {
            database_query($pdo, 'UPDATE devices SET status = IF(status = "active", "inactive", "active") WHERE id = :id', ['id' => $input['device_id']]);
            (new Audit($this->database))->log($actorId, 'toggle_device', 'device', (int) $input['device_id']);
            return 'Device status updated.';
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function create_course(array $input, int $actorId, array $user = [], array $files = []): string
    {
        $pdo = database_open($this->database);
        try {
            database_query($pdo, 'INSERT INTO courses (department_id, course_code, title, units) VALUES (:department, :code, :title, :units)', ['department' => $input['department_id'], 'code' => strtoupper(trim((string) ($input['course_code'] ?? ''))), 'title' => normalize_title_case($input['title'] ?? ''), 'units' => $input['units']]);
            (new Audit($this->database))->log($actorId, 'create_course', 'course', mysqli_insert_id($pdo), $input['course_code']);
            return 'Course created.';
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function create_section(array $input, int $actorId, array $user = [], array $files = []): string
    {
        $pdo = database_open($this->database);
        try {
            $programId = filter_var($input['program_id'] ?? null, FILTER_VALIDATE_INT);
            $yearLevel = filter_var($input['year_level'] ?? null, FILTER_VALIDATE_INT);
            $sectionCode = strtoupper(trim((string) ($input['section_code'] ?? '')));
            if (!$programId || !$yearLevel || $yearLevel < 1 || $yearLevel > 4) {
                throw new DomainException('Select a program and a year level from 1 to 4.');
            }
            if (!preg_match('/^[A-Z][A-Z0-9]{0,9}$/', $sectionCode)) {
                throw new DomainException('Section must start with a letter and contain only letters or numbers.');
            }
            $programStatement_sql = 'SELECT code FROM programs WHERE id = :id AND status = "active"';
            $programStatement = database_query($pdo, $programStatement_sql, ['id' => $programId]);
            $programCode = mysqli_fetch_column($programStatement, 0);
            if ($programCode === false) {
                throw new DomainException('Select an active program.');
            }
            $sectionName = strtoupper((string) $programCode) . ' ' . $yearLevel . $sectionCode;
            $duplicateStatement_sql = 'SELECT 1 FROM sections WHERE program_id = :program AND year_level = :year_level AND section_code = :section_code LIMIT 1';
            $duplicateStatement = database_query($pdo, $duplicateStatement_sql, ['program' => $programId, 'year_level' => $yearLevel, 'section_code' => $sectionCode]);
            if (mysqli_fetch_column($duplicateStatement, 0)) {
                throw new DomainException("Section {$sectionName} already exists.");
            }
            database_query($pdo, 'INSERT INTO sections (program_id, name, year_level, section_code) VALUES (:program, :name, :year_level, :section_code)', ['program' => $programId, 'name' => $sectionName, 'year_level' => $yearLevel, 'section_code' => $sectionCode]);
            (new Audit($this->database))->log($actorId, 'create_section', 'section', mysqli_insert_id($pdo), $sectionName);
            return "Section {$sectionName} created.";
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function toggle_course(array $input, int $actorId, array $user = [], array $files = []): string
    {
        $pdo = database_open($this->database);
        try {
            database_query($pdo, 'UPDATE courses SET status = IF(status = "active", "inactive", "active") WHERE id = :id', ['id' => $input['course_id']]);
            return 'Course status updated.';
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function toggle_section(array $input, int $actorId, array $user = [], array $files = []): string
    {
        $pdo = database_open($this->database);
        try {
            database_query($pdo, 'UPDATE sections SET status = IF(status = "active", "inactive", "active") WHERE id = :id', ['id' => $input['section_id']]);
            return 'Section status updated.';
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function update_academic_calendar(array $input, int $actorId, array $user = [], array $files = []): string
    {
        $pdo = database_open($this->database);
        try {
            if (!auth_can($this->database, 'manage_academic_calendar')) {
                throw new DomainException('You do not have permission to manage the academic calendar.');
            }
            $schoolYearId = (int) ($input['school_year_id'] ?? 0);
            $schoolYearStart = trim((string) ($input['school_year_starts_on'] ?? ''));
            $schoolYearEnd = trim((string) ($input['school_year_ends_on'] ?? ''));
            $validDate = static function (string $value): bool {
                $date = date_create_immutable_from_format('!Y-m-d', $value);
                return $date !== false && $date->format('Y-m-d') === $value;
            };
            if ($schoolYearId < 1 || !$validDate($schoolYearStart) || !$validDate($schoolYearEnd) || $schoolYearEnd < $schoolYearStart) {
                throw new DomainException('Select a valid school-year start and end date.');
            }
            $semesterTypes = ['first' => 'First Semester', 'second' => 'Second Semester', 'summer' => 'Summer Class'];
            $semesterRows = [];
            foreach ($semesterTypes as $key => $name) {
                $startsOn = trim((string) ($input['semester_starts_on'][$key] ?? ''));
                $endsOn = trim((string) ($input['semester_ends_on'][$key] ?? ''));
                $status = (string) ($input['semester_status'][$key] ?? 'upcoming');
                if (!$validDate($startsOn) || !$validDate($endsOn) || $endsOn < $startsOn || $startsOn < $schoolYearStart || $endsOn > $schoolYearEnd || !in_array($status, ['upcoming', 'active', 'closed'], true)) {
                    throw new DomainException("Enter a valid date range and status for {$name}. Dates must be inside the school year.");
                }
                $semesterRows[] = compact('name', 'startsOn', 'endsOn', 'status');
            }
            if ($semesterRows[0]['endsOn'] >= $semesterRows[1]['startsOn'] || $semesterRows[1]['endsOn'] >= $semesterRows[2]['startsOn']) {
                throw new DomainException('Semester date ranges must be chronological and must not overlap.');
            }
            transaction_begin($pdo);
            $schoolYearUpdate_sql = 'UPDATE school_years SET starts_on = :starts, ends_on = :ends WHERE id = :id';
            $schoolYearUpdate = database_query($pdo, $schoolYearUpdate_sql, ['starts' => $schoolYearStart, 'ends' => $schoolYearEnd, 'id' => $schoolYearId]);
            if (mysqli_affected_rows($pdo) === 0) {
                $exists_sql = 'SELECT 1 FROM school_years WHERE id = :id';
                $exists = database_query($pdo, $exists_sql, ['id' => $schoolYearId]);
                if (!mysqli_fetch_column($exists, 0)) {
                    throw new DomainException('The selected school year does not exist.');
                }
            }
            $semesterUpsert_sql = 'INSERT INTO semesters (school_year_id, name, starts_on, ends_on, status)
                 VALUES (:year, :name, :starts, :ends, :status)
                 ON DUPLICATE KEY UPDATE starts_on = VALUES(starts_on), ends_on = VALUES(ends_on), status = VALUES(status)';
            foreach ($semesterRows as $semester) {
                $semesterUpsert = database_query($pdo, $semesterUpsert_sql, ['year' => $schoolYearId, 'name' => $semester['name'], 'starts' => $semester['startsOn'], 'ends' => $semester['endsOn'], 'status' => $semester['status']]);
            }
            transaction_commit($pdo);
            (new Audit($this->database))->log($actorId, 'update_academic_calendar', 'school_year', $schoolYearId, "{$schoolYearStart} to {$schoolYearEnd}");
            return 'School year and all three academic terms updated.';
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
}
