<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.recollection-roster.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.user-preference.php';
require_once __DIR__ . '/class.event-access.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.web-push-protocol.php';
require_once __DIR__ . '/class.web-push.php';
final class Notification
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    private function rows(string $sql, array $args = []): array
    {
        $q_sql = $sql;
        $q = database_query(database_open($this->database), $q_sql, $args);
        return mysqli_fetch_all($q, MYSQLI_ASSOC);
    }
    public function enabled(): bool
    {
        static $enabled;
        if ($enabled !== null) {
            return $enabled;
        }
        try {
            return $enabled = (bool) $this->rows('SELECT id FROM notification_settings WHERE id=1');
        } catch (mysqli_sql_exception $e) {
            if ($e->getSqlState() === '42S02') {
                return $enabled = false;
            }
            throw $e;
        }
    }
    /** Every mutation and its outbox entry commit together; duplicate producers are harmless. */
    public function put(int $user, string $key, string $signature, string $kind, string $title, string $body, string $type, int $target, ?string $expires = null): void
    {
        $pdo = database_open($this->database);
        $owns = !transaction_active($pdo);
        if ($owns) {
            transaction_begin($pdo);
        }
        try {
            $q_sql = 'INSERT INTO notifications (user_id,event_key,fingerprint,kind,title,body,target_type,target_id,expires_at) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)';
            $fingerprint = hash('sha256', $signature);
            $q = database_query($pdo, $q_sql, [$user, $key, $fingerprint, $kind, $title, $body, $type, $target, $expires]);
            $inserted = mysqli_affected_rows($pdo) === 1;
            // A no-op duplicate insert may report zero as its insert ID. The
            // unique recipient/event key identifies the notification on every path.
            $row = $this->rows('SELECT * FROM notifications WHERE user_id=? AND event_key=? FOR UPDATE', [$user, $key])[0];
            $id = (int) $row['id'];
            if (!$inserted && $row['fingerprint'] !== $fingerprint) {
                database_query($pdo, 'UPDATE notifications SET fingerprint=?,revision=revision+1,kind=?,title=?,body=?,expires_at=?,read_at=NULL,updated_at=NOW() WHERE id=?', [$fingerprint, $kind, $title, $body, $expires, $id]);
                $row['revision']++;
                $inserted = true;
            } elseif (!$inserted && ($row['body'] !== $body || $row['title'] !== $title)) {
                // Recalculate historical late counts after corrections without resending warnings.
                database_query($pdo, 'UPDATE notifications SET title=?,body=? WHERE id=?', [$title, $body, $id]);
            }
            if ($inserted) {
                database_query($pdo, 'INSERT IGNORE INTO notification_outbox (notification_id,revision,device_id) SELECT ?,?,id FROM notification_devices WHERE user_id=? AND active=1 AND updated_at>DATE_SUB(NOW(),INTERVAL 30 DAY)', [$id, $row['revision'], $user]);
            }
            if ($owns) {
                transaction_commit($pdo);
            }
        } catch (Throwable $e) {
            if ($owns && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $e;
        }
    }
    public function ordinal(int $n): string
    {
        return $n . (in_array($n % 100, [11, 12, 13], true) ? 'th' : match ($n % 10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        });
    }
    public function attendance(int $offering, ?int $user = null): void
    {
        if (!$this->enabled()) {
            return;
        }
        $args = [$offering];
        $where = '';
        if ($user !== null) {
            $where = ' AND a.student_id=?';
            $args[] = $user;
        }
        $rows = $this->rows('SELECT a.*,c.course_code,o.component_type FROM attendance_records a JOIN class_offerings o ON o.id=a.class_offering_id JOIN courses c ON c.id=o.course_id JOIN users u ON u.id=a.student_id WHERE a.class_offering_id=? AND u.status="active" AND a.updated_at >= (SELECT enabled_at FROM notification_settings WHERE id=1)' . $where, $args);
        foreach ($rows as $a) {
            $key = 'attendance:' . $a['id'];
            $existing = $this->rows('SELECT id FROM notifications WHERE user_id=? AND event_key=?', [$a['student_id'], $key]);
            if (!in_array($a['status'], ['Late', 'Absent'], true) && !$existing) {
                continue;
            }
            $subject = $a['course_code'] . ' ' . $a['component_type'];
            if ($a['status'] === 'Late') {
                $count = (int) $this->rows('SELECT COUNT(*) total FROM attendance_records WHERE student_id=? AND class_offering_id=? AND status="Late" AND attendance_date<=?', [$a['student_id'], $offering, $a['attendance_date']])[0]['total'];
                $title = 'Late attendance warning';
                $body = 'Warning: this is your ' . $this->ordinal($count) . " late occurrence in {$subject} ({$a['attendance_date']}).";
            } elseif ($a['status'] === 'Absent') {
                $title = 'Absence recorded';
                $body = "You are marked absent in {$subject} on {$a['attendance_date']}. Open attendance to review the record.";
            } else {
                $title = 'Attendance corrected';
                $body = "Your attendance in {$subject} on {$a['attendance_date']} is now {$a['status']}. This replaces the earlier warning.";
            }
            $this->put((int) $a['student_id'], $key, $a['status'], 'attendance', $title, $body, 'course', $offering);
        }
    }
    /** Called after writes; cron reconciles if generation fails. Never fail an RFID scan for push. */
    public function afterAttendance(int $offering, ?int $user = null): void
    {
        try {
            $this->attendance($offering, $user);
            $this->dispatchAfterResponse();
        } catch (Throwable $e) {
            error_log('Notification generation failed: ' . get_class($e));
        }
    }
    public function afterActivity(string $type, int $id): void
    {
        try {
            if (!$this->enabled() || !in_array($type, ['event', 'recollection'], true)) {
                return;
            }
            $table = $type === 'event' ? 'event_participants' : 'recollection_participants';
            $foreign = $type . '_id';
            $users = $this->rows("SELECT user_id FROM {$table} WHERE {$foreign}=? UNION SELECT user_id FROM notifications WHERE target_type=? AND target_id=?", [$id, $type, $id]);
            foreach ($users as $user) {
                if ($this->rows('SELECT id FROM users WHERE id=? AND status="active"', [$user['user_id']])) {
                    $this->syncUser((int) $user['user_id']);
                }
            }
            $this->dispatchAfterResponse();
        } catch (Throwable $e) {
            error_log('Activity notification generation failed: ' . get_class($e));
        }
    }
    /** Use expanded recipient copies so overlapping To/Cc/groups produce one alert. */
    public function message(int $messageId, ?int $user = null): void
    {
        if (!$this->enabled()) {
            return;
        }
        $args = [$messageId];
        $where = '';
        if ($user !== null) {
            $where = ' AND r.user_id=?';
            $args[] = $user;
        }
        $pdo = database_open($this->database);
        $owns = !transaction_active($pdo);
        if ($owns) {
            transaction_begin($pdo);
        }
        try {
            // Serialize reconciliation against read/trash so a stale cron snapshot cannot revive an alert.
            $rows = $this->rows("SELECT r.user_id,m.subject,CONCAT_WS(' ',s.first_name,s.last_name) sender_name\r\n                FROM messages m JOIN users s ON s.id=m.sender_id JOIN message_recipients r ON r.message_id=m.id\r\n                JOIN users u ON u.id=r.user_id WHERE m.id=? AND u.status='active' AND r.user_id<>m.sender_id\r\n                AND r.read_at IS NULL AND r.deleted_at IS NULL" . $where . ' FOR UPDATE', $args);
            foreach ($rows as $row) {
                $this->put((int) $row['user_id'], 'message:' . $messageId, (string) $messageId, 'message', mb_substr('New message from ' . $row['sender_name'], 0, 180), $row['subject'], 'message', $messageId);
            }
            if ($owns) {
                transaction_commit($pdo);
            }
        } catch (Throwable $error) {
            if ($owns && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function syncUser(int $user): void
    {
        if (!$this->enabled()) {
            return;
        }
        // Reconcile missed sends without notifying messages from before alerts were enabled.
        foreach ($this->rows("SELECT r.message_id FROM message_recipients r JOIN messages m ON m.id=r.message_id\r\n            WHERE r.user_id=? AND r.read_at IS NULL AND r.deleted_at IS NULL\r\n            AND m.created_at >= (SELECT enabled_at FROM notification_settings WHERE id=1)\r\n            AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.user_id=r.user_id AND n.event_key=CONCAT('message:',m.id))\r\n            ORDER BY m.id DESC LIMIT 100", [$user]) as $row) {
            $this->message((int) $row['message_id'], $user);
        }
        foreach ($this->rows('SELECT DISTINCT class_offering_id FROM attendance_records WHERE student_id=? AND updated_at >= (SELECT enabled_at FROM notification_settings WHERE id=1)', [$user]) as $row) {
            $this->attendance((int) $row['class_offering_id'], $user);
        }
        foreach (['event', 'recollection'] as $type) {
            $table = $type === 'event' ? 'events' : 'recollections';
            $participants = $type === 'event' ? 'event_participants' : 'recollection_participants';
            $foreign = $type . '_id';
            $date = $type === 'event' ? 'event_date' : 'date';
            $activeRoster = $type === 'recollection' ? ' AND ' . (new RecollectionRoster($this->database))->activeCondition('p') : '';
            $activities = $this->rows("SELECT a.* FROM {$table} a JOIN {$participants} p ON p.{$foreign}=a.id WHERE p.user_id=? {$activeRoster} AND a.{$date} BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 2 DAY)", [$user]);
            foreach ($activities as $a) {
                if (!in_array($a['status'], ['scheduled', 'open'], true)) {
                    continue;
                }
                $start = $a[$date] . ' ' . $a['start_time'];
                $seconds = strtotime($start) - time();
                if ($seconds <= 0 || $seconds > 86400) {
                    continue;
                }
                // One appropriate reminder after downtime; never send both windows together.
                $window = $seconds <= 3600 ? '1h' : '24h';
                $label = $type === 'event' ? 'Event' : $a['type'];
                $body = "{$a['title']} starts " . date('M j, g:i A', strtotime($start)) . " at {$a['venue']}.";
                if ($a['attendance_required']) {
                    $body .= ' Attendance is required.';
                }
                $scheduleKey = substr(hash('sha256', $start), 0, 12);
                $this->put($user, "{$type}:{$a['id']}:{$scheduleKey}:{$window}", $start . '|' . $a['venue'] . '|' . $a['title'], 'activity', "Upcoming {$label}", $body, $type, (int) $a['id'], $start);
            }
            // Withdraw or correct reminders already issued after cancellation, edits, or removal.
            $prior = $this->rows("SELECT n.*,a.title activity_title,a.status activity_status,a.{$date} activity_date,a.start_time,a.venue,p.user_id participant FROM notifications n LEFT JOIN {$table} a ON a.id=n.target_id LEFT JOIN {$participants} p ON p.{$foreign}=a.id AND p.user_id=n.user_id WHERE n.user_id=? AND n.target_type=? AND n.created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)", [$user, $type]);
            foreach ($prior as $n) {
                $cancelled = !$n['participant'] || !$n['activity_status'] || in_array($n['activity_status'], ['draft', 'cancelled'], true);
                if ($cancelled) {
                    $this->put($user, $n['event_key'], 'withdrawn', 'activity_update', 'Activity reminder withdrawn', 'This activity was cancelled or is no longer assigned to you. Check the campus calendar for current activities.', $type, (int) $n['target_id']);
                } elseif (in_array($n['activity_status'], ['scheduled', 'open'], true)) {
                    $start = $n['activity_date'] . ' ' . $n['start_time'];
                    $signature = $start . '|' . $n['venue'] . '|' . $n['activity_title'];
                    if ($n['fingerprint'] !== hash('sha256', $signature) && strtotime($start) > time()) {
                        $this->put($user, $n['event_key'], $signature, 'activity_update', 'Activity schedule updated', "{$n['activity_title']} is scheduled for " . date('M j, g:i A', strtotime($start)) . " at {$n['venue']}.", $type, (int) $n['target_id'], $start);
                    }
                }
            }
        }
    }
    public function inbox(int $user, int $before = 0, bool $includeMessages = true): array
    {
        if (!$this->enabled()) {
            throw new RuntimeException('Notification database migration is required.');
        }
        $args = [$user];
        $where = '';
        if ($before > 0) {
            $where = ' AND n.id<?';
            $args[] = $before;
        }
        $available = " AND (n.target_type<>'message' OR EXISTS (SELECT 1 FROM message_recipients r WHERE r.message_id=n.target_id AND r.user_id=n.user_id AND r.deleted_at IS NULL))";
        if (!$includeMessages) {
            $available .= " AND n.target_type<>'message' AND n.kind<>'message'";
        }
        $items = $this->rows('SELECT id,revision,kind,title,body,target_type,target_id,read_at,created_at,updated_at FROM notifications n WHERE user_id=?' . $available . $where . ' ORDER BY id DESC LIMIT 100', $args);
        $items = array_values(array_filter($items, fn(array $item): bool => (new UserPreference($this->database))->allowsKind($user, (string) $item['kind'], (string) $item['target_type'])));
        $items = array_slice($items, 0, 50);
        // Presentation metadata is resolved at read time. Do not revise alerts or
        // queue another push just because a banner or sender's name changed.
        $events = [];
        $messages = [];
        $eventIds = array_values(array_unique(array_column(array_filter($items, static fn(array $n): bool => $n['target_type'] === 'event'), 'target_id')));
        if ($eventIds) {
            $marks = implode(',', array_fill(0, count($eventIds), '?'));
            foreach ($this->rows("SELECT e.id,e.title,e.event_date,e.end_date,e.start_time,e.end_time,e.venue,e.status,e.banner_image_path,\r\n                (SELECT image_path FROM event_images i WHERE i.event_id=e.id ORDER BY i.display_order,i.id LIMIT 1) gallery_image,\r\n                (SELECT is_required FROM event_participants p WHERE p.event_id=e.id AND p.user_id=?) required_for_you\r\n                FROM events e WHERE e.id IN ({$marks}) AND " . (new EventAccess($this->database))->visibleCondition($user, 'e'), [$user, ...$eventIds]) as $event) {
                $events[(int) $event['id']] = $event;
            }
        }
        $messageIds = array_values(array_unique(array_column(array_filter($items, static fn(array $n): bool => $n['target_type'] === 'message'), 'target_id')));
        if ($messageIds) {
            $marks = implode(',', array_fill(0, count($messageIds), '?'));
            foreach ($this->rows("SELECT m.id,m.subject,CONCAT_WS(' ',u.first_name,NULLIF(u.middle_name,''),u.last_name) sender_name\r\n                FROM messages m JOIN users u ON u.id=m.sender_id JOIN message_recipients r ON r.message_id=m.id\r\n                WHERE r.user_id=? AND r.deleted_at IS NULL AND m.id IN ({$marks})", [$user, ...$messageIds]) as $message) {
                $messages[(int) $message['id']] = $message;
            }
        }
        $zone = new DateTimeZone((require BASE_PATH . '/config/app.php')['timezone']);
        $stamp = static fn(string $value): string => (new DateTimeImmutable($value, $zone))->format(DATE_ATOM);
        foreach ($items as &$item) {
            $item['occurred_at'] = $stamp($item['updated_at']);
            $item['can_open_message'] = $item['target_type'] === 'message';
            $item['action_url'] = $item['can_open_message'] ? url((auth_uses_admin_area($this->database) ? '/admin/' : '/index/') . '?page=messages&message_id=' . (int) $item['target_id']) : null;
            $item['can_open_event'] = false;
            $item['thumbnail_url'] = null;
            $item['event'] = null;
            $item['message'] = null;
            if ($item['target_type'] === 'event' && isset($events[(int) $item['target_id']])) {
                $event = $events[(int) $item['target_id']];
                $item['can_open_event'] = true;
                $item['action_url'] = (new EventAccess($this->database))->viewUrl((int) $event['id']);
                $item['event'] = ['title' => $event['title'], 'start_at' => $stamp($event['event_date'] . ' ' . $event['start_time']), 'end_at' => $stamp(($event['end_date'] ?: $event['event_date']) . ' ' . $event['end_time']), 'venue' => $event['venue'], 'status' => $event['status'], 'required_for_you' => $event['required_for_you'] === null ? null : (bool) $event['required_for_you']];
                // Only attached campus uploads qualify; never send a placeholder.
                foreach ([$event['banner_image_path'], $event['gallery_image']] as $path) {
                    if (is_string($path) && preg_match('~\A/?uploads/[A-Za-z0-9_./-]+\z~', $path) && !str_contains($path, '..')) {
                        $item['thumbnail_url'] = url($path);
                        break;
                    }
                }
            }
            if ($item['target_type'] === 'message' && isset($messages[(int) $item['target_id']])) {
                $message = $messages[(int) $item['target_id']];
                $item['message'] = ['sender_name' => $message['sender_name'], 'subject' => $message['subject']];
            }
        }
        unset($item);
        $unread = (int) count(array_filter($this->rows('SELECT kind,target_type FROM notifications n WHERE user_id=? AND read_at IS NULL' . $available, [$user]), fn(array $item): bool => (new UserPreference($this->database))->allowsKind($user, (string) $item['kind'], (string) $item['target_type'])));
        return ['items' => $items, 'unread' => $unread, 'next_before' => count($items) === 50 ? (int) end($items)['id'] : null];
    }
    public function read(int $user, array $items): void
    {
        if (count($items) > 50) {
            throw new DomainException('Select up to 50 notifications.');
        }
        $q_sql = 'UPDATE notifications SET read_at=COALESCE(read_at,NOW()) WHERE user_id=? AND id=? AND revision=?';
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['id'], $item['revision']) || !ctype_digit((string) $item['id']) || !ctype_digit((string) $item['revision'])) {
                throw new DomainException('Invalid notification selection.');
            }
            $q = database_query(database_open($this->database), $q_sql, [$user, (int) $item['id'], (int) $item['revision']]);
        }
    }
    public function device(int $user, array $input, bool $enabled, string $transport = 'webpush', string $publicKey = ''): void
    {
        if (!in_array($transport, ['webpush', 'unifiedpush'], true)) {
            throw new DomainException('Unsupported push transport.');
        }
        $subscription = (new WebPushProtocol($this->database))->subscription($input, $transport);
        $hash = hash('sha256', $subscription['endpoint']);
        $pdo = database_open($this->database);
        if ($enabled && !(new UserPreference($this->database))->get($user)['push_enabled']) {
            throw new DomainException('Push notifications are disabled in Settings.');
        }
        if (!$enabled) {
            database_query($pdo, 'UPDATE notification_devices SET active=0 WHERE user_id=? AND token_hash=?', [$user, $hash]);
            return;
        }
        $config = (new WebPush($this->database))->publicConfig();
        if (empty($config['enabled']) || !hash_equals($config['publicKey'], $publicKey)) {
            throw new DomainException('Push setup changed. Refresh and enable push again.');
        }
        database_query($pdo, 'INSERT INTO notification_devices (user_id,token_hash,token,session_hash,transport,vapid_key_hash) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),token=VALUES(token),session_hash=VALUES(session_hash),transport=VALUES(transport),vapid_key_hash=VALUES(vapid_key_hash),active=1,updated_at=NOW()', [$user, $hash, json_encode($subscription, JSON_THROW_ON_ERROR), hash('sha256', session_id()), $transport, hash('sha256', $publicKey)]);
    }
    public function revokeSession(): void
    {
        if ($this->enabled()) {
            database_query(database_open($this->database), 'UPDATE notification_devices SET active=0 WHERE session_hash=?', [hash('sha256', session_id())]);
        }
    }
    public function dispatchAfterResponse(): void
    {
        static $registered = false;
        if ($registered || !(new WebPush($this->database))->configured()) {
            return;
        }
        $registered = true;
        register_shutdown_function(function (): void {
            if (transaction_active(database_open($this->database))) {
                return;
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            try {
                (new WebPush($this->database))->dispatch(10);
            } catch (Throwable $e) {
                error_log('Push deferred to worker: ' . get_class($e));
            }
        });
    }
}
