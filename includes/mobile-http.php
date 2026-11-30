<?php

declare (strict_types=1);
require_once __DIR__ . '/errors.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../classes/class.mobile-data.php';
function mobile_respond(&$database, array $data, int $status = 200): never
{
    http_status($status);
    if (isset($_SESSION['user_id']) && in_array($status, [200, 403], true) && auth_user($database)) {
        $data['authorization'] = mobile_capabilities($database);
    }
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    exit;
}
function mobile_method(&$database, string $expected): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $expected) {
        header('Allow: ' . $expected);
        throw new RequestFailure(405, 'method_not_allowed', 'This request method is not supported.');
    }
}
function mobile_token(&$database): string
{
    return $_SESSION['mobile_csrf'] ??= bin2hex(random_bytes(32));
}
function mobile_write(&$database, int $maxBytes = 16384): array
{
    mobile_csrf($database);
    if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        throw new RequestFailure(415, 'json_required', 'Send a JSON request.');
    }
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if (strlen($raw) > $maxBytes) {
        throw new RequestFailure(413, 'request_too_large', 'The request is too large.');
    }
    try {
        $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new RequestFailure(400, 'invalid_json', 'The request could not be read.');
    }
    if (!is_array($data) || array_is_list($data) && $data !== []) {
        throw new RequestFailure(400, 'invalid_json', 'Send a JSON object.');
    }
    return $data;
}
function mobile_csrf(&$database): void
{
    mobile_method($database, 'POST');
    if (!hash_equals(mobile_token($database), (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
        throw new RequestFailure(419, 'session_expired', 'Your form session expired. Please try again.');
    }
}
function mobile_text(&$database, array $data, string $key, int $max, bool $required = true): string
{
    return (new MobileData($database))->text($data, $key, $max, $required);
}
function mobile_password(&$database, array $data, string $key): string
{
    return (new MobileData($database))->password($data, $key);
}
/** Do not silently turn malformed policy input into a zero-minute rule. */
function mobile_integer(&$database, array $data, string $key, int $default, int $min, int $max): int
{
    return (new MobileData($database))->integer($data, $key, $default, $min, $max);
}
function mobile_user(&$database, ?string $requiredRole = null): array
{
    try {
        return (new MobileData($database))->user($requiredRole);
    } catch (RequestFailure $error) {
        if ($error->status === 401) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        throw $error;
    }
}
function mobile_permission(&$database, string ...$permissions): void
{
    (new MobileData($database))->permission(...$permissions);
}
function mobile_capabilities(&$database): array
{
    return (new MobileData($database))->capabilities();
}
function mobile_rate_limit(&$database, string $scope, int $limit, int $seconds): void
{
    $directory = BASE_PATH . '/storage/mobile-rate-limits';
    // Disposable CLI-server fixtures retain the limiter, isolated from other local accounts.
    if (PHP_SAPI === 'cli-server' && (require BASE_PATH . '/config/app.php')['mode'] === 'testing' && preg_match('/^android_parity_[a-f0-9]{32}$/', (string) (require BASE_PATH . '/config/connection.php')['database'])) {
        $directory .= '/' . (require BASE_PATH . '/config/connection.php')['database'];
    }
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Rate-limit storage unavailable');
    }
    $path = $directory . '/' . hash('sha256', $scope . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'local')) . '.json';
    $file = fopen($path, 'c+');
    if (!$file || !flock($file, LOCK_EX)) {
        throw new RuntimeException('Rate-limit lock unavailable');
    }
    try {
        $state = json_decode(stream_get_contents($file), true) ?: ['start' => time(), 'count' => 0];
        if (time() - $state['start'] >= $seconds) {
            $state = ['start' => time(), 'count' => 0];
        }
        if ($state['count'] >= $limit) {
            header('Retry-After: ' . max(1, $seconds - (time() - $state['start'])));
            throw new RequestFailure(429, 'rate_limited', 'Too many attempts. Please wait before trying again.');
        }
        $state['count']++;
        rewind($file);
        ftruncate($file, 0);
        fwrite($file, json_encode($state));
    } finally {
        flock($file, LOCK_UN);
        fclose($file);
    }
}
function mobile_asset(&$database, ?string $path): ?string
{
    return (new MobileData($database))->asset($path);
}
/** Decorate an already authorized page; never expand its account scope. */
function mobile_people_photos(&$database, array $page, string $list = 'students', string $idKey = 'student_id'): array
{
    return (new MobileData($database))->peoplePhotos($page, $list, $idKey);
}
function mobile_account_profile(&$database, int $id): array
{
    require_once __DIR__ . '/../classes/class.mobile-student.php';
    return (new MobileStudent($database))->profile($id);
}
function mobile_account_portal(&$database, int $id, bool $teacher = false): array
{
    require_once __DIR__ . '/../classes/class.mobile-student.php';
    return (new MobileStudent($database))->portal($id, $teacher);
}
function mobile_workspace_event_input(&$database, array $input): array
{
    require_once __DIR__ . '/../classes/class.mobile-workspace.php';
    return (new MobileWorkspace($database))->eventInput($input);
}
