<?php

declare (strict_types=1);
require_once __DIR__ . '/class.mobile-data.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/class.compliance.php';
require_once __DIR__ . '/../includes/permissions.php';
final class MobileCompliance
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function read(int $actor, array $input): array
    {
        (new MobileData($this->database))->permission(...AUTH_STUDENT_COMPLIANCE_PERMISSIONS);
        if (!auth_has_role($this->database, 'Teacher')) {
            throw new RequestFailure(403, 'forbidden', 'This workspace requires the Teacher role.');
        }
        $subjects = (new MobileData($this->database))->rows('SELECT o.id, c.course_code, c.title course_title, o.component_type, s.name section_name,
            sem.name semester_name, sy.name school_year_name, COUNT(DISTINCT u.id) student_count
            FROM teacher_assignments t JOIN class_offerings o ON o.id=t.class_offering_id
            JOIN courses c ON c.id=o.course_id JOIN sections s ON s.id=o.section_id
            JOIN semesters sem ON sem.id=o.semester_id JOIN school_years sy ON sy.id=sem.school_year_id
            LEFT JOIN class_enrollments e ON e.class_offering_id=o.id AND e.status="enrolled"
            LEFT JOIN users u ON u.id=e.student_id AND u.status="active"
            WHERE t.teacher_id=? AND o.status="active"
            GROUP BY o.id,c.course_code,c.title,o.component_type,s.name,sem.name,sy.name
            ORDER BY c.course_code,s.name,o.component_type', [$actor]);
        $mode = (string) ($input['mode'] ?? 'subjects');
        $query = mb_substr(trim((string) ($input['q'] ?? '')), 0, 100);
        if ($mode === 'subjects') {
            if ($query !== '') {
                $subjects = array_values(array_filter($subjects, static fn($s) => mb_stripos(implode(' ', [$s['course_code'], $s['course_title'], $s['section_name'], $s['semester_name'], $s['school_year_name']]), $query) !== false));
            }
            return $this->page($subjects, $input);
        }
        $offering = (int) ($input['offering_id'] ?? 0);
        $subject = array_values(array_filter($subjects, static fn($s) => (int) $s['id'] === $offering))[0] ?? null;
        if (!$subject) {
            throw new RequestFailure(403, 'unassigned_class', 'Choose one of your assigned active subjects.');
        }
        $student = $mode === 'student' ? (int) ($input['student_id'] ?? 0) : null;
        if ($mode === 'student' && $student < 1) {
            throw new RequestFailure(422, 'validation', 'Choose a student.');
        }
        // Reuse the web compliance calculation, including the class-specific tardy conversion.
        $rows = (new Compliance($this->database))->forTeacher($actor, null, $mode === 'student' ? null : $query, null, 0, $offering, $student);
        if ($mode === 'student') {
            if (!$rows) {
                throw new RequestFailure(404, 'not_enrolled', 'This active student is no longer enrolled in the selected subject.');
            }
            $person = (new MobileData($this->database))->peoplePhotos(['items' => [$rows[0]]], 'items', 'id')['items'][0];
            $total = (int) (new MobileData($this->database))->rows('SELECT COUNT(*) n FROM attendance_records WHERE class_offering_id=? AND student_id=?', [$offering, $student])[0]['n'];
            $pages = max(1, (int) ceil($total / 25));
            $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
            $history = (new MobileData($this->database))->rows('SELECT a.id,a.attendance_date,a.status,a.time_in,a.time_out,a.source,s.finalized_at
                FROM attendance_records a LEFT JOIN attendance_sessions s ON s.id=a.attendance_session_id
                WHERE a.class_offering_id=? AND a.student_id=? ORDER BY a.attendance_date DESC,a.id DESC LIMIT 25 OFFSET ' . ($page - 1) * 25, [$offering, $student]);
            $violations = auth_can($this->database, 'manage_compliance') ? (new MobileData($this->database))->rows('SELECT id,specific_violation,classification,incident_date,location FROM disciplinary_violations WHERE student_id=? ORDER BY incident_date DESC,id DESC LIMIT 20', [$student]) : [];
            return ['subject' => $subject, 'student' => $person, 'history' => $history, 'violations' => $violations, 'pagination' => compact('total', 'page', 'pages'), 'today' => date('Y-m-d'), 'can_correct' => permission_can_correct_attendance($this->database) && !auth_preview_role($this->database), 'can_record_violation' => auth_can($this->database, 'manage_compliance') && !auth_preview_role($this->database)];
        }
        $filter = (string) ($input['filter'] ?? 'all');
        $rows = array_values(array_filter($rows, static fn($r) => match ($filter) {
            'absences' => (int) $r['absences'] > 0,
            'tardies' => (int) $r['tardies'] > 0,
            'clear' => (int) $r['absences'] === 0 && (int) $r['tardies'] === 0,
            default => true,
        }));
        $sort = (string) ($input['sort'] ?? 'name');
        usort($rows, fn($a, $b) => $this->compareComplianceRows($sort, $a, $b));
        $result = $this->page($rows, $input);
        // Student lists intentionally expose only identity and the two attendance counts.
        $result['items'] = array_map(static fn($r) => array_intersect_key($r, array_flip(['id', 'student_name', 'school_id', 'absences', 'tardies'])), $result['items']);
        return (new MobileData($this->database))->peoplePhotos($result, 'items', 'id') + ['subject' => $subject];
    }
    private function page(array $rows, array $input): array
    {
        $total = count($rows);
        $pages = max(1, (int) ceil($total / 25));
        $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
        return ['items' => array_slice($rows, ($page - 1) * 25, 25), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }
    private function compareComplianceRows($sort, $a, $b)
    {
        $number = match ($sort) {
            'absences' => (int) $b['absences'] <=> (int) $a['absences'],
            'tardies' => (int) $b['tardies'] <=> (int) $a['tardies'],
            default => 0,
        };
        return ($number ?: strnatcasecmp($a['student_name'], $b['student_name'])) ?: (int) $a['id'] <=> (int) $b['id'];
    }
}
