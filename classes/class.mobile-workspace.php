<?php

declare (strict_types=1);
require_once __DIR__ . '/class.mobile-data.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.attendance-alert.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/class.attendance-sms.php';
require_once __DIR__ . '/class.sms-settings.php';
require_once __DIR__ . '/class.message.php';
require_once __DIR__ . '/class.message-attachment.php';
require_once __DIR__ . '/class.user.php';
require_once __DIR__ . '/class.event.php';
require_once __DIR__ . '/class.event-workspace.php';
require_once __DIR__ . '/class.event-access.php';
require_once __DIR__ . '/class.event-audience.php';
require_once __DIR__ . '/class.grade.php';
require_once __DIR__ . '/class.search.php';
require_once __DIR__ . '/class.shared-grade.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/class.philippine-holiday.php';
require_once __DIR__ . '/class.seat-plan.php';
require_once __DIR__ . '/class.schedule.php';
require_once __DIR__ . '/class.academic-calendar.php';
require_once __DIR__ . '/class.recollection.php';
require_once __DIR__ . '/class.live-seat-plan.php';
require_once __DIR__ . '/class.dashboard.php';
require_once __DIR__ . '/class.analytics.php';
require_once __DIR__ . '/class.learning-goal.php';
final class MobileWorkspace
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function alerts(int $actor, array $input, bool $write): array
    {
        (new MobileData($this->database))->permission('send_attendance_sms', 'manage_attendance', 'correct_class_attendance', 'view_class_rosters');
        $preview = auth_preview_role($this->database)['id'] ?? null;
        if (!(new AttendanceAlert($this->database))->allowed($actor)) {
            throw new RequestFailure(403, 'forbidden', 'Your role cannot view attendance alerts.');
        }
        if ($write) {
            if ($preview !== null) {
                throw new RequestFailure(403, 'preview_read_only', 'Exit role preview before reviewing or sending SMS.');
            }
            (new MobileData($this->database))->permission('send_attendance_sms');
            return match ($input['action'] ?? '') {
                'preview' => (new AttendanceSms($this->database))->preview($actor, $input['items'] ?? []),
                'enqueue' => (new AttendanceSms($this->database))->enqueue($actor, (string) ($input['review_token'] ?? '')),
                default => throw new DomainException('Review messages before sending.'),
            };
        }
        if (($input['mode'] ?? '') === 'progress') {
            (new MobileData($this->database))->permission('send_attendance_sms');
            return $this->smsProgress($actor, explode(',', (string) ($input['ids'] ?? '')));
        }
        if (($input['mode'] ?? '') === 'options') {
            return ['options' => (new AttendanceAlert($this->database))->options($actor, ($input['workspace'] ?? '') === 'teacher', $preview)];
        }
        $data = (new AttendanceAlert($this->database))->listing($actor, $input, 20, ($input['workspace'] ?? '') === 'teacher', $preview);
        if (!auth_can($this->database, 'send_attendance_sms')) {
            foreach ($data['items'] as &$item) {
                unset($item['phone_number']);
            }
        }
        unset($item);
        return (new MobileData($this->database))->peoplePhotos($data, 'items') + ['ready' => (new SmsSettings($this->database))->ready(), 'can_send' => auth_can($this->database, 'send_attendance_sms') && !auth_preview_role($this->database)];
    }
    private function smsProgress(int $actor, array $ids): array
    {
        // The shared service authorizes every requested student/subject before metadata is read.
        $items = (new AttendanceSms($this->database))->progress($actor, $ids);
        if (($preview = auth_preview_role($this->database)['id'] ?? null) !== null) {
            foreach ($items as $item) {
                (new AttendanceAlert($this->database))->one($actor, (int) $item['student_id'], (int) $item['offering_id'], $preview);
            }
        }
        if (!$items) {
            return ['items' => []];
        }
        $safeIds = array_column($items, 'id');
        $names = [];
        foreach ((new MobileData($this->database))->rows('SELECT m.id,CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) student_name,u.school_id,c.course_code,s.name section_name,t.name semester_name FROM sms_messages m JOIN users u ON u.id=m.student_id JOIN courses c ON c.id=m.course_id JOIN sections s ON s.id=m.section_id JOIN semesters t ON t.id=m.semester_id WHERE m.id IN (' . implode(',', array_fill(0, count($safeIds), '?')) . ')', $safeIds) as $row) {
            $names[(int) $row['id']] = $row;
        }
        $states = ['queued' => 'Queued', 'sending' => 'Sending', 'accepted' => 'Accepted by provider', 'delivered' => 'Delivered', 'undelivered' => 'Not delivered', 'unknown' => 'Delivery unknown', 'failed' => 'Failed', 'cancelled' => 'Cancelled'];
        $errors = ['insufficient_balance' => 'The SMS balance is insufficient. Ask an administrator to top up.', 'sender_not_approved' => 'An administrator must select a registered and approved PhilSMS Sender ID.', 'account_inactive' => 'The PhilSMS account or plan is inactive or expired. Ask an administrator to check it.', 'invalid_recipient' => 'The provider rejected the destination mobile number.', 'invalid_message' => 'The provider rejected the message content. Review it before another send.', 'unsupported_message_type' => 'The configured PhilSMS route or plan does not support this message type. Ask an administrator to check it.', 'credentials_rejected' => 'The provider rejected the configuration. Ask an administrator to check SMS settings.', 'rate_limited' => 'The provider is temporarily limiting requests. Review the job before another submission.', 'subject_dropped' => 'A dropped-subject notice superseded this attendance notice.', 'eligibility_changed' => 'Attendance or enrollment changed after review. Review the notice again.', 'configuration_changed' => 'SMS settings changed after review. Review the notice again.', 'review_changed' => 'Recipient or message details changed after review. Review the notice again.', 'permission_revoked' => 'The sending permission was revoked.', 'missing_provider_id' => 'The provider did not return a trackable message ID. Delivery needs review.', 'transport_interrupted' => 'The connection ended without a reliable result. Delivery needs review.', 'network_error' => 'The provider could not be reached. Review the job status before another send.'];
        foreach ($items as &$item) {
            $item += $names[(int) $item['id']] ?? [];
            $item['status_label'] = $states[$item['status']] ?? 'Awaiting review';
            $item['error_message'] = $item['error_code'] ? $errors[$item['error_code']] ?? 'This notice could not be completed. Review its delivery status before another send.' : null;
        }
        unset($item);
        return ['items' => $items];
    }
    public function mailbox(int $actor, array $input, bool $write): array
    {
        if ($write && ($input['action'] ?? '') === 'send') {
            (new MobileData($this->database))->permission('send_messages');
            if (isset($input['recipients'])) {
                $input['recipients_json'] = json_encode($input['recipients'], JSON_THROW_ON_ERROR);
            }
            if (is_array($input['forward_attachment_ids'] ?? null)) {
                $input['forward_attachment_ids'] = json_encode($input['forward_attachment_ids'], JSON_THROW_ON_ERROR);
            }
            if (empty($input['is_announcement'])) {
                unset($input['is_announcement']);
            }
            return ['id' => (new Message($this->database))->send($input, $actor), 'message' => 'Message sent.'];
        }
        if (($input['mode'] ?? '') === 'limits') {
            (new MobileData($this->database))->permission('send_messages');
            return ['limits' => (new MessageAttachment($this->database))->limits()];
        }
        if (($input['mode'] ?? '') === 'recipients') {
            (new MobileData($this->database))->permission('send_messages');
            return ['people' => (new User($this->database))->searchForSelection((string) ($input['q'] ?? '')), 'roles' => (new MobileData($this->database))->rows('SELECT id,name FROM roles ORDER BY name'), 'sections' => (new MobileData($this->database))->rows('SELECT id,name FROM sections WHERE status="active" ORDER BY name')];
        }
        (new MobileData($this->database))->permission('view_messages');
        if (!$write && ($input['mode'] ?? '') === 'unread') {
            return ['unread' => (new Message($this->database))->unreadCount($actor)];
        }
        if ($write) {
            (new Message($this->database))->change($actor, $input['ids'] ?? [], (string) ($input['action'] ?? ''));
            return ['message' => 'Mailbox updated.'];
        }
        if (isset($input['id'])) {
            $message = (new Message($this->database))->message($actor, (int) $input['id']);
            if ($message['can_manage'] && !$message['read_at'] && !$message['deleted_at']) {
                (new Message($this->database))->change($actor, [(int) $input['id']], 'read');
                $message = (new Message($this->database))->message($actor, (int) $input['id']);
            }
            return ['message' => $message];
        }
        return (new Message($this->database))->mailbox($actor, (string) ($input['folder'] ?? 'inbox'), (string) ($input['q'] ?? ''), max(1, (int) ($input['page'] ?? 1)));
    }
    public function events(int $actor, array $input, bool $write): array
    {
        (new MobileData($this->database))->permission('view_events', 'manage_events');
        $id = (int) ($input['id'] ?? 0);
        if ($write) {
            (new MobileData($this->database))->permission('manage_events');
            $input = $this->eventInput($input);
            return match ($input['action'] ?? '') {
                'create' => ['id' => (new Event($this->database))->create($input, $actor), 'message' => 'Event created.'],
                'update' => $this->updateEvent($id, $input, $actor),
                'delete' => (new Event($this->database))->delete($id, $actor),
                'status' => $this->statusEvent($id, (string) ($input['status'] ?? ''), $actor),
                'attendance' => $this->eventCorrection($id, $input, $actor),
                'manual_id' => ['scan' => (new EventWorkspace($this->database))->manualId($id, $actor, (string) ($input['school_id'] ?? ''), (string) ($input['attendance_action'] ?? 'auto'))],
                default => throw new DomainException('Choose a valid event action.'),
            };
        }
        return match ($input['mode'] ?? 'list') {
            'details' => ['event' => $this->eventAssets((new EventWorkspace($this->database))->event($id, $actor))],
            'activity' => (new EventWorkspace($this->database))->activity($id, $actor, $input),
            'live' => $this->liveAssets((new EventWorkspace($this->database))->live($id, $actor, isset($input['after']) ? (int) $input['after'] : null)),
            'options' => $this->eventOptions(),
            'participants' => $this->eventParticipants($id, $actor, $input),
            'people' => $this->eventPeople((string) ($input['q'] ?? '')),
            default => $this->eventList($actor, $input),
        };
    }
    private function eventList(int $actor, array $input): array
    {
        $q = mb_substr(trim((string) ($input['q'] ?? '')), 0, 100);
        $filter = (string) ($input['filter'] ?? '');
        $where = (new EventAccess($this->database))->visibleCondition($actor) . ' AND ' . (new Event($this->database))->categoryCondition($filter);
        if (!auth_can($this->database, 'manage_events')) {
            $where .= ' AND events.status<>"cancelled"';
        }
        $params = [];
        if ($q !== '') {
            $where .= ' AND (title LIKE ? OR description LIKE ? OR venue LIKE ?)';
            $params = ['%' . $q . '%', '%' . $q . '%', '%' . $q . '%'];
        }
        $total = (int) (new MobileData($this->database))->rows('SELECT COUNT(*) n FROM events WHERE ' . $where, $params)[0]['n'];
        $pages = max(1, (int) ceil($total / 20));
        $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
        return ['items' => array_map([$this, 'eventAssets'], (new Event($this->database))->feed($actor, $filter ?: null, 20, ($page - 1) * 20, $q)), 'page' => $page, 'pages' => $pages, 'total' => $total];
    }
    private function eventParticipants(int $id, int $actor, array $input): array
    {
        (new EventAccess($this->database))->requireManage($id, $actor);
        $q = mb_substr(trim((string) ($input['q'] ?? '')), 0, 100);
        return ['items' => (new MobileData($this->database))->rows('SELECT u.id,u.school_id,CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) name FROM event_participants p JOIN users u ON u.id=p.user_id WHERE p.event_id=? AND (u.school_id LIKE ? OR CONCAT_WS(" ",u.first_name,u.last_name) LIKE ?) ORDER BY u.last_name LIMIT 25', [$id, '%' . $q . '%', '%' . $q . '%'])];
    }
    private function eventCorrection(int $id, array $input, int $actor): array
    {
        (new Event($this->database))->recordManual($id, (int) ($input['user_id'] ?? 0), (string) ($input['status'] ?? ''), $actor, (string) ($input['reason'] ?? ''));
        return ['message' => 'Event attendance corrected.'];
    }
    private function eventAssets(array $event): array
    {
        $actor = (int) auth_user($this->database)['id'];
        $event['my_required'] = (bool) ((new MobileData($this->database))->rows('SELECT is_required FROM event_participants WHERE event_id=? AND user_id=?', [$event['id'], $actor])[0]['is_required'] ?? false);
        $event['my_attendance'] = (new MobileData($this->database))->rows('SELECT status,check_in_at,check_out_at,source,notes FROM event_attendance WHERE event_id=? AND user_id=?', [$event['id'], $actor])[0] ?? null;
        $event['banner_url'] = (new MobileData($this->database))->asset($event['banner_image_path'] ?: '/assets/images/default-event-banner.svg');
        $event['images'] = array_map([new MobileData($this->database), 'asset'], $event['images']);
        return $event;
    }
    private function liveAssets(array $data): array
    {
        foreach ($data['records'] as &$record) {
            $record['photo_url'] = (new MobileData($this->database))->asset($record['profile_image_path']);
            unset($record['profile_image_path']);
        }
        unset($record);
        return $data;
    }
    private function updateEvent(int $id, array $input, int $actor): array
    {
        (new Event($this->database))->update($id, $input, $actor);
        return ['message' => 'Event updated.'];
    }
    private function statusEvent(int $id, string $status, int $actor): array
    {
        (new Event($this->database))->setStatus($id, $status, $actor);
        return ['message' => 'Event status updated.'];
    }
    private function eventOptions(): array
    {
        (new MobileData($this->database))->permission('manage_events');
        return ['audience' => (new EventAudience($this->database))->options(), 'devices' => (new MobileData($this->database))->rows('SELECT id,name,device_code FROM devices WHERE status="active" ORDER BY name'), 'today' => date('Y-m-d')];
    }
    public function eventInput(array $input): array
    {
        foreach (['attendance_required', 'check_out_required', 'suspends_classes', 'is_announcement'] as $key) {
            if (empty($input[$key]) || $input[$key] === '0' || $input[$key] === 'false') {
                unset($input[$key]);
            }
        }
        if (isset($input['targets']) && is_array($input['targets'])) {
            $input['targets_json'] = json_encode($input['targets'], JSON_THROW_ON_ERROR);
        }
        if (isset($input['scanner_ids']) && is_array($input['scanner_ids'])) {
            $input['scanner_ids'] = array_map('intval', $input['scanner_ids']);
        } elseif (isset($input['scanner_ids']) && is_string($input['scanner_ids'])) {
            $input['scanner_ids'] = json_decode($input['scanner_ids'], true, 8, JSON_THROW_ON_ERROR);
        }
        return $input;
    }
    private function eventPeople(string $q): array
    {
        (new MobileData($this->database))->permission('manage_events');
        $q = mb_substr(trim($q), 0, 100);
        return ['items' => strlen($q) >= 2 ? (new MobileData($this->database))->rows('SELECT id,school_id,CONCAT_WS(" ",first_name,middle_name,last_name) name FROM users WHERE status="active" AND (school_id LIKE ? OR CONCAT_WS(" ",first_name,middle_name,last_name) LIKE ?) ORDER BY last_name LIMIT 20', ['%' . $q . '%', '%' . $q . '%']) : []];
    }
    public function grades(int $actor, array $input, bool $write): array
    {
        $gradeRecords = new Grade($this->database);
        (new MobileData($this->database))->permission('view_grades', 'manage_grades');
        $assigned = ($input['workspace'] ?? '') === 'teacher';
        if ($assigned && !auth_has_role($this->database, 'Teacher')) {
            throw new RequestFailure(403, 'forbidden', 'Assigned-class grades require the Teacher role.');
        }
        $gradeRecords->assignedWorkspace($assigned);
        if ($write) {
            (new MobileData($this->database))->permission('manage_grades');
            return match ($input['action'] ?? '') {
                'save' => $gradeRecords->save($input, $actor),
                'reopen' => $gradeRecords->reopen((int) ($input['grade_id'] ?? 0), $actor),
                'resolve' => $gradeRecords->resolveShared((int) ($input['offering_id'] ?? 0), (int) ($input['student_id'] ?? 0), (int) ($input['source_grade_id'] ?? 0), $actor),
                default => throw new DomainException('Choose a valid grade action.'),
            };
        }
        $mode = (string) ($input['mode'] ?? 'own');
        $query = (string) ($input['q'] ?? '');
        $page = max(1, (int) ($input['page'] ?? 1));
        if ($mode === 'own') {
            if (!auth_has_role($this->database, 'Student')) {
                throw new RequestFailure(403, 'forbidden', 'Student records are not available in this workspace.');
            }
            return $this->ownGrades($actor, $input);
        }
        (new MobileData($this->database))->permission('manage_grades');
        return match ($mode) {
            'options' => ['items' => $gradeRecords->selectorOptions($actor)],
            'students' => (new MobileData($this->database))->peoplePhotos($gradeRecords->searchStudents($actor, $query, $page), 'students', 'id'),
            'transcript' => $gradeRecords->studentGradesOverview((int) ($input['student_id'] ?? 0), $actor),
            'roster' => (new MobileData($this->database))->peoplePhotos($gradeRecords->roster((int) ($input['offering_id'] ?? 0), $actor, $query, $page)),
            'originals' => ['grade' => $gradeRecords->studentRecord((int) ($input['offering_id'] ?? 0), (int) ($input['student_id'] ?? 0), $actor)],
            default => $gradeRecords->subjects($actor, $query, $page, 12, (int) ($input['program_id'] ?? 0) ?: null, (int) ($input['section_id'] ?? 0) ?: null, (string) ($input['status'] ?? '') ?: null, (string) ($input['sort'] ?? '') ?: null),
        };
    }
    public function search(string $q, array $input): array
    {
        (new MobileData($this->database))->permission('use_search');
        return (new Search($this->database))->search($q, auth_uses_admin_area($this->database) ? 'admin' : 'portal', isset($input['category']) ? (string) $input['category'] : null, max(1, (int) ($input['page'] ?? 1)));
    }
    public function attendance(int $actor, array $input): array
    {
        (new MobileData($this->database))->permission('view_attendance');
        if (!auth_has_role($this->database, 'Student')) {
            throw new RequestFailure(403, 'forbidden', 'Personal attendance requires the Student role.');
        }
        $where = ['a.student_id=?'];
        $params = [$actor];
        $q = mb_substr((string) ($input['q'] ?? ''), 0, 100);
        if (($input['mode'] ?? '') === 'calendar') {
            $month = (string) ($input['month'] ?? date('Y-m'));
            $start = date_create_immutable_from_format('!Y-m', $month);
            if (!$start || $start->format('Y-m') !== $month) {
                throw new DomainException('Choose a valid month.');
            }
            $input['from'] = $start->format('Y-m-d');
            $input['through'] = $start->modify('last day of this month')->format('Y-m-d');
        }
        if ($q !== '') {
            $where[] = '(c.course_code LIKE ? OR c.title LIKE ?)';
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }
        $status = (string) ($input['status'] ?? '');
        if ($status !== '') {
            if (!in_array($status, ['Present', 'Late', 'Absent', 'Excused'], true)) {
                throw new DomainException('Choose a valid attendance status.');
            }
            $where[] = 'a.status=?';
            $params[] = $status;
        }
        foreach (['from' => '>=', 'through' => '<='] as $field => $operator) {
            if (!empty($input[$field])) {
                $date = date_create_immutable_from_format('!Y-m-d', (string) $input[$field]);
                if (!$date || $date->format('Y-m-d') !== $input[$field]) {
                    throw new DomainException('Choose valid attendance dates.');
                }
                $where[] = 'a.attendance_date ' . $operator . ' ?';
                $params[] = $input[$field];
            }
        }
        if (!empty($input['offering_id'])) {
            $where[] = 'a.class_offering_id=?';
            $params[] = (int) $input['offering_id'];
        }
        $from = ' FROM attendance_records a JOIN class_offerings o ON o.id=a.class_offering_id JOIN courses c ON c.id=o.course_id JOIN sections se ON se.id=o.section_id JOIN semesters sem ON sem.id=o.semester_id LEFT JOIN attendance_sessions ses ON ses.id=a.attendance_session_id WHERE ' . implode(' AND ', $where);
        if (($input['mode'] ?? '') === 'calendar') {
            return ['records' => (new MobileData($this->database))->rows('SELECT a.id,a.attendance_date,a.status,a.time_in,a.time_out,a.source,ses.finalized_at' . $from . ' ORDER BY a.attendance_date,a.id', $params), 'month' => $month];
        }
        $total = (int) (new MobileData($this->database))->rows('SELECT COUNT(*) n' . $from, $params)[0]['n'];
        $pages = max(1, (int) ceil($total / 25));
        $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
        return ['items' => (new MobileData($this->database))->rows('SELECT a.id,a.class_offering_id,a.attendance_date,a.time_in,a.time_out,a.source,a.status,ses.finalized_at,c.course_code,c.title course_title,o.component_type,se.name section_name,sem.name semester_name' . $from . ' ORDER BY a.attendance_date DESC,a.id DESC LIMIT 25 OFFSET ' . ($page - 1) * 25, $params), 'summary' => (new MobileData($this->database))->rows('SELECT a.status,COUNT(*) total' . $from . ' GROUP BY a.status', $params), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }
    private function ownGrades(int $actor, array $input): array
    {
        $shared = new SharedGrade($this->database);
        $rows = (new MobileData($this->database))->rows('SELECT s.id class_offering_id,s.course_id,s.section_id,s.semester_id,s.component_type,c.course_code,c.title course_title,c.units,se.name section_name,t.name semester_name,y.name school_year_name,g.id grade_id,g.prelim,g.midterm,g.final,g.overall,COALESCE(g.status,"unentered") status,g.updated_at,
            (SELECT GROUP_CONCAT(DISTINCT CONCAT_WS(" ",u.first_name,u.last_name) SEPARATOR ", ") FROM teacher_assignments ta JOIN users u ON u.id=ta.teacher_id JOIN class_offerings co ON co.id=ta.class_offering_id WHERE ' . $shared->same('co', 's') . ') teacher_names
            FROM ' . $shared->enrollments() . ' e JOIN ' . $shared->subjects() . ' s ON s.id=e.class_offering_id JOIN courses c ON c.id=s.course_id JOIN sections se ON se.id=s.section_id JOIN semesters t ON t.id=s.semester_id JOIN school_years y ON y.id=t.school_year_id LEFT JOIN ' . $shared->grades() . ' g ON g.class_offering_id=s.id AND g.student_id=e.student_id WHERE e.student_id=? AND e.status="enrolled" ORDER BY c.course_code', [$actor]);
        $terms = [];
        foreach ($rows as $row) {
            $terms[(int) $row['semester_id']] = ['id' => (int) $row['semester_id'], 'name' => $row['semester_name'] . ' - ' . $row['school_year_name']];
        }
        $q = mb_substr(trim((string) ($input['q'] ?? '')), 0, 100);
        $term = (int) ($input['semester_id'] ?? 0);
        $rows = array_values(array_filter($rows, static fn($row) => ($term === 0 || (int) $row['semester_id'] === $term) && ($q === '' || mb_stripos(implode(' ', [$row['course_code'], $row['course_title'], $row['section_name'], $row['teacher_names'] ?? '']), $q) !== false)));
        $units = 0;
        $sum = 0;
        $count = 0;
        $missing = false;
        foreach ($rows as &$row) {
            foreach (['prelim', 'midterm', 'final', 'overall'] as $key) {
                $row[$key] = $row[$key] === null ? null : (float) $row[$key];
            }
            if ($row['status'] === 'finalized' && $row['overall'] !== null) {
                $count++;
                if ((float) $row['units'] <= 0) {
                    $missing = true;
                }
                $units += (float) $row['units'];
                $sum += (float) $row['units'] * $row['overall'];
            }
        }
        unset($row);
        $total = count($rows);
        $pages = max(1, (int) ceil($total / 25));
        $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
        return ['grades' => array_slice($rows, ($page - 1) * 25, 25), 'semesters' => array_values($terms), 'pagination' => ['total' => $total, 'pages' => $pages, 'page' => $page], 'settings' => (new Grade($this->database))->settings(), 'graded_count' => $count, 'total_subjects' => count($rows), 'gpa' => !$missing && $units > 0 ? round($sum / $units, 2) : null];
    }
    public function holidays(array $input, bool $write): array
    {
        if (!permission_can_view_campus_calendar($this->database)) {
            throw new RequestFailure(403, 'forbidden', 'The campus calendar is unavailable for this role.');
        }
        if ($write) {
            if (!permission_can_manage_campus_calendar($this->database)) {
                throw new RequestFailure(403, 'forbidden', 'Your role cannot change holiday policies.');
            }
            (new PhilippineHoliday($this->database))->save($input, (int) auth_user($this->database)['id']);
        }
        return (new PhilippineHoliday($this->database))->calendar((int) ($input['year'] ?? date('Y')));
    }
    public function seatSubjects(int $actor, array $input): array
    {
        (new MobileData($this->database))->permission('assign_class_seats', 'manage_seat_plans');
        $rows = (new SeatPlan($this->database))->subjects($actor);
        if (($input['workspace'] ?? '') === 'teacher') {
            if (!auth_has_role($this->database, 'Teacher')) {
                throw new RequestFailure(403, 'forbidden', 'Assigned-class workspace requires the Teacher role.');
            }
            $assigned = array_map('intval', array_column((new MobileData($this->database))->rows('SELECT class_offering_id FROM teacher_assignments WHERE teacher_id=?', [$actor]), 'class_offering_id'));
            $rows = array_values(array_filter($rows, static fn($row) => in_array((int) $row['id'], $assigned, true)));
        }
        $q = mb_substr(trim((string) ($input['q'] ?? '')), 0, 100);
        if ($q !== '') {
            $rows = array_values(array_filter($rows, static fn($row) => mb_stripos(implode(' ', [$row['course_code'], $row['course_title'], $row['section_name'], $row['room_code'] ?? '']), $q) !== false));
        }
        $total = count($rows);
        $pages = max(1, (int) ceil($total / 25));
        $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
        $rows = array_slice($rows, ($page - 1) * 25, 25);
        if ($rows) {
            $ids = array_column($rows, 'id');
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $metadata = [];
            $meetings = [];
            foreach ((new MobileData($this->database))->rows('SELECT o.id,o.component_type,sem.name semester_name,sy.name school_year_name FROM class_offerings o JOIN semesters sem ON sem.id=o.semester_id JOIN school_years sy ON sy.id=sem.school_year_id WHERE o.id IN (' . $marks . ')', $ids) as $row) {
                $metadata[(int) $row['id']] = $row;
            }
            foreach ((new MobileData($this->database))->rows('SELECT s.id,s.class_offering_id,s.day_of_week,s.start_time,s.end_time,r.room_code,r.room_name,r.building,r.floor,p.id seat_plan_id,p.name seat_plan_name,
                (SELECT COUNT(*) FROM room_seat_plan_cells c WHERE c.seat_plan_id=p.id AND c.cell_type="student_seat") seat_count
                FROM class_schedules s JOIN class_offerings o ON o.id=s.class_offering_id LEFT JOIN rooms r ON r.id=COALESCE(s.room_id,o.room_id)
                LEFT JOIN room_seat_plans p ON p.room_id=r.id WHERE o.id IN (' . $marks . ')
                ORDER BY FIELD(s.day_of_week,"Monday","Tuesday","Wednesday","Thursday","Friday","Saturday","Sunday"),s.start_time', $ids) as $meeting) {
                $meetings[(int) $meeting['class_offering_id']][] = $meeting;
            }
            foreach ($rows as &$row) {
                $row += $metadata[(int) $row['id']] ?? [];
                $row['meetings'] = $meetings[(int) $row['id']] ?? [];
            }
            unset($row);
        }
        return ['items' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }
    public function schedule(array $user, array $input): array
    {
        (new MobileData($this->database))->permission('view_schedule');
        $workspace = (string) ($input['workspace'] ?? '');
        if (in_array($workspace, ['student', 'teacher'], true)) {
            if (!auth_has_role($this->database, ucfirst($workspace))) {
                throw new RequestFailure(403, 'forbidden', 'This schedule workspace is unavailable.');
            }
            $user['role_names'] = [ucfirst($workspace)];
        }
        $items = (new Schedule($this->database))->forViewer($user);
        $requested = (int) ($input['offering_id'] ?? 0);
        if ($requested) {
            $items = array_values(array_filter($items, static fn($row) => (int) $row['class_offering_id'] === $requested));
        }
        $week = (new DateTimeImmutable('today'))->modify('monday this week');
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $availability = [];
        foreach ($items as &$row) {
            $context = (new MobileData($this->database))->rows('SELECT o.component_type,o.status,sem.name semester_name,sem.starts_on,sem.ends_on,sy.name school_year_name FROM class_offerings o JOIN semesters sem ON sem.id=o.semester_id JOIN school_years sy ON sy.id=sem.school_year_id WHERE o.id=?', [$row['class_offering_id']])[0];
            $row += $context;
            $date = $week->modify('+' . array_search($row['day_of_week'], $days) . ' days')->format('Y-m-d');
            $key = $row['class_offering_id'] . ':' . $date;
            if (!isset($availability[$key])) {
                try {
                    (new AcademicCalendar($this->database))->scheduleForOfferingDate((int) $row['class_offering_id'], $date);
                    $availability[$key] = '';
                } catch (DomainException $error) {
                    $availability[$key] = $error->getMessage();
                }
            }
            $row['availability_date'] = $date;
            $row['availability_notice'] = $availability[$key];
            if ($row['availability_notice'] === '' && $workspace !== 'teacher' && auth_has_role($this->database, 'Student') && (new MobileData($this->database))->rows('SELECT 1 FROM class_enrollments WHERE class_offering_id=? AND student_id=? AND status="enrolled"', [$row['class_offering_id'], $user['id']])) {
                $event = (new MobileData($this->database))->rows('SELECT e.title FROM events e JOIN event_participants p ON p.event_id=e.id WHERE p.user_id=? AND e.suspends_classes=1 AND e.status<>"cancelled" AND ? BETWEEN e.event_date AND COALESCE(e.end_date,e.event_date) AND (e.event_date<>COALESCE(e.end_date,e.event_date) OR (e.start_time<? AND e.end_time>?)) ORDER BY e.id LIMIT 1', [$user['id'], $date, $row['end_time'], $row['start_time']]);
                if ($event) {
                    $row['availability_notice'] = 'Your class attendance is suspended for ' . $event[0]['title'] . '.';
                }
            }
        }
        unset($row);
        return ['items' => $items, 'today' => date('Y-m-d'), 'timezone' => (require BASE_PATH . '/config/app.php')['timezone']];
    }
    public function recollections(int $actor, array $input, bool $write): array
    {
        (new MobileData($this->database))->permission('view_recollections', 'manage_recollections');
        $id = (int) ($input['id'] ?? 0);
        if ($write) {
            (new MobileData($this->database))->permission('manage_recollections');
            if (empty($input['attendance_required']) || $input['attendance_required'] === '0') {
                unset($input['attendance_required']);
            }
            return match ($input['action'] ?? '') {
                'create' => ['id' => (new Recollection($this->database))->create($input, $actor)],
                'update' => $this->updateRecollection($id, $input, $actor),
                'delete' => (new Recollection($this->database))->delete($id, $actor),
                'status' => $this->statusRecollection($id, (string) ($input['status'] ?? ''), $actor),
                'attendance' => $this->attendanceRecollection($id, $input, $actor),
                default => throw new DomainException('Choose a valid recollection action.'),
            };
        }
        if (($input['mode'] ?? '') === 'options') {
            (new MobileData($this->database))->permission('manage_recollections');
            return ['sections' => (new MobileData($this->database))->rows('SELECT id,name FROM sections WHERE status="active" ORDER BY name'), 'roles' => (new MobileData($this->database))->rows('SELECT id,name FROM roles ORDER BY name'), 'record' => $id ? (new Recollection($this->database))->findForManagement($id) : null, 'today' => date('Y-m-d')];
        }
        $scope = auth_can($this->database, 'manage_recollections') ? '1=1' : (new Recollection($this->database))->involvementCondition($actor);
        if (($input['mode'] ?? '') === 'attendance') {
            (new MobileData($this->database))->permission('manage_recollections');
            $page = max(1, (int) ($input['page'] ?? 1));
            $where = 'ra.recollection_id=?';
            $params = [$id];
            $q = trim((string) ($input['q'] ?? ''));
            if ($q !== '') {
                $where .= ' AND (u.school_id LIKE ? OR CONCAT_WS(" ",u.first_name,u.last_name) LIKE ?)';
                $params[] = '%' . $q . '%';
                $params[] = '%' . $q . '%';
            }
            $total = (int) (new MobileData($this->database))->rows('SELECT COUNT(*) n FROM recollection_attendance ra JOIN users u ON u.id=ra.user_id WHERE ' . $where, $params)[0]['n'];
            return ['items' => (new MobileData($this->database))->rows('SELECT ra.*,u.school_id,CONCAT_WS(" ",u.first_name,u.last_name) name FROM recollection_attendance ra JOIN users u ON u.id=ra.user_id WHERE ' . $where . ' ORDER BY ra.id DESC LIMIT 25 OFFSET ' . ($page - 1) * 25, $params), 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / 25))];
        }
        if ($id) {
            $row = (new MobileData($this->database))->rows('SELECT recollections.* FROM recollections WHERE id=? AND ' . $scope, [$id])[0] ?? throw new DomainException('This activity is unavailable.');
            if (auth_can($this->database, 'manage_recollections')) {
                $row = (new Recollection($this->database))->findForManagement($id);
            }
            return ['record' => $this->recollectionCards([$row], $actor)[0], 'can_manage' => auth_can($this->database, 'manage_recollections')];
        }
        $q = mb_substr(trim((string) ($input['q'] ?? '')), 0, 100);
        $where = $scope . ' AND (title LIKE ? OR venue LIKE ?)';
        $params = ['%' . $q . '%', '%' . $q . '%'];
        $filter = (string) ($input['filter'] ?? 'all');
        if ($filter === 'upcoming') {
            $where .= ' AND COALESCE(end_date,date)>=? AND status NOT IN ("closed","cancelled","draft")';
            $params[] = date('Y-m-d');
        } elseif ($filter === 'past') {
            $where .= ' AND (COALESCE(end_date,date)<? OR status IN ("closed","cancelled"))';
            $params[] = date('Y-m-d');
        }
        $total = (int) (new MobileData($this->database))->rows('SELECT COUNT(*) n FROM recollections WHERE ' . $where, $params)[0]['n'];
        $pages = max(1, (int) ceil($total / 25));
        $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
        $order = $filter === 'upcoming' ? 'date ASC,id ASC' : 'date DESC,id DESC';
        return ['items' => $this->recollectionCards((new MobileData($this->database))->rows('SELECT * FROM recollections WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT 25 OFFSET ' . ($page - 1) * 25, $params), $actor), 'total' => $total, 'page' => $page, 'pages' => $pages, 'can_manage' => auth_can($this->database, 'manage_recollections')];
    }
    private function recollectionCards(array $rows, int $actor): array
    {
        $ids = array_column($rows, 'id');
        if (!$ids) {
            return $rows;
        }
        $attendance = [];
        foreach ((new MobileData($this->database))->rows('SELECT recollection_id,status,time_in,time_out,source FROM recollection_attendance WHERE user_id=? AND recollection_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', [$actor, ...$ids]) as $record) {
            $attendance[(int) $record['recollection_id']] = $record;
        }
        foreach ($rows as &$row) {
            $row['my_attendance'] = $attendance[(int) $row['id']] ?? null;
        }
        unset($row);
        return $rows;
    }
    private function updateRecollection(int $id, array $input, int $actor): array
    {
        (new Recollection($this->database))->update($id, $input, $actor);
        return ['message' => 'Activity updated.'];
    }
    private function statusRecollection(int $id, string $status, int $actor): array
    {
        (new Recollection($this->database))->setStatus($id, $status, $actor);
        return ['message' => 'Activity status updated.'];
    }
    private function attendanceRecollection(int $id, array $input, int $actor): array
    {
        (new Recollection($this->database))->recordManual($id, (int) ($input['user_id'] ?? 0), (string) ($input['status'] ?? ''), $actor, (string) ($input['reason'] ?? ''));
        return ['message' => 'Attendance updated.'];
    }
    public function dashboard(int $actor, array $input): array
    {
        (new MobileData($this->database))->permission('view_dashboard');
        $teacher = ($input['workspace'] ?? '') === 'teacher';
        if ($teacher && !auth_has_role($this->database, 'Teacher')) {
            throw new RequestFailure(403, 'forbidden', 'Assigned-class workspace requires the Teacher role.');
        }
        $data = ['capabilities' => (new MobileData($this->database))->capabilities()];
        if (auth_can_any($this->database, ['send_attendance_sms', 'manage_attendance', 'correct_class_attendance', 'view_class_rosters']) && (new AttendanceAlert($this->database))->allowed($actor)) {
            $data['alerts'] = (new AttendanceAlert($this->database))->listing($actor, ['alert' => 'pending'], 5, $teacher || auth_has_role($this->database, 'Teacher') && !auth_uses_admin_area($this->database), auth_preview_role($this->database)['id'] ?? null);
        }
        if (permission_can_assign_seats($this->database)) {
            $data['seats'] = (new LiveSeatPlan($this->database))->dashboardState($actor);
        }
        if (!$teacher && auth_uses_admin_area($this->database)) {
            $data['campus'] = (new Dashboard($this->database))->admin();
        }
        return $data;
    }
}
