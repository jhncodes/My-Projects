<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.recollection-roster.php';
final class Compliance
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function forTeacher(int $teacherId, ?int $sectionId = null, ?string $query = null, ?int $limit = null, int $offset = 0, ?int $offeringId = null, ?int $studentId = null): array
    {
        $where = ['teacher_assignments.teacher_id = :teacher_id', 'class_enrollments.status = "enrolled"', 'class_offerings.status = "active"', 'users.status = "active"'];
        $params = ['teacher_id' => $teacherId];
        if ($offeringId) {
            $where[] = 'class_offerings.id = :offering_id';
            $params['offering_id'] = $offeringId;
        }
        if ($studentId) {
            $where[] = 'users.id = :student_id';
            $params['student_id'] = $studentId;
        }
        if ($sectionId && $sectionId > 0) {
            $where[] = 'class_offerings.section_id = :section_id';
            $params['section_id'] = $sectionId;
        }
        if (trim((string) $query) !== '') {
            $where[] = '(users.school_id LIKE :query_school_id OR users.first_name LIKE :query_first_name OR users.last_name LIKE :query_last_name OR CONCAT_WS(" ", users.first_name, users.last_name) LIKE :query_full_name OR courses.course_code LIKE :query_course)';
            $value = mb_substr(trim((string) $query), 0, 100) . '%';
            $params['query_school_id'] = $value;
            $params['query_first_name'] = $value;
            $params['query_last_name'] = $value;
            $params['query_full_name'] = $value;
            $params['query_course'] = $value;
        }
        $sql = 'SELECT users.id, users.school_id,
                       CONCAT(users.first_name, " ", users.last_name) AS student_name,
                       sections.name AS section_name,
                       class_offerings.id AS class_offering_id,
                       courses.course_code,
                       courses.title AS course_title,
                       COALESCE(class_attendance_policies.tardies_per_absence, attendance_settings.tardies_per_absence) AS effective_tardies_per_absence,
                       SUM(CASE WHEN attendance_records.status = "Absent" THEN 1 ELSE 0 END) AS absences,
                       SUM(CASE WHEN attendance_records.status = "Late" THEN 1 ELSE 0 END) AS tardies,
                       (SELECT COUNT(*) FROM event_attendance ea JOIN event_participants ep ON ep.event_id = ea.event_id AND ep.user_id = ea.user_id JOIN events required_event ON required_event.id=ea.event_id WHERE ea.user_id = users.id AND ep.is_required = 1 AND required_event.attendance_required=1 AND required_event.is_announcement=0 AND required_event.status="closed" AND ea.status IN ("Absent", "Incomplete")) AS missed_events,
                       (SELECT COUNT(*) FROM recollection_attendance ra JOIN recollections rrc ON rrc.id=ra.recollection_id WHERE ra.user_id = users.id AND ' . (new RecollectionRoster($this->database))->deficiencyCondition('ra','rrc') . ') AS missed_recollections
                FROM teacher_assignments
                JOIN class_offerings ON class_offerings.id = teacher_assignments.class_offering_id
                JOIN courses ON courses.id = class_offerings.course_id
                JOIN class_enrollments ON class_enrollments.class_offering_id = class_offerings.id
                JOIN users ON users.id = class_enrollments.student_id
                JOIN sections ON sections.id = class_offerings.section_id
                JOIN attendance_settings ON attendance_settings.id = 1
                LEFT JOIN class_attendance_policies ON class_attendance_policies.class_offering_id = class_offerings.id
                LEFT JOIN attendance_records
                  ON attendance_records.class_offering_id = class_offerings.id
                 AND attendance_records.student_id = users.id
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY users.id, users.school_id, users.first_name, users.last_name,
                         sections.name, class_offerings.id, courses.course_code, courses.title,
                         class_attendance_policies.tardies_per_absence, attendance_settings.tardies_per_absence
                ORDER BY courses.course_code, sections.name, student_name';
        if ($limit !== null) {
            $limit = max(1, min(500, $limit));
            $offset = max(0, $offset);
            $sql .= " LIMIT {$limit} OFFSET {$offset}";
        }
        $statement_sql = $sql;
        $statement = database_query(database_open($this->database), $statement_sql, $params);
        return $this->withTotals(mysqli_fetch_all($statement, MYSQLI_ASSOC));
    }
    public function countForTeacher(int $teacherId, ?int $sectionId = null, ?string $query = null): int
    {
        $where = ['teacher_assignments.teacher_id = :teacher_id', 'class_enrollments.status = "enrolled"', 'class_offerings.status = "active"', 'users.status = "active"'];
        $params = ['teacher_id' => $teacherId];
        if ($sectionId && $sectionId > 0) {
            $where[] = 'class_offerings.section_id = :section_id';
            $params['section_id'] = $sectionId;
        }
        if (trim((string) $query) !== '') {
            $where[] = '(users.school_id LIKE :query_school_id OR users.first_name LIKE :query_first_name OR users.last_name LIKE :query_last_name OR CONCAT_WS(" ", users.first_name, users.last_name) LIKE :query_full_name OR courses.course_code LIKE :query_course)';
            $value = mb_substr(trim((string) $query), 0, 100) . '%';
            $params['query_school_id'] = $value;
            $params['query_first_name'] = $value;
            $params['query_last_name'] = $value;
            $params['query_full_name'] = $value;
            $params['query_course'] = $value;
        }
        $statement_sql = 'SELECT COUNT(*)
             FROM teacher_assignments
             JOIN class_offerings ON class_offerings.id = teacher_assignments.class_offering_id
             JOIN courses ON courses.id = class_offerings.course_id
             JOIN class_enrollments ON class_enrollments.class_offering_id = class_offerings.id
             JOIN users ON users.id = class_enrollments.student_id
             WHERE ' . implode(' AND ', $where);
        $statement = database_query(database_open($this->database), $statement_sql, $params);
        return (int) mysqli_fetch_column($statement, 0);
    }
    public function bySubjectForStudent(int $studentId): array
    {
        $statement_sql = 'SELECT class_offerings.id AS class_offering_id,
                    courses.course_code, courses.title AS course_title,
                    sections.name AS section_name,
                    SUM(CASE WHEN attendance_records.status = "Absent" THEN 1 ELSE 0 END) AS absences,
                    SUM(CASE WHEN attendance_records.status = "Late" THEN 1 ELSE 0 END) AS tardies,
                    COALESCE(class_attendance_policies.tardies_per_absence, attendance_settings.tardies_per_absence) AS effective_tardies_per_absence
             FROM class_enrollments
             JOIN class_offerings ON class_offerings.id = class_enrollments.class_offering_id
             JOIN courses ON courses.id = class_offerings.course_id
             JOIN sections ON sections.id = class_offerings.section_id
             JOIN attendance_settings ON attendance_settings.id = 1
             LEFT JOIN class_attendance_policies ON class_attendance_policies.class_offering_id = class_offerings.id
             LEFT JOIN attendance_records
               ON attendance_records.class_offering_id = class_offerings.id
              AND attendance_records.student_id = class_enrollments.student_id
             WHERE class_enrollments.student_id = :student_id
               AND class_enrollments.status = "enrolled"
               AND class_offerings.status = "active"
             GROUP BY class_offerings.id, courses.course_code, courses.title, sections.name,
                      class_attendance_policies.tardies_per_absence, attendance_settings.tardies_per_absence
             ORDER BY courses.course_code, sections.name';
        $statement = database_query(database_open($this->database), $statement_sql, ['student_id' => $studentId]);
        $rows = mysqli_fetch_all($statement, MYSQLI_ASSOC);
        foreach ($rows as &$row) {
            $threshold = max(1, (int) $row['effective_tardies_per_absence']);
            $row['tardy_equivalent'] = intdiv((int) $row['tardies'], $threshold);
            $row['class_deficiencies'] = (int) $row['absences'] + $row['tardy_equivalent'];
        }
        unset($row);
        return $rows;
    }
    public function all(?int $sectionId = null, ?int $programId = null, ?string $query = null, ?int $limit = null, int $offset = 0, ?int $studentId = null): array
    {
        $pdo = database_open($this->database);
        $sql = 'SELECT users.id, users.school_id, users.first_name, users.last_name,
                       CONCAT(users.first_name, " ", users.last_name) AS student_name,
                       sections.name AS section_name
                FROM users
                LEFT JOIN sections ON sections.id = users.section_id
                WHERE EXISTS(SELECT 1 FROM user_roles WHERE user_roles.user_id = users.id AND user_roles.role_id = 3)
                  AND users.status = "active"';
        $params = [];
        if ($studentId) {
            $sql .= ' AND users.id = :student_id';
            $params['student_id'] = $studentId;
        }
        if ($sectionId) {
            $sql .= ' AND users.section_id = :section_id';
            $params['section_id'] = $sectionId;
        }
        if ($programId) {
            $sql .= ' AND users.program_id = :program_id';
            $params['program_id'] = $programId;
        }
        if (trim((string) $query) !== '') {
            $sql .= ' AND (users.school_id LIKE :query_school_id OR users.first_name LIKE :query_first_name OR users.last_name LIKE :query_last_name OR CONCAT_WS(" ", users.first_name, users.last_name) LIKE :query_full_name)';
            $value = mb_substr(trim((string) $query), 0, 100) . '%';
            $params['query_school_id'] = $value;
            $params['query_first_name'] = $value;
            $params['query_last_name'] = $value;
            $params['query_full_name'] = $value;
        }
        $sql .= ' ORDER BY users.last_name, users.first_name';
        if ($limit !== null) {
            $limit = max(1, min(500, $limit));
            $offset = max(0, $offset);
            $sql .= " LIMIT {$limit} OFFSET {$offset}";
        }
        $statement_sql = $sql;
        $statement = database_query($pdo, $statement_sql, $params);
        $students = mysqli_fetch_all($statement, MYSQLI_ASSOC);
        if (!$students) {
            return [];
        }
        $studentIds = array_map(static fn($s) => (int) $s['id'], $students);
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        // Batch fetch class attendance
        $attStmt_sql = "SELECT student_id,\r\n                    SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absences,\r\n                    SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) AS tardies\r\n             FROM attendance_records\r\n             WHERE student_id IN ({$placeholders})\r\n             GROUP BY student_id";
        $attStmt = database_query($pdo, $attStmt_sql, $studentIds);
        $attMap = [];
        foreach (mysqli_fetch_all($attStmt, MYSQLI_ASSOC) as $r) {
            $attMap[(int) $r['student_id']] = $r;
        }
        // Batch fetch event absences
        $evtStmt_sql = "SELECT ea.user_id, COUNT(*) AS missed_events\r\n             FROM event_attendance ea\r\n             JOIN event_participants ep ON ep.event_id = ea.event_id AND ep.user_id = ea.user_id\r\n             JOIN events required_event ON required_event.id=ea.event_id\r\n             WHERE ea.user_id IN ({$placeholders}) AND ep.is_required = 1 AND required_event.attendance_required=1 AND required_event.is_announcement=0 AND required_event.status='closed' AND ea.status IN ('Absent', 'Incomplete')\r\n             GROUP BY ea.user_id";
        $evtStmt = database_query($pdo, $evtStmt_sql, $studentIds);
        $evtMap = [];
        foreach (mysqli_fetch_all($evtStmt, MYSQLI_ASSOC) as $r) {
            $evtMap[(int) $r['user_id']] = (int) $r['missed_events'];
        }
        // Batch fetch recollection absences
        $recStmt_sql = 'SELECT ra.user_id,COUNT(*) missed_recollections FROM recollection_attendance ra JOIN recollections rrc ON rrc.id=ra.recollection_id WHERE ra.user_id IN (' . $placeholders . ') AND ' . (new RecollectionRoster($this->database))->deficiencyCondition('ra','rrc') . ' GROUP BY ra.user_id';
        $recStmt = database_query($pdo, $recStmt_sql, $studentIds);
        $recMap = [];
        foreach (mysqli_fetch_all($recStmt, MYSQLI_ASSOC) as $r) {
            $recMap[(int) $r['user_id']] = (int) $r['missed_recollections'];
        }
        foreach ($students as &$student) {
            $sid = (int) $student['id'];
            $student['absences'] = (int) ($attMap[$sid]['absences'] ?? 0);
            $student['tardies'] = (int) ($attMap[$sid]['tardies'] ?? 0);
            $student['missed_events'] = (int) ($evtMap[$sid] ?? 0);
            $student['missed_recollections'] = (int) ($recMap[$sid] ?? 0);
        }
        unset($student);
        return $this->withTotals($students);
    }
    private function withTotals(array $rows): array
    {
        $threshold = (int) mysqli_fetch_column(mysqli_query(database_open($this->database), 'SELECT tardies_per_absence FROM attendance_settings WHERE id = 1'), 0);
        foreach ($rows as &$row) {
            $rowThreshold = max(1, (int) ($row['effective_tardies_per_absence'] ?? $threshold));
            $row['tardy_equivalent'] = intdiv((int) $row['tardies'], $rowThreshold);
            $row['total_deficiencies'] = (int) $row['absences'] + $row['tardy_equivalent'] + (int) $row['missed_events'] + (int) $row['missed_recollections'];
        }
        unset($row);
        return $rows;
    }
    public function forStudent(int $studentId): array
    {
        return $this->all(null, null, null, 1, 0, $studentId)[0] ?? ['absences' => 0, 'tardies' => 0, 'tardy_equivalent' => 0, 'missed_events' => 0, 'missed_recollections' => 0, 'total_deficiencies' => 0];
    }
    public function count(?int $sectionId = null, ?int $programId = null, ?string $query = null): int
    {
        $sql = 'SELECT COUNT(*) FROM users
                WHERE EXISTS(SELECT 1 FROM user_roles WHERE user_roles.user_id = users.id AND user_roles.role_id = 3)
                  AND users.status = "active"';
        $params = [];
        if ($sectionId) {
            $sql .= ' AND section_id = :section_id';
            $params['section_id'] = $sectionId;
        }
        if ($programId) {
            $sql .= ' AND program_id = :program_id';
            $params['program_id'] = $programId;
        }
        if (trim((string) $query) !== '') {
            $sql .= ' AND (school_id LIKE :query_school_id OR first_name LIKE :query_first_name OR last_name LIKE :query_last_name OR CONCAT_WS(" ", first_name, last_name) LIKE :query_full_name)';
            $value = mb_substr(trim((string) $query), 0, 100) . '%';
            foreach (['query_school_id', 'query_first_name', 'query_last_name', 'query_full_name'] as $field) {
                $params[$field] = $value;
            }
        }
        $statement_sql = $sql;
        $statement = database_query(database_open($this->database), $statement_sql, $params);
        return (int) mysqli_fetch_column($statement, 0);
    }
    public function countDeficient(): int
    {
        $threshold = max(1, (int) mysqli_fetch_column(mysqli_query(database_open($this->database), 'SELECT tardies_per_absence FROM attendance_settings WHERE id = 1'), 0));
        $sql = 'SELECT COUNT(*) FROM (
                    SELECT users.id
                    FROM users
                    LEFT JOIN attendance_records ON attendance_records.student_id = users.id
                    WHERE EXISTS(SELECT 1 FROM user_roles WHERE user_roles.user_id = users.id AND user_roles.role_id = 3)
                      AND users.status = "active"
                    GROUP BY users.id
                    HAVING SUM(CASE WHEN attendance_records.status = "Absent" THEN 1 ELSE 0 END)
                        + FLOOR(SUM(CASE WHEN attendance_records.status = "Late" THEN 1 ELSE 0 END) / ' . $threshold . ')
                        + (SELECT COUNT(*) FROM event_attendance ea JOIN event_participants ep ON ep.event_id = ea.event_id AND ep.user_id = ea.user_id JOIN events required_event ON required_event.id=ea.event_id WHERE ea.user_id = users.id AND ep.is_required = 1 AND required_event.attendance_required=1 AND required_event.is_announcement=0 AND required_event.status="closed" AND ea.status IN ("Absent", "Incomplete"))
                        + (SELECT COUNT(*) FROM recollection_attendance ra JOIN recollections rrc ON rrc.id=ra.recollection_id WHERE ra.user_id = users.id AND ' . (new RecollectionRoster($this->database))->deficiencyCondition('ra','rrc') . ') > 0
                ) deficient';
        return (int) mysqli_fetch_column(mysqli_query(database_open($this->database), $sql), 0);
    }
}
