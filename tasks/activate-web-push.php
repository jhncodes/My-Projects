<?php

declare (strict_types=1);
require_once __DIR__ . '/../classes/class.web-push.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/class.push-maintenance.php';
require_once __DIR__ . '/../database/web-push.php';
// Private, CLI-only cron entry point. Repeated schedules retain the same signing keys.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/initialization.php';
session_write_close();
$lock = null;
$pdo = null;
$held = [];
try {
    foreach (['openssl', 'curl', 'pdo_mysql'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException('Required PHP extension missing: ' . $extension);
        }
    }
    if (parse_url((string) (require BASE_PATH . '/config/app.php')['url'], PHP_URL_SCHEME) !== 'https') {
        throw new RuntimeException('APP_URL must use HTTPS.');
    }
    $directory = BASE_PATH . '/storage/private';
    if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
        throw new RuntimeException('Private storage could not be created.');
    }
    $directory = realpath($directory);
    if (!$directory || !private_storage_path_allowed($directory)) {
        throw new RuntimeException('Signing keys must be in protected private storage.');
    }
    $lockPath = $directory . '/web-push-activation.lock';
    $lock = fopen($lockPath, 'c');
    if (!$lock || !chmod($lockPath, 0600)) {
        throw new RuntimeException('Activation lock is unavailable.');
    }
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        echo "Activation is already running; retry on the next schedule.\n";
        exit;
    }
    $marker = $directory . '/web-push-activation.json';
    if (is_file($marker)) {
        if (!(new WebPush($database))->configured()) {
            throw new RuntimeException('Previously activated VAPID configuration is unavailable. Restore the original private keys.');
        }
        echo "Web Push activation already complete. Existing keys retained. Remove this temporary cron job.\n";
        exit;
    }
    $pdo = database_open($database);
    (new PushMaintenance($database))->acquire($pdo, $held);
    // Back up every table this migration changes, plus the authoritative inbox/settings.
    // This is a scoped SQL backup, not an export of unrelated school database tables.
    $backupName = 'web-push-before-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.sql';
    $backupPath = $directory . '/' . $backupName;
    $file = fopen($backupPath, 'x');
    if (!$file) {
        throw new RuntimeException('Cannot create the private SQL backup.');
    }
    $saved = false;
    try {
        if (!chmod($backupPath, 0600)) {
            throw new RuntimeException('Cannot restrict SQL backup access.');
        }
        $write = static fn(string $text) => campusWritePushBackup($file, $text);
        (new PushMaintenance($database))->backup($pdo, $write);
        if (!fflush($file)) {
            throw new RuntimeException('SQL backup could not be flushed.');
        }
        $saved = true;
    } finally {
        fclose($file);
        if (!$saved) {
            unlink($backupPath);
        }
    }
    echo "Private notification-table backup saved.\n";
    database_web_push_transfer($database, $pdo);
    echo "Web Push/UnifiedPush database migration complete.\n";
    $keyPath = (string) (require BASE_PATH . '/config/services.php')['push_key_file'] ?: $directory . '/web-push-vapid.json';
    if (!is_file($keyPath)) {
        require __DIR__ . '/generate-vapid-keys.php';
    }
    if (!(new WebPush($database))->configured()) {
        throw new RuntimeException('VAPID verification failed. Existing key files were not overwritten.');
    }
    $status = json_encode(['version' => 1, 'completed_at' => date(DATE_ATOM), 'backup' => $backupName, 'push_configured' => true], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    $temporary = $marker . '.tmp-' . bin2hex(random_bytes(6));
    $file = fopen($temporary, 'x');
    if (!$file) {
        throw new RuntimeException('Cannot record activation status.');
    }
    try {
        if (!chmod($temporary, 0600) || fwrite($file, $status) !== strlen($status)) {
            throw new RuntimeException('Cannot save activation status.');
        }
    } finally {
        fclose($file);
    }
    if (!rename($temporary, $marker)) {
        throw new RuntimeException('Cannot finalize activation status.');
    }
    echo "ACTIVATION COMPLETE: Web Push + UnifiedPush are ready. Existing inbox history retained. Remove this temporary cron job; retain the normal notification worker.\n";
} catch (Throwable $error) {
    // Do not expose SQL, connection strings, payloads or private key material in hPanel logs.
    fwrite(STDERR, "Activation did not complete (" . get_class($error) . "). Check PHP extensions, private storage, database access and existing key configuration. No existing keys were overwritten.\n");
    $failed = true;
} finally {
    (new PushMaintenance($database))->release($pdo, $held);
    if (is_resource($lock)) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
if ($failed ?? false) {
    exit(1);
}
function campusWritePushBackup($file, string $text): void
{
    if (fwrite($file, $text) !== strlen($text)) {
        throw new RuntimeException('SQL backup could not be completed.');
    }
}
