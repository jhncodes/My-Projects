<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.event-access.php';
require_once __DIR__ . '/class.event-audience.php';
require_once __DIR__ . '/class.event.php';
final class EventWorkspace
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function event(int $id, int $viewer): array
    {
        $q_sql = 'SELECT events.* FROM events WHERE id=? AND ' . (new EventAccess($this->database))->visibleCondition($viewer);
        $q = database_query(database_open($this->database), $q_sql, [$id]);
        $event = mysqli_fetch_assoc($q) ?? false;
        if (!$event) {
            throw new DomainException('This event is unavailable or you do not have access to it.');
        }
        $event['can_manage'] = (new EventAccess($this->database))->canManage($event, $viewer);
        $event['can_view_attendance'] = (new EventAccess($this->database))->canViewAttendance($event, $viewer);
        $mine = database_query(database_open($this->database), 'SELECT p.is_required,a.status,a.check_in_at,a.check_out_at FROM event_participants p LEFT JOIN event_attendance a ON a.event_id=p.event_id AND a.user_id=p.user_id WHERE p.event_id=? AND p.user_id=?', [$id,$viewer]);
        $event['my_attendance'] = mysqli_fetch_assoc($mine) ?: null;
        if ($event['my_attendance']) {
            $event['my_attendance']['deficiency'] = $event['status'] === 'closed' && $event['attendance_required'] && !$event['is_announcement']
                && $event['my_attendance']['is_required'] && in_array($event['my_attendance']['status'], ['Absent','Incomplete'], true);
        }
        $q_sql = 'SELECT image_path FROM event_images WHERE event_id=? ORDER BY display_order,id';
        $q = database_query(database_open($this->database), $q_sql, [$id]);
        $event['images'] = array_column(mysqli_fetch_all($q, MYSQLI_NUM), 0);
        if ($event['can_manage']) {
            $event['targets'] = (new EventAudience($this->database))->targetsByEventIds([$id])[$id] ?? [];
            $q_sql = 'SELECT d.id,d.device_code,d.name,d.last_seen_at FROM event_scanners s JOIN devices d ON d.id=s.device_id WHERE s.event_id=? ORDER BY d.name';
            $q = database_query(database_open($this->database), $q_sql, [$id]);
            $event['scanners'] = mysqli_fetch_all($q, MYSQLI_ASSOC);
        }
        return $event;
    }
    public function attendance(int $id, int $viewer, array $filters): array
    {
        $event = $this->event($id, $viewer);
        if (!$event['can_view_attendance']) {
            throw new DomainException('You do not have permission to view this event attendee list.');
        }
        $pdo = database_open($this->database);
        $base = ' FROM event_participants p JOIN users u ON u.id=p.user_id
            LEFT JOIN sections sec ON sec.id=u.section_id
            LEFT JOIN event_attendance a ON a.event_id=p.event_id AND a.user_id=p.user_id
            WHERE p.event_id=?';
        $params = [$id];
        $summary = mysqli_fetch_assoc(database_query($pdo, 'SELECT COUNT(*) participants,
            COALESCE(SUM(a.status IN ("Attended","Late") OR (a.status="Incomplete" AND a.check_in_at IS NOT NULL)),0) attended,
            COALESCE(SUM(p.is_required=1 AND a.status="Absent"),0) required_absent,
            COALESCE(SUM(p.is_required=1 AND a.status="Incomplete"),0) required_incomplete,
            COALESCE(SUM(a.id IS NULL),0) unrecorded' . $base, $params));
        $search = mb_substr(trim((string) ($filters['q'] ?? '')),0,120);
        if ($search !== '') {
            $base .= ' AND (u.school_id LIKE ? OR CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) LIKE ?)';
            $params[] = '%' . $search . '%'; $params[] = '%' . $search . '%';
        }
        $status = (string) ($filters['status'] ?? 'attended');
        if ($status === 'attended') {
            $base .= ' AND (a.status IN ("Attended","Late") OR (a.status="Incomplete" AND a.check_in_at IS NOT NULL))';
        } elseif ($status === 'unrecorded') {
            $base .= ' AND a.id IS NULL';
        } elseif (in_array($status, EVENT_ATTENDANCE_STATUSES, true)) {
            $base .= ' AND a.status=?'; $params[] = $status;
        } elseif ($status !== 'all') {
            throw new DomainException('Choose a valid attendance status.');
        }
        $sorts = ['name'=>'u.last_name,u.first_name,u.id', 'newest'=>'a.check_in_at DESC,u.id', 'oldest'=>'a.check_in_at IS NULL,a.check_in_at,u.id'];
        $sort = (string) ($filters['sort'] ?? 'name');
        if (!isset($sorts[$sort])) { throw new DomainException('Choose a valid attendee sort.'); }
        $total = (int) mysqli_fetch_column(database_query($pdo,'SELECT COUNT(*)' . $base,$params));
        $pages = max(1,(int) ceil($total/25));
        $page = min($pages,max(1,(int) ($filters['page'] ?? 1)));
        $offset = ($page-1)*25;
        $records = mysqli_fetch_all(database_query($pdo,'SELECT u.id user_id,u.school_id,u.first_name,u.middle_name,u.last_name,
            sec.name section_name,p.is_required,COALESCE(a.status,"Not recorded") status,a.check_in_at,a.check_out_at,
            (SELECT GROUP_CONCAT(DISTINCT r.name ORDER BY r.name SEPARATOR ", ") FROM roles r WHERE r.id=u.role_id
                OR EXISTS(SELECT 1 FROM user_roles ur WHERE ur.user_id=u.id AND ur.role_id=r.id)) role_name'
            . $base . ' ORDER BY ' . $sorts[$sort] . ' LIMIT 25 OFFSET ' . $offset,$params),MYSQLI_ASSOC);
        foreach ($records as &$record) {
            $record['deficiency'] = $event['status'] === 'closed' && $event['attendance_required'] && !$event['is_announcement']
                && $record['is_required'] && in_array($record['status'], ['Absent','Incomplete'], true);
        }
        unset($record);
        foreach ($summary as &$count) { $count = (int) $count; }
        unset($count);
        return ['records'=>$records,'summary'=>$summary,'total'=>$total,'page'=>$page,'pages'=>$pages,
            'event_status'=>$event['status'],'server_time'=>mysqli_fetch_column(mysqli_query($pdo,'SELECT NOW()')),
            'timezone'=>(require BASE_PATH . '/config/app.php')['timezone'],'my_attendance'=>$event['my_attendance']];
    }
    public function activity(int $id, int $viewer, array $filters): array
    {
        $event = $this->event($id, $viewer);
        $pdo = database_open($this->database);
        $where = ['l.event_id=?'];
        $params = [$id];
        if (!$event['can_view_attendance']) {
            $where[] = 'l.user_id=?';
            $params[] = $viewer;
        }
        $search = mb_substr(trim((string) ($filters['q'] ?? '')), 0, 120);
        if ($search !== '') {
            $where[] = '(u.school_id LIKE ? OR CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }
        foreach (['action' => ['check_in', 'check_out', 'status_change'], 'source' => ['rfid', 'manual', 'system'], 'status' => ['Attended', 'Late', 'Absent', 'Excused', 'Incomplete']] as $field => $allowed) {
            $value = (string) ($filters[$field] ?? '');
            if ($value !== '') {
                if (!in_array($value, $allowed, true)) {
                    throw new DomainException('Select a valid activity filter.');
                }
                $where[] = "l.{$field}=?";
                $params[] = $value;
            }
        }
        foreach (['from' => '>=', 'through' => '<'] as $field => $operator) {
            $value = (string) ($filters[$field] ?? '');
            if ($value === '') {
                continue;
            }
            $date = date_create_immutable_from_format('!Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value) {
                throw new DomainException('Select a valid activity date.');
            }
            $where[] = "l.occurred_at {$operator} ?";
            $params[] = ($field === 'through' ? $date->modify('+1 day')->format('Y-m-d') : $value) . ' 00:00:00';
        }
        if (!empty($filters['from']) && !empty($filters['through']) && $filters['from'] > $filters['through']) {
            throw new DomainException('The activity end date must be on or after the start date.');
        }
        $base = ' FROM event_activity_logs l JOIN users u ON u.id=l.user_id WHERE ' . implode(' AND ', $where);
        $q_sql = 'SELECT COUNT(*)' . $base;
        $q = database_query($pdo, $q_sql, $params);
        $total = (int) mysqli_fetch_column($q, 0);
        $page = min(max(1, (int) ($filters['page'] ?? 1)), max(1, (int) ceil($total / 25)));
        $offset = ($page - 1) * 25;
        $sorts = ['newest' => 'l.occurred_at DESC,l.id DESC', 'oldest' => 'l.occurred_at,l.id', 'name' => 'u.last_name,u.first_name,l.id DESC'];
        $sort = (string) ($filters['sort'] ?? 'newest');
        if (!isset($sorts[$sort])) {
            throw new DomainException('Select a valid activity sort.');
        }
        $q_sql = 'SELECT l.id,l.action,l.occurred_at,l.source,l.status,l.legacy,u.school_id,u.first_name,u.last_name,u.profile_image_path' . $base . ' ORDER BY ' . $sorts[$sort] . ' LIMIT 25 OFFSET ' . $offset;
        $q = database_query($pdo, $q_sql, $params);
        return ['records' => mysqli_fetch_all($q, MYSQLI_ASSOC), 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / 25)), 'server_time' => mysqli_fetch_column(mysqli_query($pdo, 'SELECT NOW()'), 0), 'timezone' => (require BASE_PATH . '/config/app.php')['timezone'], 'my_attendance' => $event['my_attendance']];
    }
    public function live(int $id, int $viewer, ?int $after): array
    {
        $event = (new EventAccess($this->database))->requireManage($id, $viewer);
        $pdo = database_open($this->database);
        $q_sql = 'SELECT COALESCE(MAX(id),0) FROM event_activity_logs WHERE event_id=?';
        $q = database_query($pdo, $q_sql, [$id]);
        $latest = (int) mysqli_fetch_column($q, 0);
        // Initial load establishes a cursor: old scans never masquerade as live arrivals.
        $records = [];
        $cursor = $latest;
        if ($after !== null) {
            $q_sql = 'SELECT l.id,l.action,l.occurred_at,l.source,l.status,u.school_id,u.first_name,u.last_name,u.profile_image_path FROM event_activity_logs l JOIN users u ON u.id=l.user_id WHERE l.event_id=? AND l.id>? AND l.legacy=0 ORDER BY l.id LIMIT 50';
            $q = database_query($pdo, $q_sql, [$id, max(0, $after)]);
            $records = mysqli_fetch_all($q, MYSQLI_ASSOC);
            $cursor = $records ? (int) end($records)['id'] : max($after, $latest);
        }
        return ['records' => $records, 'cursor' => $cursor, 'status' => $event['status'], 'accepting' => in_array($event['status'], ['scheduled', 'open'], true), 'server_time' => mysqli_fetch_column(mysqli_query($pdo, 'SELECT NOW()'), 0), 'timezone' => (require BASE_PATH . '/config/app.php')['timezone']];
    }
    public function manualId(int $id, int $viewer, string $schoolId, string $action): array
    {
        (new EventAccess($this->database))->requireManage($id, $viewer);
        $schoolId = trim($schoolId);
        if ($schoolId === '' || mb_strlen($schoolId) > 80) {
            throw new DomainException('Enter the participant’s school ID number.');
        }
        $q_sql = 'SELECT u.id FROM users u JOIN event_participants p ON p.user_id=u.id WHERE p.event_id=? AND u.school_id=? AND u.status="active"';
        $q = database_query(database_open($this->database), $q_sql, [$id, $schoolId]);
        $userId = (int) mysqli_fetch_column($q, 0);
        if (!$userId) {
            throw new DomainException('No eligible active participant matches this school ID.');
        }
        return (new Event($this->database))->recordArrival($id, $userId, 'manual', $viewer, $action);
    }
}
