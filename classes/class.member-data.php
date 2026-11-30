<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.grade-origin.php';
require_once __DIR__ . '/class.class-roster.php';
require_once __DIR__ . '/class.directory-profile.php';
require_once __DIR__ . '/class.seat-plan.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.academic-calendar.php';
require_once __DIR__ . '/class.event.php';
require_once __DIR__ . '/class.shared-grade.php';
require_once __DIR__ . '/class.compliance.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/class.attendance.php';
require_once __DIR__ . '/class.grade.php';
require_once __DIR__ . '/class.schedule.php';
require_once __DIR__ . '/class.event-access.php';
require_once __DIR__ . '/class.recollection.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/class.message.php';
require_once __DIR__ . '/class.user.php';
final class MemberData
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function dataFor(string $page, array $user, array $input): array
    {
        $pdo = database_open($this->database);
        $id = (int) $user['id'];
        return match ($page) {
            'dashboard' => $this->dashboard($pdo, $user),
            'attendance' => $this->attendance($pdo, $user, $input),
            'grades' => $this->grades($pdo, $user, $input),
            'schedule' => ['schedules' => $this->scheduleRows($pdo, $user)],
            'class-roster' => ['rosterSubject' => (new ClassRoster($this->database))->subject((int) ($input['offering_id'] ?? 0), $id)],
            'seat-plans' => $this->seatPlans($user, $input),
            'events' => ['events' => $this->events($pdo, $user)],
            'recollections' => ['recollections' => $this->recollections($pdo, $user)],
            'compliance' => $this->compliance($user, $input),
            'messages' => ['roles' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM roles ORDER BY name'), MYSQLI_ASSOC), 'sections' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM sections WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC)],
            'people' => [],
            'directory_profile', 'profile' => ['viewedProfile' => isset($input['user_id']) && (int) $input['user_id'] > 0 || isset($input['id']) && (int) $input['id'] > 0 ? (new DirectoryProfile($this->database))->profile($user, (int) ($input['user_id'] ?? $input['id'] ?? 0), $input) : null, 'rfid' => $this->single($pdo, 'SELECT uid, status, assigned_at FROM rfid_cards WHERE user_id = :id LIMIT 1', ['id' => $id])],
            default => [],
        };
    }
    private function seatPlans(array $user, array $input): array
    {
        $subjects = (new SeatPlan($this->database))->subjects((int) $user['id']);
        $selectedId = (int) ($input['offering_id'] ?? 0);
        $selectedSubject = null;
        if ($selectedId > 0) {
            foreach ($subjects as $subject) {
                if ((int) $subject['id'] === $selectedId) {
                    $selectedSubject = $subject;
                    break;
                }
            }
            if (!$selectedSubject) {
                throw new DomainException('That subject is not assigned to you.');
            }
        }
        return ['seatPlanSubjects' => $subjects, 'selectedSeatPlanSubject' => $selectedSubject];
    }
    private function dashboard(mysqli $pdo, array $user): array
    {
        $id = (int) $user['id'];
        $data = ['schedule' => auth_can($this->database, 'view_schedule') ? $this->scheduleRows($pdo, $user) : [], 'events' => auth_can_any($this->database, ['view_events', 'manage_events']) ? $this->events($pdo, $user) : [], 'recollections' => auth_can_any($this->database, ['view_recollections', 'manage_recollections']) ? $this->recollections($pdo, $user) : [], 'unread' => auth_can($this->database, 'view_messages') ? (int) $this->single($pdo, 'SELECT COUNT(*) total FROM message_recipients WHERE user_id=:id AND deleted_at IS NULL AND read_at IS NULL', ['id' => $id])['total'] : null, 'calendar_sections' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT id, name FROM sections WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC), 'department_day_policies' => (new AcademicCalendar($this->database))->policies(), 'eventFeed' => auth_can_any($this->database, ['view_events', 'manage_events']) ? (new Event($this->database))->feed($id, null, 50) : [], 'categorizedEvents' => auth_can_any($this->database, ['view_events', 'manage_events']) ? (new Event($this->database))->categorized($id) : []];
        if ($user['role_name'] === 'Student') {
            $data['attendanceSummary'] = auth_can($this->database, 'view_attendance') ? $this->all($pdo, 'SELECT status, COUNT(*) total FROM attendance_records WHERE student_id = :id GROUP BY status', ['id' => $id]) : [];
            $data['latestGrades'] = auth_can($this->database, 'view_grades') ? $this->all($pdo, 'SELECT grades.overall, grades.status, courses.course_code, courses.title FROM ' . (new SharedGrade($this->database))->grades() . ' grades JOIN ' . (new SharedGrade($this->database))->subjects() . ' class_offerings ON class_offerings.id = grades.class_offering_id JOIN courses ON courses.id = class_offerings.course_id WHERE grades.student_id = :id ORDER BY grades.updated_at DESC LIMIT 5', ['id' => $id]) : [];
            $data['compliance'] = auth_can($this->database, 'view_compliance') ? (new Compliance($this->database))->forStudent($id) : ['total_deficiencies' => null, 'absences' => null, 'tardies' => null, 'missed_events' => null, 'missed_recollections' => null];
        } else {
            $data['assignedClasses'] = auth_can($this->database, 'view_schedule') ? $this->all($pdo, 'SELECT courses.course_code, sections.name section_name FROM teacher_assignments JOIN class_offerings ON class_offerings.id = teacher_assignments.class_offering_id JOIN courses ON courses.id = class_offerings.course_id JOIN sections ON sections.id = class_offerings.section_id WHERE teacher_assignments.teacher_id = :id', ['id' => $id]) : [];
        }
        return $data;
    }
    private function attendance(mysqli $pdo, array $user, array $input): array
    {
        $id = (int) $user['id'];
        $offeringId = max(0, (int) ($input['offering_id'] ?? 0));
        $selectedSubject = $this->hasRole($user, 'Student') && $offeringId ? $this->personalSubject($pdo, $id, $offeringId) : null;
        $recordSql = 'SELECT attendance_records.*, courses.course_code, courses.title
                      FROM attendance_records
                      JOIN class_offerings ON class_offerings.id = attendance_records.class_offering_id
                      JOIN courses ON courses.id = class_offerings.course_id
                      WHERE student_id = :id';
        $recordParams = ['id' => $id];
        if ($selectedSubject) {
            $recordSql .= ' AND attendance_records.class_offering_id = :offering_id';
            $recordParams['offering_id'] = $offeringId;
        }
        $recordSql .= ' ORDER BY attendance_date DESC';
        return ['offerings' => permission_can_correct_attendance($this->database) ? (new Attendance($this->database))->offeringSelectorRows($id) : [], 'records' => $this->hasRole($user, 'Student') ? $this->all($pdo, $recordSql, $recordParams) : [], 'selectedAttendanceSubject' => $selectedSubject];
    }
    private function grades(mysqli $pdo, array $user, array $input): array
    {
        $id = (int) $user['id'];
        if ($this->hasRole($user, 'Student')) {
            $offeringId = max(0, (int) ($input['offering_id'] ?? 0));
            $selectedSubject = null;
            if ($offeringId) {
                $lookup_sql = 'SELECT s.id,c.course_code,c.title course_title,se.name section_name FROM class_offerings o JOIN ' . (new SharedGrade($this->database))->subjects() . ' s ON ' . (new SharedGrade($this->database))->same('o', 's') . ' JOIN courses c ON c.id=s.course_id JOIN sections se ON se.id=s.section_id WHERE o.id=? AND ' . (new SharedGrade($this->database))->studentScope('s', '?');
                $lookup = database_query($pdo, $lookup_sql, [$offeringId, $id]);
                $selectedSubject = mysqli_fetch_assoc($lookup) ?? false ?: null;
                if (!$selectedSubject) {
                    throw new DomainException('You do not have access to that subject.');
                }
                $offeringId = (int) $selectedSubject['id'];
            }
            $gradeSql = 'SELECT grades.id grade_id, grades.id, grades.prelim, grades.midterm, grades.final, grades.overall, grades.status,
                                class_offerings.id class_offering_id, class_offerings.component_type, courses.course_code, courses.title,
                                sections.name section_name, semesters.name semester_name, school_years.name school_year_name,
                                subject_teachers.teacher_names
                         FROM ' . (new SharedGrade($this->database))->enrollments() . ' class_enrollments
                         JOIN ' . (new SharedGrade($this->database))->subjects() . ' class_offerings ON class_offerings.id = class_enrollments.class_offering_id
                         JOIN courses ON courses.id = class_offerings.course_id
                         JOIN sections ON sections.id = class_offerings.section_id
                         JOIN semesters ON semesters.id=class_offerings.semester_id
                         JOIN school_years ON school_years.id=semesters.school_year_id
                         LEFT JOIN (
                             SELECT teacher_offerings.course_id, teacher_offerings.section_id, teacher_offerings.semester_id,
                                    GROUP_CONCAT(DISTINCT CONCAT_WS(" ", teachers.first_name, NULLIF(teachers.middle_name,""), teachers.last_name)
                                        ORDER BY teachers.last_name, teachers.first_name, teachers.middle_name SEPARATOR ", ") teacher_names
                             FROM teacher_assignments
                             JOIN class_offerings teacher_offerings ON teacher_offerings.id=teacher_assignments.class_offering_id
                             JOIN users teachers ON teachers.id=teacher_assignments.teacher_id
                             GROUP BY teacher_offerings.course_id, teacher_offerings.section_id, teacher_offerings.semester_id
                         ) subject_teachers ON ' . (new SharedGrade($this->database))->same('subject_teachers', 'class_offerings') . '
                         LEFT JOIN ' . (new SharedGrade($this->database))->grades() . ' grades ON grades.class_offering_id = class_offerings.id AND grades.student_id = class_enrollments.student_id
                         WHERE class_enrollments.student_id = :id AND class_enrollments.status = "enrolled"';
            $gradeParams = ['id' => $id];
            if ($selectedSubject) {
                $gradeSql .= ' AND class_offerings.id = :offering_id';
                $gradeParams['offering_id'] = $offeringId;
            }
            $gradeSql .= ' ORDER BY courses.course_code';
            return ['gradeRows' => array_map((new GradeOrigin($this->database))->annotate(...),$this->all($pdo, $gradeSql, $gradeParams)), 'offerings' => auth_can($this->database, 'manage_grades') ? (new Grade($this->database))->offeringSelectorRows($id) : [], 'selectedGradeSubject' => $selectedSubject];
        }
        return ['gradeRows' => [], 'offerings' => auth_can($this->database, 'manage_grades') ? (new Grade($this->database))->offeringSelectorRows($id) : [], 'selectedGradeSubject' => null];
    }
    private function personalSubject(mysqli $pdo, int $studentId, int $offeringId): ?array
    {
        return $this->single($pdo, 'SELECT class_offerings.id, courses.course_code, courses.title course_title,
                    programs.code program_code, programs.name program_name, sections.name section_name,
                    school_years.name school_year_name, semesters.name semester_name,
                    semesters.starts_on term_starts_on, semesters.ends_on term_ends_on
             FROM class_enrollments
             JOIN class_offerings ON class_offerings.id = class_enrollments.class_offering_id
             JOIN courses ON courses.id = class_offerings.course_id
             JOIN sections ON sections.id = class_offerings.section_id
             JOIN programs ON programs.id = sections.program_id
             JOIN semesters ON semesters.id = class_offerings.semester_id
             JOIN school_years ON school_years.id = semesters.school_year_id
             WHERE class_enrollments.student_id = :student_id AND class_enrollments.class_offering_id = :offering_id
               AND class_enrollments.status = "enrolled" LIMIT 1', ['student_id' => $studentId, 'offering_id' => $offeringId]);
    }
    private function scheduleRows(mysqli $pdo, array $user): array
    {
        return (new Schedule($this->database))->forViewer($user);
    }
    private function events(mysqli $pdo, array $user): array
    {
        return $this->all($pdo, 'SELECT events.*, ep.is_required, ea.status attendance_status FROM events LEFT JOIN event_participants ep ON ep.event_id=events.id AND ep.user_id=:participant LEFT JOIN event_attendance ea ON ea.event_id=events.id AND ea.user_id=:attendance WHERE ' . (new EventAccess($this->database))->visibleCondition((int) $user['id']) . ' ORDER BY event_date DESC', ['participant' => $user['id'], 'attendance' => $user['id']]);
    }
    private function recollections(mysqli $pdo, array $user): array
    {
        $userId = (int) $user['id'];
        return $this->all($pdo, 'SELECT DISTINCT recollections.*, sections.name section_name,
                recollection_attendance.status attendance_status
            FROM recollections
            JOIN sections ON sections.id = recollections.section_id
            LEFT JOIN recollection_attendance
              ON recollection_attendance.recollection_id = recollections.id
             AND recollection_attendance.user_id = :attendance_user_id
            WHERE ' . (new Recollection($this->database))->involvementCondition($userId) . '
            ORDER BY recollections.date DESC, recollections.start_time DESC', ['attendance_user_id' => $userId]);
    }
    private function compliance(array $user, array $input): array
    {
        $pdo = database_open($this->database);
        $userId = (int) $user['id'];
        $isTeacherView = $this->hasRole($user, 'Teacher');
        if ($this->hasRole($user, 'Student') && !$isTeacherView) {
            return ['complianceRows' => [(new Compliance($this->database))->forStudent($userId)], 'subjectComplianceRows' => (new Compliance($this->database))->bySubjectForStudent($userId), 'compliancePagination' => null, 'isTeacherCompliance' => false, 'isStudentCompliance' => true, 'programs' => [], 'sections' => [], 'filters' => ['q' => '', 'program_id' => 0, 'section_id' => 0]];
        }
        $query = trim((string) ($input['q'] ?? ''));
        $sectionId = (int) ($input['section_id'] ?? 0) ?: null;
        $programId = (int) ($input['program_id'] ?? 0) ?: null;
        $total = $isTeacherView ? (new Compliance($this->database))->countForTeacher($userId, $sectionId, $query) : (new Compliance($this->database))->count($sectionId, $programId, $query);
        $perPage = 50;
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($input['compliance_page'] ?? 1)), $pages);
        $offset = ($page - 1) * $perPage;
        return ['complianceRows' => $isTeacherView ? (new Compliance($this->database))->forTeacher($userId, $sectionId, $query, $perPage, $offset) : (new Compliance($this->database))->all($sectionId, $programId, $query, $perPage, $offset), 'compliancePagination' => ['total' => $total, 'page' => $page, 'pages' => $pages, 'from' => $total === 0 ? 0 : $offset + 1, 'to' => min($offset + $perPage, $total)], 'isTeacherCompliance' => $isTeacherView, 'isStudentCompliance' => false, 'programs' => mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM programs WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC), 'sections' => $isTeacherView ? mysqli_fetch_all(mysqli_query($pdo, "SELECT DISTINCT sections.* FROM teacher_assignments JOIN class_offerings ON class_offerings.id = teacher_assignments.class_offering_id JOIN sections ON sections.id = class_offerings.section_id WHERE teacher_assignments.teacher_id = {$userId} AND sections.status = 'active' ORDER BY sections.name"), MYSQLI_ASSOC) : mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM sections WHERE status = "active" ORDER BY name'), MYSQLI_ASSOC), 'filters' => ['q' => $query, 'program_id' => $programId ?? 0, 'section_id' => $sectionId ?? 0]];
    }
    private function all(mysqli $pdo, string $sql, array $params = []): array
    {
        $statement_sql = $sql;
        $statement = database_query($pdo, $statement_sql, $params);
        return mysqli_fetch_all($statement, MYSQLI_ASSOC);
    }
    private function single(mysqli $pdo, string $sql, array $params = []): ?array
    {
        $statement_sql = $sql;
        $statement = database_query($pdo, $statement_sql, $params);
        return mysqli_fetch_assoc($statement) ?? false ?: null;
    }
    private function hasRole(array $user, string $role): bool
    {
        return in_array($role, $user['role_names'] ?? [$user['role_name']], true);
    }
}
