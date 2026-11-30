<?php
declare(strict_types=1);

/** Names and concise summaries layered over immutable audit evidence. */
final class AuditLabels
{
    private array $groups = [
        'attendance' => ['device_scan_logs','attendance_records','attendance_sessions','attendance_session','class_attendance_policies','attendance_settings','rfid_cards','rfid_assignment_history','rfid_registration_requests','rfid_card'],
        'people' => ['users','user','user_roles','roles','permissions','role_permissions','teacher_assignments','teacher_time_off','departments','department'],
        'academics' => ['class_offerings','class_offering','class_enrollments','class_schedules','class_seat_assignments','courses','course','sections','section','programs','program','semesters','semester','school_years','school_year','grades','grade','grading_settings','student_learning_goals','room_seat_plans','room_seat_plan_cells','room','rooms','devices','device','campus_holidays','department_days_off'],
        'events' => ['events','event','event_participants','event_attendance','event_activity_logs','event_scanners','event_target_groups','recollections','recollection','recollection_attendance','recollection_participants','recollection_roster_adjustments'],
        'communication' => ['messages','message','message_targets','message_recipients','message_attachments','sms_messages','sms_delivery_history','sms_settings','sms_test_messages'],
    ];
    private array $nouns = [
        'users'=>'Account','user'=>'Account','user_roles'=>'Account role','roles'=>'Role','role_permissions'=>'Permission assignment','permissions'=>'Permission',
        'device_scan_logs'=>'Card scan','attendance_records'=>'Class attendance','attendance_sessions'=>'Class session','attendance_session'=>'Class session',
        'rfid_cards'=>'RFID card','rfid_card'=>'RFID card','rfid_assignment_history'=>'Card assignment','rfid_registration_requests'=>'Card registration',
        'class_offerings'=>'Class','class_offering'=>'Class','class_enrollments'=>'Class enrollment','class_schedules'=>'Class schedule','teacher_assignments'=>'Teaching assignment',
        'class_seat_assignments'=>'Seat assignment','room_seat_plans'=>'Room seat plan','room_seat_plan_cells'=>'Seat','grading_settings'=>'Grading policy',
        'class_attendance_policies'=>'Attendance policy','attendance_settings'=>'Campus attendance policy','student_learning_goals'=>'Learning goal','sms_subject_state'=>'Attendance SMS state',
        'event_activity_logs'=>'Event check-in/out','event_attendance'=>'Event attendance','event_participants'=>'Event participant','event_scanners'=>'Event scanner',
        'event_target_groups'=>'Event audience','recollection_attendance'=>'Recollection attendance','recollection_participants'=>'Recollection participant',
        'analytics_history'=>'Analytics refresh','analytics_changes'=>'Analytics update','notification_devices'=>'Push subscription','notification_outbox'=>'Notification delivery',
        'notifications'=>'Notification','devices'=>'Scanner','device'=>'Scanner','messages'=>'Message','message'=>'Message','message_recipients'=>'Message recipient',
        'message_targets'=>'Message audience','message_attachments'=>'Message attachment','sms_messages'=>'SMS delivery','sms_delivery_history'=>'SMS delivery update',
        'teacher_time_off'=>'Teacher time off','department_days_off'=>'Department day off','campus_holidays'=>'Campus holiday','school_years'=>'School year',
        'scan_receipts'=>'Scan acknowledgement','recollection_roster_adjustments'=>'Activity roster adjustment',
    ];
    private array $references = ['student_id'=>'users','user_id'=>'users','recorded_by'=>'users','created_by'=>'users','performed_by'=>'users','teacher_id'=>'users',
        'class_offering_id'=>'class_offerings','course_id'=>'courses','section_id'=>'sections','room_id'=>'rooms','device_id'=>'devices','event_id'=>'events','event_ref'=>'events',
        'role_id'=>'roles','permission_id'=>'permissions','department_id'=>'departments','program_id'=>'programs','semester_id'=>'semesters','school_year_id'=>'school_years','recollection_id'=>'recollections','replacement_recollection_id'=>'recollections','cleared_by'=>'users','changed_by'=>'users'];
    private array $names = [];
    private array $scans = [];
    public function __construct(private ?mysqli $pdo = null) {}
    public function groups(): array { return $this->groups; }
    public function noun(string $entity): string { return $this->nouns[$entity] ?? ucfirst(str_replace('_',' ',rtrim($entity,'s'))); }
    public function words(string $value): string {
        return ['rfid'=>'RFID','uid'=>'Card identifier','class_offering_id'=>'Class','student_id'=>'Student','user_id'=>'Person','recorded_by'=>'Recorded by','created_by'=>'Created by','event_ref'=>'Event','scan_event_id'=>'Scan event ID','delivery_mode'=>'Scan delivery'][$value] ?? ucfirst(str_replace('_',' ',$value));
    }
    public function group(string $entity): string {
        foreach ($this->groups as $group=>$entities) if (in_array($entity,$entities,true)) return $group;
        return 'system';
    }
    public function prepare(array $rows): void
    {
        $ids=[]; $scanIds=[];
        foreach ($rows as $row) {
            $entity=$this->table($row['entity_type']);
            if (ctype_digit((string)$row['entity_id'])) $ids[$entity][]=(int)$row['entity_id'];
            if ($row['entity_type']==='device_scan_logs') $scanIds[]=(int)$row['entity_id'];
            foreach (['before_values','after_values'] as $field) {
                $values=json_decode($row[$field]??'null',true)?:[];
                foreach ($this->references as $key=>$table) if (is_numeric($values[$key]??null)) $ids[$table][]=(int)$values[$key];
            }
        }
        if ($scanIds) {
            $marks=implode(',',array_fill(0,count($scanIds),'?'));
            $q=database_query($this->pdo,'SELECT l.*,CONCAT_WS(" ",u.first_name,u.last_name) resolved_name,u.school_id resolved_school_id,
                CONCAT_WS(" · ",c.course_code,o.component_type) resolved_class,r.room_code resolved_room,d.name resolved_device
                FROM device_scan_logs l
                LEFT JOIN rfid_cards rc ON rc.uid=l.uid
                LEFT JOIN rfid_assignment_history rh ON rh.id=(SELECT rh2.id FROM rfid_assignment_history rh2 WHERE rh2.rfid_card_id=rc.id AND rh2.created_at<=COALESCE(l.captured_at,l.created_at) ORDER BY rh2.created_at DESC,rh2.id DESC LIMIT 1)
                LEFT JOIN users u ON u.id=COALESCE(l.student_id,CASE WHEN rh.id IS NOT NULL THEN IF(rh.action="assigned",rh.user_id,NULL) WHEN rc.assigned_at<=COALESCE(l.captured_at,l.created_at) AND rc.status="active" THEN rc.user_id ELSE NULL END)
                LEFT JOIN class_offerings o ON o.id=l.class_offering_id
                LEFT JOIN courses c ON c.id=o.course_id LEFT JOIN devices d ON d.id=l.device_id LEFT JOIN rooms r ON r.id=d.room_id WHERE l.id IN ('.$marks.')',$scanIds);
            while ($scan=mysqli_fetch_assoc($q)) $this->scans[$scan['id']]=$scan;
        }
        $queries=[
            'users'=>'SELECT id,CONCAT_WS(" ",first_name,last_name) label FROM users',
            'class_offerings'=>'SELECT o.id,CONCAT_WS(" · ",c.course_code,o.component_type,CONCAT(s.year_level,"-",s.section_code)) label FROM class_offerings o JOIN courses c ON c.id=o.course_id JOIN sections s ON s.id=o.section_id',
            'courses'=>'SELECT id,CONCAT(course_code," · ",title) label FROM courses',
            'sections'=>'SELECT id,COALESCE(NULLIF(name,""),CONCAT(year_level,"-",section_code)) label FROM sections',
            'rooms'=>'SELECT id,room_code label FROM rooms','devices'=>'SELECT id,name label FROM devices',
            'events'=>'SELECT id,title label FROM events','recollections'=>'SELECT id,title label FROM recollections',
            'roles'=>'SELECT id,name label FROM roles','permissions'=>'SELECT id,REPLACE(code,"_"," ") label FROM permissions',
            'departments'=>'SELECT id,name label FROM departments','programs'=>'SELECT id,name label FROM programs',
            'semesters'=>'SELECT id,name label FROM semesters','school_years'=>'SELECT id,name label FROM school_years'];
        foreach ($ids as $table=>$values) {
            if (!isset($queries[$table])) continue;
            $values=array_values(array_unique($values));$marks=implode(',',array_fill(0,count($values),'?'));
            $column=$table==='class_offerings'?'o.id':'id';
            $q=database_query($this->pdo,$queries[$table].' WHERE '.$column.' IN ('.$marks.')',$values);
            while($value=mysqli_fetch_assoc($q)) $this->names[$table][(string)$value['id']]=$value['label'];
        }
    }
    private function table(string $entity): string {
        return ['user'=>'users','class_offering'=>'class_offerings','course'=>'courses','section'=>'sections','program'=>'programs','department'=>'departments','device'=>'devices','room'=>'rooms','event'=>'events','recollection'=>'recollections','semester'=>'semesters','school_year'=>'school_years','grade'=>'grades'][$entity]??$entity;
    }
    public function value(string $field,mixed $value): mixed {
        if (isset($this->references[$field]) && $value!==null && is_scalar($value)) return $this->names[$this->references[$field]][(string)$value]??$value;
        if ($value !== null && is_scalar($value)) {
            if ((preg_match('/^(is_|requires_|can_)/',$field) || in_array($field,['excluded','deficiency_cleared','attendance_required','check_out_required','suspends_classes','legacy','use_campus_default'],true)) && in_array((string)$value,['0','1'],true)) return (int)$value ? 'Yes' : 'No';
            if ($field==='status' || $field==='source' || $field==='component_type') return $this->words((string)$value);
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/',$value)) {
                try{return (new DateTimeImmutable($value))->format(strlen($value)>10?'M j, Y g:i A':'M j, Y');}catch(Throwable){}
            }
        }
        return $value;
    }
    public function present(array $row): array
    {
        $after=json_decode($row['after_values']??'null',true)?:[];
        $before=json_decode($row['before_values']??'null',true)?:[];
        $data=$after?:$before;
        $row['category']=$this->group($row['entity_type']);
        $row['entity_label']=$this->noun($row['entity_type']);
        $verb=['INSERT'=>'created','UPDATE'=>'updated','DELETE'=>'deleted'][$row['operation']??'']??null;
        $row['title']=$verb ? $row['entity_label'].' '.$verb : $this->words($row['action']);
        $actions=['rotate_scanner_key'=>'Scanner key rotated','rfid_class_scan'=>'Class attendance scanned','rfid_event_scan'=>'Event attendance scanned',
            'auto_finalize_attendance'=>'Class attendance finalized','correct_attendance'=>'Attendance corrected','correct_event_attendance'=>'Event attendance corrected',
            'login'=>'Signed in','logout'=>'Signed out','login_failed'=>'Sign-in unsuccessful','assign_rfid'=>'RFID card assigned','deactivate_rfid'=>'RFID card deactivated'];
        if(isset($actions[$row['action']])) $row['title']=$actions[$row['action']];
        elseif(!$verb && preg_match('/^(create|update|delete|restore|archive|assign|remove|set)_(.+)$/',$row['action'],$m)) {
            $row['title']=$this->noun($m[2]).' '.(['create'=>'created','update'=>'updated','delete'=>'deleted','restore'=>'restored','archive'=>'archived','assign'=>'assigned','remove'=>'removed','set'=>'changed'][$m[1]]);
        }
        $row['record_label']=$this->names[$this->table($row['entity_type'])][(string)$row['entity_id']]??null;
        $row['record_label']=$data['title']??$data['name']??$data['room_code']??$data['course_code']??$row['record_label'];
        if(!$row['record_label'] && isset($data['first_name'])) $row['record_label']=trim($data['first_name'].' '.($data['last_name']??''));
        $person=$data['student_id']??$data['user_id']??null;
        $row['person_name']=$person ? ($this->names['users'][(string)$person]??null) : null;
        $row['class_name']=isset($data['class_offering_id'])?($this->names['class_offerings'][(string)$data['class_offering_id']]??null):null;
        $row['summary']=$row['class_name']??$row['record_label']??$row['entity_label'];
        $row['outcome_label']=isset($data['status'])?$this->words((string)$data['status']):($verb?ucfirst($verb):'Recorded');
        $row['tone']=$row['operation']==='DELETE'?'danger':'neutral';
        $row['scan']=null;
        if($row['entity_type']==='device_scan_logs') {
            $scan=($this->scans[$row['entity_id']]??[])+$data;
            $mode=$scan['delivery_mode']??'legacy';
            $delivery=['offline_queue'=>'Offline queue','delayed'=>'Delayed upload','live'=>'Live scan','queue_unknown'=>'Queued · connection unknown','legacy'=>'Legacy · delivery unknown'][$mode]??'Delivery unknown';
            $reason=$scan['reason_code']??'';$outcome=$scan['outcome']??'';
            $labels=['attendance_recorded'=>'Class attendance recorded','event_attendance_recorded'=>'Event attendance recorded','registration_captured'=>'Card captured for registration',
                'not_recorded'=>'Attendance not recorded','rejected'=>'Attendance not recorded','needs_review'=>'Scan needs review'];
            $row['title']=$labels[$outcome]??'Card scanned';
            $reasonLabels=['no_scheduled_class'=>'No class scheduled','window_not_open'=>'Attendance not open','campus_holiday'=>'No classes · campus holiday',
                'not_enrolled'=>'Not enrolled','session_finalized'=>'Class already finalized','capture_time_unknown'=>'Scan time needs review','capture_time_future'=>'Device clock needs review','event_closed'=>'Event already closed',
                'unassigned_card'=>'Card not assigned','room_unavailable'=>'Scanner room unavailable','schedule_overlap'=>'Timetable conflict'];
            $row['outcome_label']=$reasonLabels[$reason]??(in_array($outcome,['attendance_recorded','event_attendance_recorded'],true)?'Recorded':($outcome==='registration_captured'?'Captured':($outcome==='needs_review'?'Needs review':'Not recorded')));
            $row['person_name']=($scan['student_name']??null)?:($scan['resolved_name']??($this->names['users'][(string)($scan['student_id']??'')]??null));
            $row['person_name']=$row['person_name']?:'Unidentified card';
            $row['class_name']=($scan['class_label']??null)?:(($scan['event_title']??null)?:($scan['resolved_class']??($this->names['class_offerings'][(string)($scan['class_offering_id']??'')]??null)));
            $room=($scan['room_label']??null)?:($scan['resolved_room']??null);
            $row['record_label']=$row['person_name'];
            $row['summary']=implode(' · ',array_filter([$row['class_name']?:($reason==='no_scheduled_class'?'No scheduled class':null),$room]));
            $row['tone']=in_array($outcome,['attendance_recorded','event_attendance_recorded','registration_captured'],true)?'success':($outcome==='needs_review'?'warning':'neutral');
            $row['actor_label']=($scan['device_label']??null)?:($scan['resolved_device']??$row['actor_name']);
            $row['scan']=['person'=>$row['person_name'],'school_id'=>($scan['student_school_id']??null)?:($scan['resolved_school_id']??null),
                'class'=>$row['class_name'],'room'=>$room,'scanner'=>($scan['device_label']??null)?:($scan['resolved_device']??null),
                'captured_at'=>$scan['captured_at']??null,'received_at'=>$scan['received_at']??$scan['created_at']??$row['created_at'],
                'delivery_mode'=>$mode,'delivery_label'=>$delivery,'reason'=>$scan['message']??null,'event_id'=>$scan['scan_event_id']??null];
        }
        return $row;
    }
}
