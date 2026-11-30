<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.shared-grade.php';
require_once __DIR__ . '/class.analytics-metrics.php';
/** Private goals are owned by the signed-in student; progress is never stored as a guessed score. */
final class LearningGoal
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function authorize(bool $write = false): int
    {
        if (!auth_has_role($this->database, 'Student') || !auth_can($this->database, 'view_analytics') || !auth_can($this->database, 'manage_own_learning_goals')) {
            throw new DomainException('Your role cannot access personal learning goals.');
        }
        if ($write && auth_preview_role($this->database)) {
            throw new DomainException('Personal goals cannot be changed during View As.');
        }
        return (int) auth_user($this->database)['id'];
    }
    public function installed(): bool
    {
        return (bool) mysqli_fetch_column(mysqli_query(database_open($this->database), "SHOW TABLES LIKE 'student_learning_goals'"), 0);
    }
    private function metricAllowed(string $metric): bool
    {
        return auth_can_any($this->database, $metric === 'grade' ? ['view_grades', 'manage_grades'] : ['view_attendance', 'manage_attendance', 'manage_reports']);
    }
    public function listing(): array
    {
        $owner = $this->authorize();
        $pdo = database_open($this->database);
        if (!$this->installed()) {
            return ['ok' => true, 'installed' => false, 'goals' => [], 'subjects' => [], 'semesters' => [], 'can_write' => false];
        }
        $q_sql = 'SELECT g.*,c.course_code,c.title,s.name section,t.name semester FROM student_learning_goals g LEFT JOIN courses c ON c.id=g.course_id LEFT JOIN sections s ON s.id=g.section_id JOIN semesters t ON t.id=g.semester_id WHERE g.student_id=? ORDER BY g.archived_at IS NOT NULL,g.created_at DESC';
        $q = database_query($pdo, $q_sql, [$owner]);
        $goals = [];
        foreach (mysqli_fetch_all($q, MYSQLI_ASSOC) as $row) {
            $goals[] = $this->progress($row, $owner);
        }
        $q_sql = 'SELECT DISTINCT o.course_id,o.section_id,o.semester_id,c.course_code,c.title,s.name section FROM class_enrollments e JOIN class_offerings o ON o.id=e.class_offering_id JOIN courses c ON c.id=o.course_id JOIN sections s ON s.id=o.section_id WHERE e.student_id=? AND e.status IN ("enrolled","completed") ORDER BY c.course_code,s.name';
        $q = database_query($pdo, $q_sql, [$owner]);
        $subjects = mysqli_fetch_all($q, MYSQLI_ASSOC);
        $ids = array_unique(array_column($subjects, 'semester_id'));
        $terms = $ids ? mysqli_fetch_all(mysqli_query($pdo, 'SELECT id,name,starts_on,ends_on FROM semesters WHERE id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY starts_on DESC'), MYSQLI_ASSOC) : [];
        return ['ok' => true, 'installed' => true, 'goals' => $goals, 'subjects' => $subjects, 'semesters' => $terms, 'metrics' => array_values(array_filter(['attendance', 'punctuality', 'grade'], [$this, 'metricAllowed'])), 'can_write' => !auth_preview_role($this->database), 'today' => date('Y-m-d')];
    }
    public function save(array $input): array
    {
        $owner = $this->authorize(true);
        $pdo = database_open($this->database);
        $id = $this->integer($input['id'] ?? 0);
        $metric = (string) ($input['metric'] ?? '');
        if (!in_array($metric, ['attendance', 'punctuality', 'grade'], true)) {
            throw new DomainException('Choose an attendance, on-time attendance, or grade goal.');
        }
        if (!$this->metricAllowed($metric)) {
            throw new DomainException('This goal metric is outside your permitted scope.');
        }
        $raw = $input['target'] ?? null;
        if (!is_scalar($raw) || !is_numeric($raw) || !is_finite((float) $raw) || (float) $raw <= 0 || (float) $raw > 100) {
            throw new DomainException('Choose a target greater than 0 and at most 100.');
        }
        $target = round((float) $raw, 2);
        if ($target <= 0) {
            throw new DomainException('Choose a target of at least 0.01.');
        }
        $termId = $this->integer($input['semester_id'] ?? 0);
        $course = $this->integer($input['course_id'] ?? 0);
        $section = $this->integer($input['section_id'] ?? 0);
        $q_sql = 'SELECT * FROM semesters WHERE id=?';
        $q = database_query($pdo, $q_sql, [$termId]);
        $term = mysqli_fetch_assoc($q) ?? false;
        if (!$term) {
            throw new DomainException('Choose an available semester.');
        }
        $q_sql = 'SELECT 1 FROM class_enrollments e JOIN class_offerings o ON o.id=e.class_offering_id WHERE e.student_id=? AND o.semester_id=? AND e.status IN ("enrolled","completed")' . ($course ? ' AND o.course_id=? AND o.section_id=?' : '') . ' LIMIT 1';
        $q = database_query($pdo, $q_sql, $course ? [$owner, $termId, $course, $section] : [$owner, $termId]);
        if (!mysqli_fetch_column($q, 0)) {
            throw new DomainException('Choose one of your enrolled subjects and semesters.');
        }
        if ($metric === 'grade' && (!$course || !$section)) {
            throw new DomainException('Choose a subject for your grade target.');
        }
        $start = (string) ($input['starts_on'] ?? '');
        $end = (string) ($input['ends_on'] ?? '');
        if ($metric === 'grade') {
            $start = $term['starts_on'];
            $end = $term['ends_on'];
        }
        foreach ([$start, $end] as $date) {
            $d = date_create_immutable_from_format('!Y-m-d', $date);
            if (!$d || $d->format('Y-m-d') !== $date) {
                throw new DomainException('Choose valid goal dates.');
            }
        }
        if ($start > $end || $start < $term['starts_on'] || $end > $term['ends_on']) {
            throw new DomainException('Keep the goal period inside the selected semester.');
        }
        transaction_begin($pdo);
        try {
            // Lock one owner row to serialize concurrent creates against the three-goal limit.
            $q_sql = 'SELECT id FROM users WHERE id=? FOR UPDATE';
            $q = database_query($pdo, $q_sql, [$owner]);
            mysqli_fetch_all($q, MYSQLI_ASSOC);
            if ($id) {
                $q_sql = 'SELECT id FROM student_learning_goals WHERE id=? AND student_id=? AND archived_at IS NULL FOR UPDATE';
                $q = database_query($pdo, $q_sql, [$id, $owner]);
                if (!mysqli_fetch_column($q, 0)) {
                    throw new DomainException('This goal is unavailable.');
                }
            } else {
                $q_sql = 'SELECT COUNT(*) FROM student_learning_goals WHERE student_id=? AND archived_at IS NULL';
                $q = database_query($pdo, $q_sql, [$owner]);
                if ((int) mysqli_fetch_column($q, 0) >= 3) {
                    throw new DomainException('Archive an existing goal before adding another. You can have three active goals.');
                }
            }
            $values = [$metric, $target, $termId, $course ?: null, $course ? $section ?: null : null, $start, $end];
            if ($id) {
                $q_sql = 'UPDATE student_learning_goals SET metric=?,target=?,semester_id=?,course_id=?,section_id=?,starts_on=?,ends_on=? WHERE id=? AND student_id=?';
                $q = database_query($pdo, $q_sql, [...$values, $id, $owner]);
            } else {
                $q_sql = 'INSERT INTO student_learning_goals (metric,target,semester_id,course_id,section_id,starts_on,ends_on,student_id) VALUES (?,?,?,?,?,?,?,?)';
                $q = database_query($pdo, $q_sql, [...$values, $owner]);
            }
            transaction_commit($pdo);
        } catch (Throwable $e) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $e;
        }
        return $this->listing();
    }
    public function archive(array $input): array
    {
        $owner = $this->authorize(true);
        $q_sql = 'UPDATE student_learning_goals SET archived_at=NOW() WHERE id=? AND student_id=? AND archived_at IS NULL';
        $q = database_query(database_open($this->database), $q_sql, [$this->integer($input['id'] ?? 0), $owner]);
        if (!mysqli_affected_rows(database_open($this->database))) {
            throw new DomainException('This goal is unavailable.');
        }
        return $this->listing();
    }
    private function integer(mixed $value): int
    {
        if (!is_scalar($value) || !ctype_digit((string) $value)) {
            throw new DomainException('Choose a valid goal or subject.');
        }
        return (int) $value;
    }
    private function progress(array $g, int $owner): array
    {
        $pdo = database_open($this->database);
        $actual = null;
        $sample = 0;
        $excluded = 0;
        $today = date('Y-m-d');
        $end = min($today, $g['ends_on']);
        $allowed = $this->metricAllowed($g['metric']);
        if (!$allowed) {
            /* Existing private goal definitions remain editable/archivable; no restricted record is read. */
        } elseif ($g['metric'] === 'grade') {
            // The offering determines the semester. Late finalization still resolves its subject goal.
            $q_sql = 'SELECT gr.overall FROM ' . (new SharedGrade($this->database))->grades() . ' gr JOIN class_offerings o ON o.id=gr.class_offering_id WHERE gr.student_id=? AND o.semester_id=? AND o.course_id=? AND o.section_id=? AND gr.status="finalized" AND gr.overall IS NOT NULL AND gr.finalized_at<=? LIMIT 1';
            $q = database_query($pdo, $q_sql, [$owner, $g['semester_id'], $g['course_id'], $g['section_id'], date('Y-m-d H:i:s')]);
            $v = mysqli_fetch_column($q, 0);
            if ($v !== false) {
                $actual = (float) $v;
                $sample = 1;
            }
        } else {
            $sql = 'SELECT SUM(finalized=1 AND status="Present") present,SUM(finalized=1 AND status="Late") late,SUM(finalized=1 AND status="Absent") absent,SUM(finalized=0 OR status IS NULL OR status="Excused") excluded FROM analytics_attendance WHERE student_id=? AND semester_id=? AND attendance_date BETWEEN ? AND ? AND (expected=1 OR expected IS NULL)';
            $args = [$owner, $g['semester_id'], $g['starts_on'], $end];
            if ($g['course_id']) {
                $sql .= ' AND course_id=? AND section_id=?';
                $args[] = $g['course_id'];
                $args[] = $g['section_id'];
            }
            $q_sql = $sql;
            $q = database_query($pdo, $q_sql, $args);
            $r = mysqli_fetch_assoc($q) ?? false;
            $present = (int) $r['present'];
            $late = (int) $r['late'];
            $absent = (int) $r['absent'];
            $excluded = (int) $r['excluded'];
            $sample = $g['metric'] === 'attendance' ? $present + $late + $absent : $present + $late;
            $actual = (new AnalyticsMetrics($this->database))->rate($g['metric'] === 'attendance' ? $present + $late : $present, $sample);
        }
        $final = $g['metric'] === 'grade' ? $actual !== null : $today > $g['ends_on'];
        $state = $actual === null ? 'No recorded results' : ($actual >= (float) $g['target'] ? $final ? 'Achieved' : 'Target currently met' : ($final ? 'Below target' : 'In progress'));
        if ($g['archived_at']) {
            $state = 'Archived';
        } elseif (!$allowed) {
            $state = 'Access unavailable';
        }
        $g['actual'] = $actual;
        $g['sample'] = $sample;
        $g['excluded'] = $excluded;
        $g['state'] = $state;
        $g['progress'] = $actual === null ? null : min(100, round(100 * $actual / (float) $g['target'], 1));
        $g['label'] = ['attendance' => 'Attendance', 'punctuality' => 'On-time attendance', 'grade' => 'Finalized subject grade'][$g['metric']];
        $g['formula'] = $g['metric'] === 'attendance' ? ANALYTICS_METRICS_FORMULAS['participation'] : ($g['metric'] === 'punctuality' ? 'Present ÷ (Present + Late). Finalized non-excused recorded arrivals only.' : 'One finalized shared subject result. Draft and missing results are excluded.');
        return $g;
    }
}
