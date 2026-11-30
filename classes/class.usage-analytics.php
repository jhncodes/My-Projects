<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
const USAGE_ANALYTICS_SECTIONS = ['workspace', 'home', 'dashboard', 'schedule', 'scheduled', 'attendance', 'grades', 'analytics', 'events', 'event', 'recollections', 'people', 'person', 'roster', 'messages', 'compliance', 'profile', 'settings', 'more', 'search', 'goals', 'seat-subjects', 'live', 'reports', 'manage', 'sms-settings', 'assistant', 'seat-plans', 'class-roster', 'users', 'rooms', 'academics', 'audit-trail', 'directory_profile', 'deletion-record'];
const USAGE_ANALYTICS_CATEGORIES = ['campus_attendance', 'campus_event_reminder', 'campus_recollection_reminder', 'campus_activity_update', 'campus_general'];
const USAGE_ANALYTICS_EVENTS = ['page_view', 'screen_view', 'push_received', 'push_displayed', 'push_opened'];
/** Anonymous daily counts only: no account IDs, routes, URLs, IPs or message content. */
final class UsageAnalytics
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function enabled(): bool
    {
        if (!filter_var((require BASE_PATH . '/config/services.php')['analytics_enabled'], FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }
        $q = mysqli_query(database_open($this->database), "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usage_analytics_daily'");
        return (bool) mysqli_fetch_column($q, 0);
    }
    public function category(?string $label): string
    {
        return in_array($label, USAGE_ANALYTICS_CATEGORIES, true) ? $label : 'campus_general';
    }
    public function normalize(array $event, string $platform): array
    {
        if (array_diff(array_keys($event), ['event', 'section', 'workspace', 'category']) || !in_array($platform, ['web', 'android'], true) || !in_array($event['event'] ?? null, USAGE_ANALYTICS_EVENTS, true)) {
            throw new DomainException('Invalid usage event.');
        }
        foreach ($event as $value) {
            if (!is_string($value) || strlen($value) > 80) {
                throw new DomainException('Invalid usage metadata.');
            }
        }
        return [$platform, $event['event'], in_array($event['section'] ?? '', USAGE_ANALYTICS_SECTIONS, true) ? $event['section'] : 'workspace', in_array($event['workspace'] ?? '', ['portal', 'management', 'student', 'teacher'], true) ? $event['workspace'] : 'portal', $this->category($event['category'] ?? null)];
    }
    public function record(array $events, string $platform): int
    {
        if (!array_is_list($events) || count($events) > 20) {
            throw new DomainException('Send up to 20 usage events.');
        }
        $rows = [];
        foreach ($events as $event) {
            if (!is_array($event)) {
                throw new DomainException('Invalid usage event.');
            }
            $rows[] = $this->normalize($event, $platform);
        }
        if (!$this->enabled()) {
            return 0;
        }
        $pdo = database_open($this->database);
        $owns = !transaction_active($pdo);
        if ($owns) {
            transaction_begin($pdo);
        }
        try {
            $q_sql = 'INSERT INTO usage_analytics_daily (recorded_on,platform,event_name,section,workspace,category,event_count) VALUES (CURRENT_DATE,?,?,?,?,?,1) ON DUPLICATE KEY UPDATE event_count=event_count+1';
            foreach ($rows as $row) {
                $q = database_query($pdo, $q_sql, $row);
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
        return count($rows);
    }
    public function report(): array
    {
        if (!$this->enabled()) {
            return ['enabled' => false, 'events' => [], 'delivery' => []];
        }
        return ['enabled' => true, 'events' => mysqli_fetch_all(mysqli_query(database_open($this->database), 'SELECT platform,event_name,SUM(event_count) total FROM usage_analytics_daily WHERE recorded_on>=DATE_SUB(CURRENT_DATE,INTERVAL 29 DAY) GROUP BY platform,event_name ORDER BY platform,event_name'), MYSQLI_ASSOC), 'delivery' => mysqli_fetch_all(mysqli_query(database_open($this->database), 'SELECT d.transport,o.status,COUNT(*) total FROM notification_outbox o JOIN notification_devices d ON d.id=o.device_id GROUP BY d.transport,o.status'), MYSQLI_ASSOC)];
    }
    public function prune(): void
    {
        if ($this->enabled()) {
            mysqli_query(database_open($this->database), 'DELETE FROM usage_analytics_daily WHERE recorded_on<DATE_SUB(CURRENT_DATE,INTERVAL 90 DAY)');
        }
    }
}
