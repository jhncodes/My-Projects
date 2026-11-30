<?php
declare(strict_types=1);
require_once __DIR__ . '/class.analytics.php';

/** Read-only, single-student drill-down using the same class and grade scopes as Analytics. */
final class AnalyticsStudent
{
    public function __construct(private mysqli $database, private Analytics $service) {}

    private function rows(string $sql, array $args): array
    {
        return mysqli_fetch_all(database_query($this->database, $sql, $args), MYSQLI_ASSOC);
    }

    /** One bounded, read-only snapshot drives the overview and the complete parent report. */
    public function overview(int $student, string $scope = 'selected', int $page = 1, bool $complete = false): array
    {
        if (!in_array($scope, ['selected', 'all'], true)) { throw new DomainException('Choose a valid student attendance scope.'); }
        // Always authorize the anchor class AND student before widening any filters.
        $anchor = $this->detail($student, 1, 1);
        $filters = $this->service->metadata('attendance')['filters'];
        $service = $this->service;
        if ($scope === 'all') {
            $service = (new Analytics($this->database))->initialize([
                'workspace'=>$this->service->workspace(), 'section'=>'attendance', 'period'=>'custom',
                'from'=>$filters['from'], 'to'=>$filters['to'], 'semester_id'=>$filters['semester_id'],
            ]);
        }
        [$where, $args] = $service->scopedAttendance();
        $where .= ' AND f.student_id=?'; $args[] = $student;
        $facts = $this->rows('SELECT f.class_offering_id,f.course_id,f.section_id,f.semester_id,
            f.attendance_date,f.status,f.finalized,f.history_known,ar.time_in,ar.source,
            (ar.source="manual" AND ar.notes LIKE "[SIMULATED-DEMO-20261110]%") is_simulated,
            CONCAT_WS(" · ",c.course_code,c.title,s.name,o.component_type) class_label,
            GREATEST(1,COALESCE(cp.tardies_per_absence,ats.tardies_per_absence,2)) ratio
            FROM analytics_attendance f JOIN class_offerings o ON o.id=f.class_offering_id
            JOIN courses c ON c.id=o.course_id JOIN sections s ON s.id=o.section_id
            LEFT JOIN class_attendance_policies cp ON cp.class_offering_id=o.id
            LEFT JOIN attendance_settings ats ON ats.id=1
            LEFT JOIN attendance_records ar ON ar.id=f.record_id AND ar.student_id=f.student_id
                AND ar.class_offering_id=f.class_offering_id AND ar.attendance_date=f.attendance_date AND ar.status=f.status
            WHERE '.$where.' ORDER BY f.attendance_date DESC,f.class_offering_id,f.id DESC LIMIT 20001', $args);
        if (count($facts)>20000 || $complete && count($facts)>2000) {
            throw new DomainException('Too many student records. Refine the reporting dates before preparing this attendance report (maximum 2,000 printed records).');
        }
        $empty = ['present'=>0,'late'=>0,'absent'=>0,'excused'=>0,'sample'=>0,'missing'=>0,'provisional'=>0,'simulated'=>0,'unknown_history'=>0];
        $summary = $empty; $classes = []; $subjects = []; $months = [];
        foreach ($facts as &$fact) {
            $fact['finalized'] = (bool)$fact['finalized'];
            $fact['is_simulated'] = (bool)$fact['is_simulated'];
            $id = (int)$fact['class_offering_id'];
            $classes[$id] ??= $empty + ['offering_id'=>$id,'label'=>$fact['class_label'],'ratio'=>(int)$fact['ratio']];
            $month = substr($fact['attendance_date'],0,7);
            $months[$month] ??= $empty + ['label'=>$month];
            $key = strtolower((string)$fact['status']);
            $final = $fact['finalized'] && in_array($key,['present','late','absent','excused'],true);
            foreach (['summary','class','month'] as $target) {
                if ($target==='summary') { $bucket =& $summary; }
                elseif ($target==='class') { $bucket =& $classes[$id]; }
                else { $bucket =& $months[$month]; }
                if ($final) { $bucket[$key]++; $bucket['sample']++; }
                if ($fact['status']===null) { $bucket['missing']++; }
                if (!$fact['finalized']) { $bucket['provisional']++; }
                if ($fact['is_simulated']) { $bucket['simulated']++; }
                if (!$fact['history_known']) { $bucket['unknown_history']++; }
                unset($bucket);
            }
            // Pool only the same student's subject, section, semester and current conversion policy.
            $subject = implode(':',[$fact['course_id'],$fact['section_id'],$fact['semester_id'],$fact['ratio']]);
            $subjects[$subject] ??= ['absent'=>0,'late'=>0,'ratio'=>(int)$fact['ratio']];
            if ($final && in_array($key,['absent','late'],true)) { $subjects[$subject][$key]++; }
            unset($fact['course_id'],$fact['section_id'],$fact['semester_id'],$fact['ratio'],$fact['history_known']);
        }
        unset($fact);
        $summary['total_absent'] = array_sum(array_map(fn($r)=>$r['absent']+intdiv($r['late'],$r['ratio']),$subjects));
        foreach ($classes as &$row) { $row['total_absent']=$row['absent']+intdiv($row['late'],$row['ratio']); }
        unset($row);
        $measure = function(array $row): array {
            $denominator=$row['present']+$row['late']+$row['absent']; $arrivals=$row['present']+$row['late'];
            return $row+['attendance_rate'=>$denominator ? round(100*$arrivals/$denominator,2) : null,
                'on_time_rate'=>$arrivals ? round(100*$row['present']/$arrivals,2) : null];
        };
        $summary=$measure($summary); $classes=array_map($measure,array_values($classes));
        usort($classes,fn($a,$b)=>strnatcasecmp($a['label'],$b['label'])); ksort($months);
        $months=array_map($measure,array_values($months));
        $limit=$complete ? 2000 : 25; $total=count($facts);
        $page=$complete ? 1 : max(1,min(max(1,(int)ceil($total/$limit)),$page)); $offset=($page-1)*$limit;
        return ['ok'=>true,'student'=>$anchor['student'],'offering_id'=>$anchor['offering_id'],
            'class_label'=>$anchor['class_label'],'from'=>$filters['from'],'to'=>$filters['to'],
            'semester_id'=>$filters['semester_id'],'scope'=>$scope,
            'scope_label'=>$scope==='selected' ? 'Selected class' : ($service->workspace()==='teacher' ? 'All classes I teach for this student' : 'All classes within my permitted attendance scope'),
            'timezone'=>'Asia/Taipei','generated_at'=>date_format(date_create('now',new DateTimeZone('Asia/Taipei')),'c'),
            'snapshot_at'=>$service->metadata('attendance')['built_at'] ?? 'Unavailable',
            'summary'=>$summary,'classes'=>$classes,'months'=>$months,
            'attendance'=>['rows'=>array_slice($facts,$offset,$limit),'total'=>$total,'page'=>$page,'limit'=>$limit,'has_more'=>$offset+$limit<$total,'complete'=>$complete],
            'notice'=>$summary['simulated'] ? 'SIMULATED DEMO: '.$summary['simulated'].' records in this report are labelled synthetic demonstration data, not observed attendance or proof of an RFID tap.' : '',
            'notes'=>[
                'Attendance rate = (Present + Late) / (Present + Late + Absent). Excused records are excluded from this rate. On-time rate = Present / (Present + Late). No denominator means unavailable, never 0%.',
                'The circle graph uses all finalized Present, Late, Absent and Excused records. Missing and provisional observations are excluded. Attendance measures recorded presence, not classroom engagement.',
                'Total absent = Absent + floor(Late / current class tardies-per-absence policy). Combined totals pool lecture/laboratory only within the same subject, section, semester and policy; individual class rows use that meeting alone. Class absences are not activity deficiencies.',
                'Dates are inclusive in campus time (UTC+08:00). The combined view clears section, subject and class filters while retaining report dates, semester and your server-enforced attendance permissions. It does not disclose classes outside your permitted scope.',
                'Arrival times are shown only when recorded. Manual and System entries are not RFID taps. A missing time is not estimated. Demonstration markers are shown wherever present; unlabelled manual entries are not assumed to be RFID evidence.',
            ]];
    }

    public function detail(int $student, int $page = 1, int $limit = 25): array
    {
        if (!auth_can($this->database, 'view_analytics') || !isset($this->service->sections()['attendance'])
            || !($this->service->workspace() === 'teacher' && auth_has_role($this->database, 'Teacher')
                || $this->service->workspace() === 'campus' && auth_uses_admin_area($this->database))) {
            throw new DomainException('Student details are outside your permitted scope.');
        }
        if ($student < 1) { throw new DomainException('Choose a valid student.'); }
        $panel = (new AnalyticsInsights($this->database, $this->service))->classStudents();
        if (!$panel) { throw new DomainException('Choose a class before opening student details.'); }
        $summary = array_column($panel['rows'], null, 'user_id')[$student] ?? null;
        if (!$summary) { throw new DomainException('This student is outside the selected class scope.'); }
        $filters = $this->service->metadata('attendance')['filters'];
        [$where, $args] = $this->service->scopedAttendance();
        $where .= ' AND f.student_id=?'; $args[] = $student;
        $total = (int)$this->rows('SELECT COUNT(*) total FROM analytics_attendance f WHERE ' . $where, $args)[0]['total'];
        $limit = max(1, min(100, $limit));
        $page = max(1, min(max(1, (int)ceil($total / $limit)), $page)); $offset = ($page - 1) * $limit;
        $records = $this->rows('SELECT f.attendance_date,f.status,f.finalized,ar.time_in,ar.source
            FROM analytics_attendance f LEFT JOIN attendance_records ar ON ar.id=f.record_id
                AND ar.student_id=f.student_id AND ar.class_offering_id=f.class_offering_id
                AND ar.attendance_date=f.attendance_date AND ar.status=f.status
            WHERE ' . $where . ' ORDER BY f.attendance_date DESC,f.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset, $args);
        foreach ($records as &$row) { $row['finalized'] = (bool)$row['finalized']; }
        unset($row);
        $gradeAccess = isset($this->service->sections()['grades']);
        $grade = null;
        if ($gradeAccess) {
            // Reuse grade authorization, shared-subject resolution, date limits and captured period policy.
            $result = $this->service->records('grades', 1, 1, 'date', 'desc', '', $student);
            if ($result['rows']) {
                $grade = array_intersect_key($result['rows'][0], array_flip(['prelim','midterm','endterms','overall','status','finalized_at','data_origin','is_simulated']));
            }
        }
        return ['ok'=>true, 'student'=>['id'=>$student,'name'=>$summary['student'],'school_id'=>$summary['school_id']],
            'class_label'=>$panel['class_label'], 'offering_id'=>$filters['offering_id'],
            'from'=>$filters['from'], 'to'=>$filters['to'], 'timezone'=>'Asia/Taipei', 'summary'=>$summary,
            'attendance'=>['rows'=>$records,'total'=>$total,'page'=>$page,'limit'=>$limit,'has_more'=>$offset+count($records)<$total],
            'grades'=>['visible'=>$gradeAccess,'record'=>$grade,
                'note'=>$gradeAccess ? 'Shared subject result for this section and semester, within the report dates. Drafts are labelled; conflicting grades are not guessed.' : 'Your current permissions do not allow grade access.'],
            'note'=>'Attendance totals match the class graph. Missing and provisional entries are excluded from finalized totals. Arrival times are shown only when recorded; Manual and System entries are not RFID taps.'];
    }
}
