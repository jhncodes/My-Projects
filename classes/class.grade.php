<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/../database/grading.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/class.shared-grade.php';
require_once __DIR__ . '/class.grade-origin.php';
final class Grade
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    private ?array $settingsCache = null;
    private ?bool $weightsInstalled = null;
    private ?GradeOrigin $gradeOrigin=null;
    private bool $assignedWorkspace = false;
    public function assignedWorkspace(bool $enabled): void
    {
        $this->assignedWorkspace = $enabled;
    }
    public function hasGlobalAccess(int $actorId): bool
    {
        if ($this->assignedWorkspace) {
            return false;
        }
        if ($preview = auth_preview_role($this->database)) {
            return auth_can($this->database, 'manage_grades') && !in_array($preview['name'], ['Teacher', 'Student'], true);
        }
        $statement_sql = 'SELECT 1
             FROM (SELECT role_id FROM user_roles WHERE user_id = :additional_user_id
                   UNION SELECT role_id FROM users WHERE id = :primary_user_id) actor_roles
             JOIN roles ON roles.id = actor_roles.role_id
             JOIN role_permissions ON role_permissions.role_id = roles.id
             JOIN permissions ON permissions.id = role_permissions.permission_id
             WHERE permissions.code = "manage_grades"
               AND roles.name NOT IN ("Teacher", "Student")
             LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['additional_user_id' => $actorId, 'primary_user_id' => $actorId]);
        return (bool) mysqli_fetch_column($statement, 0);
    }
    public function settings(): array
    {
        if ($this->settingsCache !== null) {
            return $this->settingsCache;
        }
        $pdo = database_open($this->database);
        $settings = mysqli_fetch_assoc(mysqli_query($pdo, 'SELECT * FROM grading_settings WHERE id = 1')) ?? false;
        if (!$settings) {
            return $this->settingsCache = ['id' => 1, 'has_prelim' => 0, 'has_midterm' => 1, 'has_final' => 1, 'prelim_weight' => 0.0, 'midterm_weight' => 40.0, 'final_weight' => 60.0, 'passing_grade' => 75.0];
        }
        $settings['has_prelim'] = (int) $settings['has_prelim'];
        $settings['has_midterm'] = (int) $settings['has_midterm'];
        $settings['has_final'] = (int) $settings['has_final'];
        $settings['prelim_weight'] = (float) $settings['prelim_weight'];
        $settings['midterm_weight'] = (float) $settings['midterm_weight'];
        $settings['final_weight'] = (float) $settings['final_weight'];
        $settings['passing_grade'] = (float) $settings['passing_grade'];
        return $this->settingsCache = $settings;
    }
    public function updateSettings(array $data, int $actorId): void
    {
        if (!auth_can($this->database, 'manage_grading_settings') || (int) (auth_user($this->database)['id'] ?? 0) !== $actorId) {
            throw new DomainException('Only authorized administrators can modify grading system policies.');
        }
        $hasPrelim = !empty($data['has_prelim']) ? 1 : 0;
        $hasMidterm = !empty($data['has_midterm']) ? 1 : 0;
        $hasFinal = !empty($data['has_final']) ? 1 : 0;
        if ($hasPrelim === 0 && $hasMidterm === 0 && $hasFinal === 0) {
            throw new DomainException('Enable at least one grading period: Prelims, Midterms, or Endterms.');
        }
        foreach (['prelim' => $hasPrelim, 'midterm' => $hasMidterm, 'final' => $hasFinal] as $term => $enabled) {
            if (!$enabled) {
                continue;
            }
            $raw = $data[$term . '_weight'] ?? null;
            if (!is_numeric($raw) || !is_finite((float) $raw) || (float) $raw <= 0 || (float) $raw > 100) {
                throw new DomainException('Each enabled grading period needs a percentage weight greater than 0 and no more than 100.');
            }
        }
        $rawPassing = $data['passing_grade'] ?? null;
        if (!is_numeric($rawPassing) || !is_finite((float) $rawPassing) || (float) $rawPassing < 0 || (float) $rawPassing > 100) {
            throw new DomainException('The passing score must be a number between 0 and 100.');
        }
        $prelimWeight = $hasPrelim ? round((float) ($data['prelim_weight'] ?? 0), 2) : 0.0;
        $midtermWeight = $hasMidterm ? round((float) ($data['midterm_weight'] ?? 0), 2) : 0.0;
        $finalWeight = $hasFinal ? round((float) ($data['final_weight'] ?? 0), 2) : 0.0;
        $passingGrade = round((float) ($data['passing_grade'] ?? 75.0), 2);
        if ($hasPrelim && $prelimWeight <= 0 || $hasMidterm && $midtermWeight <= 0 || $hasFinal && $finalWeight <= 0) {
            throw new DomainException('Enabled grading periods need a weight of at least 0.01%.');
        }
        $totalWeight = round($prelimWeight + $midtermWeight + $finalWeight, 2);
        if ($totalWeight !== 100.0) {
            throw new DomainException("The percentage weights of enabled terms must equal 100%. (Current sum: {$totalWeight}%)");
        }
        $pdo = database_open($this->database);
        transaction_begin($pdo);
        try {
            $stmt_sql = 'INSERT INTO grading_settings (id, has_prelim, has_midterm, has_final, prelim_weight, midterm_weight, final_weight, passing_grade, updated_by)
                 VALUES (1, :has_prelim, :has_midterm, :has_final, :prelim_weight, :midterm_weight, :final_weight, :passing_grade, :actor_id)
                 ON DUPLICATE KEY UPDATE has_prelim = VALUES(has_prelim), has_midterm = VALUES(has_midterm), has_final = VALUES(has_final),
                                         prelim_weight = VALUES(prelim_weight), midterm_weight = VALUES(midterm_weight), final_weight = VALUES(final_weight),
                                         passing_grade = VALUES(passing_grade), updated_by = VALUES(updated_by)';
            $stmt = database_query($pdo, $stmt_sql, ['has_prelim' => $hasPrelim, 'has_midterm' => $hasMidterm, 'has_final' => $hasFinal, 'prelim_weight' => $prelimWeight, 'midterm_weight' => $midtermWeight, 'final_weight' => $finalWeight, 'passing_grade' => $passingGrade, 'actor_id' => $actorId]);
            (new Audit($this->database))->log($actorId, 'update_grading_settings', 'grading_settings', 1, "Prelims: {$hasPrelim} ({$prelimWeight}%), Midterms: {$hasMidterm} ({$midtermWeight}%), Endterms: {$hasFinal} ({$finalWeight}%), Passing: {$passingGrade}");
            transaction_commit($pdo);
            $this->settingsCache = null;
        } catch (Throwable $exception) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $exception;
        }
    }
    private function weightsInstalled(): bool
    {
        return $this->weightsInstalled ??= database_grading_weights_installed(database_open($this->database));
    }
    private function subjectSettings(int $offeringId): array
    {
        if (!$this->weightsInstalled()) {
            $settings = $this->settings() + ['custom_weights' => 0];
        } else {
            $statement = database_query(database_open($this->database), 'SELECT ' . database_grade_policy_sql('?'), [$offeringId]);
            $policy = mysqli_fetch_column($statement);
            if ($policy === null || $policy === false) {
                throw new DomainException('The selected subject could not be found.');
            }
            $settings = json_decode((string) $policy, true, 32, JSON_THROW_ON_ERROR) + $this->settings();
        }
        $versionFields = ['has_prelim', 'has_midterm', 'has_final', 'prelim_weight', 'midterm_weight', 'final_weight'];
        $settings['policy_version'] = hash('sha256', implode(':', array_map(
            static fn(string $field): float => (float) $settings[$field], $versionFields
        )));
        return $settings;
    }
    private function canEditSubjectWeights(int $offeringId, int $actorId): bool
    {
        if (!$this->weightsInstalled() || auth_preview_role($this->database)
            || (int) (auth_user($this->database)['id'] ?? 0) !== $actorId
            || !auth_has_role($this->database, 'Teacher') || !auth_can($this->database, 'manage_grades')) {
            return false;
        }
        $shared = new SharedGrade($this->database);
        $statement = database_query(database_open($this->database),
            'SELECT 1 FROM ' . $shared->subjects() . ' s WHERE s.id=:offering AND s.status="active" AND ' . $shared->teacherScope('s', ':actor'),
            ['offering' => $offeringId, 'actor' => $actorId]);
        return (bool) mysqli_fetch_column($statement);
    }
    private function lockCampusWeights(mysqli $database): void
    {
        mysqli_query($database, 'SELECT id FROM grading_settings WHERE id=1 LOCK IN SHARE MODE');
    }
    private function weightedOverall(array $scores, array $settings): ?float
    {
        $weightedCents = 0;
        foreach (['prelim', 'midterm', 'final'] as $period) {
            if (!$settings['has_' . $period]) {
                continue;
            }
            if ($scores[$period] === null) {
                return null;
            }
            $scoreCents = (int) round((float) $scores[$period] * 100);
            $weightCents = (int) round((float) $settings[$period . '_weight'] * 100);
            $weightedCents += $scoreCents * $weightCents;
        }
        return round($weightedCents / 10000) / 100;
    }
    public function updateSubjectWeights(int $offeringId, array $data, int $actorId): array
    {
        $shared = new SharedGrade($this->database);
        $subject = $shared->subject($offeringId);
        $canonical = (int) $subject['id'];
        if (!$this->canEditSubjectWeights($canonical, $actorId)) {
            throw new DomainException('Only an assigned teacher with grade management access can change these weights.');
        }
        $database = database_open($this->database);
        transaction_begin($database);
        try {
            $shared->lock($canonical);
            $this->lockCampusWeights($database);
            if (!$this->canEditSubjectWeights($canonical, $actorId)) {
                throw new DomainException('Your access to edit this subject has changed.');
            }
            $settings = $this->subjectSettings($canonical);
            if (!$settings['has_midterm'] || !$settings['has_final']) {
                throw new DomainException('The campus grading policy must enable both Midterms and Endterms.');
            }
            $key = [$subject['course_id'], $subject['section_id'], $subject['semester_id']];
            if (($data['use_campus_default'] ?? '') === '1') {
                database_query($database, 'DELETE FROM class_grading_weights WHERE course_id=? AND section_id=? AND semester_id=?', $key);
            } else {
                $weights = [];
                foreach (['midterm_weight', 'final_weight'] as $field) {
                    $value = $data[$field] ?? null;
                    if (!is_string($value) || !preg_match('/\A\d{1,3}(?:\.\d{1,2})?\z/', $value) || (float) $value <= 0 || (float) $value >= 100) {
                        throw new DomainException('Enter a positive weight below 100% for each period, using up to two decimal places.');
                    }
                    $weights[] = (float) $value;
                }
                $remaining = round(100 - (float) $settings['prelim_weight'], 2);
                if (round(array_sum($weights), 2) !== $remaining) {
                    throw new DomainException("Midterms and Endterms must add up to {$remaining}% of the final grade.");
                }
                database_query($database, 'INSERT INTO class_grading_weights(course_id,section_id,semester_id,midterm_weight,final_weight,updated_by)
                    VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE midterm_weight=VALUES(midterm_weight),final_weight=VALUES(final_weight),updated_by=VALUES(updated_by)',
                    [...$key, ...$weights, $actorId]);
            }
            $effective = $this->subjectSettings($canonical);
            $drafts = $this->recalculateSubjectDrafts($canonical, $effective);
            $source = $effective['custom_weights'] ? 'Class weights' : 'Campus defaults';
            (new Audit($this->database))->log($actorId, 'update_subject_grading_weights', 'class_offering', $canonical,
                "{$source}; Midterms {$effective['midterm_weight']}%, Endterms {$effective['final_weight']}%; {$drafts} drafts updated.");
            transaction_commit($database);
            return ['settings' => $effective, 'updated_drafts' => $drafts];
        } catch (Throwable $error) {
            if (transaction_active($database)) {
                transaction_rollback($database);
            }
            throw $error;
        }
    }
    private function recalculateSubjectDrafts(int $offeringId, array $settings): int
    {
        $database = database_open($this->database);
        $shared = new SharedGrade($this->database);
        $rows = database_query($database, 'SELECT g.id,g.student_id,g.prelim,g.midterm,g.final,g.overall,g.status
            FROM grades g JOIN class_offerings component ON component.id=g.class_offering_id
            JOIN class_offerings subject ON ' . $shared->same('component', 'subject') . ' WHERE subject.id=?', [$offeringId]);
        $groups = [];
        foreach (mysqli_fetch_all($rows, MYSQLI_ASSOC) as $row) {
            $groups[$row['student_id']][] = $row;
        }
        $updated = 0;
        foreach ($groups as $grades) {
            $first = $grades[0];
            if ($first['status'] !== 'draft' || $shared->conflicting($grades)) {
                continue;
            }
            $overall = $this->weightedOverall($first, $settings);
            $previous = $first['overall'] === null ? null : (float) $first['overall'];
            if ($overall === $previous) {
                continue;
            }
            foreach ($grades as $grade) {
                database_query($database, 'UPDATE grades SET overall=? WHERE id=? AND status="draft"', [$overall, $grade['id']]);
            }
            $updated++;
        }
        return $updated;
    }
    public function save(array $data, int $actorId): array
    {
        $offeringId = (int) ($data['class_offering_id'] ?? 0);
        $studentId = (int) ($data['student_id'] ?? 0);
        $this->assertOfferingAccess($offeringId, $actorId);
        $offeringId = (new SharedGrade($this->database))->canonical($offeringId);
        $pdo = database_open($this->database);
        $owns = !transaction_active($pdo);
        if ($owns) {
            transaction_begin($pdo);
        }
        try {
            (new SharedGrade($this->database))->lock($offeringId);
            $this->lockCampusWeights($pdo);
            $this->assertOfferingAccess($offeringId, $actorId);
            $enrollment_sql = 'SELECT id FROM ' . (new SharedGrade($this->database))->enrollments() . ' class_enrollments
             WHERE class_offering_id = :offering AND student_id = :student AND status = "enrolled"';
            $enrollment = database_query($pdo, $enrollment_sql, ['offering' => $offeringId, 'student' => $studentId]);
            if (!mysqli_fetch_column($enrollment, 0)) {
                throw new DomainException('The selected student is not enrolled in that class.');
            }
            $settings = $this->subjectSettings($offeringId);
            $expectedPolicy = $data['policy_version'] ?? null;
            if ($expectedPolicy !== null && (!is_string($expectedPolicy) || !hash_equals($settings['policy_version'], $expectedPolicy))) {
                throw new DomainException('Grading weights changed. Refresh the page and review the final grade again.');
            }
            $originals = (new SharedGrade($this->database))->originals($offeringId, $studentId);
            if ((new SharedGrade($this->database))->conflicting($originals)) {
                throw new DomainException('Lecture and laboratory grades disagree. An academic records manager must review the component grades first.');
            }
            $previous = $originals[0] ?? null;
            if (($previous['status'] ?? '') === 'finalized') {
                throw new DomainException('This grade is finalized. Reopen it before making changes.');
            }
            $values = ['prelim' => $previous['prelim'] ?? null, 'midterm' => $previous['midterm'] ?? null, 'final' => $previous['final'] ?? null];
            $terms = [];
            if ($settings['has_prelim']) {
                $terms[] = 'prelim';
            }
            if ($settings['has_midterm']) {
                $terms[] = 'midterm';
            }
            if ($settings['has_final']) {
                $terms[] = 'final';
            }
            foreach ($terms as $field) {
                if (!isset($data[$field]) || $data[$field] === '' || !is_numeric($data[$field])) {
                    $label = ['prelim' => 'Prelims', 'midterm' => 'Midterms', 'final' => 'Endterms'][$field];
                    throw new DomainException("Enter a valid score for the {$label} evaluation.");
                }
                $value = round((float) $data[$field], 2);
                if (!is_finite($value) || $value < 0 || $value > 100) {
                    throw new DomainException('Grade values must be between 0 and 100.');
                }
                $values[$field] = $value;
            }
            // Disabled periods preserve their stored scores and ignore supplied input.
            $overall = $this->weightedOverall($values, $settings);
            $status = isset($data['finalize']) && (string) $data['finalize'] !== '' ? 'finalized' : 'draft';
            $parameters = ['prelim' => $values['prelim'], 'midterm' => $values['midterm'], 'final' => $values['final'], 'overall' => $overall, 'status' => $status, 'actor_id' => $actorId, 'finalized_at' => $status === 'finalized' ? date('Y-m-d H:i:s') : null];
            if ($originals) {
                $ids = implode(',', array_map(static fn($row) => (int) $row['id'], $originals));
                $statement_sql = 'UPDATE grades SET prelim=:prelim,midterm=:midterm,final=:final,overall=:overall,status=:status,entered_by=:actor_id,finalized_at=:finalized_at WHERE id IN (' . $ids . ')';
            } else {
                $parameters += ['offering_id' => $offeringId, 'student_id' => $studentId];
                $statement_sql = 'INSERT INTO grades(class_offering_id,student_id,prelim,midterm,final,overall,status,entered_by,finalized_at) VALUES(:offering_id,:student_id,:prelim,:midterm,:final,:overall,:status,:actor_id,:finalized_at)';
            }
            $statement = database_query($pdo, $statement_sql, $parameters);
            (new Audit($this->database))->log($actorId, 'save_grade', 'class_offering', $offeringId, "Student {$studentId}; {$status}");
            if ($owns) {
                transaction_commit($pdo);
            }
            return $this->studentGrade($offeringId, $studentId, $actorId);
        } catch (Throwable $e) {
            if ($owns && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $e;
        }
    }
    public function reopen(int $gradeId, int $actorId): array
    {
        if (!$this->hasGlobalAccess($actorId)) {
            throw new DomainException('Only an authorized academic records role can reopen finalized grades.');
        }
        $pdo = database_open($this->database);
        $statement_sql = 'SELECT class_offering_id, student_id, status FROM grades WHERE id = :id';
        $statement = database_query($pdo, $statement_sql, ['id' => $gradeId]);
        $grade = mysqli_fetch_assoc($statement) ?? false;
        if (!$grade) {
            throw new DomainException('The selected grade could not be found.');
        }
        if ($grade['status'] !== 'finalized') {
            throw new DomainException('That grade is already editable.');
        }
        transaction_begin($pdo);
        try {
            (new SharedGrade($this->database))->lock((int) $grade['class_offering_id']);
            $this->lockCampusWeights($pdo);
            $this->studentGrade((int) $grade['class_offering_id'], (int) $grade['student_id'], $actorId);
            $rows = (new SharedGrade($this->database))->originals((int) $grade['class_offering_id'], (int) $grade['student_id']);
            if ((new SharedGrade($this->database))->conflicting($rows)) {
                throw new DomainException('Review the differing component grades before reopening this shared grade.');
            }
            $ids = implode(',', array_column($rows, 'id'));
            $overall = $this->weightedOverall($rows[0], $this->subjectSettings((int) $grade['class_offering_id']));
            database_query($pdo, 'UPDATE grades SET overall=?,status="draft",finalized_at=NULL WHERE id IN (' . $ids . ')', [$overall]);
            (new Audit($this->database))->log($actorId, 'reopen_grade', 'grade', $gradeId);
            transaction_commit($pdo);
        } catch (Throwable $e) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $e;
        }
        return $this->studentGrade((int) $grade['class_offering_id'], (int) $grade['student_id'], $actorId);
    }
    public function resolveShared(int $offeringId, int $studentId, int $sourceGradeId, int $actorId): array
    {
        if (!$this->hasGlobalAccess($actorId)) {
            throw new DomainException('Only an academic records manager can reconcile component grades.');
        }
        $this->assertOfferingAccess($offeringId, $actorId);
        $pdo = database_open($this->database);
        transaction_begin($pdo);
        try {
            (new SharedGrade($this->database))->lock($offeringId);
            $this->lockCampusWeights($pdo);
            $this->studentGrade($offeringId, $studentId, $actorId);
            $rows = (new SharedGrade($this->database))->originals($offeringId, $studentId);
            if (!(new SharedGrade($this->database))->conflicting($rows)) {
                throw new DomainException('These grades no longer disagree. Refresh the roster.');
            }
            $source = null;
            foreach ($rows as $row) {
                if ((int) $row['id'] === $sourceGradeId) {
                    $source = $row;
                }
            }
            if (!$source) {
                throw new DomainException('Select a grade from this subject and student.');
            }
            $ids = implode(',', array_column($rows, 'id'));
            $overall = $this->weightedOverall($source, $this->subjectSettings($offeringId));
            database_query($pdo, 'UPDATE grades SET prelim=?,midterm=?,final=?,overall=?,status="draft",entered_by=?,finalized_at=NULL WHERE id IN (' . $ids . ')', [$source['prelim'], $source['midterm'], $source['final'], $overall, $actorId]);
            (new Audit($this->database))->log($actorId, 'reconcile_shared_grade', 'grade', $sourceGradeId, 'Selected component scores as a shared draft; original scores remain in audit/history.');
            transaction_commit($pdo);
        } catch (Throwable $e) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $e;
        }
        return $this->studentGrade($offeringId, $studentId, $actorId);
    }
    public function studentRecord(int $offeringId, int $studentId, int $actorId): array
    {
        return $this->studentGrade($offeringId, $studentId, $actorId);
    }
    public function subjects(int $actorId, string $query = '', int $page = 1, int $perPage = 12, ?int $programId = null, ?int $sectionId = null, ?string $status = null, ?string $sort = null): array
    {
        $pdo = database_open($this->database);
        $query = mb_substr(trim($query), 0, 100);
        $page = max(1, $page);
        $perPage = max(6, min(50, $perPage));
        [$accessSql, $accessParams] = $this->accessScope($actorId);
        $where = ['class_offerings.status = "active"', $accessSql];
        $params = $accessParams;
        if ($query !== '') {
            $where[] = '(courses.course_code LIKE :course_code OR courses.title LIKE :course_title OR programs.code LIKE :program_code OR sections.name LIKE :section_name)';
            $prefix = $query . '%';
            $params += ['course_code' => $prefix, 'course_title' => $prefix, 'program_code' => $prefix, 'section_name' => $prefix];
        }
        if ($programId && $programId > 0) {
            $where[] = 'programs.id = :filter_program_id';
            $params['filter_program_id'] = $programId;
        }
        if ($sectionId && $sectionId > 0) {
            $where[] = 'sections.id = :filter_section_id';
            $params['filter_section_id'] = $sectionId;
        }
        $havingSql = '';
        if ($status === 'finalized') {
            $havingSql = ' HAVING student_count > 0 AND finalized_count = student_count';
        } elseif ($status === 'draft') {
            $havingSql = ' HAVING graded_count > 0 AND (finalized_count < student_count OR student_count = 0)';
        } elseif ($status === 'ungraded') {
            $havingSql = ' HAVING graded_count = 0';
        }
        $orderSql = match ($sort) {
            'code_desc' => 'courses.course_code DESC',
            'title_asc' => 'courses.title ASC',
            'section' => 'sections.name ASC, courses.course_code ASC',
            'students_desc' => 'student_count DESC',
            'average_desc' => 'class_average DESC',
            'average_asc' => 'class_average ASC',
            default => 'courses.course_code ASC, programs.code ASC, sections.year_level ASC, sections.section_code ASC',
        };
        $fromSql = ' FROM ' . (new SharedGrade($this->database))->subjects() . ' class_offerings
            JOIN courses ON courses.id = class_offerings.course_id
            JOIN sections ON sections.id = class_offerings.section_id
            JOIN programs ON programs.id = sections.program_id
            JOIN semesters ON semesters.id = class_offerings.semester_id
            JOIN school_years ON school_years.id = semesters.school_year_id
            LEFT JOIN rooms ON rooms.id = class_offerings.room_id
            WHERE ' . implode(' AND ', $where);
        $baseSelect = 'SELECT class_offerings.id, class_offerings.component_type, courses.course_code, courses.title course_title,
                    programs.code program_code, programs.name program_name,
                    sections.name section_name, sections.year_level, sections.section_code,
                    school_years.name school_year_name, semesters.name semester_name,
                    (SELECT GROUP_CONCAT(DISTINCT grade_room.room_code ORDER BY grade_room.room_code SEPARATOR ", ")
                     FROM class_offerings room_component LEFT JOIN class_schedules room_schedule ON room_schedule.class_offering_id=room_component.id
                     JOIN rooms grade_room ON grade_room.id=COALESCE(room_schedule.room_id,room_component.room_id)
                     WHERE ' . (new SharedGrade($this->database))->same('room_component', 'class_offerings') . ') room_code,
                    (SELECT GROUP_CONCAT(DISTINCT CONCAT(users.first_name, " ", users.last_name) ORDER BY users.last_name SEPARATOR ", ")
                     FROM teacher_assignments JOIN users ON users.id = teacher_assignments.teacher_id
                     WHERE teacher_assignments.class_offering_id IN (SELECT component.id FROM class_offerings component WHERE ' . (new SharedGrade($this->database))->same('component', 'class_offerings') . ')) teacher_names,
                    (SELECT GROUP_CONCAT(CONCAT(schedule_component.component_type, " · ", class_schedules.day_of_week, " ", TIME_FORMAT(class_schedules.start_time, "%h:%i %p"), "–", TIME_FORMAT(class_schedules.end_time, "%h:%i %p"))
                            ORDER BY FIELD(class_schedules.day_of_week,"Monday","Tuesday","Wednesday","Thursday","Friday","Saturday","Sunday"), class_schedules.start_time SEPARATOR "||")
                     FROM class_schedules JOIN class_offerings schedule_component ON schedule_component.id=class_schedules.class_offering_id WHERE class_schedules.class_offering_id IN (SELECT component.id FROM class_offerings component WHERE ' . (new SharedGrade($this->database))->same('component', 'class_offerings') . ')) schedule_csv,
                    (SELECT COUNT(*) FROM ' . (new SharedGrade($this->database))->enrollments() . ' class_enrollments WHERE class_enrollments.class_offering_id = class_offerings.id AND class_enrollments.status = "enrolled") student_count,
                    (SELECT COUNT(*) FROM ' . (new SharedGrade($this->database))->grades() . ' grades WHERE grades.class_offering_id = class_offerings.id AND grades.status != "conflict") graded_count,
                    (SELECT COUNT(*) FROM ' . (new SharedGrade($this->database))->grades() . ' grades WHERE grades.class_offering_id = class_offerings.id AND grades.status = "finalized") finalized_count,
                    (SELECT ROUND(AVG(grades.overall), 2) FROM ' . (new SharedGrade($this->database))->grades() . ' grades WHERE grades.class_offering_id = class_offerings.id) class_average' . $fromSql;
        if ($havingSql !== '') {
            $countStmt_sql = "SELECT COUNT(*) FROM ({$baseSelect} GROUP BY class_offerings.id {$havingSql}) filtered_offerings";
            $countStmt = database_query($pdo, $countStmt_sql, $params);
            $total = (int) mysqli_fetch_column($countStmt, 0);
            $pages = max(1, (int) ceil($total / $perPage));
            $page = min($page, $pages);
            $offset = ($page - 1) * $perPage;
            $statement_sql = "{$baseSelect} GROUP BY class_offerings.id {$havingSql} ORDER BY {$orderSql} LIMIT {$perPage} OFFSET {$offset}";
        } else {
            $count_sql = 'SELECT COUNT(DISTINCT class_offerings.id)' . $fromSql;
            $count = database_query($pdo, $count_sql, $params);
            $total = (int) mysqli_fetch_column($count, 0);
            $pages = max(1, (int) ceil($total / $perPage));
            $page = min($page, $pages);
            $offset = ($page - 1) * $perPage;
            $statement_sql = "{$baseSelect} ORDER BY {$orderSql} LIMIT {$perPage} OFFSET {$offset}";
        }
        $statement = database_query($pdo, $statement_sql, $params);
        $subjects = array_map(static function (array $subject): array {
            $subject['schedule'] = $subject['schedule_csv'] ? explode('||', $subject['schedule_csv']) : [];
            unset($subject['schedule_csv']);
            foreach (['id', 'year_level', 'student_count', 'graded_count', 'finalized_count'] as $field) {
                $subject[$field] = (int) $subject[$field];
            }
            return $subject;
        }, mysqli_fetch_all($statement, MYSQLI_ASSOC));
        return ['subjects' => $subjects, 'pagination' => compact('total', 'page', 'pages', 'perPage')];
    }
    public function selectorOptions(int $actorId): array
    {
        [$scope, $params] = $this->accessScope($actorId);
        $q_sql = 'SELECT DISTINCT sections.id section_id,sections.name section_name,programs.id program_id,programs.code program_code,programs.name program_name FROM ' . (new SharedGrade($this->database))->subjects() . ' class_offerings JOIN sections ON sections.id=class_offerings.section_id JOIN programs ON programs.id=sections.program_id WHERE ' . $scope . ' ORDER BY programs.code,sections.name';
        $q = database_query(database_open($this->database), $q_sql, $params);
        return mysqli_fetch_all($q, MYSQLI_ASSOC);
    }
    public function searchStudents(int $actorId, string $query, int $page = 1, int $perPage = 20): array
    {
        $pdo = database_open($this->database);
        $query = mb_substr(trim($query), 0, 100);
        $page = max(1, $page);
        $perPage = max(5, min(20, $perPage));
        $global = $this->hasGlobalAccess($actorId);
        if (mb_strlen($query) < 2) {
            return ['students' => [], 'pagination' => ['total' => 0, 'page' => 1, 'pages' => 1, 'perPage' => $perPage], 'scope' => $global ? 'campus' : 'assigned_classes'];
        }
        $joins = ' JOIN roles ON roles.id=users.role_id
                   LEFT JOIN departments ON departments.id=users.department_id
                   LEFT JOIN programs ON programs.id=users.program_id
                   LEFT JOIN sections ON sections.id=users.section_id';
        $params = [];
        if (!$global) {
            [$scope, $scopeParams] = $this->accessScope($actorId);
            $joins .= ' JOIN (
                SELECT DISTINCT scoped_enrollments.student_id
                FROM ' . (new SharedGrade($this->database))->enrollments() . ' scoped_enrollments
                JOIN ' . (new SharedGrade($this->database))->subjects() . ' class_offerings ON class_offerings.id=scoped_enrollments.class_offering_id
                WHERE scoped_enrollments.status="enrolled" AND class_offerings.status="active" AND ' . $scope . '
            ) visible_students ON visible_students.student_id=users.id';
            $params += $scopeParams;
        }
        $where = ['users.status="active"', '(roles.name="Student" OR EXISTS(
                SELECT 1 FROM user_roles student_roles
                JOIN roles student_role_names ON student_role_names.id=student_roles.role_id
                WHERE student_roles.user_id=users.id AND student_role_names.name="Student"
            ))'];
        $terms = array_slice(preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5);
        foreach ($terms as $index => $term) {
            $fields = [];
            foreach (['school_id', 'first_name', 'middle_name', 'last_name', 'full_name'] as $field) {
                $key = "search_{$index}_{$field}";
                $expression = $field === 'full_name' ? 'CONCAT_WS(" ",users.first_name,users.middle_name,users.last_name)' : 'users.' . $field;
                $fields[] = $expression . ' LIKE :' . $key;
                $params[$key] = '%' . $term . '%';
            }
            $where[] = '(' . implode(' OR ', $fields) . ')';
        }
        $from = ' FROM users' . $joins . ' WHERE ' . implode(' AND ', $where);
        $count_sql = 'SELECT COUNT(DISTINCT users.id)' . $from;
        $count = database_query($pdo, $count_sql, $params);
        $total = (int) mysqli_fetch_column($count, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $params += ['rank_school_id' => $query, 'rank_full_name' => $query, 'rank_school_prefix' => $query . '%', 'rank_first_prefix' => $query . '%', 'rank_last_prefix' => $query . '%'];
        $statement_sql = 'SELECT DISTINCT users.id,users.school_id,users.first_name,users.middle_name,users.last_name,
                    users.profile_image_path,departments.code department_code,programs.code program_code,
                    sections.id section_id,sections.name section_name' . $from . '
             ORDER BY CASE
                WHEN users.school_id=:rank_school_id THEN 0
                WHEN CONCAT_WS(" ",users.first_name,users.middle_name,users.last_name)=:rank_full_name THEN 1
                WHEN users.school_id LIKE :rank_school_prefix OR users.first_name LIKE :rank_first_prefix OR users.last_name LIKE :rank_last_prefix THEN 2
                ELSE 3 END,
                users.last_name,users.first_name,users.id
             LIMIT ' . $perPage . ' OFFSET ' . $offset;
        $statement = database_query($pdo, $statement_sql, $params);
        $students = array_map(static function (array $student): array {
            $student['id'] = (int) $student['id'];
            $student['section_id'] = $student['section_id'] !== null ? (int) $student['section_id'] : null;
            $student['name'] = trim(implode(' ', array_filter([$student['first_name'], $student['middle_name'] ?? null, $student['last_name']])));
            return $student;
        }, mysqli_fetch_all($statement, MYSQLI_ASSOC));
        return ['students' => $students, 'pagination' => compact('total', 'page', 'pages', 'perPage'), 'scope' => $global ? 'campus' : 'assigned_classes'];
    }
    public function studentGradesOverview(int $studentId, int $actorId): array
    {
        $pdo = database_open($this->database);
        [$scope, $scopeParams] = $this->accessScope($actorId);
        if (!$this->hasGlobalAccess($actorId)) {
            $allowed_sql = 'SELECT 1 FROM ' . (new SharedGrade($this->database))->enrollments() . ' class_enrollments JOIN ' . (new SharedGrade($this->database))->subjects() . ' class_offerings ON class_offerings.id=class_enrollments.class_offering_id WHERE class_enrollments.student_id=:student AND ' . $scope . ' LIMIT 1';
            $allowed = database_query($pdo, $allowed_sql, ['student' => $studentId] + $scopeParams);
            if (!mysqli_fetch_column($allowed, 0)) {
                throw new DomainException('You do not have access to that student transcript.');
            }
        }
        $studentStmt_sql = 'SELECT users.id, users.school_id, users.first_name, users.middle_name, users.last_name, users.email,
                    users.profile_image_path, roles.name role_name,
                    departments.code department_code, programs.code program_code, programs.name program_name,
                    sections.id section_id, sections.name section_name
             FROM users
             JOIN roles ON roles.id = users.role_id
             LEFT JOIN departments ON departments.id = users.department_id
             LEFT JOIN programs ON programs.id = users.program_id
             LEFT JOIN sections ON sections.id = users.section_id
             WHERE users.id = :id LIMIT 1';
        $studentStmt = database_query($pdo, $studentStmt_sql, ['id' => $studentId]);
        $student = mysqli_fetch_assoc($studentStmt) ?? false;
        if (!$student) {
            throw new DomainException('Student not found.');
        }
        $gradesStmt_sql = 'SELECT class_offerings.id class_offering_id, courses.course_code, courses.title course_title,
                    courses.units, sections.id section_id, sections.name section_name, semesters.name semester_name, school_years.name school_year_name,
                    grades.id grade_id, grades.prelim, grades.midterm, grades.final, grades.overall,
                    COALESCE(grades.status, "unentered") status, grades.updated_at, grades.source_offering_id,
                    (SELECT GROUP_CONCAT(DISTINCT CONCAT(users.first_name, " ", users.last_name) SEPARATOR ", ")
                     FROM teacher_assignments JOIN users ON users.id = teacher_assignments.teacher_id
                     WHERE teacher_assignments.class_offering_id IN (SELECT component.id FROM class_offerings component WHERE ' . (new SharedGrade($this->database))->same('component', 'class_offerings') . ')) teacher_names
             FROM ' . (new SharedGrade($this->database))->enrollments() . ' class_enrollments
             JOIN ' . (new SharedGrade($this->database))->subjects() . ' class_offerings ON class_offerings.id = class_enrollments.class_offering_id
             JOIN courses ON courses.id = class_offerings.course_id
             JOIN sections ON sections.id = class_offerings.section_id
             JOIN semesters ON semesters.id=class_offerings.semester_id
             JOIN school_years ON school_years.id=semesters.school_year_id
             LEFT JOIN ' . (new SharedGrade($this->database))->grades() . ' grades ON grades.class_offering_id = class_offerings.id AND grades.student_id = class_enrollments.student_id
             WHERE class_enrollments.student_id = :student_id AND class_enrollments.status = "enrolled" AND class_offerings.status = "active" AND ' . $scope . '
             ORDER BY courses.course_code';
        $gradesStmt = database_query($pdo, $gradesStmt_sql, ['student_id' => $studentId] + $scopeParams);
        $grades = mysqli_fetch_all($gradesStmt, MYSQLI_ASSOC);
        $totalUnits = 0.0;
        $weightedSum = 0.0;
        $gradedCount = 0;
        $missingUnits = false;
        $origin=new GradeOrigin($this->database);
        foreach ($grades as &$grade) {
            $grade=$origin->annotate($grade);
            $grade['prelim'] = $grade['prelim'] !== null ? (float) $grade['prelim'] : null;
            $grade['midterm'] = $grade['midterm'] !== null ? (float) $grade['midterm'] : null;
            $grade['final'] = $grade['final'] !== null ? (float) $grade['final'] : null;
            $grade['overall'] = $grade['overall'] !== null ? (float) $grade['overall'] : null;
            $units = (float) ($grade['units'] ?? 0);
            if ($grade['overall'] !== null && $grade['status'] === 'finalized') {
                if ($units <= 0) {
                    $missingUnits = true;
                }
                $weightedSum += $grade['overall'] * $units;
                $totalUnits += $units;
                $gradedCount++;
            }
        }
        unset($grade);
        $gpa = !$missingUnits && $totalUnits > 0 ? round($weightedSum / $totalUnits, 2) : null;
        return ['student' => $student, 'grades' => $grades, 'gpa' => $gpa, 'graded_count' => $gradedCount, 'total_subjects' => count($grades), 'settings' => $this->settings()];
    }
    public function roster(int $offeringId, int $actorId, string $query = '', int $page = 1, int $perPage = 25): array
    {
        $this->assertOfferingAccess($offeringId, $actorId);
        $offeringId = (new SharedGrade($this->database))->canonical($offeringId);
        $pdo = database_open($this->database);
        $query = mb_substr(trim($query), 0, 100);
        $page = max(1, $page);
        $perPage = max(10, min(50, $perPage));
        $subjectStatement_sql = 'SELECT class_offerings.id, class_offerings.component_type, courses.course_code, courses.title course_title,
                    programs.code program_code, programs.name program_name, sections.name section_name,
                    school_years.name school_year_name, semesters.name semester_name
             FROM ' . (new SharedGrade($this->database))->subjects() . ' class_offerings
             JOIN courses ON courses.id = class_offerings.course_id
             JOIN sections ON sections.id = class_offerings.section_id
             JOIN programs ON programs.id = sections.program_id
             JOIN semesters ON semesters.id = class_offerings.semester_id
             JOIN school_years ON school_years.id = semesters.school_year_id
             WHERE class_offerings.id = :id';
        $subjectStatement = database_query($pdo, $subjectStatement_sql, ['id' => $offeringId]);
        $subject = mysqli_fetch_assoc($subjectStatement) ?? false;
        if (!$subject) {
            throw new DomainException('The selected subject could not be found.');
        }
        $where = ['class_enrollments.class_offering_id = :offering_id', 'class_enrollments.status = "enrolled"', 'users.status = "active"'];
        $params = ['offering_id' => $offeringId];
        if ($query !== '') {
            $where[] = '(users.school_id LIKE :school_id OR users.first_name LIKE :first_name OR users.last_name LIKE :last_name OR CONCAT_WS(" ", users.first_name, users.middle_name, users.last_name) LIKE :full_name)';
            $prefix = $query . '%';
            $params += ['school_id' => $prefix, 'first_name' => $prefix, 'last_name' => $prefix, 'full_name' => $prefix];
        }
        $fromSql = ' FROM ' . (new SharedGrade($this->database))->enrollments() . ' class_enrollments JOIN users ON users.id = class_enrollments.student_id
                     LEFT JOIN ' . (new SharedGrade($this->database))->grades() . ' grades ON grades.class_offering_id = class_enrollments.class_offering_id AND grades.student_id = users.id
                     WHERE ' . implode(' AND ', $where);
        $count_sql = 'SELECT COUNT(DISTINCT users.id)' . $fromSql;
        $count = database_query($pdo, $count_sql, $params);
        $total = (int) mysqli_fetch_column($count, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $statement_sql = 'SELECT users.id student_id, users.school_id, users.first_name, users.middle_name, users.last_name,
                    users.profile_image_path, grades.id grade_id, grades.prelim, grades.midterm, grades.final,
                    grades.overall, COALESCE(grades.status, "unentered") status, grades.updated_at, grades.source_offering_id' . $fromSql . " ORDER BY users.last_name, users.first_name LIMIT {$perPage} OFFSET {$offset}";
        $statement = database_query($pdo, $statement_sql, $params);
        $students = array_map([$this, 'normalizeStudentGrade'], mysqli_fetch_all($statement, MYSQLI_ASSOC));
        $pagination = compact('total', 'page', 'pages', 'perPage');
        $settings = $this->subjectSettings($offeringId);
        return ['subject' => $subject, 'students' => $students, 'pagination' => $pagination, 'can_reopen' => $this->hasGlobalAccess($actorId),
            'settings' => $settings, 'can_edit_weights' => $settings['has_midterm'] && $settings['has_final'] && $this->canEditSubjectWeights($offeringId, $actorId)];
    }
    public function offeringSelectorRows(int $actorId): array
    {
        [$accessSql, $params] = $this->accessScope($actorId);
        $statement_sql = 'SELECT class_offerings.id, class_offerings.component_type, courses.id course_id, courses.course_code, courses.title course_title,
                    programs.id program_id, programs.code program_code, programs.name program_name,
                    sections.id section_id, sections.name section_name, sections.year_level, sections.section_code,
                    school_years.id school_year_id, school_years.name school_year_name,
                    semesters.id semester_id, semesters.name semester_name
             FROM ' . (new SharedGrade($this->database))->subjects() . ' class_offerings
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
    private function studentGrade(int $offeringId, int $studentId, int $actorId): array
    {
        $this->assertOfferingAccess($offeringId, $actorId);
        $offeringId = (new SharedGrade($this->database))->canonical($offeringId);
        $statement_sql = 'SELECT users.id student_id, users.school_id, users.first_name, users.middle_name, users.last_name,
                    users.profile_image_path, grades.id grade_id, grades.prelim, grades.midterm, grades.final,
                    grades.overall, COALESCE(grades.status, "unentered") status, grades.updated_at, grades.source_offering_id
             FROM users
             JOIN ' . (new SharedGrade($this->database))->enrollments() . ' class_enrollments ON class_enrollments.student_id = users.id AND class_enrollments.class_offering_id = :offering_id
             LEFT JOIN ' . (new SharedGrade($this->database))->grades() . ' grades ON grades.class_offering_id = class_enrollments.class_offering_id AND grades.student_id = users.id
             WHERE users.id = :student_id AND class_enrollments.status = "enrolled"';
        $statement = database_query(database_open($this->database), $statement_sql, ['offering_id' => $offeringId, 'student_id' => $studentId]);
        $student = mysqli_fetch_assoc($statement) ?? false;
        if (!$student) {
            throw new DomainException('The selected student is not enrolled in that class.');
        }
        $student = $this->normalizeStudentGrade($student);
        if ($student['status'] === 'conflict') {
            $student['conflict_grades'] = (new SharedGrade($this->database))->originals($offeringId, $studentId);
        }
        return $student;
    }
    private function normalizeStudentGrade(array $student): array
    {
        $student['student_id'] = (int) $student['student_id'];
        $student['grade_id'] = $student['grade_id'] !== null ? (int) $student['grade_id'] : null;
        $student['student_name'] = trim(implode(' ', array_filter([$student['first_name'], $student['middle_name'] ?? null, $student['last_name']])));
        return ($this->gradeOrigin ??= new GradeOrigin($this->database))->annotate($student);
    }
    private function assertOfferingAccess(int $offeringId, int $actorId): void
    {
        if ($offeringId < 1) {
            throw new DomainException('Select a valid subject.');
        }
        $offeringId = (new SharedGrade($this->database))->canonical($offeringId);
        [$accessSql, $params] = $this->accessScope($actorId);
        $params['offering_id'] = $offeringId;
        $statement_sql = 'SELECT class_offerings.id FROM ' . (new SharedGrade($this->database))->subjects() . ' class_offerings
             WHERE class_offerings.id = :offering_id AND ' . $accessSql . ' LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, $params);
        if (!mysqli_fetch_column($statement, 0)) {
            throw new DomainException('You do not have access to manage grades for that subject.');
        }
    }
    private function accessScope(int $actorId): array
    {
        if ($this->hasGlobalAccess($actorId)) {
            return ['1 = 1', []];
        }
        return [(new SharedGrade($this->database))->teacherScope('class_offerings', ':grade_actor_id'), ['grade_actor_id' => $actorId]];
    }
}
