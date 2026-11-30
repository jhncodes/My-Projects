<?php

declare (strict_types=1);
require_once __DIR__ . '/class.analytics.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.analytics-metrics.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.attendance-alert.php';
require_once __DIR__ . '/class.sms-settings.php';
require_once __DIR__ . '/class.shared-grade.php';
require_once __DIR__ . '/class.learning-goal.php';
require_once __DIR__ . '/class.recollection-roster.php';
/** Presentation-specific insights reuse the established historical metrics and access predicates. */
final class AnalyticsInsights
{
    private $database;
    private $pdo;
    public function __construct(&$database, private Analytics $service)
    {
        $this->database =& $database;
        $this->pdo = database_open($this->database);
    }
    private function rows(string $sql, array $args = []): array
    {
        $q_sql = $sql;
        $q = database_query($this->pdo, $q_sql, $args);
        return mysqli_fetch_all($q, MYSQLI_ASSOC);
    }
    private function navigation(array $available): array
    {
        $student = $this->service->workspace() === 'student';
        $nav = ['overview' => 'Overview'];
        foreach (['attendance' => 'Attendance', 'grades' => $student || $this->service->workspace() === 'teacher' ? 'Grades' : 'Academic outcomes'] as $key => $label) {
            if (isset($available[$key])) {
                $nav[$key] = $label;
            }
        }
        if (isset($available['events'])) { $nav['events'] = 'Events'; }
        if ($student) {
            if (isset($available['activities'])) {
                $nav['activities'] = 'Participation';
            }
            if (isset($available['goals'])) {
                $nav['goals'] = 'My goals';
            }
        } else {
            if (isset($available['explore'])) {
                $nav['explore'] = 'Explore patterns';
            }
            $nav['reports'] = 'Reports';
        }
        return $nav;
    }
    public function present(array $data): array
    {
        $workspace = $this->service->workspace();
        $data['workspace'] = $workspace;
        $data['workspaces'] = (new Analytics($this->database))->workspaces();
        $data['navigation'] = $this->navigation($data['sections']);
        $data['comparison'] = $this->service->comparison();
        $data['options']['relationships'] = $this->relationships($data['section']);
        foreach ($data['panels'] as &$panel) {
            $panel['section'] = $data['section'] === 'overview' ? match (true) {
                str_starts_with($panel['key'], 'attendance') => 'attendance',
                str_starts_with($panel['key'], 'grade') => 'grades',
                str_starts_with($panel['key'], 'activity') => 'activities',
                default => 'quality',
            } : $data['section'];
            if ($panel['key'] === 'attendance-subjects') {
                $panel['chart']['kind'] = 'horizontal';
                usort($panel['rows'], fn($a, $b) => ($a['participation'] ?? 101) <=> ($b['participation'] ?? 101));
            }
            if ($panel['key'] === 'grade-terms') {
                $panel['chart']['kind'] = 'paired';
                $panel['columns'] = ['label' => 'Subject · section', 'title' => 'Subject name', 'teacher' => 'Teacher'] + $panel['columns'];
                foreach ($panel['rows'] as &$row) {
                    $row['teacher'] = implode(', ', array_column($this->rows('SELECT DISTINCT CONCAT_WS(" ",u.first_name,u.last_name) name FROM teacher_assignments ta JOIN users u ON u.id=ta.teacher_id JOIN class_offerings o ON o.id=ta.class_offering_id JOIN class_offerings selected ON selected.course_id=o.course_id AND selected.section_id=o.section_id AND selected.semester_id=o.semester_id WHERE selected.id=?', [(int) $row['offering_id']]), 'name'));
                }
                unset($row);
            }
        }
        unset($panel);
        if($data['section']==='grades' || $data['section']==='overview') {
            $terms=array_column($data['panels'],null,'key')['grade-terms']??null;
            $simulated=array_sum(array_column($terms['rows']??[],'simulated'));
            $data['grade_notice']=$simulated ? $simulated.' finalized results in this view are SIMULATED DEMO grades, generated for demonstration rather than actual assessed performance. Existing grades were preserved.' : '';
        }
        if ($data['section'] === 'attendance') {
            $distribution = $this->attendanceDistribution($data['filters']);
            $data['panels'] = [$distribution];
            if ($students = $this->classStudents()) { $data['panels'][] = $students; }
            // These cards use the same four-status denominator as the doughnut.
            // The overview's participation rate intentionally uses a different formula.
            $data['cards'] = [];
            foreach (['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused'] as $key => $label) {
                $count = array_sum(array_column($distribution['rows'], $key));
                $total = $distribution['sample_size'];
                $data['cards'][] = ['label' => $label, 'value' => $total ? round(100 * $count / $total, 2) : null, 'unit' => '%', 'detail' => "{$count} of {$total} finalized records in the filtered scope"];
            }
            $data['insights'] = [];
            return $data;
        }
        if ($data['section'] !== 'overview') {
            return $data;
        }
        $panels = array_column($data['panels'], null, 'key');
        $trend = $panels['attendance-trend'] ?? null;
        $subject = $panels['grade-terms'] ?? null;
        $activities = $panels['activity-completion'] ?? null;
        $counts = ['present' => 0, 'late' => 0, 'absent' => 0];
        foreach ($trend['rows'] ?? [] as $r) {
            foreach ($counts as $key => $_) {
                $counts[$key] += (int) $r[$key];
            }
        }
        $arrivals = $counts['present'] + $counts['late'];
        $den = $arrivals + $counts['absent'];
        $sum = 0;
        $sample = 0;
        foreach ($subject['rows'] ?? [] as $r) {
            $sum += (float) $r['sum'];
            $sample += (int) $r['sample'];
        }
        $cards = [];
        if (isset($data['sections']['attendance'])) {
            $cards[] = ['label' => 'Attendance', 'value' => (new AnalyticsMetrics($this->database))->rate($arrivals, $den), 'unit' => '%', 'detail' => "{$arrivals} attended of {$den} finalized records"];
            $cards[] = ['label' => 'On-time arrivals', 'value' => (new AnalyticsMetrics($this->database))->rate($counts['present'], $arrivals), 'unit' => '%', 'detail' => "{$counts['present']} on time of {$arrivals} recorded arrivals"];
        }
        if (isset($data['sections']['grades'])) {
            $cards[] = ['label' => 'Finalized subject average', 'value' => $sample ? round($sum / $sample, 2) : null, 'detail' => "{$sample} shared subject results · drafts excluded"];
        }
        if ($workspace === 'student' && isset($data['sections']['activities'])) {
            $completed = 0;
            $eligible = 0;
            foreach ($activities['rows'] ?? [] as $r) {
                if ($r['status'] === 'closed' && $r['history'] === 'Captured') {
                    $completed += (int) $r['completed'];
                    $eligible += (int) $r['eligible_required'];
                }
            }
            $cards[] = ['label' => 'Required participation', 'value' => (new AnalyticsMetrics($this->database))->rate($completed, $eligible), 'unit' => '%', 'detail' => "{$completed} completed of {$eligible} required activities"];
        }
        $followups = $workspace !== 'student' ? $this->followups($data['filters']) : null;
        if ($followups !== null) {
            $cards[] = ['label' => 'Attendance follow-ups', 'value' => $followups['summary']['threshold'] + $followups['summary']['dropped'], 'detail' => 'Current subject totals · selected academic scope'];
        }
        $data['cards'] = array_slice($cards, 0, 4);
        $data['panels'] = $trend ? [$trend] : array_slice($data['panels'], 0, 1);
        if ($trend) {
            $data['panels'][0]['title'] = $workspace === 'student' ? 'Your attendance over time' : 'Attendance over time';
            $data['panels'][0]['description'] = 'Attended includes Present and Late. Each point retains its recorded sample.';
            $data['panels'][0]['chart']['series'] = ['participation' => 'Attended'];
            $data['panels'][0]['comparison'] = $this->trendComparison($trend['rows']);
        }
        $data['insights'] = array_slice(array_values(array_filter($data['insights'], fn($i) => !str_contains($i['title'], 'provisional'))), 0, 3);
        $data['supporting'] = isset($data['sections']['attendance']) ? ['title' => $workspace === 'student' ? 'Your subjects' : 'Class summary', 'rows' => $this->classSummary(), 'followups' => $followups, 'url' => url((auth_uses_admin_area($this->database) ? '/admin/' : '/index/') . '?page=attendance#attendance-alerts')] : null;
        return $data;
    }
    private function attendanceDistribution(array $filters): array
    {
        [$where, $args] = $this->service->scopedAttendance();
        [$offerings, $offeringArgs] = $this->service->scopedOfferings();
        [$key, $label, $join, $group] = match ($this->service->workspace()) {
            'student' => ['o.course_id', 'CONCAT(c.course_code," · ",c.title)', 'JOIN courses c ON c.id=o.course_id', 'subject'],
            'teacher' => ['o.section_id', 's.name', '', 'section'],
            default => ['p.department_id', 'd.name', 'JOIN departments d ON d.id=p.department_id', 'department'],
        };
        if ($filters['offering_id']) {
            [$key,$label,$join,$group] = ['o.id','CONCAT(c.course_code," · ",s.name," · ",o.component_type)','JOIN courses c ON c.id=o.course_id','class'];
        }
        // Aggregate facts before joining the authorized offering list, preserving empty groups.
        $facts = 'SELECT f.class_offering_id,SUM(f.finalized=1 AND f.status="Present") present,
            SUM(f.finalized=1 AND f.status="Late") late,SUM(f.finalized=1 AND f.status="Absent") absent,
            SUM(f.finalized=1 AND f.status="Excused") excused,SUM(f.status IS NULL) missing,
            SUM(f.finalized=0) provisional FROM analytics_attendance f WHERE ' . $where . ' GROUP BY f.class_offering_id';
        $rows = $this->rows('SELECT ' . $key . ' id,' . $label . ' label,
            COALESCE(SUM(a.present),0) present,COALESCE(SUM(a.late),0) late,
            COALESCE(SUM(a.absent),0) absent,COALESCE(SUM(a.excused),0) excused,
            COALESCE(SUM(a.missing),0) missing,COALESCE(SUM(a.provisional),0) provisional
            FROM class_offerings o JOIN sections s ON s.id=o.section_id JOIN programs p ON p.id=s.program_id ' . $join . '
            LEFT JOIN (' . $facts . ') a ON a.class_offering_id=o.id WHERE ' . $offerings . ' GROUP BY ' . $key . ',' . $label . ' ORDER BY label', [...$args, ...$offeringArgs]);
        // Convert separately for each student and shared subject before summing groups.
        // Never pair one student's late mark with another student's, or across semesters.
        $totals = $this->rows('SELECT id,SUM(absent+FLOOR(late/ratio)) total_absent FROM (
            SELECT ' . $key . ' id,f.student_id,o.course_id,o.section_id,o.semester_id,
                GREATEST(1,COALESCE(cp.tardies_per_absence,ats.tardies_per_absence,2)) ratio,
                SUM(f.status="Absent") absent,SUM(f.status="Late") late
            FROM analytics_attendance f JOIN class_offerings o ON o.id=f.class_offering_id
            JOIN sections s ON s.id=o.section_id JOIN programs p ON p.id=s.program_id ' . $join . '
            LEFT JOIN class_attendance_policies cp ON cp.class_offering_id=o.id LEFT JOIN attendance_settings ats ON ats.id=1
            WHERE ' . $where . ' AND ' . $offerings . ' AND f.finalized=1 AND f.status IN("Absent","Late")
            GROUP BY ' . $key . ',f.student_id,o.course_id,o.section_id,o.semester_id,ratio
            ) converted GROUP BY id',[...$args,...$offeringArgs]);
        $totals = array_column($totals,'total_absent','id');
        foreach ($rows as &$row) {
            $row['total_absent'] = (int)($totals[$row['id']] ?? 0);
            foreach (['present', 'late', 'absent', 'excused', 'missing', 'provisional'] as $status) {
                $row[$status] = (int) $row[$status];
            }
            $row['sample'] = $row['present'] + $row['late'] + $row['absent'] + $row['excused'];
        }
        unset($row);
        return ['key' => 'attendance-distribution', 'section' => 'attendance', 'title' => 'Attendance status distribution by ' . $group, 'description' => $group==='class' ? 'Finalized attendance for the selected class and reporting dates. The student breakdown appears below.' : 'Choose a ' . $group . ' to inspect its attendance breakdown. Only records in your permitted scope are included.', 'group' => $group, 'columns' => ['label' => ucfirst($group), 'present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused', 'sample' => 'Recorded', 'missing' => 'Missing', 'provisional' => 'Provisional', 'total_absent' => 'Total absent'], 'rows' => $rows, 'sample_size' => array_sum(array_column($rows, 'sample')), 'formula' => 'Each status count ÷ finalized Present + Late + Absent + Excused records × 100. Present is on-time attendance; Late is separate. Total absent = Absent + floor(Late / current tardies-per-absence policy), calculated per student, subject, section and semester before group totals. The campus conversion is two late marks per absence. Raw status counts and chart percentages are unchanged.', 'coverage' => 'Missing and provisional observations are shown separately and excluded from percentages. Empty groups have no percentage. Daily reports cover scheduled sessions represented in the analytics snapshot; refresh time is shown above.', 'chart' => ['kind' => 'distribution', 'series' => []]];
    }
    /** Single-class identities retain the same role and academic scope as the graph. */
    public function classStudents(): ?array
    {
        $filters = $this->service->metadata('attendance')['filters'];
        if (!$filters['offering_id']) { return null; }
        [$scope,$scopeArgs] = $this->service->scopedOfferings();
        $classes = $this->rows('SELECT o.id,o.component_type,c.course_code,c.title,s.name section_name,
            GREATEST(1,COALESCE(cp.tardies_per_absence,ats.tardies_per_absence,2)) ratio
            FROM class_offerings o JOIN courses c ON c.id=o.course_id JOIN sections s ON s.id=o.section_id
            LEFT JOIN class_attendance_policies cp ON cp.class_offering_id=o.id LEFT JOIN attendance_settings ats ON ats.id=1
            WHERE ' . $scope . ' LIMIT 1',$scopeArgs);
        if (!$classes) { throw new DomainException('That class is outside your permitted scope or no longer available.'); }
        $class = $classes[0];
        [$where,$args] = $this->service->scopedAttendance();
        $facts = 'SELECT f.student_id,
            COALESCE(SUM(f.finalized=1 AND f.status="Present"),0) present,
            COALESCE(SUM(f.finalized=1 AND f.status="Late"),0) late,
            COALESCE(SUM(f.finalized=1 AND f.status="Absent"),0) absent,
            COALESCE(SUM(f.finalized=1 AND f.status="Excused"),0) excused,
            COALESCE(SUM(f.status IS NULL),0) missing,COALESCE(SUM(f.finalized=0),0) provisional
            FROM analytics_attendance f WHERE ' . $where . ' GROUP BY f.student_id';
        $own = $this->service->workspace()==='student' ? ' AND u.id=?' : '';
        $params = [...$args,$class['id']];
        if ($own) { $params[] = (int) auth_user($this->database)['id']; }
        $rows = $this->rows('SELECT u.id user_id,u.school_id,CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) student,
            COALESCE(a.present,0) present,COALESCE(a.late,0) late,COALESCE(a.absent,0) absent,COALESCE(a.excused,0) excused,
            COALESCE(a.missing,0) missing,COALESCE(a.provisional,0) provisional
            FROM users u LEFT JOIN (' . $facts . ') a ON a.student_id=u.id
            WHERE (a.student_id IS NOT NULL OR EXISTS(SELECT 1 FROM class_enrollments e
                WHERE e.student_id=u.id AND e.class_offering_id=? AND e.status IN("enrolled","completed")))'
            . $own . ' ORDER BY u.last_name,u.first_name,u.id',$params);
        $events=[]; $recollections=[]; $disciplinary=[];
        $activityDeficiencies = auth_can_any($this->database,['view_compliance','manage_compliance','manage_reports']);
        if ($rows && $activityDeficiencies) {
            $ids=array_map('intval',array_column($rows,'user_id'));
            $placeholders=implode(',',array_fill(0,count($ids),'?'));
            $period=[...$ids,$filters['from'],$filters['to']];
            foreach ($this->rows('SELECT a.user_id,COUNT(*) deficiencies FROM event_attendance a
                JOIN events e ON e.id=a.event_id JOIN event_participants p ON p.event_id=a.event_id AND p.user_id=a.user_id
                WHERE a.user_id IN(' . $placeholders . ') AND p.is_required=1 AND e.attendance_required=1
                AND e.is_announcement=0 AND e.status="closed" AND a.status IN("Absent","Incomplete")
                AND COALESCE(e.end_date,e.event_date) BETWEEN ? AND ? GROUP BY a.user_id',$period) as $row) {
                $events[(int)$row['user_id']] = (int)$row['deficiencies'];
            }
            foreach ($this->rows('SELECT a.user_id,COUNT(*) deficiencies FROM recollection_attendance a
                JOIN recollections r ON r.id=a.recollection_id WHERE a.user_id IN(' . $placeholders . ')
                AND r.attendance_required=1 AND r.status="closed" AND ' . (new RecollectionRoster($this->database))->deficiencyCondition('a','r') . '
                AND COALESCE(r.end_date,r.date) BETWEEN ? AND ? GROUP BY a.user_id',$period) as $row) {
                $recollections[(int)$row['user_id']] = (int)$row['deficiencies'];
            }
            // Count recorded D.O. incidents without exposing their narratives or evidence.
            foreach ($this->rows('SELECT student_id user_id,COUNT(*) deficiencies FROM disciplinary_violations
                WHERE student_id IN(' . $placeholders . ') AND incident_date BETWEEN ? AND ? GROUP BY student_id',$period) as $row) {
                $disciplinary[(int)$row['user_id']] = (int)$row['deficiencies'];
            }
        }
        foreach ($rows as &$row) {
            foreach (['user_id','present','late','absent','excused','missing','provisional'] as $field) { $row[$field]=(int)$row[$field]; }
            $row['sample']=$row['present']+$row['late']+$row['absent']+$row['excused'];
            $row['converted_absences']=intdiv($row['late'],(int)$class['ratio']);
            $row['class_deficiencies']=$row['absent']+$row['converted_absences'];
            $row['total_absent']=$row['class_deficiencies'];
            $row['event_deficiencies']=$activityDeficiencies ? ($events[$row['user_id']] ?? 0) : null;
            $row['recollection_deficiencies']=$activityDeficiencies ? ($recollections[$row['user_id']] ?? 0) : null;
            $row['disciplinary_deficiencies']=$activityDeficiencies ? ($disciplinary[$row['user_id']] ?? 0) : null;
            $row['total_deficiencies']=$activityDeficiencies ? $row['event_deficiencies']+$row['recollection_deficiencies']+$row['disciplinary_deficiencies'] : null;
        }
        unset($row);
        $label=$class['course_code'] . ' · ' . $class['title'] . ' · ' . $class['section_name'] . ' · ' . $class['component_type'];
        $columns=['student'=>'Student','school_id'=>'School ID','present'=>'Present','late'=>'Late','absent'=>'Absent','excused'=>'Excused','class_deficiencies'=>'Class absence equivalents'];
        if ($activityDeficiencies) { $columns+=['event_deficiencies'=>'Event deficiencies','recollection_deficiencies'=>'Recollection deficiencies','disciplinary_deficiencies'=>'D.O. deficiencies','total_deficiencies'=>'Total deficiencies']; }
        $columns['total_absent']='Total absent';
        return ['key'=>'attendance-students','section'=>'attendance','title'=>'Student attendance and deficiencies',
            'description'=>$label . '. Reporting period: ' . $filters['from'] . ' through ' . $filters['to'] . '.',
            'student_details_visible'=>($this->service->workspace()==='teacher' && auth_has_role($this->database,'Teacher') || $this->service->workspace()==='campus' && auth_uses_admin_area($this->database)),
            'class_label'=>$label,'ratio'=>(int)$class['ratio'],'activity_deficiencies_visible'=>$activityDeficiencies,'columns'=>$columns,
            'rows'=>$rows,'sample_size'=>array_sum(array_column($rows,'sample')),'chart'=>['kind'=>'table','series'=>[]],
            'formula'=>'Total absent = Absent + floor(Late / ' . $class['ratio'] . '). The campus conversion is two late marks per absence. Incomplete groups of late marks do not add an absence. Total deficiencies = missed required events + missed required recollections + recorded D.O. incidents in the reporting period. Class absence equivalents = Absent + floor(Late / ' . $class['ratio'] . ') using the current class policy; these are separate attendance indicators and never contribute to total deficiencies.',
            'coverage'=>'Finalized eligible attendance only, matching the graph. Missing and provisional records are excluded. Deficiency counts require compliance access and are student-level counts. Required events and recollections use their ending date; D.O. incidents use their incident date, one deficiency per recorded incident without narratives or evidence. Optional, cancelled, announced-only and excused activities and manually cleared recollection deficiencies are excluded. This is a reporting-period breakdown, not the full-subject current warning/drop ledger.'];
    }
    public function filterClassRows(array $rows, string $query = '', string $status = 'all', string $sort = 'name', string $direction = 'asc'): array
    {
        if (!in_array($status,['all','present','late','absent','excused','deficient'],true)) { throw new DomainException('Choose a valid student attendance filter.'); }
        if (!in_array($sort,['name','present','late','absent','class_deficiencies','total_deficiencies','total_absent'],true)) { throw new DomainException('Choose a valid student attendance sort.'); }
        $query=mb_strtolower(mb_substr(trim($query),0,100));
        $rows=array_values(array_filter($rows,static function($row) use($query,$status) {
            return ($query==='' || str_contains(mb_strtolower($row['student'] . ' ' . $row['school_id']),$query))
                && ($status==='all' || ($status==='deficient' ? ($row['total_deficiencies'] ?? 0)>0 : $row[$status]>0));
        }));
        $field=$sort==='name' ? 'student' : $sort;
        usort($rows,static function($a,$b) use($field,$direction) {
            $order=$field==='student' ? strcmp(mb_strtolower($a[$field]),mb_strtolower($b[$field])) : $a[$field]<=>$b[$field];
            return $order ? (strtolower($direction)==='desc' ? -1 : 1)*$order : $a['user_id']<=>$b['user_id'];
        });
        return $rows;
    }
    private function relationships(string $section): array
    {
        $scope = $this->service->offeringScope($section === 'grades' ? 'grades' : 'attendance');
        $params = [];
        return $this->rows('SELECT o.id,o.course_id,o.section_id,o.semester_id,s.program_id,p.department_id,ta.teacher_id FROM class_offerings o JOIN sections s ON s.id=o.section_id JOIN programs p ON p.id=s.program_id LEFT JOIN teacher_assignments ta ON ta.class_offering_id=o.id WHERE ' . $scope, $params);
    }
    private function classSummary(): array
    {
        [$where, $args] = $this->service->scopedAttendance();
        return $this->rows('SELECT f.class_offering_id,c.course_code,c.title,s.name section,o.component_type,t.name semester,
            (SELECT GROUP_CONCAT(DISTINCT CONCAT_WS(" ",u.first_name,u.last_name) SEPARATOR ", ") FROM teacher_assignments ta JOIN users u ON u.id=ta.teacher_id WHERE ta.class_offering_id=o.id) teacher,
            SUM(f.finalized=1 AND f.status IN ("Present","Late")) attended,SUM(f.finalized=1 AND f.status IN ("Present","Late","Absent")) recorded,
            ROUND(100*SUM(f.finalized=1 AND f.status IN ("Present","Late"))/NULLIF(SUM(f.finalized=1 AND f.status IN ("Present","Late","Absent")),0),2) attendance
            FROM analytics_attendance f JOIN class_offerings o ON o.id=f.class_offering_id JOIN courses c ON c.id=o.course_id JOIN sections s ON s.id=o.section_id JOIN semesters t ON t.id=o.semester_id WHERE ' . $where . ' GROUP BY f.class_offering_id ORDER BY c.course_code,s.name,o.component_type', $args);
    }
    private function trendComparison(array $rows): array
    {
        $eligible = array_values(array_filter($rows, fn($r) => (int) $r['present'] + (int) $r['late'] + (int) $r['absent'] > 0));
        if (count($eligible) < 10) {
            return ['title' => 'Building a clearer picture', 'detail' => 'A comparison needs five recorded days and twenty observations in each window.'];
        }
        $windows = [array_slice($eligible, -10, 5), array_slice($eligible, -5)];
        $rates = [];
        foreach ($windows as $window) {
            $n = 0;
            $d = 0;
            foreach ($window as $r) {
                $n += (int) $r['present'] + (int) $r['late'];
                $d += (int) $r['present'] + (int) $r['late'] + (int) $r['absent'];
            }
            if ($d < 20) {
                return ['title' => 'Keep checking your progress', 'detail' => 'There are not enough comparable observations yet.'];
            }
            $rates[] = (new AnalyticsMetrics($this->database))->rate($n, $d);
        }
        $delta = round($rates[1] - $rates[0], 1);
        return ['title' => $delta >= 5 ? $this->service->workspace() === 'student' ? 'Your attendance is improving' : 'Attendance is improving' : ($delta <= -5 ? 'Attendance needs a closer look' : 'Attendance is holding steady'), 'detail' => sprintf('%s percentage points across the latest two five-day windows; %s%% → %s%%. Recorded cohorts may differ.', $delta > 0 ? '+' . $delta : $delta, $rates[0], $rates[1])];
    }
    private function followups(array $filters): ?array
    {
        if (!(new AttendanceAlert($this->database))->allowed((int) auth_user($this->database)['id']) || !(new SmsSettings($this->database))->installed()) {
            return null;
        }
        $filters += ['alert' => 'all'];
        $filters['semester'] = $filters['semester_id'];
        $filters['section'] = $filters['section_id'];
        if ($filters['offering_id']) {
            $filters['subject'] = (new SharedGrade($this->database))->canonical((int) $filters['offering_id']);
        }
        // Current policy eligibility, independently labeled from historical trends.
        $filters['alert'] = 'threshold';
        $result = (new AttendanceAlert($this->database))->listing((int) auth_user($this->database)['id'], $filters, 5, $this->service->workspace() === 'teacher');
        $drop = $filters;
        $drop['alert'] = 'dropped';
        $dropped = (new AttendanceAlert($this->database))->listing((int) auth_user($this->database)['id'], $drop, 5, $this->service->workspace() === 'teacher');
        $result['summary']['dropped'] = $dropped['summary']['dropped'];
        $result['items'] = array_slice(array_merge($dropped['items'], $result['items']), 0, 5);
        foreach ($result['items'] as &$row) {
            $row = array_intersect_key($row, array_flip(['student_name', 'school_id', 'course_code', 'section_name', 'total_equivalents', 'kind', 'attendance_status', 'enrollment_status', 'attendance_status_note', 'student_id', 'offering_id']));
        }
        unset($row);
        $result['can_send'] = auth_can($this->database, 'send_attendance_sms');
        return $result;
    }
    public function special(string $section): array
    {
        $metadata = $this->service->metadata($section);
        $available = (new Analytics($this->database))->sections();
        $question = $this->service->comparison()['question'];
        $domain = $question === 'grades' ? 'grades' : 'attendance';
        if ($section === 'explore' && !isset($available[$domain])) { throw new DomainException('This comparison is outside your permitted scope.'); }
        $baseDomain = $section === 'explore' ? $domain : (isset($available['attendance']) ? 'attendance' : (isset($available['grades']) ? 'grades' : 'quality'));
        $base = $this->service->response($baseDomain);
        $base['section'] = $section;
        $base['metadata'] = $metadata;
        $base['cards'] = [];
        $base['insights'] = [];
        $base['panels'] = [];
        unset($base['supporting']);
        if ($section === 'explore') { $base['options']['relationships'] = $this->relationships($domain); }
        if ($section === 'explore') {
            $question = $this->service->comparison()['question'];
            $domain = $question === 'grades' ? 'grades' : 'attendance';
            if (!isset($available[$domain])) {
                throw new DomainException('This comparison is outside your permitted scope.');
            }
            if ($question === 'components') {
                $base = array_replace($base, $this->components());
            } elseif ($question === 'classes') {
                $base = array_replace($base, $this->classChanges());
                $base['panels'][]=$this->classStatusPanel();
            } else {
                $panel = $this->service->comparisonPanel($question);
                $base['panels'] = [$panel];
                $base['answer'] = $this->answer($question, $panel['rows']);
                $sample = (int) $panel['sample_size'];
                if ($question === 'weekday') {
                    $totals = []; foreach (['present','late','absent','excused','provisional'] as $field) { $totals[$field] = array_sum(array_column($panel['rows'],$field)); }
                    $arrivals = $totals['present'] + $totals['late']; $denominator = $arrivals + $totals['absent'];
                    $metrics = new AnalyticsMetrics($this->database);
                    $base['cards'] = [
                        ['label'=>'Finalized records','value'=>$denominator+$totals['excused'],'detail'=>'Present, Late, Absent and Excused; provisional records excluded.'],
                        ['label'=>'Attended','value'=>$metrics->rate($arrivals,$denominator),'unit'=>'%','detail'=>$arrivals.' attended of '.$denominator.' finalized non-excused records.'],
                        ['label'=>'Late among arrivals','value'=>$metrics->rate($totals['late'],$arrivals),'unit'=>'%','detail'=>$totals['late'].' late of '.$arrivals.' recorded arrivals.'],
                        ['label'=>'Provisional observations','value'=>$totals['provisional'],'detail'=>'Not finalized; excluded from the displayed attendance rates.']
                    ];
                    $base['panels'][0]['columns'] = ['label'=>'Weekday','participation'=>'Attended %','lateness'=>'Late among arrivals %','present'=>'Present','late'=>'Late','absent'=>'Absent','excused'=>'Excused','provisional'=>'Provisional','missing'=>'Unrecorded','sample'=>'Observations'];
                    $base['panels'][0]=$this->statusBreakdown($base['panels'][0]);
                    $base['cards'][]=['label'=>'Absent','value'=>$metrics->rate($totals['absent'],$denominator+$totals['excused']),'unit'=>'%','detail'=>$totals['absent'].' absent of '.($denominator+$totals['excused']).' finalized status records, including Excused.'];
                } else {
                    $base['cards'] = [
                        ['label'=>'Paired finalized results','value'=>$sample,'detail'=>'Both enabled Midterms and Endterms scores from the same student-subject result.'],
                        ['label'=>'Subjects with paired results','value'=>count(array_filter($panel['rows'],fn($r)=>(int)$r['paired_sample']>0)),'detail'=>'Subject and section groups with a valid score pair.'],
                        ['label'=>'Finalized results not paired','value'=>array_sum(array_column($panel['rows'],'sample'))-$sample,'detail'=>'A counterpart score is missing or disabled; excluded from the paired graph.']
                    ];
                    $base['panels'][0]['columns'] = ['label'=>'Subject / section','title'=>'Subject name','paired_midterm'=>'Midterms (paired)','paired_endterms'=>'Endterms (paired)','paired_change'=>'Change (points)','paired_sample'=>'Paired results','sample'=>'Finalized results'];
                }
            }
        } elseif ($section === 'reports') {
            $base['reports'] = array_intersect_key($available, array_flip(['events', 'activities', 'compliance', 'resources', 'scanners', 'communications', 'quality']));
            if ($this->service->workspace() !== 'campus') {
                unset($base['reports']['scanners']);
            }
        } elseif ($section === 'goals') {
            $base['goals_available'] = (new LearningGoal($this->database))->installed();
        }
        $base['navigation'] = $this->navigation($available);
        return $base;
    }
    private function answer(string $question, array $rows): string
    {
        if ($question === 'weekday') {
            $valid = array_values(array_filter($rows, fn($r) => $r['participation'] !== null));
            if (!$valid) {
                return 'There are no finalized attendance records for this comparison yet.';
            }
            usort($valid, fn($a, $b) => $a['participation'] <=> $b['participation']);
            $r = $valid[0];
            $den = (int) $r['present'] + (int) $r['late'] + (int) $r['absent'];
            return $r['label'] . ' has the lowest recorded attendance: ' . $r['participation'] . '%, across ' . $den . ' finalized observations. Timetables and cohorts may differ.';
        }
        $n = 0;
        $mid = 0;
        $end = 0;
        foreach ($rows as $r) {
            $count = (int) $r['paired_sample'];
            $n += $count;
            $mid += (float) ($r['paired_midterm_sum'] ?? $r['paired_midterm'] * $count);
            $end += (float) ($r['paired_endterms_sum'] ?? $r['paired_endterms'] * $count);
        }
        if (!$n) {
            return 'There are no paired finalized Midterms and Endterms results yet.';
        }
        return $n . ' paired results changed by ' . round(($end - $mid) / $n, 2) . ' points on average. This compares the same finalized results.';
    }
    /** Status shares use a common finalized denominator, unlike late-among-arrivals. */
    private function statusBreakdown(array $panel, bool $includeExcused = true): array
    {
        $statuses = ['present'=>'Present','late'=>'Late','absent'=>'Absent'];
        if ($includeExcused) { $statuses['excused']='Excused'; }
        foreach ($panel['rows'] as &$row) {
            $row['finalized_sample']=0;
            foreach ($statuses as $key=>$label) { $row[$key]=(int)($row[$key] ?? 0); $row['finalized_sample']+=$row[$key]; }
            foreach ($statuses as $key=>$label) { $row[$key.'_rate']=(new AnalyticsMetrics($this->database))->rate($row[$key],$row['finalized_sample']); }
        }
        unset($row);
        foreach ($statuses as $key=>$label) { $panel['columns'][$key]=$label; $panel['columns'][$key.'_rate']=$label.' %'; }
        $panel['columns']['finalized_sample']='Finalized status records';
        $panel['description'].=' Status bars use the same finalized record denominator for Present, Late and Absent'.($includeExcused ? ' and Excused.' : '; Excused records are excluded from matched pairs.');
        $panel['formula'].=' Status percentages = each status count / finalized '.implode(' + ',array_values($statuses)).' records × 100. All status series use this same denominator; Attended includes Present + Late and Late among arrivals uses only recorded arrivals.';
        $panel['coverage'].=' Missing, provisional and ineligible observations never contribute to status percentages. No finalized records means unavailable percentages, not 0% attendance.';
        $panel['chart']=['kind'=>'horizontal','unit'=>'percent','series'=>[]];
        foreach ($statuses as $key=>$label) { $panel['chart']['series'][$key.'_rate']=$label; }
        return $panel;
    }
    private function classStatusPanel(): array
    {
        [$where,$args]=$this->service->scopedAttendance();
        $rows=$this->rows('SELECT CONCAT(c.course_code," · ",s.name," · ",o.component_type) label,f.class_offering_id,
            SUM(f.status="Present") present,SUM(f.status="Late") late,SUM(f.status="Absent") absent,SUM(f.status="Excused") excused,COUNT(*) sample
            FROM analytics_attendance f JOIN class_offerings o ON o.id=f.class_offering_id JOIN courses c ON c.id=o.course_id JOIN sections s ON s.id=o.section_id
            WHERE '.$where.' AND f.finalized=1 AND f.status IN("Present","Late","Absent","Excused") GROUP BY f.class_offering_id ORDER BY c.course_code,s.name,o.component_type',$args);
        return $this->statusBreakdown(['key'=>'class-statuses','section'=>'attendance','title'=>'Attendance status by class',
            'description'=>'Present, Late, Absent and Excused for each permitted class across the selected reporting dates. The earlier/recent comparison remains above.',
            'columns'=>['label'=>'Class'],'rows'=>$rows,'sample_size'=>array_sum(array_column($rows,'sample')),
            'formula'=>'Finalized eligible class attendance, grouped by class offering.','coverage'=>'All classes use their own finalized status record denominator.']);
    }

    private function classChanges(): array
    {
        [$where, $args] = $this->service->scopedAttendance();
        $f = $this->service->metadata('explore')['filters'];
        $days = (int) ((strtotime($f['to']) - strtotime($f['from'])) / 86400) + 1;
        $mid = date('Y-m-d', strtotime($f['from'] . ' +' . intdiv($days, 2) . ' days'));
        $rows = $this->rows('SELECT f.class_offering_id,c.course_code,c.title,s.name section,CONCAT(c.course_code," · ",s.name," · ",o.component_type) label,
            SUM(f.attendance_date<? AND f.status IN ("Present","Late")) earlier_attended,SUM(f.attendance_date<?) earlier_sample,
            SUM(f.attendance_date>=? AND f.status IN ("Present","Late")) recent_attended,SUM(f.attendance_date>=?) recent_sample,COUNT(*) sample
            FROM analytics_attendance f JOIN class_offerings o ON o.id=f.class_offering_id JOIN courses c ON c.id=o.course_id JOIN sections s ON s.id=o.section_id WHERE ' . $where . ' AND f.finalized=1 AND f.status IN ("Present","Late","Absent") GROUP BY f.class_offering_id ORDER BY c.course_code,s.name', [$mid, $mid, $mid, $mid, ...$args]);
        foreach ($rows as &$r) {
            $r['earlier'] = (new AnalyticsMetrics($this->database))->rate((int) $r['earlier_attended'], (int) $r['earlier_sample']);
            $r['recent'] = (new AnalyticsMetrics($this->database))->rate((int) $r['recent_attended'], (int) $r['recent_sample']);
            $r['change'] = $r['earlier_sample'] >= 20 && $r['recent_sample'] >= 20 ? round($r['recent'] - $r['earlier'], 2) : null;
        }
        unset($r);
        $supported = count(array_filter($rows, fn($r) => $r['change'] !== null));
        $description = 'Earlier: ' . $f['from'] . ' through ' . date('Y-m-d', strtotime($mid . ' -1 day')) . '. Recent: ' . $mid . ' through ' . $f['to'] . '. Differences require twenty finalized observations in each window; cohort composition may change. Dots show observed rates; a connecting line is shown only for supported changes.';
        return ['answer' => $supported . ' classes have enough records for a supported comparison. Review sample sizes alongside changes.', 'cards'=>[['label'=>'Classes in view','value'=>count($rows),'detail'=>'Only permitted classes with finalized non-excused observations.'],['label'=>'Supported changes','value'=>$supported,'detail'=>'At least twenty observations in each reporting window.'],['label'=>'Finalized observations','value'=>array_sum(array_column($rows,'sample')),'detail'=>'Earlier and recent samples are shown separately in View data.']], 'panels' => [['key' => 'class-changes', 'section' => 'explore', 'title' => 'Class attendance: earlier and recent', 'description' => $description, 'columns' => ['label' => 'Class', 'title' => 'Subject name', 'earlier' => 'Earlier %', 'earlier_sample' => 'Earlier records', 'recent' => 'Recent %', 'recent_sample' => 'Recent records', 'change' => 'Change (points)'], 'rows' => $rows, 'sample_size' => array_sum(array_column($rows, 'sample')), 'formula' => ANALYTICS_METRICS_FORMULAS['participation'], 'coverage' => 'No differences inferred for insufficient samples.', 'chart' => ['kind' => 'paired', 'series' => ['earlier' => 'Earlier', 'recent' => 'Recent']]]]];
    }
    private function componentSource(): array
    {
        [$where, $args] = $this->service->scopedAttendance(true);
        $comparison = $this->service->comparison();
        if ($comparison['weekday'] !== 'all') {
            $where .= ' AND DAYNAME(f.attendance_date)=?';
            $args[] = $comparison['weekday'];
        }
        // The history snapshot captures LEC/LAB at the original meeting, rather than today's component label.
        $component = 'COALESCE(JSON_UNQUOTE(JSON_EXTRACT(occ.context_json,"$.component_type")),(SELECT JSON_UNQUOTE(JSON_EXTRACT(h.payload,"$.component_type")) FROM analytics_history h WHERE h.source_table="class_offerings" AND h.record_key=CAST(f.class_offering_id AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci AND h.valid_from<=CONCAT(f.attendance_date," ",COALESCE(JSON_UNQUOTE(JSON_EXTRACT(occ.context_json,"$.start_time")),"00:00:00")) AND (h.valid_to IS NULL OR h.valid_to>CONCAT(f.attendance_date," ",COALESCE(JSON_UNQUOTE(JSON_EXTRACT(occ.context_json,"$.start_time")),"00:00:00"))) ORDER BY h.valid_from DESC,h.id DESC LIMIT 1))';
        return ['SELECT f.*,' . $component . ' component FROM analytics_attendance f LEFT JOIN analytics_occurrences occ ON occ.class_offering_id=f.class_offering_id AND occ.attendance_date=f.attendance_date WHERE ' . $where, $args];
    }
    private function matched(): array
    {
        [$source, $args] = $this->componentSource();
        $week = $this->service->comparison()['matching'] === 'week';
        $period = $week ? 'DATE_SUB(attendance_date,INTERVAL WEEKDAY(attendance_date) DAY)' : 'attendance_date';
        $group = 'SELECT student_id,course_id,section_id,semester_id,' . $period . ' period,
            SUM(component="LEC") lectures,SUM(component="LAB") labs,
            SUM(component="LEC" AND status="Present") lecture_present,SUM(component="LAB" AND status="Present") lab_present,
            SUM(component="LEC" AND status="Late") lecture_late,SUM(component="LAB" AND status="Late") lab_late,
            SUM(component="LEC" AND status IN ("Present","Late")) lecture_attended,SUM(component="LAB" AND status IN ("Present","Late")) lab_attended,
            SUM(component="LEC" AND status="Absent") lecture_absent,SUM(component="LAB" AND status="Absent") lab_absent,
            COUNT(*) sample FROM (' . $source . ') f WHERE finalized=1 AND expected=1 AND history_known=1 AND component IN ("LEC","LAB") AND status IN ("Present","Late","Absent") GROUP BY student_id,course_id,section_id,semester_id,period';
        return ['SELECT m.*,CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) student,u.school_id,c.course_code,c.title,s.name section,t.name semester FROM (' . $group . ') m JOIN users u ON u.id=m.student_id JOIN courses c ON c.id=m.course_id JOIN sections s ON s.id=m.section_id JOIN semesters t ON t.id=m.semester_id WHERE m.lectures>0 AND m.labs>0', $args];
    }
    private function outcomeCondition(): string
    {
        return match ($this->service->comparison()['outcome']) {
            'lecture_only' => 'lecture_attended>0 AND lab_absent>0',
            'lab_only' => 'lab_attended>0 AND lecture_absent>0',
            'both_attended' => 'lecture_attended>0 AND lab_attended>0',
            'both_absent' => 'lecture_absent>0 AND lab_absent>0',
        };
    }
    private function components(): array
    {
        [$sql, $args] = $this->matched();
        $r = $this->rows('SELECT COUNT(*) periods,COUNT(DISTINCT student_id) students,SUM(lecture_present) lecture_present,SUM(lab_present) lab_present,SUM(lecture_late) lecture_late,SUM(lab_late) lab_late,SUM(lecture_absent) lecture_absent,SUM(lab_absent) lab_absent,SUM(lecture_attended) lecture_attended,SUM(lab_attended) lab_attended,SUM(lectures) lectures,SUM(labs) labs,SUM(sample) sample FROM (' . $sql . ') matched', $args)[0];
        $matches = $this->rows('SELECT COUNT(*) periods,COUNT(DISTINCT student_id) students,SUM(lecture_present) lecture_present,SUM(lab_present) lab_present,SUM(lecture_late) lecture_late,SUM(lab_late) lab_late,SUM(lecture_absent) lecture_absent,SUM(lab_absent) lab_absent,SUM(lecture_attended) lecture_attended,SUM(lab_attended) lab_attended,SUM(lectures) lectures,SUM(labs) labs,SUM(sample) sample FROM (' . $sql . ') matched WHERE ' . $this->outcomeCondition(), $args)[0];
        [$source, $sourceArgs] = $this->componentSource();
        $excluded = (int) $this->rows('SELECT COUNT(*) count FROM (' . $source . ') observations WHERE finalized=0 OR expected IS NULL OR history_known=0 OR status IS NULL OR status="Excused" OR component IS NULL', $sourceArgs)[0]['count'];
        $description = 'Rates below cover the selected matching pattern only. Matched student, subject, section and semester; ' . ($this->service->comparison()['matching'] === 'date' ? 'same date' : 'same Monday–Sunday calendar week') . '. Weekly matches may also contain attended sessions. Missing, excused and unverified observations are excluded.';
        $rows = [['label' => 'Lecture', 'attendance' => (new AnalyticsMetrics($this->database))->rate((int) $matches['lecture_attended'], (int) $matches['lectures']), 'attended' => (int) $matches['lecture_attended'],'present'=>(int)$matches['lecture_present'],'late'=>(int)$matches['lecture_late'],'absent'=>(int)$matches['lecture_absent'], 'sample' => (int) $matches['lectures']], ['label' => 'Laboratory', 'attendance' => (new AnalyticsMetrics($this->database))->rate((int) $matches['lab_attended'], (int) $matches['labs']), 'attended' => (int) $matches['lab_attended'],'present'=>(int)$matches['lab_present'],'late'=>(int)$matches['lab_late'],'absent'=>(int)$matches['lab_absent'], 'sample' => (int) $matches['labs']]];
        return ['answer' => (int) $matches['students'] . ((int) $matches['students'] === 1 ? ' student matches' : ' students match') . ' this pattern across ' . (int) $matches['periods'] . ' student-subject periods.', 'cards' => [['label' => 'Matching students', 'value' => (int) $matches['students'], 'detail' => 'Distinct students matching the selected outcome'], ['label' => 'Matching periods', 'value' => (int) $matches['periods'], 'detail' => sprintf('%s comparable student-subject periods', (int) $r['periods'])], ['label' => 'Excluded observations', 'value' => $excluded, 'detail' => 'Missing, excused, provisional or unverified']], 'panels' => [$this->statusBreakdown(['key' => 'component-comparison', 'section' => 'explore', 'title' => 'Lecture and laboratory attendance', 'description' => $description, 'columns' => ['label' => 'Component', 'attendance' => 'Attended %', 'attended' => 'Attended', 'sample' => 'Recorded observations'], 'rows' => $rows, 'sample_size' => (int) $matches['sample'], 'formula' => ANALYTICS_METRICS_FORMULAS['participation'], 'coverage' => $excluded . ' observations excluded; component days without a counterpart do not form a match.', 'chart' => ['kind' => 'horizontal', 'series' => ['attendance' => 'Attended']]],false)]];
    }
    public function componentRecords(int $page, int $limit): array
    {
        $this->service->metadata('explore');
        if ($this->service->comparison()['question'] !== 'components') {
            throw new DomainException('Choose a lecture/lab comparison.');
        }
        if (!isset((new Analytics($this->database))->sections()['attendance'])) {
            throw new DomainException('This comparison is outside your permitted scope.');
        }
        [$sql, $args] = $this->matched();
        $where = $this->outcomeCondition();
        $filters = $this->service->metadata('explore')['filters'];
        if ($filters['q'] !== '') {
            $where .= ' AND CONCAT_WS(" ",student,school_id,course_code,title,section) LIKE ?';
            $args[] = '%' . addcslashes($filters['q'], '%_\\') . '%';
        }
        $total = (int) $this->rows('SELECT COUNT(*) total FROM (' . $sql . ') matched WHERE ' . $where, $args)[0]['total'];
        $offset = ($page - 1) * $limit;
        $rows = $this->rows('SELECT * FROM (' . $sql . ') matched WHERE ' . $where . ' ORDER BY period DESC,student,course_code LIMIT ' . $limit . ' OFFSET ' . $offset, $args);
        return ['ok' => true, 'title' => 'Students matching the lecture/lab pattern', 'description' => 'One row per matched student-subject period.', 'formula' => 'At least one selected attendance outcome in each authorized component; only finalized, historically verified records.', 'coverage' => 'Missing, excused and unverified observations excluded.', 'rows' => $rows, 'columns' => ['student' => 'Student', 'school_id' => 'School ID', 'course_code' => 'Subject', 'title' => 'Subject name', 'section' => 'Section', 'semester' => 'Semester', 'period' => 'Period starts', 'lecture_attended' => 'Lectures attended', 'lecture_absent' => 'Lectures absent', 'lab_attended' => 'Labs attended', 'lab_absent' => 'Labs absent'], 'total' => $total, 'page' => $page, 'limit' => $limit, 'has_more' => $offset + count($rows) < $total];
    }
}
