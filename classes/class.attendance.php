<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.academic-calendar.php';
require_once __DIR__ . '/class.rfid.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/class.notification.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.compliance.php';
final class Attendance
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function hasGlobalPolicyAccess(int $actorId): bool
    {
        if ($preview = auth_preview_role($this->database)) {
            return auth_can($this->database, 'manage_attendance_policies') && !in_array($preview['name'], ['Teacher', 'Student'], true);
        }
        $statement_sql = 'SELECT 1 FROM (SELECT role_id FROM user_roles WHERE user_id = :additional_user_id
                   UNION SELECT role_id FROM users WHERE id = :primary_user_id) actor_roles
             JOIN roles ON roles.id = actor_roles.role_id
             JOIN role_permissions ON role_permissions.role_id = roles.id
             JOIN permissions ON permissions.id = role_permissions.permission_id
             WHERE permissions.code = "manage_attendance_policies"
               AND roles.name NOT IN ("Teacher", "Student")
             LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['additional_user_id' => $actorId, 'primary_user_id' => $actorId]);
        return (bool) mysqli_fetch_column($statement, 0);
    }
    public function hasGlobalAccess(int $actorId): bool
    {
        if ($preview = auth_preview_role($this->database)) {
            return auth_can($this->database, 'manage_attendance') && !in_array($preview['name'], ['Teacher', 'Student'], true);
        }
        $statement_sql = 'SELECT 1 FROM (SELECT role_id FROM user_roles WHERE user_id = :additional_user_id
                   UNION SELECT role_id FROM users WHERE id = :primary_user_id) actor_roles
             JOIN roles ON roles.id = actor_roles.role_id
             JOIN role_permissions ON role_permissions.role_id = roles.id
             JOIN permissions ON permissions.id = role_permissions.permission_id
             WHERE permissions.code = "manage_attendance"
               AND roles.name NOT IN ("Teacher", "Student")
             LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['additional_user_id' => $actorId, 'primary_user_id' => $actorId]);
        return (bool) mysqli_fetch_column($statement, 0);
    }
    public function subjects(int $actorId, string $query = '', int $page = 1, int $perPage = 12, bool $assignedOnly = false): array
    {
        $pdo = database_open($this->database);
        $query = mb_substr(trim($query), 0, 100);
        $page = max(1, $page);
        $perPage = max(6, min(24, $perPage));
        [$accessSql, $accessParams] = $assignedOnly ? ['EXISTS(SELECT 1 FROM teacher_assignments scoped WHERE scoped.class_offering_id=class_offerings.id AND scoped.teacher_id=:assigned_actor)', ['assigned_actor' => $actorId]] : $this->accessScope($actorId);
        $where = ['class_offerings.status = "active"', $accessSql];
        $params = $accessParams;
        if ($query !== '') {
            $where[] = '(courses.course_code LIKE :course_code OR courses.title LIKE :course_title OR programs.code LIKE :program_code OR programs.name LIKE :program_name OR sections.name LIKE :section_name)';
            $term = '%' . $query . '%';
            $params += ['course_code' => $term, 'course_title' => $term, 'program_code' => $term, 'program_name' => $term, 'section_name' => $term];
        }
        $fromSql = ' FROM class_offerings
            JOIN courses ON courses.id = class_offerings.course_id
            JOIN sections ON sections.id = class_offerings.section_id
            JOIN programs ON programs.id = sections.program_id
            JOIN semesters ON semesters.id = class_offerings.semester_id
            JOIN school_years ON school_years.id = semesters.school_year_id
            LEFT JOIN rooms ON rooms.id = class_offerings.room_id
            WHERE ' . implode(' AND ', $where);
        $count_sql = 'SELECT COUNT(DISTINCT class_offerings.id)' . $fromSql;
        $count = database_query($pdo, $count_sql, $params);
        $total = (int) mysqli_fetch_column($count, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $statement_sql = 'SELECT class_offerings.id, class_offerings.component_type, courses.course_code, courses.title course_title,
                    programs.code program_code, programs.name program_name,
                    sections.name section_name, sections.year_level, sections.section_code,
                    school_years.name school_year_name, semesters.name semester_name, rooms.room_code,
                    (SELECT GROUP_CONCAT(CONCAT(users.first_name, " ", users.last_name) ORDER BY users.last_name SEPARATOR ", ")
                     FROM teacher_assignments JOIN users ON users.id = teacher_assignments.teacher_id
                     WHERE teacher_assignments.class_offering_id = class_offerings.id) teacher_names,
                    (SELECT GROUP_CONCAT(CONCAT(class_schedules.day_of_week, " ", TIME_FORMAT(class_schedules.start_time, "%h:%i %p"), "–", TIME_FORMAT(class_schedules.end_time, "%h:%i %p"))
                            ORDER BY FIELD(class_schedules.day_of_week,"Monday","Tuesday","Wednesday","Thursday","Friday","Saturday","Sunday"), class_schedules.start_time SEPARATOR "||")
                     FROM class_schedules WHERE class_schedules.class_offering_id = class_offerings.id) schedule_csv,
                    (SELECT COUNT(*) FROM class_enrollments WHERE class_enrollments.class_offering_id = class_offerings.id AND class_enrollments.status = "enrolled") student_count,
                    (SELECT COUNT(*) FROM attendance_sessions WHERE attendance_sessions.class_offering_id = class_offerings.id) session_count,
                    (SELECT MAX(attendance_sessions.attendance_date) FROM attendance_sessions WHERE attendance_sessions.class_offering_id = class_offerings.id) latest_session_date,
                    (SELECT MAX(attendance_sessions.finalized_at) FROM attendance_sessions WHERE attendance_sessions.class_offering_id = class_offerings.id) latest_finalized_at' . $fromSql . " ORDER BY courses.course_code, programs.code, sections.year_level, sections.section_code LIMIT {$perPage} OFFSET {$offset}";
        $statement = database_query($pdo, $statement_sql, $params);
        $subjects = array_map(static function (array $subject): array {
            $subject['schedule'] = $subject['schedule_csv'] ? explode('||', $subject['schedule_csv']) : [];
            unset($subject['schedule_csv']);
            foreach (['id', 'year_level', 'student_count', 'session_count'] as $field) {
                $subject[$field] = (int) $subject[$field];
            }
            return $subject;
        }, mysqli_fetch_all($statement, MYSQLI_ASSOC));
        return ['subjects' => $subjects, 'pagination' => compact('total', 'page', 'pages', 'perPage')];
    }
    public function roster(int $offeringId, int $actorId, string $date, string $query = '', int $page = 1, int $perPage = 25): array
    {
        $this->assertOfferingAccess($offeringId, $actorId);
        $dateValue = date_create_immutable_from_format('!Y-m-d', $date);
        if (!$dateValue || $dateValue->format('Y-m-d') !== $date) {
            throw new DomainException('Select a valid attendance date.');
        }
        $pdo = database_open($this->database);
        $query = mb_substr(trim($query), 0, 100);
        $page = max(1, $page);
        $perPage = max(10, min(50, $perPage));
        $subjectStatement_sql = 'SELECT class_offerings.id, class_offerings.component_type, courses.course_code, courses.title course_title,
                    programs.code program_code, programs.name program_name, sections.name section_name,
                    school_years.name school_year_name, semesters.name semester_name,
                    GREATEST(semesters.starts_on, school_years.starts_on) automatic_starts_on,
                    LEAST(semesters.ends_on, school_years.ends_on, IF(class_offerings.status="completed", DATE(class_offerings.updated_at), semesters.ends_on)) automatic_ends_on,
                    class_offerings.status automatic_status
             FROM class_offerings
             JOIN courses ON courses.id = class_offerings.course_id
             JOIN sections ON sections.id = class_offerings.section_id
             JOIN programs ON programs.id = sections.program_id
             JOIN semesters ON semesters.id = class_offerings.semester_id
             JOIN school_years ON school_years.id = semesters.school_year_id
             WHERE class_offerings.id = :id';
        $subjectStatement = database_query($pdo, $subjectStatement_sql, ['id' => $offeringId]);
        $subject = mysqli_fetch_assoc($subjectStatement) ?? false;
        if (!$subject) {
            throw new DomainException('The selected class could not be found.');
        }
        $scheduled = true;
        $scheduleMessage = '';
        $schedule = null;
        try {
            $schedule = (new AcademicCalendar($this->database))->scheduleForOfferingDate($offeringId, $date);
        } catch (DomainException $exception) {
            $scheduled = false;
            $scheduleMessage = $exception->getMessage();
        }
        $sessionStatement_sql = 'SELECT id, finalized_at FROM attendance_sessions WHERE class_offering_id = :offering AND attendance_date = :date';
        $sessionStatement = database_query($pdo, $sessionStatement_sql, ['offering' => $offeringId, 'date' => $date]);
        $session = mysqli_fetch_assoc($sessionStatement) ?? false ?: null;
        $baseWhere = ['class_enrollments.class_offering_id = :offering_id', 'class_enrollments.status = "enrolled"', 'users.status = "active"'];
        $baseParams = ['offering_id' => $offeringId, 'attendance_date' => $date];
        $where = $baseWhere;
        $params = $baseParams;
        if ($query !== '') {
            $where[] = '(users.school_id LIKE :school_id OR users.first_name LIKE :first_name OR users.last_name LIKE :last_name OR CONCAT_WS(" ", users.first_name, users.middle_name, users.last_name) LIKE :full_name)';
            $prefix = $query . '%';
            $params += ['school_id' => $prefix, 'first_name' => $prefix, 'last_name' => $prefix, 'full_name' => $prefix];
        }
        $fromSql = ' FROM class_enrollments JOIN users ON users.id = class_enrollments.student_id
                     LEFT JOIN attendance_records ON attendance_records.class_offering_id = class_enrollments.class_offering_id
                        AND attendance_records.student_id = users.id AND attendance_records.attendance_date = :attendance_date
                     WHERE ' . implode(' AND ', $where);
        $count_sql = 'SELECT COUNT(DISTINCT users.id)' . $fromSql;
        $count = database_query($pdo, $count_sql, $params);
        $total = (int) mysqli_fetch_column($count, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $statement_sql = 'SELECT users.id student_id, users.school_id, users.first_name, users.middle_name, users.last_name,
                    users.profile_image_path, attendance_records.id record_id, attendance_records.time_in,
                    attendance_records.time_out, COALESCE(attendance_records.status, "Unrecorded") status,
                    attendance_records.source, attendance_records.correction_reason, attendance_records.updated_at' . $fromSql . " ORDER BY users.last_name, users.first_name LIMIT {$perPage} OFFSET {$offset}";
        $statement = database_query($pdo, $statement_sql, $params);
        $students = array_map([$this, 'normalizeAttendanceStudent'], mysqli_fetch_all($statement, MYSQLI_ASSOC));
        $summaryFromSql = ' FROM class_enrollments JOIN users ON users.id = class_enrollments.student_id
                     LEFT JOIN attendance_records ON attendance_records.class_offering_id = class_enrollments.class_offering_id
                        AND attendance_records.student_id = users.id AND attendance_records.attendance_date = :attendance_date
                     WHERE ' . implode(' AND ', $baseWhere);
        $summaryStatement_sql = 'SELECT COALESCE(attendance_records.status, "Unrecorded") status, COUNT(*) total' . $summaryFromSql . ' GROUP BY COALESCE(attendance_records.status, "Unrecorded")';
        $summaryStatement = database_query($pdo, $summaryStatement_sql, $baseParams);
        $summary = array_fill_keys(['Present', 'Late', 'Absent', 'Excused', 'Unrecorded'], 0);
        foreach (mysqli_fetch_all($summaryStatement, MYSQLI_ASSOC) as $row) {
            $summary[$row['status']] = (int) $row['total'];
        }
        $zone = (require __DIR__ . '/../config/app.php')['timezone'];
        $automaticDate = $schedule && $date >= $subject['automatic_starts_on'] && $date <= $subject['automatic_ends_on'] && in_array($subject['automatic_status'], ['active', 'completed'], true);
        $finalizesAt = $automaticDate ? new DateTimeImmutable($date . ' ' . $schedule['end_time'], new DateTimeZone($zone)) : null;
        unset($subject['automatic_starts_on'], $subject['automatic_ends_on'], $subject['automatic_status']);
        return ['subject' => $subject, 'students' => $students, 'summary' => $summary, 'pagination' => compact('total', 'page', 'pages', 'perPage'), 'session' => $session, 'date' => $date, 'scheduled' => $scheduled, 'schedule_message' => $scheduleMessage, 'schedule' => $schedule,
            'automatic_finalization' => ['enabled' => true, 'scheduled_at' => $finalizesAt?->format(DATE_ATOM), 'timezone' => $zone]];
    }
    public function recordRfidScan(int $offeringId, string $uid, ?int $actorId = null, ?string $date = null, ?string $time = null, ?int $deviceId = null): array
    {
        $pdo = database_open($this->database);
        $owns = !transaction_active($pdo);
        if ($owns) {
            transaction_begin($pdo);
        }
        try {
            $result = $this->saveRfidScan($offeringId, $uid, $actorId, $date, $time, $deviceId);
            if ($owns) {
                transaction_commit($pdo);
            }
            return $result;
        } catch (Throwable $error) {
            if ($owns && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    private function saveRfidScan(int $offeringId, string $uid, ?int $actorId, ?string $date, ?string $time, ?int $deviceId): array
    {
        if ($actorId !== null && !auth_can($this->database, 'manage_attendance')) {
            throw new DomainException('You do not have permission to record RFID scans.');
        }
        if ($actorId !== null) {
            $this->assertOfferingAccess($offeringId, $actorId);
        }
        $pdo = database_open($this->database);
        $date ??= date('Y-m-d');
        $time = normalize_time($time ?? date('H:i:s'));
        $user = (new Rfid($this->database))->userForUid($uid, $deviceId === null ? null : "{$date} {$time}");
        $statement_sql = 'SELECT class_enrollments.id
             FROM class_enrollments
             WHERE class_offering_id = :offering_id AND student_id = :student_id AND status = "enrolled"';
        $statement = database_query($pdo, $statement_sql, ['offering_id' => $offeringId, 'student_id' => $user['id']]);
        if (!mysqli_fetch_column($statement, 0)) {
            throw new ScanRejection('The scanned user is not enrolled in this class.', 'not_enrolled');
        }
        $schedule = (new AcademicCalendar($this->database))->scheduleForOfferingDate($offeringId, $date);
        $startTime = $schedule['start_time'];
        $settings = $this->resolvedPolicy($offeringId);
        $classStarts = new DateTimeImmutable("{$date} {$startTime}");
        $scanTime = new DateTimeImmutable("{$date} {$time}");
        $earlyCutoff = $classStarts->modify('-' . (int) $settings['early_check_in_minutes'] . ' minutes');
        if ($scanTime < $earlyCutoff) {
            throw new DomainException("Attendance opens {$settings['early_check_in_minutes']} minutes before class at " . $classStarts->format('g:i A') . '.');
        }
        $presentCutoff = $classStarts->modify('+' . (int) $settings['grace_period_minutes'] . ' minutes');
        $absentCutoff = $classStarts->modify('+' . (int) $settings['absent_after_minutes'] . ' minutes');
        $status = $scanTime <= $presentCutoff ? 'Present' : ($scanTime < $absentCutoff ? 'Late' : 'Absent');
        $sessionId = $this->ensureSession($offeringId, $date);
        $existingSession_sql = 'SELECT id, finalized_at FROM attendance_sessions WHERE id = :session FOR UPDATE';
        $existingSession = database_query($pdo, $existingSession_sql, ['session' => $sessionId]);
        $session = mysqli_fetch_assoc($existingSession) ?? false;
        if ($session && $session['finalized_at'] !== null) {
            throw new ScanRejection('Attendance for this class has already been finalized.', 'session_finalized');
        }
        $note = $deviceId === null ? 'RFID scan entered by an authorized user' : "RFID scanner {$deviceId}";
        $statement_sql = 'INSERT INTO attendance_records
                (attendance_session_id, class_offering_id, student_id, attendance_date, time_in, status, source, recorded_by, notes)
             VALUES (:session_id, :offering_id, :student_id, :attendance_date, :time_in, :status, "rfid", :actor_id, :notes)
             ON DUPLICATE KEY UPDATE
                status = IF(source = "manual", status, IF(source = "rfid", status, VALUES(status))),
                time_in = IF(source = "manual", time_in, COALESCE(time_in, VALUES(time_in))),
                source = IF(source = "manual", source, "rfid"),
                recorded_by = IF(source = "manual", recorded_by, VALUES(recorded_by)),
                notes = IF(source = "manual", notes, VALUES(notes))';
        $statement = database_query($pdo, $statement_sql, ['session_id' => $sessionId, 'offering_id' => $offeringId, 'student_id' => $user['id'], 'attendance_date' => $date, 'time_in' => $time, 'status' => $status, 'actor_id' => $actorId, 'notes' => $note]);
        $saved_sql = 'SELECT status, time_in FROM attendance_records WHERE class_offering_id = :offering AND student_id = :student AND attendance_date = :date';
        $saved = database_query($pdo, $saved_sql, ['offering' => $offeringId, 'student' => $user['id'], 'date' => $date]);
        $record = mysqli_fetch_assoc($saved) ?? false;
        $savedStatus = (string) ($record['status'] ?? $status);
        (new Notification($this->database))->afterAttendance($offeringId, (int) $user['id']);
        if ($actorId !== null) {
            (new Audit($this->database))->log($actorId, 'rfid_class_scan', 'class_offering', $offeringId, "User {$user['id']} recorded {$savedStatus}");
        }
        return ['user' => $user, 'status' => $savedStatus, 'date' => $date, 'time' => (string) ($record['time_in'] ?? $time)];
    }
    public function recordManual(int $offeringId, int $studentId, string $date, string $status, int $actorId, string $reason, ?string $timeIn = null): array
    {
        $pdo = database_open($this->database);
        $owns = !transaction_active($pdo);
        if ($owns) {
            transaction_begin($pdo);
        }
        try {
            $result = $this->saveManual($offeringId, $studentId, $date, $status, $actorId, $reason, $timeIn);
            if ($owns) {
                transaction_commit($pdo);
            }
            return $result;
        } catch (Throwable $error) {
            if ($owns && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    private function saveManual(int $offeringId, int $studentId, string $date, string $status, int $actorId, string $reason, ?string $timeIn): array
    {
        if (!permission_can_correct_attendance($this->database)) {
            throw new DomainException('You do not have permission to correct attendance.');
        }
        if (!auth_can($this->database, 'manage_attendance') && trim($reason) === '') {
            throw new DomainException('Enter a reason for this attendance correction.');
        }
        $this->assertOfferingAccess($offeringId, $actorId);
        if (!in_array($status, ['Present', 'Late', 'Absent', 'Excused'], true)) {
            throw new DomainException('Invalid attendance status.');
        }
        if (trim($reason) === '') {
            throw new DomainException('A correction reason is required.');
        }
        $timeIn = in_array($status, ['Present', 'Late'], true) && trim((string) $timeIn) !== '' ? normalize_time((string) $timeIn) : null;
        $enrollment_sql = 'SELECT id FROM class_enrollments WHERE class_offering_id = :offering AND student_id = :student AND status = "enrolled"';
        $enrollment = database_query(database_open($this->database), $enrollment_sql, ['offering' => $offeringId, 'student' => $studentId]);
        if (!mysqli_fetch_column($enrollment, 0)) {
            throw new DomainException('The selected student is not enrolled in that class.');
        }
        (new AcademicCalendar($this->database))->scheduleForOfferingDate($offeringId, $date);
        $sessionId = $this->ensureSession($offeringId, $date);
        $statement_sql = 'INSERT INTO attendance_records
                (attendance_session_id, class_offering_id, student_id, attendance_date, time_in, status, source, recorded_by, correction_reason)
             VALUES (:session_id, :offering_id, :student_id, :attendance_date, :time_in, :status, "manual", :actor_id, :reason)
             ON DUPLICATE KEY UPDATE time_in = VALUES(time_in), status = VALUES(status), source = "manual",
                                     recorded_by = VALUES(recorded_by), correction_reason = VALUES(correction_reason)';
        $statement = database_query(database_open($this->database), $statement_sql, ['session_id' => $sessionId, 'offering_id' => $offeringId, 'student_id' => $studentId, 'attendance_date' => $date, 'time_in' => $timeIn, 'status' => $status, 'actor_id' => $actorId, 'reason' => $reason]);
        (new Audit($this->database))->log($actorId, 'correct_attendance', 'class_offering', $offeringId, "Student {$studentId}: {$status}; {$reason}");
        (new Notification($this->database))->afterAttendance($offeringId, $studentId);
        return $this->studentAttendance($offeringId, $studentId, $date, $actorId);
    }
    public function finalize(int $offeringId, string $date, int $actorId): int
    {
        if (!auth_can($this->database, 'manage_attendance')) {
            throw new DomainException('You do not have permission to finalize attendance.');
        }
        $this->assertOfferingAccess($offeringId, $actorId);
        return $this->finalizeSession($offeringId, $date, $actorId) ?? 0;
    }
    /** Pending meetings, including past meetings with no session or scans.
     * Dates before class creation/enrollment and outside the academic term are excluded.
     * Load calendar exclusions once so cancelled dates cannot starve older valid work.
     */
    public function automaticCandidates(DateTimeImmutable $now): array
    {
        $pdo = database_open($this->database);
        $now = $now->setTimezone(new DateTimeZone((require __DIR__ . '/../config/app.php')['timezone']));
        $rows = mysqli_fetch_all(mysqli_query($pdo, 'SELECT o.id, s.day_of_week, s.end_time,
                GREATEST(sem.starts_on, years.starts_on, DATE(o.created_at), DATE(MIN(e.enrolled_at))) starts_on,
                LEAST(sem.ends_on, years.ends_on, IF(o.status="completed", DATE(o.updated_at), sem.ends_on)) ends_on
            FROM class_offerings o
            JOIN semesters sem ON sem.id=o.semester_id
            JOIN school_years years ON years.id=sem.school_year_id
            JOIN class_schedules s ON s.class_offering_id=o.id
            JOIN sections sec ON sec.id=o.section_id
            JOIN programs p ON p.id=sec.program_id
            JOIN class_enrollments e ON e.class_offering_id=o.id AND e.status IN ("enrolled","completed")
            JOIN users u ON u.id=e.student_id AND u.status="active"
            WHERE o.status IN ("active","completed") AND NOT EXISTS (
                SELECT 1 FROM department_days_off d WHERE d.department_id=p.department_id AND d.day_of_week=s.day_of_week)
            GROUP BY o.id, s.day_of_week, s.end_time, sem.starts_on, years.starts_on, o.created_at, sem.ends_on, years.ends_on, o.status, o.updated_at'), MYSQLI_ASSOC);
        $finished = [];
        foreach (mysqli_fetch_all(mysqli_query($pdo, 'SELECT class_offering_id, attendance_date FROM attendance_sessions WHERE finalized_at IS NOT NULL'), MYSQLI_ASSOC) as $row) {
            $finished[$row['class_offering_id'] . '/' . $row['attendance_date']] = true;
        }
        $holidays = array_fill_keys(array_column(mysqli_fetch_all(mysqli_query($pdo, 'SELECT holiday_date FROM campus_holidays WHERE no_classes=1'), MYSQLI_ASSOC), 'holiday_date'), true);
        $timeOff = [];
        foreach (mysqli_fetch_all(mysqli_query($pdo, 'SELECT a.class_offering_id, t.starts_on, t.ends_on FROM teacher_assignments a JOIN teacher_time_off t ON t.teacher_id=a.teacher_id WHERE t.status="active"'), MYSQLI_ASSOC) as $row) {
            $timeOff[(int) $row['class_offering_id']][] = $row;
        }
        $candidates = [];
        foreach ($rows as $row) {
            $upper = min($row['ends_on'], $now->format('Y-m-d'));
            if ($row['starts_on'] > $upper) {
                continue;
            }
            $date = new DateTimeImmutable($upper, $now->getTimezone());
            if ($date->format('l') !== $row['day_of_week']) {
                $date = $date->modify('last ' . $row['day_of_week']);
            }
            for (; $date->format('Y-m-d') >= $row['starts_on']; $date = $date->modify('-7 days')) {
                $day = $date->format('Y-m-d');
                $endsAt = new DateTimeImmutable($day . ' ' . $row['end_time'], $now->getTimezone());
                if ($endsAt > $now || isset($finished[$row['id'] . '/' . $day]) || isset($holidays[$day])) {
                    continue;
                }
                foreach ($timeOff[(int) $row['id']] ?? [] as $entry) {
                    if ($day >= $entry['starts_on'] && $day <= $entry['ends_on']) {
                        continue 2;
                    }
                }
                $candidates[] = ['offering_id' => (int) $row['id'], 'date' => $day, 'ends_at' => $endsAt->format(DATE_ATOM)];
            }
        }
        // Existing sessions remain eligible even if all enrollments are now
        // completed/dropped/inactive or their timestamps were imported later.
        $open = database_query($pdo, 'SELECT o.id, a.attendance_date, s.end_time
            FROM attendance_sessions a JOIN class_offerings o ON o.id=a.class_offering_id
            JOIN semesters sem ON sem.id=o.semester_id JOIN school_years y ON y.id=sem.school_year_id
            JOIN class_schedules s ON s.class_offering_id=o.id AND s.day_of_week=DAYNAME(a.attendance_date)
            JOIN sections sec ON sec.id=o.section_id JOIN programs p ON p.id=sec.program_id
            WHERE a.finalized_at IS NULL AND o.status IN ("active","completed")
              AND (o.status="active" OR a.attendance_date<=DATE(o.updated_at))
              AND a.attendance_date BETWEEN sem.starts_on AND sem.ends_on
              AND a.attendance_date BETWEEN y.starts_on AND y.ends_on
              AND TIMESTAMP(a.attendance_date,s.end_time)<=?
              AND NOT EXISTS(SELECT 1 FROM department_days_off d WHERE d.department_id=p.department_id AND d.day_of_week=s.day_of_week)', [$now->format('Y-m-d H:i:s')]);
        foreach (mysqli_fetch_all($open, MYSQLI_ASSOC) as $row) {
            $day = $row['attendance_date'];
            if (isset($holidays[$day])) {
                continue;
            }
            foreach ($timeOff[(int) $row['id']] ?? [] as $entry) {
                if ($day >= $entry['starts_on'] && $day <= $entry['ends_on']) {
                    continue 2;
                }
            }
            $candidates[] = ['offering_id' => (int) $row['id'], 'date' => $day, 'ends_at' => (new DateTimeImmutable($day . ' ' . $row['end_time'], $now->getTimezone()))->format(DATE_ATOM)];
        }
        $unique = [];
        foreach ($candidates as $candidate) {
            $unique[$candidate['offering_id'] . '/' . $candidate['date']] = $candidate;
        }
        $candidates = array_values($unique);
        // Keep newly ended classes ahead of historical catch-up work.
        usort($candidates, static fn(array $a, array $b): int => strcmp($b['ends_at'], $a['ends_at']) ?: $a['offering_id'] <=> $b['offering_id']);
        return $candidates;
    }
    public function finalizeAutomatically(int $offeringId, string $date, DateTimeImmutable $now): ?int
    {
        return $this->finalizeSession($offeringId, $date, null, $now);
    }
    public function autoFinalizeEndedForRoom(int $roomId, string $date, string $time): int
    {
        if ($roomId < 1) {
            return 0;
        }
        $day = (new DateTimeImmutable($date))->format('l');
        $pdo = database_open($this->database);
        $statement_sql = 'SELECT DISTINCT offerings.id
             FROM class_offerings offerings
             JOIN semesters ON semesters.id = offerings.semester_id
             JOIN class_schedules schedules ON schedules.class_offering_id = offerings.id
             LEFT JOIN attendance_sessions sessions ON sessions.class_offering_id = offerings.id AND sessions.attendance_date = :session_date
             WHERE offerings.status = "active" AND :academic_date BETWEEN semesters.starts_on AND semesters.ends_on
               AND schedules.day_of_week = :day
               AND COALESCE(schedules.room_id, offerings.room_id) = :room
               AND schedules.end_time <= :current_time
               AND sessions.finalized_at IS NULL';
        $statement = database_query($pdo, $statement_sql, ['session_date' => $date, 'academic_date' => $date, 'day' => $day, 'room' => $roomId, 'current_time' => $time]);
        $finalized = 0;
        foreach (array_column(mysqli_fetch_all($statement, MYSQLI_NUM), 0) as $offeringId) {
            try {
                if ($this->finalizeAutomatically((int) $offeringId, $date, new DateTimeImmutable($date . ' ' . $time)) !== null) {
                    $finalized++;
                }
            } catch (DomainException) {
                // Days off, cancelled meetings, and invalid calendar dates do not create absences.
            }
        }
        return $finalized;
    }
    private function finalizeSession(int $offeringId, string $date, ?int $actorId, ?DateTimeImmutable $now = null): ?int
    {
        $pdo = database_open($this->database);
        $schedule = (new AcademicCalendar($this->database))->scheduleForOfferingDate($offeringId, $date);
        $automatic = $now !== null;
        if ($automatic) {
            $zone = new DateTimeZone((require __DIR__ . '/../config/app.php')['timezone']);
            $endsAt = new DateTimeImmutable($date . ' ' . $schedule['end_time'], $zone);
            $eligible = database_query($pdo, 'SELECT 1 FROM class_offerings o JOIN semesters s ON s.id=o.semester_id JOIN school_years y ON y.id=s.school_year_id
                WHERE o.id=? AND o.status IN ("active","completed") AND ? BETWEEN s.starts_on AND s.ends_on AND ? BETWEEN y.starts_on AND y.ends_on
                AND (o.status="active" OR ?<=DATE(o.updated_at))
                AND (DATE(o.created_at)<=? OR EXISTS(SELECT 1 FROM attendance_sessions a WHERE a.class_offering_id=o.id AND a.attendance_date=?))', [$offeringId, $date, $date, $date, $date, $date]);
            if ($endsAt > $now || !mysqli_fetch_column($eligible)) {
                return null;
            }
        }
        $owns = !transaction_active($pdo);
        if ($owns) {
            transaction_begin($pdo);
        }
        try {
            $sessionId = $this->ensureSession($offeringId, $date);
            $session = mysqli_fetch_assoc(database_query($pdo, 'SELECT finalized_at FROM attendance_sessions WHERE id=? FOR UPDATE', [$sessionId]));
            if ($session['finalized_at'] !== null) {
                if ($owns) {
                    transaction_commit($pdo);
                }
                return null;
            }
            $statement_sql = 'INSERT INTO attendance_records
                    (attendance_session_id, class_offering_id, student_id, attendance_date, status, source, recorded_by, notes)
                 SELECT :session_id, enrollments.class_offering_id, enrollments.student_id, :attendance_date,
                        "Absent", "system", :actor_id, "Marked absent when attendance was finalized"
                 FROM class_enrollments AS enrollments
                 LEFT JOIN attendance_records AS records
                   ON records.class_offering_id = enrollments.class_offering_id
                  AND records.student_id = enrollments.student_id
                  AND records.attendance_date = :record_date
                 WHERE enrollments.class_offering_id = :offering_id
                   AND ' . ($automatic ? 'enrollments.status IN ("enrolled","completed") AND enrollments.enrolled_at <= :enrolled_before
                   AND EXISTS (SELECT 1 FROM users WHERE users.id=enrollments.student_id AND users.status="active")' : 'enrollments.status = "enrolled"') . '
                   AND records.id IS NULL
                   AND NOT EXISTS (
                        SELECT 1
                        FROM events
                        JOIN event_participants ON event_participants.event_id = events.id
                        WHERE event_participants.user_id = enrollments.student_id
                          AND events.suspends_classes = 1
                          AND events.status <> "cancelled"
                          AND :suspension_date BETWEEN events.event_date AND COALESCE(events.end_date, events.event_date)
                          AND (
                            events.event_date <> COALESCE(events.end_date, events.event_date)
                            OR (events.start_time < :class_end AND events.end_time > :class_start)
                          )
                   )';
            $params = ['session_id' => $sessionId, 'attendance_date' => $date, 'actor_id' => $actorId, 'record_date' => $date, 'offering_id' => $offeringId, 'suspension_date' => $date, 'class_start' => $schedule['start_time'], 'class_end' => $schedule['end_time']];
            if ($automatic) {
                $params['enrolled_before'] = $date . ' ' . $schedule['end_time'];
            }
            $statement = database_query($pdo, $statement_sql, $params);
            $created = mysqli_affected_rows($pdo);
            database_query($pdo, 'UPDATE attendance_sessions SET finalized_at = NOW(), finalized_by = :actor WHERE id = :id', ['actor' => $actorId, 'id' => $sessionId]);
            (new Audit($this->database))->log($actorId, $automatic ? 'auto_finalize_attendance' : 'finalize_attendance', 'attendance_session', $sessionId, "Created {$created} absence records for {$date}");
            if ($owns) {
                transaction_commit($pdo);
            }
        } catch (Throwable $error) {
            if ($owns && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
        (new Notification($this->database))->afterAttendance($offeringId);
        return $created;
    }
    public function calendar(int $offeringId, int $actorId, string $month): array
    {
        $this->assertOfferingAccess($offeringId, $actorId);
        $monthDate = date_create_immutable_from_format('!Y-m', $month);
        if (!$monthDate || $monthDate->format('Y-m') !== $month) {
            throw new DomainException('Select a valid calendar month.');
        }
        $startsOn = $monthDate->format('Y-m-01');
        $endsBefore = $monthDate->modify('first day of next month')->format('Y-m-d');
        $statement_sql = 'SELECT attendance_sessions.attendance_date, attendance_sessions.finalized_at,
                    SUM(attendance_records.status = "Present") present_count,
                    SUM(attendance_records.status = "Late") late_count,
                    SUM(attendance_records.status = "Absent") absent_count,
                    SUM(attendance_records.status = "Excused") excused_count,
                    COUNT(attendance_records.id) recorded_count
             FROM attendance_sessions
             LEFT JOIN attendance_records ON attendance_records.attendance_session_id = attendance_sessions.id
             WHERE attendance_sessions.class_offering_id = :offering_id
               AND attendance_sessions.attendance_date >= :starts_on
               AND attendance_sessions.attendance_date < :ends_before
             GROUP BY attendance_sessions.id, attendance_sessions.attendance_date, attendance_sessions.finalized_at
             ORDER BY attendance_sessions.attendance_date';
        $statement = database_query(database_open($this->database), $statement_sql, ['offering_id' => $offeringId, 'starts_on' => $startsOn, 'ends_before' => $endsBefore]);
        $sessions = array_map(static function (array $session): array {
            foreach (['present_count', 'late_count', 'absent_count', 'excused_count', 'recorded_count'] as $field) {
                $session[$field] = (int) $session[$field];
            }
            $session['finalized'] = $session['finalized_at'] !== null;
            return $session;
        }, mysqli_fetch_all($statement, MYSQLI_ASSOC));
        return ['month' => $month, 'sessions' => $sessions];
    }
    public function updateSettings(int $earlyMinutes, int $graceMinutes, int $absentAfterMinutes, int $tardiesPerAbsence, int $actorId): array
    {
        if (!$this->hasGlobalPolicyAccess($actorId)) {
            throw new DomainException('Only an authorized campus role can change the default attendance policy.');
        }
        $this->validatePolicy($earlyMinutes, $graceMinutes, $absentAfterMinutes, $tardiesPerAbsence);
        database_query(database_open($this->database), 'UPDATE attendance_settings
             SET early_check_in_minutes = :early, grace_period_minutes = :grace, absent_after_minutes = :absent_after,
                 tardies_per_absence = :tardies, updated_by = :actor
             WHERE id = 1', ['early' => $earlyMinutes, 'grace' => $graceMinutes, 'absent_after' => $absentAfterMinutes, 'tardies' => $tardiesPerAbsence, 'actor' => $actorId]);
        (new Audit($this->database))->log($actorId, 'update_attendance_settings', 'attendance_settings', 1, "Opens {$earlyMinutes}m early; present through {$graceMinutes}m; absent at {$absentAfterMinutes}m; {$tardiesPerAbsence} tardies per absence");
        return ['early_check_in_minutes' => $earlyMinutes, 'grace_period_minutes' => $graceMinutes, 'absent_after_minutes' => $absentAfterMinutes, 'tardies_per_absence' => $tardiesPerAbsence];
    }
    public function policy(int $offeringId, int $actorId): array
    {
        $this->assertPolicyAccess($offeringId, $actorId);
        $statement_sql = 'SELECT class_offerings.id class_offering_id, class_offerings.component_type, courses.course_code, courses.title course_title,
                    sections.name section_name,
                    class_attendance_policies.early_check_in_minutes override_early_check_in_minutes,
                    class_attendance_policies.grace_period_minutes override_grace_period_minutes,
                    class_attendance_policies.absent_after_minutes override_absent_after_minutes,
                    class_attendance_policies.tardies_per_absence override_tardies_per_absence,
                    class_attendance_policies.updated_at override_updated_at,
                    CONCAT_WS(" ", users.first_name, users.middle_name, users.last_name) override_updated_by
             FROM class_offerings
             JOIN courses ON courses.id = class_offerings.course_id
             JOIN sections ON sections.id = class_offerings.section_id
             LEFT JOIN class_attendance_policies ON class_attendance_policies.class_offering_id = class_offerings.id
             LEFT JOIN users ON users.id = class_attendance_policies.updated_by
             WHERE class_offerings.id = :offering_id LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['offering_id' => $offeringId]);
        $subject = mysqli_fetch_assoc($statement) ?? false;
        if (!$subject) {
            throw new DomainException('The selected subject could not be found.');
        }
        $global = mysqli_fetch_assoc(mysqli_query(database_open($this->database), 'SELECT early_check_in_minutes, grace_period_minutes, absent_after_minutes, tardies_per_absence FROM attendance_settings WHERE id = 1')) ?? false;
        $hasOverride = $subject['override_grace_period_minutes'] !== null;
        $effective = $hasOverride ? ['early_check_in_minutes' => (int) $subject['override_early_check_in_minutes'], 'grace_period_minutes' => (int) $subject['override_grace_period_minutes'], 'absent_after_minutes' => (int) $subject['override_absent_after_minutes'], 'tardies_per_absence' => (int) $subject['override_tardies_per_absence']] : array_map('intval', $global);
        return ['subject' => ['id' => (int) $subject['class_offering_id'], 'course_code' => $subject['course_code'], 'course_title' => $subject['course_title'], 'section_name' => $subject['section_name']], 'uses_campus_default' => !$hasOverride, 'campus' => array_map('intval', $global), 'effective' => $effective, 'updated_at' => $subject['override_updated_at'], 'updated_by' => $subject['override_updated_by']];
    }
    public function updateSubjectPolicy(int $offeringId, bool $useCampusDefault, int $earlyMinutes, int $graceMinutes, int $absentAfterMinutes, int $tardiesPerAbsence, int $actorId): array
    {
        $this->assertPolicyAccess($offeringId, $actorId);
        $pdo = database_open($this->database);
        if ($useCampusDefault) {
            database_query($pdo, 'DELETE FROM class_attendance_policies WHERE class_offering_id = :offering_id', ['offering_id' => $offeringId]);
            (new Audit($this->database))->log($actorId, 'reset_class_attendance_policy', 'class_offering', $offeringId, 'Restored campus defaults');
        } else {
            $this->validatePolicy($earlyMinutes, $graceMinutes, $absentAfterMinutes, $tardiesPerAbsence);
            database_query($pdo, 'INSERT INTO class_attendance_policies
                    (class_offering_id, early_check_in_minutes, grace_period_minutes, absent_after_minutes, tardies_per_absence, updated_by)
                 VALUES (:offering_id, :early, :grace, :absent_after, :tardies, :actor)
                 ON DUPLICATE KEY UPDATE early_check_in_minutes = VALUES(early_check_in_minutes), grace_period_minutes = VALUES(grace_period_minutes),
                    absent_after_minutes = VALUES(absent_after_minutes), tardies_per_absence = VALUES(tardies_per_absence),
                    updated_by = VALUES(updated_by)', ['offering_id' => $offeringId, 'early' => $earlyMinutes, 'grace' => $graceMinutes, 'absent_after' => $absentAfterMinutes, 'tardies' => $tardiesPerAbsence, 'actor' => $actorId]);
            (new Audit($this->database))->log($actorId, 'update_class_attendance_policy', 'class_offering', $offeringId, "Opens {$earlyMinutes}m early; present through {$graceMinutes}m; absent at {$absentAfterMinutes}m; {$tardiesPerAbsence} tardies per absence");
        }
        return $this->policy($offeringId, $actorId);
    }
    public function offeringSelectorRows(int $actorId): array
    {
        [$accessSql, $params] = $this->accessScope($actorId);
        $statement_sql = 'SELECT class_offerings.id, courses.id course_id, courses.course_code, courses.title course_title,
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
             WHERE class_offerings.status = "active" AND ' . $accessSql . '
             ORDER BY courses.course_code, programs.code, sections.year_level, sections.section_code, school_years.starts_on DESC, semesters.starts_on';
        $statement = database_query(database_open($this->database), $statement_sql, $params);
        return mysqli_fetch_all($statement, MYSQLI_ASSOC);
    }
    private function studentAttendance(int $offeringId, int $studentId, string $date, int $actorId): array
    {
        $this->assertOfferingAccess($offeringId, $actorId);
        $statement_sql = 'SELECT users.id student_id, users.school_id, users.first_name, users.middle_name, users.last_name,
                    users.profile_image_path, attendance_records.id record_id, attendance_records.time_in,
                    attendance_records.time_out, COALESCE(attendance_records.status, "Unrecorded") status,
                    attendance_records.source, attendance_records.correction_reason, attendance_records.updated_at
             FROM users
             JOIN class_enrollments ON class_enrollments.student_id = users.id AND class_enrollments.class_offering_id = :offering_id
             LEFT JOIN attendance_records ON attendance_records.class_offering_id = class_enrollments.class_offering_id
                AND attendance_records.student_id = users.id AND attendance_records.attendance_date = :attendance_date
             WHERE users.id = :student_id AND class_enrollments.status = "enrolled"';
        $statement = database_query(database_open($this->database), $statement_sql, ['offering_id' => $offeringId, 'student_id' => $studentId, 'attendance_date' => $date]);
        $student = mysqli_fetch_assoc($statement) ?? false;
        if (!$student) {
            throw new DomainException('The selected student is not enrolled in that class.');
        }
        return $this->normalizeAttendanceStudent($student);
    }
    public function studentRecord(int $offeringId, int $studentId, string $date, int $actorId): array
    {
        return $this->studentAttendance($offeringId, $studentId, $date, $actorId);
    }
    private function normalizeAttendanceStudent(array $student): array
    {
        $student['student_id'] = (int) $student['student_id'];
        $student['record_id'] = $student['record_id'] !== null ? (int) $student['record_id'] : null;
        $student['student_name'] = trim(implode(' ', array_filter([$student['first_name'], $student['middle_name'] ?? null, $student['last_name']])));
        return $student;
    }
    public function assertOfferingAccess(int $offeringId, int $actorId): void
    {
        if ($offeringId < 1) {
            throw new DomainException('Select a valid subject.');
        }
        [$accessSql, $params] = $this->accessScope($actorId);
        $params['offering_id'] = $offeringId;
        $statement_sql = 'SELECT class_offerings.id FROM class_offerings
             WHERE class_offerings.id = :offering_id AND ' . $accessSql . ' LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, $params);
        if (!mysqli_fetch_column($statement, 0)) {
            throw new DomainException('You do not have access to manage attendance for that subject.');
        }
    }
    public function assertPolicyAccess(int $offeringId, int $actorId): void
    {
        if ($offeringId < 1) {
            throw new DomainException('Select a valid subject.');
        }
        $global = $this->hasGlobalPolicyAccess($actorId);
        $statement_sql = 'SELECT class_offerings.id FROM class_offerings
             WHERE class_offerings.id = :offering_id
               AND (:global_access = 1 OR EXISTS(
                    SELECT 1 FROM teacher_assignments
                    WHERE teacher_assignments.class_offering_id = class_offerings.id
                      AND teacher_assignments.teacher_id = :actor_id
               )) LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['offering_id' => $offeringId, 'global_access' => $global ? 1 : 0, 'actor_id' => $actorId]);
        if (!mysqli_fetch_column($statement, 0)) {
            throw new DomainException('You cannot configure attendance rules for that subject.');
        }
    }
    public function resolvedPolicy(int $offeringId): array
    {
        $statement_sql = 'SELECT COALESCE(class_attendance_policies.early_check_in_minutes, attendance_settings.early_check_in_minutes) early_check_in_minutes,
                    COALESCE(class_attendance_policies.grace_period_minutes, attendance_settings.grace_period_minutes) grace_period_minutes,
                    COALESCE(class_attendance_policies.absent_after_minutes, attendance_settings.absent_after_minutes) absent_after_minutes,
                    COALESCE(class_attendance_policies.tardies_per_absence, attendance_settings.tardies_per_absence) tardies_per_absence
             FROM attendance_settings
             LEFT JOIN class_attendance_policies ON class_attendance_policies.class_offering_id = :offering_id
             WHERE attendance_settings.id = 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['offering_id' => $offeringId]);
        $policy = mysqli_fetch_assoc($statement) ?? false;
        if (!$policy) {
            throw new DomainException('Attendance policy settings are unavailable.');
        }
        return array_map('intval', $policy);
    }
    private function validatePolicy(int $earlyMinutes, int $graceMinutes, int $absentAfterMinutes, int $tardiesPerAbsence): void
    {
        if ($earlyMinutes < 0 || $earlyMinutes > 60 || $graceMinutes < 0 || $graceMinutes > 120 || $absentAfterMinutes < 1 || $absentAfterMinutes > 240 || $absentAfterMinutes <= $graceMinutes || $tardiesPerAbsence < 1 || $tardiesPerAbsence > 20) {
            throw new DomainException('Absent-after minutes must be greater than the present grace period. Check all attendance rule values.');
        }
    }
    private function accessScope(int $actorId): array
    {
        if ($this->hasGlobalAccess($actorId)) {
            return ['1 = 1', []];
        }
        return ['EXISTS(SELECT 1 FROM teacher_assignments attendance_scope WHERE attendance_scope.class_offering_id = class_offerings.id AND attendance_scope.teacher_id = :attendance_actor_id)', ['attendance_actor_id' => $actorId]];
    }
    private function ensureSession(int $offeringId, string $date): int
    {
        $pdo = database_open($this->database);
        $statement_sql = 'INSERT INTO attendance_sessions (class_offering_id, attendance_date)
             VALUES (:offering_id, :attendance_date)
             ON DUPLICATE KEY UPDATE id = id';
        $statement = database_query($pdo, $statement_sql, ['offering_id' => $offeringId, 'attendance_date' => $date]);
        // Resolve the actual parent row explicitly. Prepared upserts on an
        // existing row do not report a reliable insert ID on every host driver.
        $session = database_query($pdo, 'SELECT id FROM attendance_sessions WHERE class_offering_id=? AND attendance_date=? FOR UPDATE', [$offeringId, $date]);
        $id = (int) mysqli_fetch_column($session);
        if ($id < 1) {
            throw new RuntimeException('The attendance session could not be resolved.');
        }
        return $id;
    }
    public function studentAttendanceProfile(int $studentId, int $actorId): array
    {
        if (!permission_can_correct_attendance($this->database)) {
            throw new DomainException('You do not have permission to view class attendance.');
        }
        $pdo = database_open($this->database);
        [$scopeSql, $scopeParams] = $this->accessScope($actorId);
        $canViewCompliance = $this->hasGlobalAccess($actorId) && auth_can_any($this->database, AUTH_STUDENT_COMPLIANCE_PERMISSIONS);
        $identityScope = $this->hasGlobalAccess($actorId) ? '1=1' : 'EXISTS (
            SELECT 1 FROM class_enrollments JOIN class_offerings ON class_offerings.id=class_enrollments.class_offering_id
            WHERE class_enrollments.student_id=users.id AND class_enrollments.status="enrolled" AND ' . $scopeSql . ')';
        $studentStmt_sql = 'SELECT users.id, users.school_id, users.first_name, users.middle_name, users.last_name, users.email,
                    users.profile_image_path, users.status, roles.name role_name,
                    departments.id department_id, departments.code department_code, departments.name department_name,
                    programs.id program_id, programs.code program_code, programs.name program_name,
                    sections.id section_id, sections.name section_name, sections.year_level,
                    rfid_cards.uid rfid_uid, rfid_cards.status rfid_status
             FROM users
             JOIN roles ON roles.id = users.role_id
             LEFT JOIN departments ON departments.id = users.department_id
             LEFT JOIN programs ON programs.id = users.program_id
             LEFT JOIN sections ON sections.id = users.section_id
             LEFT JOIN rfid_cards ON rfid_cards.user_id = users.id
             WHERE users.id = :id AND ' . $identityScope . ' LIMIT 1';
        $studentStmt = database_query($pdo, $studentStmt_sql, ['id' => $studentId] + $scopeParams);
        $student = mysqli_fetch_assoc($studentStmt) ?? false;
        if (!$student) {
            throw new DomainException('The student is not available in your permitted classes.');
        }
        $classesStmt_sql = 'SELECT class_offerings.id class_offering_id, courses.course_code, courses.title course_title,
                    sections.name section_name, rooms.room_code,
                    (SELECT GROUP_CONCAT(CONCAT(users.first_name, " ", users.last_name) SEPARATOR ", ")
                     FROM teacher_assignments JOIN users ON users.id = teacher_assignments.teacher_id
                     WHERE teacher_assignments.class_offering_id = class_offerings.id) teacher_names,
                    (SELECT COUNT(*) FROM attendance_records WHERE attendance_records.class_offering_id = class_offerings.id AND attendance_records.student_id = class_enrollments.student_id AND attendance_records.status = "Present") present_count,
                    (SELECT COUNT(*) FROM attendance_records WHERE attendance_records.class_offering_id = class_offerings.id AND attendance_records.student_id = class_enrollments.student_id AND attendance_records.status = "Late") late_count,
                    (SELECT COUNT(*) FROM attendance_records WHERE attendance_records.class_offering_id = class_offerings.id AND attendance_records.student_id = class_enrollments.student_id AND attendance_records.status = "Absent") absent_count,
                    (SELECT COUNT(*) FROM attendance_records WHERE attendance_records.class_offering_id = class_offerings.id AND attendance_records.student_id = class_enrollments.student_id AND attendance_records.status = "Excused") excused_count
             FROM class_enrollments
             JOIN class_offerings ON class_offerings.id = class_enrollments.class_offering_id
             JOIN courses ON courses.id = class_offerings.course_id
             JOIN sections ON sections.id = class_offerings.section_id
             LEFT JOIN rooms ON rooms.id = class_offerings.room_id
             WHERE ' . $scopeSql . ' AND class_enrollments.student_id = :student_id AND class_enrollments.status = "enrolled" AND class_offerings.status = "active"
             ORDER BY courses.course_code';
        $classesStmt = database_query($pdo, $classesStmt_sql, ['student_id' => $studentId] + $scopeParams);
        $enrolledClasses = mysqli_fetch_all($classesStmt, MYSQLI_ASSOC);
        $recentStmt_sql = 'SELECT attendance_records.id, attendance_records.class_offering_id, courses.course_code, courses.title course_title,
                    attendance_records.attendance_date, attendance_records.time_in, attendance_records.time_out,
                    attendance_records.status, attendance_records.source, attendance_records.notes, attendance_records.correction_reason
             FROM attendance_records
             JOIN class_offerings ON class_offerings.id = attendance_records.class_offering_id
             JOIN courses ON courses.id = class_offerings.course_id
             WHERE ' . $scopeSql . ' AND attendance_records.student_id = :student_id
             ORDER BY attendance_records.attendance_date DESC, attendance_records.created_at DESC
             LIMIT 10';
        $recentStmt = database_query($pdo, $recentStmt_sql, ['student_id' => $studentId] + $scopeParams);
        $recentRecords = mysqli_fetch_all($recentStmt, MYSQLI_ASSOC);
        $compliance = $canViewCompliance ? (new Compliance($this->database))->forStudent($studentId) : null;
        if (!auth_can($this->database, 'manage_rfid')) {
            $student['rfid_uid'] = null;
            $student['rfid_status'] = null;
        }
        return ['student' => $student, 'classes' => $enrolledClasses, 'recent_records' => $recentRecords, 'compliance' => $compliance, 'can_view_compliance' => $canViewCompliance];
    }
}
