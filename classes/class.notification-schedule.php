<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.analytics-worker.php';
require_once __DIR__ . '/class.notification.php';
require_once __DIR__ . '/class.web-push.php';
require_once __DIR__ . '/class.sms-settings.php';
require_once __DIR__ . '/class.attendance-sms.php';
require_once __DIR__ . '/class.usage-analytics.php';
require_once __DIR__ . '/class.attendance-worker.php';
require_once __DIR__ . '/class.event-worker.php';
final class NotificationSchedule
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function run(): ?int
    {
        $pdo = database_open($this->database);
        // Run first on the existing every-minute cron, independently of scanners,
        // browsers, push configuration, and notification generation locks.
        try {
            (new AttendanceWorker($this->database))->run();
        } catch (Throwable $error) {
            error_log('Attendance worker failed: ' . get_class($error));
        }
        try {
            (new EventWorker($this->database))->run();
        } catch (Throwable $error) {
            error_log('Event worker failed: ' . get_class($error));
        }
        // The existing every-minute cron also schedules Analytics; no public refresh runner.
        if (mysqli_fetch_column(mysqli_query($pdo, 'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="analytics_state"'), 0)) {
            $analyticsBuilt = mysqli_fetch_column(mysqli_query($pdo, 'SELECT built_at FROM analytics_state WHERE id=1'), 0);
            if (!$analyticsBuilt || strtotime($analyticsBuilt) < time() - 240) {
                try {
                    (new AnalyticsWorker($this->database))->run($pdo);
                } catch (Throwable $error) {
                    error_log('Analytics worker: ' . $error->getMessage());
                }
                $analyticsBuilt = mysqli_fetch_column(mysqli_query($pdo, 'SELECT built_at FROM analytics_state WHERE id=1'), 0);
            }
        }
        if (!(new Notification($this->database))->enabled()) {
            throw new RuntimeException("Install the notification schema first.");
        }
        if (!mysqli_fetch_column(mysqli_query($pdo, "SELECT GET_LOCK('campus_notification_generate',0)"), 0)) {
            return null;
        }
        try {
            $after = 0;
            do {
                $q_sql = 'SELECT id FROM users WHERE status="active" AND id>? ORDER BY id LIMIT 100';
                $q = database_query($pdo, $q_sql, [$after]);
                $users = mysqli_fetch_all($q, MYSQLI_ASSOC);
                foreach ($users as $user) {
                    $after = (int) $user['id'];
                    (new Notification($this->database))->syncUser($after);
                }
            } while ($users);
        } finally {
            mysqli_query($pdo, "SELECT RELEASE_LOCK('campus_notification_generate')");
        }
        $sent = (new WebPush($this->database))->dispatch(100);
        // Reuse the established every-minute Hostinger cron. SMS remains permission/review gated.
        if ((new SmsSettings($this->database))->installed()) {
            try {
                (new AttendanceSms($this->database))->runWorker();
            } catch (Throwable) {
                error_log('SMS worker failed; check SMS configuration and worker health.');
            }
        }
        (new UsageAnalytics($this->database))->prune();
        // Private completion marker lets operators verify cron without exposing a public runner.
        $directory = BASE_PATH . '/storage/private';
        if (!is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        if (file_put_contents($directory . '/notification-worker-status.json', json_encode(['completed_at' => date(DATE_ATOM), 'sent' => $sent, 'push_configured' => (new WebPush($this->database))->configured(), 'analytics_built_at' => $analyticsBuilt ?? null], JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            throw new RuntimeException("Could not write worker completion status.");
        }
        return $sent;
    }
}
