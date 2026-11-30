<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.shared-grade.php';
require_once __DIR__ . '/class.attendance.php';
require_once __DIR__ . '/class.sms-settings.php';
const ATTENDANCE_WARNING_EQUIVALENTS = 4;
const ATTENDANCE_DROP_EQUIVALENTS = 7;
/** Subject totals share course, section and semester; observations retain their component grain. */
final class AttendanceAlert
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function allowed(int $actor, ?int $preview = null): bool
    {
        // Interactive requests use effective roles, including Student View As.
        // Queued delivery must recheck the sender's current active roles as well.
        $user = auth_user($this->database);
        if ((int) ($user['id'] ?? 0) !== $actor) {
            $user = (new AuthRecords($this->database))->activeUser($actor);
            $user = $user ? auth_attach_roles($this->database, $user) : null;
        }
        if (!$user || array_intersect($user['role_names'] ?? [$user['role_name']], ['Teacher', 'Administrator']) === []) {
            return false;
        }
        if ($preview !== null) {
            $role = (new AuthRecords($this->database))->role($preview);
            if (!$role || !in_array($role['name'], ['Teacher', 'Administrator'], true)) {
                return false;
            }
            $user['role_ids'] = [$preview];
            $permissions = (new AuthRecords($this->database))->rolePermissions($user);
        } else {
            $permissions = auth_permissions_for_user($this->database, $actor);
        }
        return array_intersect($permissions, ['send_attendance_sms', 'manage_attendance', 'correct_class_attendance', 'view_class_rosters']) !== [];
    }
    public function scope(int $actor, string $alias = 's', ?int $preview = null): array
    {
        if ($preview !== null) {
            $q_sql = 'SELECT 1 FROM roles r JOIN role_permissions rp ON rp.role_id=r.id JOIN permissions p ON p.id=rp.permission_id WHERE r.id=? AND r.name NOT IN ("Teacher","Student") AND p.code="manage_attendance"';
            $q = database_query(database_open($this->database), $q_sql, [$preview]);
            if (mysqli_fetch_column($q, 0)) {
                return ['1=1', []];
            }
            return [(new SharedGrade($this->database))->teacherScope($alias, ':sms_scope_actor'), ['sms_scope_actor' => $actor]];
        }
        if ((new Attendance($this->database))->hasGlobalAccess($actor)) {
            return ['1=1', []];
        }
        return [(new SharedGrade($this->database))->teacherScope($alias, ':sms_scope_actor'), ['sms_scope_actor' => $actor]];
    }
    private function base(int $actor, ?int $preview = null, bool $forceTeacher = false): array
    {
        if (!$this->allowed($actor, $preview)) {
            throw new DomainException('You do not have permission to view class attendance alerts.');
        }
        [$scope, $params] = $forceTeacher ? [(new SharedGrade($this->database))->teacherScope('s', ':sms_scope_actor'), ['sms_scope_actor' => $actor]] : $this->scope($actor, 's', $preview);
        $params['sms_threshold'] = (int) (new SmsSettings($this->database))->raw()['absence_threshold'];
        $params['attendance_threshold'] = ATTENDANCE_WARNING_EQUIVALENTS;
        $params['attendance_drop'] = ATTENDANCE_DROP_EQUIVALENTS;
        // Pool tardies across components with the SAME effective ratio before rounding.
        $counts = '(SELECT student_id,course_id,section_id,semester_id,SUM(absences) absences,SUM(tardies) tardies,
            SUM(FLOOR(tardies/ratio)) converted,
            GROUP_CONCAT(CONCAT(ratio,":",tardies) ORDER BY ratio SEPARATOR ",") conversions
            FROM (SELECT ar.student_id,o.course_id,o.section_id,o.semester_id,
                GREATEST(1,COALESCE(cp.tardies_per_absence,ats.tardies_per_absence,2)) ratio,
                SUM(ar.status="Absent") absences,SUM(ar.status="Late") tardies
                FROM attendance_records ar JOIN class_offerings o ON o.id=ar.class_offering_id
                JOIN attendance_sessions ses ON ses.class_offering_id=ar.class_offering_id AND ses.attendance_date=ar.attendance_date AND ses.finalized_at IS NOT NULL
                LEFT JOIN class_attendance_policies cp ON cp.class_offering_id=o.id
                LEFT JOIN attendance_settings ats ON ats.id=1
                WHERE ar.attendance_date<=CURDATE()
                GROUP BY ar.student_id,o.course_id,o.section_id,o.semester_id,ratio) bucket
            GROUP BY student_id,course_id,section_id,semester_id)';
        $enroll = '(SELECT e.student_id,o.course_id,o.section_id,o.semester_id,
            IF(MAX(e.status="enrolled"),"enrolled",IF(MAX(e.status="completed"),"completed","dropped")) enrollment_status,
            COUNT(DISTINCT e.status)>1 mixed_enrollment
            FROM class_enrollments e JOIN class_offerings o ON o.id=e.class_offering_id
            GROUP BY e.student_id,o.course_id,o.section_id,o.semester_id)';
        $sql = 'SELECT x.*,m.id sms_id,m.status sms_status,m.error_code sms_error,m.updated_at sms_updated_at FROM (
            SELECT u.id student_id,u.school_id,CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) student_name,u.phone_number,
                s.id offering_id,s.course_id,s.section_id,s.semester_id,s.component_type,c.course_code,c.title course_title,
                se.name section_name,sem.name semester_name,sy.name school_year_name,
                e.enrollment_status,e.mixed_enrollment,
                COALESCE(ct.absences,0) absences,COALESCE(ct.tardies,0) tardies,COALESCE(ct.converted,0) converted,
                COALESCE(ct.absences,0)+COALESCE(ct.converted,0) total_equivalents,ct.conversions,
                GREATEST(1,COALESCE(st.drop_episode,1)) drop_episode,
                CASE WHEN e.mixed_enrollment THEN "review"
                     WHEN e.enrollment_status="dropped" OR COALESCE(ct.absences,0)+COALESCE(ct.converted,0)>=:attendance_drop THEN "dropped"
                     WHEN e.enrollment_status="enrolled" AND COALESCE(ct.absences,0)+COALESCE(ct.converted,0)>=:attendance_threshold THEN "threshold"
                     ELSE "normal" END attendance_status,
                CASE WHEN e.mixed_enrollment THEN NULL WHEN e.enrollment_status="dropped" THEN "dropped"
                     WHEN e.enrollment_status="enrolled" AND COALESCE(ct.absences,0)+COALESCE(ct.converted,0)>=:sms_threshold THEN "threshold" ELSE NULL END kind
            FROM ' . $enroll . ' e JOIN ' . (new SharedGrade($this->database))->subjects() . ' s ON ' . (new SharedGrade($this->database))->same('e', 's') . '
            JOIN users u ON u.id=e.student_id AND u.status="active"
            JOIN courses c ON c.id=s.course_id JOIN sections se ON se.id=s.section_id
            JOIN semesters sem ON sem.id=s.semester_id JOIN school_years sy ON sy.id=sem.school_year_id
            LEFT JOIN ' . $counts . ' ct ON ct.student_id=e.student_id AND ' . (new SharedGrade($this->database))->same('ct', 's') . '
            LEFT JOIN sms_subject_state st ON st.student_id=e.student_id AND ' . (new SharedGrade($this->database))->same('st', 's') . '
            WHERE ' . $scope . ') x LEFT JOIN sms_messages m ON m.dedupe_key=SHA2(CONCAT_WS(":",x.student_id,x.course_id,x.section_id,x.semester_id,x.kind,IF(x.kind="dropped",x.drop_episode,0)),256)';
        return [$sql, $params];
    }
    public function listing(int $actor, array $filters = [], int $perPage = 20, bool $forceTeacher = false, ?int $preview = null, bool $flaggedOnly = false): array
    {
        if (!(new SmsSettings($this->database))->installed()) {
            return ['items' => [], 'pagination' => ['total' => 0, 'page' => 1, 'pages' => 1], 'summary' => ['pending' => 0, 'threshold' => 0, 'dropped' => 0], 'installed' => false];
        }
        [$base, $params] = $this->base($actor, $preview, $forceTeacher);
        $where = ['1=1'];
        if ($flaggedOnly) {
            $where[] = 'a.attendance_status COLLATE utf8mb4_unicode_ci IN ("threshold","dropped")';
        }
        foreach (['course_id', 'department_id', 'program_id', 'teacher_id'] as $filter) {
            if ((int) ($filters[$filter] ?? 0) > 0) {
                $condition = match ($filter) {
                    'course_id' => 'fo.course_id=:alert_course_id',
                    'department_id' => 'fp.department_id=:alert_department_id',
                    'program_id' => 'fp.id=:alert_program_id',
                    'teacher_id' => 'EXISTS(SELECT 1 FROM teacher_assignments fat WHERE fat.class_offering_id=fo.id AND fat.teacher_id=:alert_teacher_id)',
                };
                $where[] = 'EXISTS(SELECT 1 FROM class_offerings fo JOIN sections fs ON fs.id=fo.section_id JOIN programs fp ON fp.id=fs.program_id WHERE fo.course_id=a.course_id AND fo.section_id=a.section_id AND fo.semester_id=a.semester_id AND ' . $condition . ')';
                $params['alert_' . $filter] = (int) $filters[$filter];
            }
        }
        foreach (['subject' => 'offering_id', 'section' => 'section_id', 'semester' => 'semester_id'] as $key => $column) {
            if ((int) ($filters[$key] ?? 0) > 0) {
                $where[] = 'a.' . $column . '=:filter_' . $key;
                $params['filter_' . $key] = (int) $filters[$key];
            }
        }
        $q = mb_substr(trim((string) ($filters['q'] ?? '')), 0, 100);
        if ($q !== '') {
            $where[] = '(a.student_name LIKE :sms_name OR a.school_id LIKE :sms_id OR a.course_code LIKE :sms_code)';
            $params += ['sms_name' => '%' . $q . '%', 'sms_id' => '%' . $q . '%', 'sms_code' => '%' . $q . '%'];
        }
        $alert = (string) ($filters['alert'] ?? 'all');
        // CASE-derived labels and native prepared strings can inherit different collations.
        // Make this comparison explicit without changing the stored tables or message keys.
        if (in_array($alert, ['threshold', 'dropped'], true)) {
            $where[] = 'a.attendance_status COLLATE utf8mb4_unicode_ci=:sms_kind';
            $params['sms_kind'] = $alert;
        }
        if ($alert === 'review') {
            $where[] = 'a.mixed_enrollment=1';
        }
        if ($alert === 'pending') {
            $where[] = 'a.kind IS NOT NULL AND (a.sms_status IS NULL OR a.sms_status IN ("failed","stale","cancelled"))';
        }
        $status = (string) ($filters['sms_status'] ?? '');
        if ($status === 'not_sent') {
            $where[] = 'a.sms_status IS NULL';
        }
        if (in_array($status, ['queued', 'sending', 'accepted', 'delivered', 'failed', 'unknown', 'stale', 'cancelled', 'undelivered'], true)) {
            $where[] = 'a.sms_status=:sms_status';
            $params['sms_status'] = $status;
        }
        $from = ' FROM (' . $base . ') a WHERE ' . implode(' AND ', $where);
        $pdo = database_open($this->database);
        $count_sql = 'SELECT COUNT(*) total,SUM(a.attendance_status="threshold") threshold_count,SUM(a.attendance_status="dropped") dropped_count,
            SUM(a.kind IS NOT NULL AND (a.sms_status IS NULL OR a.sms_status IN ("failed","stale","cancelled"))) pending' . $from;
        $count = database_query($pdo, $count_sql, $params);
        $summary = mysqli_fetch_assoc($count) ?? false;
        $total = (int) $summary['total'];
        $perPage = max(1, min(50, $perPage));
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($pages, max(1, (int) ($filters['page'] ?? 1)));
        $offset = ($page - 1) * $perPage;
        $query_sql = 'SELECT a.*' . $from . ' ORDER BY a.mixed_enrollment DESC,(a.kind IS NOT NULL) DESC,a.total_equivalents DESC,a.student_name,a.course_code,a.offering_id LIMIT ' . $perPage . ' OFFSET ' . $offset;
        $query = database_query($pdo, $query_sql, $params);
        $items = array_map([$this, 'decorate'], mysqli_fetch_all($query, MYSQLI_ASSOC));
        return ['items' => $items, 'pagination' => compact('total', 'page', 'pages', 'perPage'), 'summary' => ['pending' => (int) $summary['pending'], 'threshold' => (int) $summary['threshold_count'], 'dropped' => (int) $summary['dropped_count']], 'installed' => true];
    }
    /** Dashboard pages count distinct students; SMS review remains per subject. */
    public function dashboard(int $actor, int $page = 1, int $perPage = 5): array
    {
        if (!$this->allowed($actor)) {
            throw new DomainException('You do not have permission to view these attendance alerts.');
        }
        if (!(new SmsSettings($this->database))->installed()) {
            return ['items'=>[],'pagination'=>['total'=>0,'page'=>1,'pages'=>1,'perPage'=>5],
                'summary'=>['students'=>0,'threshold'=>0,'dropped'=>0],'installed'=>false];
        }
        [$base,$params]=$this->base($actor);
        $from=' FROM ('.$base.') a WHERE a.attendance_status COLLATE utf8mb4_unicode_ci IN("threshold","dropped")';
        $group='SELECT a.student_id,MAX(a.attendance_status COLLATE utf8mb4_unicode_ci="dropped") dropped,MAX(a.total_equivalents) severity'.$from.' GROUP BY a.student_id';
        $pdo=database_open($this->database);
        $summary=mysqli_fetch_assoc(database_query($pdo,'SELECT COUNT(*) students,COALESCE(SUM(dropped=0),0) threshold_count,COALESCE(SUM(dropped=1),0) dropped_count FROM ('.$group.') flagged',$params));
        $total=(int)$summary['students'];$perPage=max(1,min(20,$perPage));$pages=max(1,(int)ceil($total/$perPage));$page=max(1,min($pages,$page));$offset=($page-1)*$perPage;
        $query='SELECT g.student_id,g.dropped,u.school_id,CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) student_name FROM ('.$group.') g JOIN users u ON u.id=g.student_id
            ORDER BY g.dropped DESC,g.severity DESC,u.last_name,u.first_name,u.id LIMIT '.$perPage.' OFFSET '.$offset;
        $items=mysqli_fetch_all(database_query($pdo,$query,$params),MYSQLI_ASSOC);$indexed=[];
        foreach($items as $index=>&$item){$item['student_id']=(int)$item['student_id'];$item['attendance_status']=$item['dropped']?'dropped':'threshold';unset($item['dropped']);$item['subjects']=[];$indexed[$item['student_id']]=$index;}
        unset($item);
        if($items){
            $args=$params;$keys=[];foreach($items as $i=>$item){$keys[]=':dashboard_student_'.$i;$args['dashboard_student_'.$i]=$item['student_id'];}
            $query='SELECT a.*'.$from.' AND a.student_id IN('.implode(',',$keys).') ORDER BY a.student_id,a.total_equivalents DESC,a.course_code,a.section_name,a.semester_id,a.offering_id';
            foreach(mysqli_fetch_all(database_query($pdo,$query,$args),MYSQLI_ASSOC) as $row){$items[$indexed[(int)$row['student_id']]]['subjects'][]=$this->decorate($row);}
        }
        return ['items'=>$items,'pagination'=>compact('total','page','pages','perPage'),
            'summary'=>['students'=>$total,'threshold'=>(int)$summary['threshold_count'],'dropped'=>(int)$summary['dropped_count']],
            'installed'=>true,'summary_note'=>'Distinct students, grouped by their most severe attendance status. SMS delivery status does not remove a student from this list.'];
    }

    public function one(int $actor, int $student, int $offering, ?int $preview = null, bool $forceTeacher = false): array
    {
        $offering = (new SharedGrade($this->database))->canonical($offering);
        [$sql, $params] = $this->base($actor, $preview, $forceTeacher);
        $params += ['sms_student' => $student, 'sms_offering' => $offering];
        $q_sql = 'SELECT a.* FROM (' . $sql . ') a WHERE a.student_id=:sms_student AND a.offering_id=:sms_offering';
        $q = database_query(database_open($this->database), $q_sql, $params);
        return $this->decorate(mysqli_fetch_assoc($q) ?? false ?: throw new DomainException('This student or subject is outside your attendance scope.'));
    }
    private function decorate(array $row): array
    {
        foreach (['student_id', 'offering_id', 'course_id', 'section_id', 'semester_id', 'absences', 'tardies', 'converted', 'total_equivalents', 'drop_episode'] as $key) {
            $row[$key] = (int) $row[$key];
        }
        $parts = [];
        foreach (explode(',', $row['conversions'] ?? '') as $part) {
            if ($part !== '') {
                [$ratio, $late] = array_map('intval', explode(':', $part));
                if ($late > 0) {
                    $parts[] = $late . ' tardies ÷ ' . $ratio . ' = ' . intdiv($late, max(1, $ratio)) . ' converted absences';
                }
            }
        }
        $row['calculation'] = $row['absences'] . ' absences + ' . $row['converted'] . ' converted absences = ' . $row['total_equivalents'] . ' total absence equivalents. ' . implode('; ', $parts) . '. Finalized sessions only; lecture and lab share this total.';
        unset($row['conversions']);
        $row['attendance_status_note'] = $row['attendance_status'] === 'dropped' && $row['enrollment_status'] !== 'dropped'
            ? 'Attendance label: at least ' . ATTENDANCE_DROP_EQUIVALENTS . ' absence equivalents. Enrollment remains ' . $row['enrollment_status'] . '.'
            : '';
        $row['can_review'] = !empty($row['kind']) && !empty($row['phone_number']) && !in_array($row['sms_status'], ['queued', 'sending', 'accepted', 'delivered', 'unknown', 'undelivered'], true);
        return $row;
    }
    public function options(int $actor, bool $forceTeacher = false, ?int $preview = null): array
    {
        if (!$this->allowed($actor, $preview)) {
            return [];
        }
        [$scope, $params] = $forceTeacher ? [(new SharedGrade($this->database))->teacherScope('s', ':sms_scope_actor'), ['sms_scope_actor' => $actor]] : $this->scope($actor, 's', $preview);
        $q_sql = 'SELECT s.id offering_id,s.section_id,s.semester_id,c.course_code,se.name section_name,sem.name semester_name,sy.name school_year_name FROM ' . (new SharedGrade($this->database))->subjects() . ' s JOIN courses c ON c.id=s.course_id JOIN sections se ON se.id=s.section_id JOIN semesters sem ON sem.id=s.semester_id JOIN school_years sy ON sy.id=sem.school_year_id WHERE ' . $scope . ' ORDER BY sy.starts_on DESC,sem.starts_on DESC,c.course_code,se.name';
        $q = database_query(database_open($this->database), $q_sql, $params);
        return mysqli_fetch_all($q, MYSQLI_ASSOC);
    }
    public function trackEnrollment(mysqli $pdo, int $offering, int $student): void
    {
        if (!(new SmsSettings($this->database))->installed()) {
            return;
        }
        $s = (new SharedGrade($this->database))->subject($offering);
        $q_sql = 'SELECT MIN(e.status="dropped") FROM class_enrollments e JOIN class_offerings o ON o.id=e.class_offering_id WHERE e.student_id=? AND o.course_id=? AND o.section_id=? AND o.semester_id=?';
        $args = [$student, $s['course_id'], $s['section_id'], $s['semester_id']];
        $q = database_query($pdo, $q_sql, $args);
        $dropped = (int) mysqli_fetch_column($q, 0);
        database_query($pdo, 'INSERT INTO sms_subject_state(student_id,course_id,section_id,semester_id,is_dropped,drop_episode) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE drop_episode=drop_episode+IF(is_dropped=0 AND VALUES(is_dropped)=1,1,0),is_dropped=VALUES(is_dropped)', [...$args, $dropped, $dropped]);
        if ($dropped) {
            database_query($pdo, 'UPDATE sms_messages SET status="cancelled",error_code="subject_dropped",updated_at=NOW() WHERE student_id=? AND course_id=? AND section_id=? AND semester_id=? AND kind="threshold" AND status="queued"', $args);
        }
    }
}
