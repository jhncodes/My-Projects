<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/class.attendance.php';
require_once __DIR__ . '/class.mobile-data.php';
require_once __DIR__ . '/class.mobile-student.php';
require_once __DIR__ . '/class.teacher-time-off.php';
require_once __DIR__ . '/class.compliance.php';
require_once __DIR__ . '/class.class-roster.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/class.grade.php';
require_once __DIR__ . '/class.seat-plan.php';
require_once __DIR__ . '/class.live-seat-plan.php';
require_once __DIR__ . '/class.message.php';
final class MobileTeacher
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    private function permission(string $permission): void
    {
        if (!auth_can($this->database, $permission)) {
            throw new RequestFailure(403, 'forbidden', 'Your account does not have permission for this action.');
        }
    }
    private function assigned(int $offering, int $actor): void
    {
        if ((new Attendance($this->database))->hasGlobalAccess($actor)) {
            return;
        }
        if (!(new MobileData($this->database))->rows('SELECT 1 FROM teacher_assignments WHERE teacher_id=? AND class_offering_id=?', [$actor, $offering])) {
            throw new RequestFailure(403, 'unassigned_class', 'This class is not assigned to you.');
        }
    }
    private function assignedRoom(int $room, int $actor): void
    {
        if (auth_can($this->database, 'manage_rooms') || auth_uses_admin_area($this->database)) {
            return;
        }
        if (!(new MobileData($this->database))->rows('SELECT 1 FROM teacher_assignments a JOIN class_offerings o ON o.id=a.class_offering_id LEFT JOIN class_schedules s ON s.class_offering_id=o.id WHERE a.teacher_id=? AND o.status="active" AND (o.room_id=? OR s.room_id=?) LIMIT 1', [$actor, $room, $room])) {
            throw new RequestFailure(403, 'unassigned_room', 'This room is not assigned to one of your active classes.');
        }
    }
    public function read(string $area, int $id, array $input): array
    {
        $gradeRecords = new Grade($this->database);
        $offering = (int) ($input['offering_id'] ?? 0);
        $query = mb_substr((string) ($input['q'] ?? ''), 0, 100);
        $page = max(1, (int) ($input['page'] ?? 1));
        $mode = (string) ($input['mode'] ?? 'roster');
        $date = (string) ($input['date'] ?? date('Y-m-d'));
        if ($area === 'portal') {
            $data = (new MobileStudent($this->database))->portal($id, true);
            $data['permissions'] = auth_permissions($this->database);
            $data['time_off'] = (new TeacherTimeOff($this->database))->entriesForUser($id);
            return $data;
        }
        if ($area === 'recipients') {
            $this->permission('send_messages');
            return ['roles' => (new MobileData($this->database))->rows('SELECT id,name FROM roles ORDER BY name'), 'sections' => (new MobileData($this->database))->rows('SELECT id,name FROM sections WHERE status="active" ORDER BY name')];
        }
        if ($area === 'compliance') {
            (new MobileData($this->database))->permission(...AUTH_COMPLIANCE_PERMISSIONS);
            return ['items' => (new Compliance($this->database))->forTeacher($id, null, $query, 50, ($page - 1) * 50), 'total' => (new Compliance($this->database))->countForTeacher($id, null, $query), 'page' => $page];
        }
        if ($area === 'roster') {
            $this->permission('view_class_rosters');
            $result = (new ClassRoster($this->database))->roster($offering, $id, $query, $page);
            foreach ($result['students'] as &$student) {
                unset($student['email'], $student['profile_url']);
                $student['photo_url'] = (new MobileData($this->database))->asset($student['profile_image_path']);
                unset($student['profile_image_path']);
            }
            unset($student);
            return $result;
        }
        if ($area === 'attendance') {
            if ($mode === 'subjects') {
                (new MobileData($this->database))->permission('view_attendance', 'manage_attendance', 'correct_class_attendance');
                $assigned = ($input['workspace'] ?? 'teacher') === 'teacher';
                if ($assigned && !auth_has_role($this->database, 'Teacher')) {
                    $assigned = false;
                }
                return (new Attendance($this->database))->subjects($id, $query, $page, 12, $assigned);
            }
            if ($mode === 'policy') {
                (new Attendance($this->database))->assertPolicyAccess($offering, $id);
            } else {
                $this->assigned($offering, $id);
            }
            if (in_array($mode, ['live', 'seat_students'], true)) {
                (new MobileData($this->database))->permission('assign_class_seats', 'manage_seat_plans');
            } elseif ($mode === 'policy') {
                (new MobileData($this->database))->permission('manage_attendance_policies');
            } else {
                (new MobileData($this->database))->permission('view_attendance', 'manage_attendance', 'correct_class_attendance');
            }
            return match ($mode) {
                'calendar' => (new Attendance($this->database))->calendar($offering, $id, (string) ($input['month'] ?? date('Y-m'))),
                'policy' => $this->policy($offering, $id),
                'live' => $this->liveSeats($offering, $id, $date, $input),
                'seat_students' => $this->seatStudents($offering, (int) ($input['plan_id'] ?? 0), $id, $query),
                default => (new MobileData($this->database))->peoplePhotos((new Attendance($this->database))->roster($offering, $id, $date, $query, $page)) + ['can_correct' => permission_can_correct_attendance($this->database), 'can_finalize' => auth_can($this->database, 'manage_attendance')],
            };
        }
        if ($area === 'grades') {
            $this->permission('manage_grades');
            $gradeRecords->assignedWorkspace(($input['workspace'] ?? 'teacher') === 'teacher' && auth_has_role($this->database, 'Teacher'));
            return (new MobileData($this->database))->peoplePhotos($gradeRecords->roster($offering, $id, $query, $page));
        }
        if ($area === 'seats') {
            $this->permission('manage_seat_plans');
            if ($mode === 'room') {
                $this->assignedRoom((int) ($input['room_id'] ?? 0), $id);
            }
            return match ($mode) {
                'blank' => ['preset' => ['id' => 0, 'name' => 'New preset', 'row_count' => 5, 'column_count' => 6, 'created_by' => $id, 'visibility' => 'personal'], 'cells' => []],
                'room' => (new SeatPlan($this->database))->roomPlan((int) ($input['room_id'] ?? 0), $id),
                'preset' => (new SeatPlan($this->database))->preset((int) ($input['preset_id'] ?? 0), $id),
                default => (new SeatPlan($this->database))->bootstrap($id),
            };
        }
        if ($area === 'time-off') {
            $this->permission('manage_teacher_time_off');
            return ['items' => (new TeacherTimeOff($this->database))->entriesForUser($id)];
        }
        throw new RequestFailure(404, 'not_found', 'Teacher endpoint not found.');
    }
    private function policy(int $offering, int $id): array
    {
        $this->permission('manage_attendance_policies');
        return ['policy' => (new Attendance($this->database))->policy($offering, $id)];
    }
    private function liveSeats(int $offering, int $actor, string $date, array $input): array
    {
        $data = (new LiveSeatPlan($this->database))->state($offering, $actor, $date, isset($input['schedule_id']) ? (int) $input['schedule_id'] : null);
        if (isset($data['plan'])) {
            $data['plan'] = (new MobileData($this->database))->peoplePhotos($data['plan'], 'cells');
            foreach ($data['plan']['cells'] as &$cell) {
                unset($cell['profile_image_path']);
            }
            unset($cell);
        }
        return $data + ['can_assign' => permission_can_assign_seats($this->database) && !auth_preview_role($this->database), 'meetings' => (new MobileData($this->database))->rows('SELECT cs.id,CONCAT(cs.day_of_week,CHAR(32,194,183,32 USING utf8mb4),TIME_FORMAT(cs.start_time,"%h:%i %p")," - ",TIME_FORMAT(cs.end_time,"%h:%i %p"),CHAR(32,194,183,32 USING utf8mb4),COALESCE(r.room_code,"Room pending")) label FROM class_schedules cs JOIN class_offerings o ON o.id=cs.class_offering_id LEFT JOIN rooms r ON r.id=COALESCE(cs.room_id,o.room_id) WHERE cs.class_offering_id=? ORDER BY FIELD(cs.day_of_week,"Monday","Tuesday","Wednesday","Thursday","Friday","Saturday","Sunday"),cs.start_time', [$offering])];
    }
    private function seatStudents(int $offering, int $plan, int $actor, string $query): array
    {
        $data = (new MobileData($this->database))->peoplePhotos(['students' => (new LiveSeatPlan($this->database))->students($offering, $plan, $actor, $query)], 'students', 'id');
        foreach ($data['students'] as &$student) {
            unset($student['profile_image_path']);
        }
        unset($student);
        return $data;
    }
    public function write(string $area, array $input, int $id): array
    {
        $gradeRecords = new Grade($this->database);
        if ($area === 'grades') {
            $gradeRecords->assignedWorkspace(($input['workspace'] ?? 'teacher') === 'teacher' && auth_has_role($this->database, 'Teacher'));
        }
        $action = (new MobileData($this->database))->text($input, 'action', 60);
        $offering = (int) ($input['class_offering_id'] ?? 0);
        if ($area === 'attendance') {
            if ($action === 'policy') {
                (new Attendance($this->database))->assertPolicyAccess($offering, $id);
            } else {
                $this->assigned($offering, $id);
            }
            match ($action) {
                'manual' => (new MobileData($this->database))->permission('correct_class_attendance', 'manage_attendance'),
                'assign', 'unassign' => (new MobileData($this->database))->permission('assign_class_seats', 'manage_seat_plans'),
                'policy' => (new MobileData($this->database))->permission('manage_attendance_policies'),
                'finalize' => (new MobileData($this->database))->permission('manage_attendance'),
                default => throw new RequestFailure(422, 'unknown_action', 'This action is not available.'),
            };
            $date = (new MobileData($this->database))->text($input, 'attendance_date', 10, false) ?: date('Y-m-d');
            if ($action === 'manual') {
                (new Attendance($this->database))->recordManual($offering, (int) ($input['student_id'] ?? 0), $date, (new MobileData($this->database))->text($input, 'status', 20), $id, (new MobileData($this->database))->text($input, 'reason', 255), (new MobileData($this->database))->text($input, 'time_in', 20, false));
                return ['message' => 'Attendance saved.'];
            }
            if ($action === 'finalize') {
                return ['message' => 'Attendance finalized.', 'created' => (new Attendance($this->database))->finalize($offering, $date, $id)];
            }
            if ($action === 'policy') {
                $this->permission('manage_attendance_policies');
                return ['message' => 'Class attendance policy saved.', 'policy' => (new Attendance($this->database))->updateSubjectPolicy($offering, ($input['use_campus_default'] ?? false) === true, (new MobileData($this->database))->integer($input, 'early_check_in_minutes', 10, 0, 1440), (new MobileData($this->database))->integer($input, 'grace_period_minutes', 0, 0, 1440), (new MobileData($this->database))->integer($input, 'absent_after_minutes', 30, 1, 1440), (new MobileData($this->database))->integer($input, 'tardies_per_absence', 2, 1, 100), $id)];
            }
            if ($action === 'assign') {
                (new LiveSeatPlan($this->database))->assign($offering, (int) ($input['seat_plan_id'] ?? 0), (int) ($input['grid_row'] ?? 0), (int) ($input['grid_column'] ?? 0), (int) ($input['student_id'] ?? 0), $id);
                return ['message' => 'Seat assigned.'];
            }
            if ($action === 'unassign') {
                (new LiveSeatPlan($this->database))->unassign($offering, (int) ($input['seat_plan_id'] ?? 0), (int) ($input['grid_row'] ?? 0), (int) ($input['grid_column'] ?? 0), $id);
                return ['message' => 'Seat assignment removed.'];
            }
        }
        if ($area === 'grades') {
            $this->permission('manage_grades');
            if ($action === 'save') {
                $gradeRecords->save($input, $id);
                return ['message' => 'Grades saved.'];
            }
            if ($action === 'resolve') {
                return ['grade' => $gradeRecords->resolveShared($offering, (int) ($input['student_id'] ?? 0), (int) ($input['source_grade_id'] ?? 0), $id)];
            }
            if ($action === 'reopen') {
                $gradeRecords->reopen((int) ($input['grade_id'] ?? 0), $id);
                return ['message' => 'Grade reopened.'];
            }
        }
        if ($area === 'time-off') {
            $this->permission('manage_teacher_time_off');
            if ($action === 'save') {
                return ['message' => 'Teaching time off saved.', 'id' => (new TeacherTimeOff($this->database))->save($input, $id)];
            }
            if ($action === 'cancel') {
                (new TeacherTimeOff($this->database))->cancel((int) ($input['time_off_id'] ?? 0), $id);
                return ['message' => 'Time off cancelled.'];
            }
        }
        if ($area === 'messages' && $action === 'send') {
            $this->permission('send_messages');
            $input['subject'] = (new MobileData($this->database))->text($input, 'subject', 180);
            $input['body'] = (new MobileData($this->database))->text($input, 'body', 12000);
            if (!($input['is_announcement'] ?? false)) {
                unset($input['is_announcement']);
            }
            return ['message' => 'Message sent.', 'id' => (new Message($this->database))->send($input, $id)];
        }
        if ($area === 'seats') {
            $this->permission('manage_seat_plans');
            if ($action === 'save_room') {
                $this->assignedRoom((int) ($input['room_id'] ?? 0), $id);
            }
            if (isset($input['cells']) && is_array($input['cells'])) {
                $input['cells'] = json_encode($input['cells'], JSON_THROW_ON_ERROR);
            }
            if ($action === 'save_room') {
                return ['message' => 'Room layout saved.'] + (new SeatPlan($this->database))->saveRoomPlan($input, $id);
            }
            if ($action === 'save_preset') {
                return ['message' => 'Preset saved.'] + (new SeatPlan($this->database))->savePreset($input, $id);
            }
            if ($action === 'update_preset') {
                return ['message' => 'Preset updated.'] + (new SeatPlan($this->database))->updatePreset($input, $id);
            }
            if ($action === 'delete_preset') {
                (new SeatPlan($this->database))->deletePreset((int) ($input['preset_id'] ?? 0), $id);
                return ['message' => 'Preset deleted.'];
            }
        }
        throw new RequestFailure(422, 'unknown_action', 'This action is not available.');
    }
}
