<?php

declare (strict_types=1);
require_once __DIR__ . '/class.web-push-protocol.php';
require_once __DIR__ . '/class.notification.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.user-preference.php';
/** Shared encrypted Web Push transport for browser subscriptions and Android UnifiedPush. */
final class WebPush
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    private function credentials(): array
    {
        $file = realpath((string) (require BASE_PATH . '/config/services.php')['push_key_file'] ?: BASE_PATH . '/storage/private/web-push-vapid.json');
        if (!$file || !private_storage_path_allowed($file)) {
            throw new RuntimeException('Configure a VAPID key file in protected private storage.');
        }
        $keys = json_decode(file_get_contents($file), true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($keys) || !isset($keys['public_key'], $keys['private_key_pem'], $keys['subject'])) {
            throw new RuntimeException('Invalid VAPID configuration.');
        }
        $key = openssl_pkey_get_private($keys['private_key_pem']);
        if (!$key || !hash_equals($keys['public_key'], (new WebPushProtocol($this->database))->encode((new WebPushProtocol($this->database))->publicBytes($key)))) {
            throw new RuntimeException('VAPID key pair does not match.');
        }
        return $keys;
    }
    public function configured(): bool
    {
        if (!extension_loaded('openssl') || !extension_loaded('curl')) {
            return false;
        }
        try {
            $this->credentials();
            return true;
        } catch (Throwable) {
            return false;
        }
    }
    public function publicConfig(): array
    {
        if (!$this->configured()) {
            return ['enabled' => false];
        }
        $keys = $this->credentials();
        return ['enabled' => true, 'publicKey' => $keys['public_key']];
    }
    /** Owner-triggered delivery probe to an isolated browser binding; does not touch inbox records. */
    public function sendProbe(array $input, string $binding, int $notificationId, ?callable $transport = null): array
    {
        if (!preg_match('/^verification-[a-f0-9]{24}$/', $binding) || $notificationId < 1) {
            throw new DomainException('Invalid verification binding.');
        }
        $subscription = (new WebPushProtocol($this->database))->subscription($input);
        $keys = $this->credentials();
        $payload = ['notification_id' => (string) $notificationId, 'revision' => '1', 'account_id' => $binding, 'category' => 'campus_general'];
        $body = (new WebPushProtocol($this->database))->encrypt(json_encode($payload, JSON_THROW_ON_ERROR), $subscription);
        $headers = ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'Authorization: ' . (new WebPushProtocol($this->database))->authorization($subscription['endpoint'], $keys['private_key_pem'], $keys['subject']), 'TTL: 300', 'Urgency: high', 'Topic: ' . substr(hash('sha256', $binding), 0, 32)];
        [$status] = ($transport ?? $this->request(...))($subscription['endpoint'], $body, $headers);
        return ['accepted' => in_array($status, [200, 201, 202], true), 'provider_status' => $status, 'notification_id' => (string) $notificationId];
    }
    public function category(string $kind, string $target): string
    {
        return match ($kind) {
            'attendance' => 'campus_attendance',
            'activity' => $target === 'recollection' ? 'campus_recollection_reminder' : 'campus_event_reminder',
            'activity_update' => 'campus_activity_update',
            default => 'campus_general',
        };
    }
    public function payload(array $job): array
    {
        return ['notification_id' => (string) $job['notification_id'], 'revision' => (string) $job['revision'], 'account_id' => (string) $job['user_id'], 'category' => $this->category($job['kind'], $job['target_type'])];
    }
    private function request(string $endpoint, string $body, array $headers): array
    {
        $responseHeaders = (object) ['retryAfter' => 0];
        $curl = curl_init($endpoint);
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12, CURLOPT_HEADERFUNCTION => fn($handle, string $line): int => $this->readRetryAfter($line, $responseHeaders)]);
        $result = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($result === false) {
            throw new RuntimeException('Push transport unavailable.');
        }
        return [$status, $responseHeaders->retryAfter];
        // Provider response bodies/endpoint tokens are never logged.
    }
    private function readRetryAfter(string $line, object $headers): int
    {
        if (preg_match('/^Retry-After:\s*(\d+)\s*$/i', trim($line), $match)) {
            $headers->retryAfter = min(3600, (int) $match[1]);
        }
        return strlen($line);
    }
    public function dispatch(int $limit = 50, ?callable $transport = null): int
    {
        if (!$this->configured() || !(new Notification($this->database))->enabled()) {
            return 0;
        }
        $pdo = database_open($this->database);
        // Rolling deployments may install the schema before switching the sender.
        if (!mysqli_fetch_column(mysqli_query($pdo, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notification_devices' AND COLUMN_NAME='transport'"), 0)) {
            return 0;
        }
        if (!mysqli_fetch_column(mysqli_query($pdo, "SELECT GET_LOCK('campus_notification_dispatch',0)"), 0)) {
            return 0;
        }
        $sent = 0;
        try {
            $keys = $this->credentials();
            $limit = max(1, min(100, $limit));
            $jobs = mysqli_fetch_all(mysqli_query($pdo, "SELECT o.*,n.user_id,n.event_key,n.kind,n.target_type,n.target_id,n.revision current_revision,n.read_at,n.expires_at,d.user_id device_user,d.active,d.token,d.transport,d.vapid_key_hash,d.updated_at device_updated,u.status user_status FROM notification_outbox o JOIN notifications n ON n.id=o.notification_id JOIN notification_devices d ON d.id=o.device_id JOIN users u ON u.id=n.user_id WHERE o.status='pending' AND o.available_at<=NOW() ORDER BY o.id LIMIT {$limit}"), MYSQLI_ASSOC);
            foreach ($jobs as $job) {
                if (str_ends_with($job['event_key'], ':24h')) {
                    $newer_sql = 'SELECT id FROM notifications WHERE user_id=? AND target_type=? AND target_id=? AND event_key LIKE ? AND id>? LIMIT 1';
                    $newer = database_query($pdo, $newer_sql, [$job['user_id'], $job['target_type'], $job['target_id'], '%:1h', $job['notification_id']]);
                    if (mysqli_fetch_column($newer, 0)) {
                        database_query($pdo, "UPDATE notification_outbox SET status='superseded' WHERE id=?", [$job['id']]);
                        continue;
                    }
                }
                if (!in_array($job['transport'], ['webpush', 'unifiedpush'], true) || !$job['active'] || $job['user_status'] !== 'active' || $job['user_id'] != $job['device_user'] || !(new UserPreference($this->database))->get((int) $job['user_id'])['push_enabled'] || !(new UserPreference($this->database))->allowsKind((int) $job['user_id'], $job['kind'], $job['target_type']) || $job['revision'] != $job['current_revision'] || $job['read_at'] || strtotime($job['device_updated']) < time() - 30 * 86400 || $job['expires_at'] && strtotime($job['expires_at']) <= time() || !hash_equals(hash('sha256', $keys['public_key']), $job['vapid_key_hash'] ?? '')) {
                    database_query($pdo, "UPDATE notification_outbox SET status='superseded' WHERE id=?", [$job['id']]);
                    continue;
                }
                $retryAfter = 0;
                try {
                    $subscription = (new WebPushProtocol($this->database))->subscription(json_decode($job['token'], true, 8, JSON_THROW_ON_ERROR), $job['transport']);
                    $body = (new WebPushProtocol($this->database))->encrypt(json_encode($this->payload($job), JSON_THROW_ON_ERROR), $subscription);
                    $authorization = (new WebPushProtocol($this->database))->authorization($subscription['endpoint'], $keys['private_key_pem'], $keys['subject'], null, $job['transport']);
                    $ttl = $job['expires_at'] ? min(3600, max(1, strtotime($job['expires_at']) - time())) : 3600;
                    $headers = ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'Authorization: ' . $authorization, 'TTL: ' . $ttl, 'Urgency: high', 'Topic: ' . substr(hash('sha256', $job['user_id'] . ':' . $job['notification_id']), 0, 32)];
                    if ($job['transport'] === 'unifiedpush') {
                        $headers[] = 'UnifiedPush: 1';
                    }
                    [$status, $retryAfter] = ($transport ?? $this->request(...))($subscription['endpoint'], $body, $headers);
                    if (in_array($status, [200, 201, 202], true)) {
                        database_query($pdo, "UPDATE notification_outbox SET status='sent',last_error=NULL WHERE id=?", [$job['id']]);
                        $sent++;
                        continue;
                    }
                    if (in_array($status, [404, 410], true)) {
                        database_query($pdo, 'UPDATE notification_devices SET active=0 WHERE id=?', [$job['device_id']]);
                        database_query($pdo, "UPDATE notification_outbox SET status='failed',last_error='Subscription expired' WHERE id=?", [$job['id']]);
                        continue;
                    }
                    $error = 'HTTP ' . (int) $status;
                } catch (Throwable) {
                    $error = 'Push transport or subscription failure';
                }
                $attempts = (int) $job['attempts'] + 1;
                $delay = max((int) $retryAfter, min(3600, 30 * 2 ** min($attempts, 7)));
                database_query($pdo, 'UPDATE notification_outbox SET attempts=?,last_error=?,available_at=?,status=? WHERE id=?', [$attempts, $error, date('Y-m-d H:i:s', time() + $delay), $attempts >= 8 ? 'failed' : 'pending', $job['id']]);
            }
        } finally {
            mysqli_query($pdo, "SELECT RELEASE_LOCK('campus_notification_dispatch')");
        }
        return $sent;
    }
}
