<?php

declare (strict_types=1);
require_once __DIR__ . '/class.event-access.php';
require_once __DIR__ . '/class.event-audience.php';
require_once __DIR__ . '/class.upload.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/class.notification.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.rfid.php';
require_once __DIR__ . '/class.deletion-conflict.php';
require_once __DIR__ . '/class.room.php';
require_once __DIR__ . '/../includes/event-link.php';
const EVENT_ATTENDANCE_STATUSES = ['Attended', 'Late', 'Absent', 'Excused', 'Incomplete'];
final class Event
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function create(array $data, int $actorId, ?array $bannerImage = null, ?array $eventImages = null, ?array &$scannerCredentials = null): int
    {
        $managementRole = (new EventAccess($this->database))->creationRole($actorId);
        $this->validateManagementSettings($data, $actorId);
        $targets = (new EventAudience($this->database))->normalize($data);
        $title = normalize_title_case($data['title'] ?? '');
        $description = trim((string) ($data['description'] ?? ''));
        $meetingUrl = event_meeting_url($data['meeting_url'] ?? '');
        $eventDate = (string) ($data['event_date'] ?? '');
        $endDate = trim((string) ($data['end_date'] ?? '')) ?: null;
        $startTime = normalize_time($data['start_time'] ?? '');
        $endTime = normalize_time($data['end_time'] ?? '');
        $checkInStart = normalize_time($data['check_in_start'] ?? '', true);
        $checkInEnd = normalize_time($data['check_in_end'] ?? '', true);
        $venue = normalize_title_case($data['venue'] ?? '');
        $dateValue = date_create_immutable_from_format('!Y-m-d', $eventDate);
        $endDateValue = $endDate === null ? null : date_create_immutable_from_format('!Y-m-d', $endDate);
        if ($title === '' || $venue === '') {
            throw new DomainException('Enter an event title and venue.');
        }
        if (mb_strlen($description) > 2000) {
            throw new DomainException('Keep the event description within 2,000 characters.');
        }
        if (mb_strlen($title) > 180 || mb_strlen($venue) > 180) {
            throw new DomainException('The event title or venue is too long.');
        }
        if (!$dateValue || $dateValue->format('Y-m-d') !== $eventDate) {
            throw new DomainException('Select a valid event start date.');
        }
        if ($endDate !== null && (!$endDateValue || $endDateValue->format('Y-m-d') !== $endDate || $endDate < $eventDate)) {
            throw new DomainException('The optional end date must be on or after the start date.');
        }
        if (($endDate === null || $endDate === $eventDate) && $endTime <= $startTime) {
            throw new DomainException('Select a valid event time range.');
        }
        if (($checkInStart === null) !== ($checkInEnd === null) || $checkInStart !== null && $checkInEnd <= $checkInStart) {
            throw new DomainException('Select both check-in times and make sure closing is after opening.');
        }
        // Store multiple images if uploaded, fallback to single bannerImage
        $uploadedImages = [];
        if ($eventImages && !empty($eventImages['name'])) {
            $uploadedImages = (new Upload($this->database))->storeMultipleImages($eventImages, 'event_banner');
        } elseif ($bannerImage && !empty($bannerImage['name'])) {
            $single = (new Upload($this->database))->storeImage($bannerImage, 'event_banner');
            if ($single) {
                $uploadedImages[] = $single;
            }
        }
        $bannerImagePath = $uploadedImages[0] ?? null;
        $pdo = database_open($this->database);
        $ownsTransaction = !transaction_active($pdo);
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            $statement_sql = 'INSERT INTO events
                    (title, description, event_date, end_date, start_time, end_time, venue, meeting_url, banner_image_path, attendance_required, suspends_classes, check_in_start, check_in_end, check_out_required, is_announcement, status, created_by, management_role_id)
                 VALUES (:title, :description, :event_date, :end_date, :start_time, :end_time, :venue, :meeting_url, :banner_image_path, :required, :suspends_classes, :check_in_start, :check_in_end, :checkout_required, :is_announcement, "scheduled", :created_by, :management_role_id)';
            $statement = database_query($pdo, $statement_sql, ['title' => $title, 'description' => $description, 'event_date' => $eventDate, 'end_date' => $endDate, 'start_time' => $startTime, 'end_time' => $endTime, 'venue' => $venue, 'meeting_url' => $meetingUrl, 'required' => isset($data['attendance_required']) ? 1 : 0, 'suspends_classes' => isset($data['suspends_classes']) ? 1 : 0, 'banner_image_path' => $bannerImagePath, 'check_in_start' => $checkInStart, 'check_in_end' => $checkInEnd, 'checkout_required' => isset($data['check_out_required']) ? 1 : 0, 'is_announcement' => !empty($data['is_announcement']) ? 1 : 0, 'created_by' => $actorId, 'management_role_id' => $managementRole]);
            $eventId = (int) mysqli_insert_id($pdo);
            $this->saveScanners($eventId, $data, $actorId, $scannerCredentials);
            // Insert into event_images table
            if (!empty($uploadedImages)) {
                $imgInsert_sql = 'INSERT INTO event_images (event_id, image_path, display_order) VALUES (:event_id, :path, :order)';
                foreach ($uploadedImages as $idx => $imgPath) {
                    $imgInsert = database_query($pdo, $imgInsert_sql, ['event_id' => $eventId, 'path' => $imgPath, 'order' => $idx]);
                }
            }
            (new EventAudience($this->database))->save($pdo, $eventId, $targets, isset($data['attendance_required']), false);
            (new Audit($this->database))->log($actorId, 'create_event', 'event', $eventId, $title);
            (new Notification($this->database))->afterActivity('event', $eventId);
            if ($ownsTransaction) {
                transaction_commit($pdo);
            }
            return $eventId;
        } catch (Throwable $exception) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            foreach ($uploadedImages as $img) {
                (new Upload($this->database))->removeManaged($img);
            }
            throw $exception;
        }
    }
    public function update(int $eventId, array $data, int $actorId, ?array $bannerImage = null, ?array $eventImages = null, ?array &$scannerCredentials = null): void
    {
        $existing = (new EventAccess($this->database))->requireManage($eventId, $actorId);
        if (!in_array($existing['status'], ['draft', 'scheduled'], true)) {
            throw new DomainException('Events with active or finalized attendance cannot be edited. Cancel the event to preserve its history.');
        }
        $this->validateManagementSettings($data, $actorId);
        if (!in_array('manage_academic_calendar', auth_permissions_for_user($this->database, $actorId), true) && $existing['suspends_classes']) {
            $data['suspends_classes'] = '1';
        }
        if ($eventId < 1) {
            throw new DomainException('Select a valid event.');
        }
        $pdo = database_open($this->database);
        $currentStatement_sql = 'SELECT id, status, banner_image_path FROM events WHERE id = :id';
        $currentStatement = database_query($pdo, $currentStatement_sql, ['id' => $eventId]);
        $current = mysqli_fetch_assoc($currentStatement) ?? false;
        if (!$current) {
            throw new DomainException('The event could not be found.');
        }
        if ($current['status'] === 'cancelled') {
            throw new DomainException('Cancelled events cannot be edited.');
        }
        $targets = (new EventAudience($this->database))->normalize($data);
        $title = normalize_title_case($data['title'] ?? '');
        $description = trim((string) ($data['description'] ?? ''));
        $meetingUrl = event_meeting_url($data['meeting_url'] ?? '');
        $eventDate = (string) ($data['event_date'] ?? '');
        $endDate = trim((string) ($data['end_date'] ?? '')) ?: null;
        $startTime = normalize_time($data['start_time'] ?? '');
        $endTime = normalize_time($data['end_time'] ?? '');
        $checkInStart = normalize_time($data['check_in_start'] ?? '', true);
        $checkInEnd = normalize_time($data['check_in_end'] ?? '', true);
        $venue = normalize_title_case($data['venue'] ?? '');
        $dateValue = date_create_immutable_from_format('!Y-m-d', $eventDate);
        $endDateValue = $endDate === null ? null : date_create_immutable_from_format('!Y-m-d', $endDate);
        if ($title === '' || $venue === '') {
            throw new DomainException('Enter an event title and venue.');
        }
        if (mb_strlen($title) > 180 || mb_strlen($venue) > 180 || mb_strlen($description) > 2000) {
            throw new DomainException('One or more event details are too long.');
        }
        if (!$dateValue || $dateValue->format('Y-m-d') !== $eventDate) {
            throw new DomainException('Select a valid event date and time range.');
        }
        if ($endDate !== null && (!$endDateValue || $endDateValue->format('Y-m-d') !== $endDate || $endDate < $eventDate)) {
            throw new DomainException('The optional end date must be on or after the start date.');
        }
        if (($endDate === null || $endDate === $eventDate) && $endTime <= $startTime) {
            throw new DomainException('Select a valid event time range.');
        }
        if (($checkInStart === null) !== ($checkInEnd === null) || $checkInStart !== null && $checkInEnd <= $checkInStart) {
            throw new DomainException('Select both check-in times and make sure closing is after opening.');
        }
        $uploadedImages = [];
        if ($eventImages && !empty($eventImages['name'])) {
            $uploadedImages = (new Upload($this->database))->storeMultipleImages($eventImages, 'event_banner');
        } elseif ($bannerImage && !empty($bannerImage['name'])) {
            $single = (new Upload($this->database))->storeImage($bannerImage, 'event_banner');
            if ($single) {
                $uploadedImages[] = $single;
            }
        }
        $bannerPath = !empty($uploadedImages) ? $uploadedImages[0] : $current['banner_image_path'];
        $ownsTransaction = !transaction_active($pdo);
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            $locked_sql = 'SELECT status FROM events WHERE id=? FOR UPDATE';
            $locked = database_query($pdo, $locked_sql, [$eventId]);
            if (!in_array(mysqli_fetch_column($locked, 0), ['draft', 'scheduled'], true)) {
                throw new DomainException('Attendance has started for this event. Refresh to view its protected history.');
            }
            database_query($pdo, 'UPDATE events SET title = :title, description = :description, event_date = :event_date, end_date = :end_date,
                    start_time = :start_time, end_time = :end_time, venue = :venue,
                    meeting_url = CASE WHEN :set_meeting_url THEN :meeting_url ELSE meeting_url END,
                    banner_image_path = :banner_image_path, attendance_required = :required, suspends_classes = :suspends_classes,
                    check_in_start = :check_in_start, check_in_end = :check_in_end,
                    check_out_required = :checkout_required, is_announcement = :is_announcement WHERE id = :id', ['title' => $title, 'description' => $description, 'event_date' => $eventDate, 'end_date' => $endDate, 'start_time' => $startTime, 'end_time' => $endTime, 'venue' => $venue, 'meeting_url' => $meetingUrl, 'set_meeting_url' => (int) array_key_exists('meeting_url', $data), 'banner_image_path' => $bannerPath, 'required' => isset($data['attendance_required']) ? 1 : 0, 'suspends_classes' => isset($data['suspends_classes']) ? 1 : 0, 'check_in_start' => $checkInStart, 'check_in_end' => $checkInEnd, 'checkout_required' => isset($data['check_out_required']) ? 1 : 0, 'is_announcement' => !empty($data['is_announcement']) ? 1 : 0, 'id' => $eventId]);
            $this->saveScanners($eventId, $data, $actorId, $scannerCredentials);
            if (!empty($uploadedImages)) {
                database_query($pdo, 'DELETE FROM event_images WHERE event_id = :event_id', ['event_id' => $eventId]);
                $imgInsert_sql = 'INSERT INTO event_images (event_id, image_path, display_order) VALUES (:event_id, :path, :order)';
                foreach ($uploadedImages as $idx => $imgPath) {
                    $imgInsert = database_query($pdo, $imgInsert_sql, ['event_id' => $eventId, 'path' => $imgPath, 'order' => $idx]);
                }
            }
            (new EventAudience($this->database))->save($pdo, $eventId, $targets, isset($data['attendance_required']), true);
            (new Audit($this->database))->log($actorId, 'update_event', 'event', $eventId, $title);
            (new Notification($this->database))->afterActivity('event', $eventId);
            if ($ownsTransaction) {
                transaction_commit($pdo);
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            foreach ($uploadedImages as $img) {
                (new Upload($this->database))->removeManaged($img);
            }
            throw $exception;
        }
    }
    public function feed(int $actorId, ?string $filter = null, int $limit = 30, int $offset = 0, string $query = ""): array
    {
        $pdo = database_open($this->database);
        $user_sql = 'SELECT id FROM users WHERE id = :id';
        $user = database_query($pdo, $user_sql, ['id' => $actorId]);
        $currentUser = mysqli_fetch_assoc($user) ?? false;
        if (!$currentUser) {
            return [];
        }
        $isAdmin = (int) (auth_user($this->database)['id'] ?? 0) === $actorId && auth_can($this->database, 'manage_events');
        $where = [];
        $params = [];
        $where[] = (new EventAccess($this->database))->visibleCondition($actorId);
        if (!$isAdmin) {
            $where[] = 'events.status != "cancelled"';
        }
        if ($query !== '') {
            $where[] = '(events.title LIKE :feed_title OR events.description LIKE :feed_description OR events.venue LIKE :feed_venue)';
            $term = '%' . mb_substr($query, 0, 100) . '%';
            $params += ['feed_title' => $term, 'feed_description' => $term, 'feed_venue' => $term];
        }
        if (in_array($filter, ['active', 'inactive', 'announcements'], true)) {
            $where[] = $this->categoryCondition($filter);
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $sql = "SELECT events.*,\r\n                       users.first_name poster_first_name, users.last_name poster_last_name,\r\n                       users.profile_image_path poster_avatar, users.school_id poster_school_id,\r\n                       (SELECT roles.name FROM user_roles JOIN roles ON roles.id = user_roles.role_id WHERE user_roles.user_id = users.id ORDER BY roles.id ASC LIMIT 1) poster_role,\r\n                       (SELECT target_type FROM event_target_groups WHERE event_id=events.id ORDER BY id LIMIT 1) target_type,\r\n                       (SELECT target_id FROM event_target_groups WHERE event_id=events.id ORDER BY id LIMIT 1) target_id,\r\n                       (SELECT COUNT(*) FROM event_participants WHERE event_participants.event_id = events.id) participant_count,\r\n                       (SELECT COUNT(*) FROM event_attendance WHERE event_attendance.event_id = events.id AND event_attendance.status = 'Attended') attended_count,\r\n                       (SELECT status FROM event_attendance WHERE event_attendance.event_id = events.id AND event_attendance.user_id = :my_user_id LIMIT 1) my_attendance_status\r\n                FROM events\r\n                JOIN users ON users.id = events.created_by\r\n                {$whereSql}\r\n                ORDER BY events.event_date DESC, events.created_at DESC\r\n                LIMIT " . max(1, min(1000, $limit)) . " OFFSET " . max(0, $offset);
        $params['my_user_id'] = $actorId;
        $statement_sql = $sql;
        $statement = database_query($pdo, $statement_sql, $params);
        $events = mysqli_fetch_all($statement, MYSQLI_ASSOC);
        if (!$events) {
            return [];
        }
        $eventIds = array_column($events, 'id');
        $targetsByEvent = (new EventAudience($this->database))->targetsByEventIds($eventIds);
        $inPlaceholders = implode(',', array_fill(0, count($eventIds), '?'));
        $imagesStmt_sql = "SELECT event_id, image_path, display_order FROM event_images WHERE event_id IN ({$inPlaceholders}) ORDER BY display_order ASC, id ASC";
        $imagesStmt = database_query($pdo, $imagesStmt_sql, $eventIds);
        $allImages = mysqli_fetch_all($imagesStmt, MYSQLI_ASSOC);
        $imagesByEvent = [];
        foreach ($allImages as $img) {
            $imagesByEvent[$img['event_id']][] = $img['image_path'];
        }
        return array_map(fn(array $event): array => $this->formatFeedEvent($imagesByEvent, $targetsByEvent, $isAdmin, $actorId, $event), $events);
    }
    public function categoryCondition(string $category): string
    {
        $inactive = '(COALESCE(events.end_date,events.event_date)<CURRENT_DATE OR events.status IN ("closed","cancelled"))';
        return match ($category) {
            'active' => 'events.is_announcement=0 AND NOT ' . $inactive,
            'inactive' => 'events.is_announcement=0 AND ' . $inactive,
            'announcements' => 'events.is_announcement=1',
            default => '1=1',
        };
    }
    public function categorized(int $actorId): array
    {
        $all = $this->feed($actorId, null, 100);
        $sections = ['announcements' => [], 'active' => [], 'inactive' => []];
        foreach ($all as $item) {
            $cat = $item['category'] ?? 'active';
            if (isset($sections[$cat])) {
                $sections[$cat][] = $item;
            } else {
                $sections['active'][] = $item;
            }
        }
        return $sections;
    }
    public function activeForDevice(int $deviceId, string $date, string $time, bool $historical = false): ?array
    {
        $statement_sql = 'SELECT events.id, events.title, events.event_date, events.end_date, events.start_time, events.end_time,
                    events.check_in_start, events.check_in_end, events.check_out_required
             FROM event_scanners
             JOIN events ON events.id = event_scanners.event_id
             WHERE event_scanners.device_id = :device
               AND events.attendance_required = 1
               AND (events.status IN ("scheduled", "open") OR (:historical_status=1 AND events.status="closed"))
               AND :event_date BETWEEN events.event_date AND COALESCE(events.end_date, events.event_date)
               AND :scan_time_start >= COALESCE(events.check_in_start, events.start_time)
               AND :scan_time_end <= GREATEST(COALESCE(events.check_in_end, events.end_time),events.end_time)
             ORDER BY events.start_time LIMIT 2';
        $statement = database_query(database_open($this->database), $statement_sql, ['device' => $deviceId, 'event_date' => $date, 'scan_time_start' => $time, 'scan_time_end' => $time, 'historical_status'=>(int)$historical]);
        $events = mysqli_fetch_all($statement, MYSQLI_ASSOC);
        if (count($events) > 1) {
            throw new DomainException('This scanner is assigned to overlapping events. Correct the event schedule before scanning.');
        }
        return $events[0] ?? null;
    }
    public function recordRfidScan(int $eventId, string $uid, ?int $actorId = null, ?string $capturedAt = null): array
    {
        if ($actorId !== null) {
            (new EventAccess($this->database))->requireManage($eventId, $actorId);
        }
        $user = (new Rfid($this->database))->userForUid($uid, $capturedAt);
        $this->recordArrival($eventId, (int) $user['id'], 'rfid', $actorId, 'auto', $capturedAt);
        return $user;
    }
    public function recordManual(int $eventId, int $userId, string $status, int $actorId, string $reason): void
    {
        (new EventAccess($this->database))->requireManage($eventId, $actorId);
        if (!in_array($status, EVENT_ATTENDANCE_STATUSES, true)) {
            throw new DomainException('Invalid event attendance status.');
        }
        if (trim($reason) === '') {
            throw new DomainException('A correction reason is required.');
        }
        $pdo = database_open($this->database);
        $participant_sql = 'SELECT id FROM event_participants WHERE event_id = :event AND user_id = :user';
        $participant = database_query($pdo, $participant_sql, ['event' => $eventId, 'user' => $userId]);
        if (!mysqli_fetch_column($participant, 0)) {
            throw new DomainException('The selected user is not an event participant.');
        }
        $checkIn = in_array($status, ['Attended', 'Late', 'Incomplete'], true) ? date('Y-m-d H:i:s') : null;
        database_query($pdo, 'INSERT INTO event_attendance (event_id, user_id, check_in_at, status, source, recorded_by, notes)
             VALUES (:event, :user, :check_in, :status, "manual", :actor, :reason)
             ON DUPLICATE KEY UPDATE check_in_at = COALESCE(check_in_at, VALUES(check_in_at)), status = VALUES(status),
                                     source = "manual", recorded_by = VALUES(recorded_by), notes = VALUES(notes)', ['event' => $eventId, 'user' => $userId, 'check_in' => $checkIn, 'status' => $status, 'actor' => $actorId, 'reason' => trim($reason)]);
        (new Audit($this->database))->log($actorId, 'correct_event_attendance', 'event', $eventId, "User {$userId}: {$status}; {$reason}");
    }
    private function finalizeAttendance(int $eventId, ?int $actorId, bool $markIncomplete = true): array
    {
        $pdo = database_open($this->database);
        $incomplete = 0;
        if ($markIncomplete) {
            database_query($pdo, 'UPDATE event_attendance a JOIN events e ON e.id=a.event_id
                SET a.status="Incomplete" WHERE a.event_id=? AND e.check_out_required=1
                AND a.status IN ("Attended","Late") AND a.check_in_at IS NOT NULL AND a.check_out_at IS NULL', [$eventId]);
            $incomplete = mysqli_affected_rows($pdo);
        }
        database_query($pdo, 'INSERT INTO event_attendance(event_id,user_id,status,source,recorded_by,notes)
            SELECT p.event_id,p.user_id,"Absent","system",?,"Missing when required event attendance finalized"
            FROM event_participants p JOIN events e ON e.id=p.event_id
            LEFT JOIN event_attendance a ON a.event_id=p.event_id AND a.user_id=p.user_id
            WHERE p.event_id=? AND p.is_required=1 AND e.attendance_required=1 AND e.is_announcement=0 AND a.id IS NULL', [$actorId,$eventId]);
        return ['absences_created'=>mysqli_affected_rows($pdo),'incomplete_marked'=>$incomplete];
    }
    public function automaticCandidates(DateTimeImmutable $now): array
    {
        $now = $now->setTimezone(new DateTimeZone((require BASE_PATH . '/config/app.php')['timezone']));
        $q = database_query(database_open($this->database), 'SELECT e.id FROM events e
            WHERE e.attendance_required=1 AND e.is_announcement=0
            AND CONCAT(COALESCE(e.end_date,e.event_date)," ",e.end_time)<=?
            AND (e.status IN ("scheduled","open") OR (e.status="closed" AND EXISTS(
                SELECT 1 FROM event_participants p LEFT JOIN event_attendance a ON a.event_id=p.event_id AND a.user_id=p.user_id
                WHERE p.event_id=e.id AND p.is_required=1 AND a.id IS NULL)))
            ORDER BY COALESCE(e.end_date,e.event_date),e.end_time,e.id', [$now->format('Y-m-d H:i:s')]);
        return array_map('intval',array_column(mysqli_fetch_all($q,MYSQLI_ASSOC),'id'));
    }
    public function finalizeAutomatically(int $eventId, DateTimeImmutable $now): ?array
    {
        $pdo = database_open($this->database);
        if (transaction_active($pdo)) { throw new LogicException('Automatic event finalization must own its transaction.'); }
        $now = $now->setTimezone(new DateTimeZone((require BASE_PATH . '/config/app.php')['timezone']));
        transaction_begin($pdo);
        try {
            $event = mysqli_fetch_assoc(database_query($pdo,'SELECT * FROM events WHERE id=? FOR UPDATE',[$eventId]));
            if (!$event || !$event['attendance_required'] || $event['is_announcement']
                || !in_array($event['status'],['scheduled','open','closed'],true)
                || (($event['end_date'] ?: $event['event_date']) . ' ' . $event['end_time']) > $now->format('Y-m-d H:i:s')) {
                transaction_commit($pdo); return null;
            }
            // Reconcile missing rows in already-closed history without changing approved corrections.
            $result = $this->finalizeAttendance($eventId,null,$event['status']!=='closed');
            if ($event['status']==='closed' && !$result['absences_created']) {
                transaction_commit($pdo); return null;
            }
            database_query($pdo,'UPDATE events SET status="closed" WHERE id=?',[$eventId]);
            (new Audit($this->database))->log(null,'auto_finalize_event','event',$eventId,
                'Scheduled event end: ' . $result['absences_created'] . ' required absences; ' . $result['incomplete_marked'] . ' missing checkouts.');
            transaction_commit($pdo);
            return $result;
        } catch (Throwable $error) {
            if (transaction_active($pdo)) { transaction_rollback($pdo); }
            throw $error;
        }
    }
    public function setStatus(int $eventId, string $status, int $actorId): void
    {
        (new EventAccess($this->database))->requireManage($eventId, $actorId);
        if (!in_array($status, ['scheduled', 'open', 'closed', 'cancelled'], true)) {
            throw new DomainException('Invalid event status.');
        }
        $pdo = database_open($this->database);
        $ownsTransaction = !transaction_active($pdo);
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            database_query($pdo, 'SELECT id FROM events WHERE id=? FOR UPDATE', [$eventId]);
            if ($status === 'closed') {
                $this->finalizeAttendance($eventId,$actorId);
            }
            $statement_sql = 'UPDATE events SET status = :status WHERE id = :id';
            $statement = database_query($pdo, $statement_sql, ['status' => $status, 'id' => $eventId]);
            if (mysqli_affected_rows($pdo) === 0) {
                throw new DomainException('Event not found or status unchanged.');
            }
            (new Audit($this->database))->log($actorId, 'set_event_status', 'event', $eventId, $status);
            (new Notification($this->database))->afterActivity('event', $eventId);
            if ($ownsTransaction) {
                transaction_commit($pdo);
            }
        } catch (Throwable $e) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $e;
        }
    }
    public function delete(int $eventId, int $actorId, bool $removeImage = true): array
    {
        (new EventAccess($this->database))->requireManage($eventId, $actorId);
        $pdo = database_open($this->database);
        $statement_sql = 'SELECT id, title, status, banner_image_path FROM events WHERE id = :id';
        $statement = database_query($pdo, $statement_sql, ['id' => $eventId]);
        $event = mysqli_fetch_assoc($statement) ?? false;
        if (!$event) {
            throw new DomainException('The selected event could not be found.');
        }
        (new DeletionConflict($this->database))->assertClear('event', $eventId);
        if (!in_array($event['status'], ['draft', 'scheduled', 'cancelled'], true)) {
            throw new DomainException('Events with open or finalized attendance cannot be deleted. Cancel the event to preserve its history.');
        }
        try {
            database_query($pdo, 'DELETE FROM events WHERE id = :id', ['id' => $eventId]);
        } catch (mysqli_sql_exception $exception) {
            if ((int) ($exception->getCode() ?? 0) === 1451) {
                (new DeletionConflict($this->database))->assertClear('event', $eventId);
                throw new DomainException('This event gained protected history while deletion was in progress. Refresh and try again.');
            }
            throw $exception;
        }
        (new Audit($this->database))->log($actorId, 'delete_event', 'event', $eventId, (string) $event['title']);
        (new Notification($this->database))->afterActivity('event', $eventId);
        if ($removeImage) {
            (new Upload($this->database))->removeManaged($event['banner_image_path'] ?? null);
        }
        return ['id' => $eventId, 'label' => $event['title']];
    }
    private function assertOpen(int $eventId, bool $openScheduled = false): void
    {
        $statement_sql = 'SELECT status FROM events WHERE id = :id FOR UPDATE';
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $eventId]);
        $status = mysqli_fetch_column($statement, 0);
        if ($status === 'scheduled' && $openScheduled) {
            database_query(database_open($this->database), 'UPDATE events SET status = "open" WHERE id = :id', ['id' => $eventId]);
            return;
        }
        if ($status !== 'open') {
            throw new DomainException('Open event attendance before recording scans.');
        }
    }
    private function validateManagementSettings(array $data, int $actorId): void
    {
        $permissions = auth_permissions_for_user($this->database, $actorId);
        if (isset($data['suspends_classes']) && !in_array('manage_academic_calendar', $permissions, true)) {
            throw new DomainException('Class suspension requires Manage Academic Calendar permission.');
        }
        if ((trim((string) ($data['new_scanner_device_code'] ?? '')) !== '' || trim((string) ($data['new_scanner_name'] ?? '')) !== '') && !in_array('manage_rooms', $permissions, true)) {
            throw new DomainException('Creating a scanner requires Manage Rooms permission.');
        }
    }
    /** Both scanners and the school-ID fallback write the same server-timed, locked observation. */
    public function recordArrival(int $eventId, int $userId, string $source, ?int $actorId, string $action = 'auto', ?string $capturedAt = null): array
    {
        if ($actorId !== null) {
            (new EventAccess($this->database))->requireManage($eventId, $actorId);
        }
        if (!in_array($source, ['rfid', 'manual'], true) || !in_array($action, ['auto', 'check_in', 'check_out'], true)) {
            throw new DomainException('Select a valid attendance action.');
        }
        $pdo = database_open($this->database);
        $ownsTransaction = !transaction_active($pdo);
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            $q_sql = 'SELECT * FROM events WHERE id=? FOR UPDATE';
            $q = database_query($pdo, $q_sql, [$eventId]);
            $event = mysqli_fetch_assoc($q) ?? false;
            if (!$event || !in_array($event['status'], ['scheduled', 'open'], true) || !$event['attendance_required']) {
                throw new DomainException('This event is not accepting attendance.');
            }
            $now = $capturedAt ?? (string) mysqli_fetch_column(mysqli_query($pdo, 'SELECT NOW()'), 0);
            $date = substr($now, 0, 10);
            $time = substr($now, 11);
            if ($date < $event['event_date'] || $date > ($event['end_date'] ?: $event['event_date'])) {
                throw new DomainException('Attendance is available only on the event dates.');
            }
            $q_sql = 'SELECT u.id,u.school_id,u.first_name,u.middle_name,u.last_name,u.profile_image_path FROM event_participants p JOIN users u ON u.id=p.user_id WHERE p.event_id=? AND p.user_id=? AND u.status="active"';
            $q = database_query($pdo, $q_sql, [$eventId, $userId]);
            $person = mysqli_fetch_assoc($q) ?? false;
            if (!$person) {
                throw new DomainException('This ID is not an eligible active event participant.');
            }
            $q_sql = 'SELECT * FROM event_attendance WHERE event_id=? AND user_id=? FOR UPDATE';
            $q = database_query($pdo, $q_sql, [$eventId, $userId]);
            $row = mysqli_fetch_assoc($q) ?? false;
            $sameDay = $row && substr((string) $row['check_in_at'], 0, 10) === $date;
            $selected = $action === 'auto' ? $sameDay ? 'check_out' : 'check_in' : $action;
            if ($sameDay && $row['check_out_at'] && substr($row['check_out_at'], 0, 10) === $date) {
                throw new DomainException('Attendance is already complete for this participant today.');
            }
            if ($selected === 'check_out') {
                if (!$sameDay) {
                    throw new DomainException('Record a check-in for today before checking out.');
                }
                if (!$event['check_out_required']) {
                    throw new DomainException('Check-out is not required for this event.');
                }
                if (strtotime($now) - strtotime($row['check_in_at']) < 30) {
                    throw new DomainException('Check-in was just recorded. Wait before checking out to avoid a duplicate scan.');
                }
                if ($time > max($event['end_time'], $event['check_in_end'] ?: $event['end_time'])) {
                    throw new DomainException('The event attendance window has ended.');
                }
                database_query($pdo, 'UPDATE event_attendance SET check_out_at=?,status="Attended",source=?,recorded_by=? WHERE id=?', [$now, $source, $actorId, $row['id']]);
            } else {
                if ($sameDay) {
                    throw new DomainException('This participant is already checked in today.');
                }
                if ($time < ($event['check_in_start'] ?: $event['start_time']) || $time > ($event['check_in_end'] ?: $event['end_time'])) {
                    throw new DomainException('The check-in window is not open.');
                }
                database_query($pdo, 'INSERT INTO event_attendance(event_id,user_id,check_in_at,status,source,recorded_by) VALUES(?,?,?,"Attended",?,?) ON DUPLICATE KEY UPDATE check_in_at=VALUES(check_in_at),check_out_at=NULL,status="Attended",source=VALUES(source),recorded_by=VALUES(recorded_by)', [$eventId, $userId, $now, $source, $actorId]);
            }
            if ($event['status'] === 'scheduled') {
                database_query($pdo, 'UPDATE events SET status="open" WHERE id=?', [$eventId]);
            }
            if ($actorId !== null) {
                (new Audit($this->database))->log($actorId, 'event_' . $selected, 'event', $eventId, 'Manual ID entry for user ' . $userId);
            }
            $q_sql = 'SELECT id FROM event_activity_logs WHERE event_id=? AND user_id=? AND action=? AND occurred_at=? ORDER BY id DESC LIMIT 1';
            $q = database_query($pdo, $q_sql, [$eventId, $userId, $selected, $now]);
            $activityId = (int) mysqli_fetch_column($q, 0);
            if ($ownsTransaction) {
                transaction_commit($pdo);
            }
            return ['id' => $activityId, 'person' => $person, 'action' => $selected, 'occurred_at' => $now];
        } catch (Throwable $e) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $e;
        }
    }
    private function saveScanners(int $eventId, array $data, int $actorId, ?array &$scannerCredentials): void
    {
        $pdo = database_open($this->database);
        $scannerIds = array_values(array_unique(array_filter(array_map('intval', (array) ($data['scanner_ids'] ?? [])))));
        $newCode = trim((string) ($data['new_scanner_device_code'] ?? ''));
        $newName = trim((string) ($data['new_scanner_name'] ?? ''));
        if ($newCode !== '' || $newName !== '') {
            $created = (new Room($this->database))->createDevice(['device_code' => $newCode, 'name' => $newName, 'room_id' => (int) ($data['new_scanner_room_id'] ?? 0)], $actorId);
            $scannerIds[] = (int) $created['device']['id'];
            $scannerCredentials = $created;
        }
        if (!isset($data['attendance_required'])) {
            $scannerIds = [];
        }
        database_query($pdo, 'DELETE FROM event_scanners WHERE event_id = :event', ['event' => $eventId]);
        if (!$scannerIds) {
            return;
        }
        $check_sql = 'SELECT id FROM devices WHERE id = :id AND status = "active"';
        $insert_sql = 'INSERT INTO event_scanners (event_id, device_id) VALUES (:event, :device)';
        $conflict_sql = 'SELECT existing.title
             FROM event_scanners assigned
             JOIN events existing ON existing.id = assigned.event_id
             JOIN events current_event ON current_event.id = :current_event
             WHERE assigned.device_id = :device AND existing.id <> :other_event
               AND existing.status <> "cancelled"
               AND current_event.event_date <= COALESCE(existing.end_date, existing.event_date)
               AND existing.event_date <= COALESCE(current_event.end_date, current_event.event_date)
               AND (existing.event_date <> COALESCE(existing.end_date, existing.event_date)
                    OR current_event.event_date <> COALESCE(current_event.end_date, current_event.event_date)
                    OR (current_event.start_time < existing.end_time AND current_event.end_time > existing.start_time))
             LIMIT 1';
        foreach ($scannerIds as $deviceId) {
            $check = database_query($pdo, $check_sql, ['id' => $deviceId]);
            if (!mysqli_fetch_column($check, 0)) {
                throw new DomainException('Select only active scanners for event attendance.');
            }
            $conflict = database_query($pdo, $conflict_sql, ['current_event' => $eventId, 'device' => $deviceId, 'other_event' => $eventId]);
            $conflictingTitle = mysqli_fetch_column($conflict, 0);
            if ($conflictingTitle) {
                throw new DomainException("That scanner is already assigned to the overlapping event “{$conflictingTitle}”. Choose another scanner or adjust the schedule.");
            }
            $insert = database_query($pdo, $insert_sql, ['event' => $eventId, 'device' => $deviceId]);
        }
    }
    private function formatFeedEvent($imagesByEvent, $targetsByEvent, $isAdmin, $actorId, array $event): array
    {
        $images = $imagesByEvent[$event['id']] ?? [];
        if (empty($images) && !empty($event['banner_image_path'])) {
            $images[] = $event['banner_image_path'];
        }
        $audienceLabel = match ($event['target_type'] ?? 'everyone') {
            'everyone' => 'University-wide',
            'all_students' => 'All Students',
            'all_teachers' => 'All Faculty & Teachers',
            'all_staff' => 'Campus Staff',
            'section' => 'Selected section',
            default => 'Campus Community',
        };
        $targetLabels = array_column($targetsByEvent[(int) $event['id']] ?? [], 'label');
        if ($targetLabels) {
            $audienceLabel = implode(', ', array_slice($targetLabels, 0, 3)) . (count($targetLabels) > 3 ? ' +' . (count($targetLabels) - 3) . ' more' : '');
        }
        $today = date('Y-m-d');
        $isAnnouncement = !empty($event['is_announcement']);
        $eventDateStr = $event['event_date'];
        $endDateStr = !empty($event['end_date']) ? $event['end_date'] : $eventDateStr;
        // Inactive events: Past events or closed
        $isInactive = !$isAnnouncement && ($endDateStr < $today || in_array($event['status'], ['closed', 'cancelled'], true));
        // Active events: Happens on current date or scheduled
        $isActive = !$isAnnouncement && !$isInactive;
        $category = $isAnnouncement ? 'announcements' : ($isActive ? 'active' : 'inactive');
        $createdAt = new DateTimeImmutable($event['created_at']);
        $eventDate = new DateTimeImmutable($event['event_date']);
        $endDate = !empty($event['end_date']) ? new DateTimeImmutable($event['end_date']) : null;
        return ['id' => (int) $event['id'], 'title' => $event['title'], 'description' => $event['description'] ?? '', 'event_date' => $event['event_date'], 'end_date' => $event['end_date'] ?? null, 'start_time' => $event['start_time'], 'end_time' => $event['end_time'], 'check_in_start' => $event['check_in_start'] ?? null, 'check_in_end' => $event['check_in_end'] ?? null, 'venue' => $event['venue'], 'status' => $event['status'], 'attendance_required' => (bool) $event['attendance_required'], 'suspends_classes' => (bool) ($event['suspends_classes'] ?? false), 'check_out_required' => (bool) $event['check_out_required'], 'is_announcement' => $isAnnouncement, 'category' => $category, 'audience_type' => $event['target_type'] ?? 'everyone', 'target_id' => $event['target_id'] ?? null, 'audience_label' => $audienceLabel, 'targets' => $targetsByEvent[(int) $event['id']] ?? [], 'participant_count' => (int) $event['participant_count'], 'attended_count' => (int) $event['attended_count'], 'my_attendance_status' => $event['my_attendance_status'] ?? null, 'images' => $images, 'image_count' => count($images), 'banner_image_path' => $event['banner_image_path'] ?? $images[0] ?? null, 'poster' => ['id' => (int) $event['created_by'], 'name' => trim($event['poster_first_name'] . ' ' . $event['poster_last_name']), 'avatar' => $event['poster_avatar'] ?: '/assets/images/default-avatar.svg', 'role' => $event['poster_role'] ?: 'Campus Organizer', 'school_id' => $event['poster_school_id']], 'formatted_date' => $endDate && $endDate->format('Y-m-d') !== $eventDate->format('Y-m-d') ? $eventDate->format('M j') . ' – ' . $endDate->format('M j, Y') : $eventDate->format('F j, Y'), 'formatted_time' => format_time($event['start_time']) . ' – ' . format_time($event['end_time']), 'formatted_created_at' => $createdAt->format('M j, Y \a\t g:i A'), 'can_manage' => (new EventAccess($this->database))->canManage($event, $actorId)];
    }
}
