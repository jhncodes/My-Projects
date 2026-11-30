<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/class.analytics.php';
require_once __DIR__ . '/class.directory-profile.php';
final class MobileData
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function text(array $data, string $key, int $max, bool $required = true): string
    {
        if (isset($data[$key]) && !is_string($data[$key])) {
            throw new RequestFailure(422, 'validation', 'Check the ' . str_replace('_', ' ', $key) . ' field.');
        }
        $value = trim($data[$key] ?? '');
        if ($required && $value === '' || mb_strlen($value) > $max) {
            throw new RequestFailure(422, 'validation', 'Enter a valid ' . str_replace('_', ' ', $key) . '.');
        }
        return $value;
    }
    public function password(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || strlen($value) < 8 || strlen($value) > 72) {
            throw new RequestFailure(422, 'validation', 'Passwords must contain 8 to 72 bytes.');
        }
        return $value;
    }
    public function integer(array $data, string $key, int $default, int $min, int $max): int
    {
        $raw = $data[$key] ?? $default;
        if (!is_int($raw) && !is_string($raw) || !preg_match('/^\d+$/D', (string) $raw)) {
            throw new RequestFailure(422, 'validation', 'Enter a whole number for ' . str_replace('_', ' ', $key) . '.');
        }
        $value = filter_var($raw, FILTER_VALIDATE_INT);
        if ($value === false || $value < $min || $value > $max) {
            throw new RequestFailure(422, 'validation', 'Check the allowed range for ' . str_replace('_', ' ', $key) . '.');
        }
        return $value;
    }
    public function db(): mysqli
    {
        return database_open($this->database);
    }
    public function rows(string $sql, array $params = []): array
    {
        $query_sql = $sql;
        $query = database_query($this->db(), $query_sql, $params);
        return mysqli_fetch_all($query, MYSQLI_ASSOC);
    }
    public function user(?string $requiredRole = null): array
    {
        if (empty($_SESSION['user_id'])) {
            throw new RequestFailure(401, 'unauthenticated', 'Sign in to continue.');
        }
        $rows = $this->rows('SELECT users.*, roles.name AS role_name FROM users JOIN roles ON roles.id=users.role_id WHERE users.id=?', [$_SESSION['user_id']]);
        $user = $rows[0] ?? null;
        if (!$user || $user['status'] !== 'active' || !hash_equals($_SESSION['password_version'] ?? '', hash('sha256', $user['password_hash']))) {
            throw new RequestFailure(401, 'unauthenticated', 'Your session ended. Please sign in again.');
        }
        $roles = $this->rows('SELECT roles.name FROM user_roles JOIN roles ON roles.id=user_roles.role_id WHERE user_id=?', [$user['id']]);
        $names = array_column($roles, 'name');
        $effective = auth_user($this->database);
        if (!$effective) {
            throw new RequestFailure(401, 'unauthenticated', 'Sign in to continue.');
        }
        if ($requiredRole !== null && !auth_has_role($this->database, $requiredRole)) {
            throw new RequestFailure(403, 'role_required', 'This workspace is not available for your account.');
        }
        return $effective;
    }
    public function permission(string ...$permissions): void
    {
        if (!auth_can_any($this->database, $permissions)) {
            throw new RequestFailure(403, 'forbidden', 'Your account does not have permission for this action.');
        }
    }
    public function capabilities(): array
    {
        $user = $this->user();
        $workspaces = [];
        if (auth_has_role($this->database, 'Student')) {
            $workspaces[] = 'student';
        }
        if (auth_has_role($this->database, 'Teacher')) {
            $workspaces[] = 'teacher';
        }
        if (auth_uses_admin_area($this->database) || auth_can_any($this->database, ['manage_users', 'manage_roles', 'manage_rfid', 'manage_rooms', 'manage_academic_structure', 'manage_seat_plans', 'manage_attendance_policies', 'manage_academic_calendar', 'manage_grading_settings', 'view_audit_logs']) || !$workspaces) {
            $workspaces[] = 'management';
        }
        $default = match ($user['role_name']) {
            'Student' => 'student',
            'Teacher' => 'teacher',
            default => 'management',
        };
        return ['api_version' => 2, 'roles' => $user['role_names'], 'permissions' => auth_permissions($this->database), 'workspaces' => $workspaces, 'default_workspace' => in_array($default, $workspaces, true) ? $default : $workspaces[0], 'preview' => auth_preview_role($this->database), 'preview_roles' => auth_viewable_roles($this->database), 'can_manage_sms' => permission_can_manage_sms_settings($this->database), 'campus_analytics' => auth_uses_admin_area($this->database), 'analytics_workspaces' => (new Analytics($this->database))->workspaces(), 'role_choices' => auth_can_any($this->database, ['view_people', 'manage_users', 'send_messages']) ? $this->rows('SELECT id,name FROM roles ORDER BY name') : []];
    }
    public function asset(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        return rtrim((string) (require BASE_PATH . '/config/app.php')['url'], '/') . '/' . ltrim($path, '/');
    }
    public function peoplePhotos(array $page, string $list = 'students', string $idKey = 'student_id'): array
    {
        $items = $page[$list] ?? [];
        $ids = array_values(array_unique(array_filter(array_map(static fn(array $row): int => (int) ($row[$idKey] ?? 0), $items))));
        if (!$ids) {
            return $page;
        }
        $viewer = (int) (auth_user($this->database)['id'] ?? 0);
        $bypass = (new DirectoryProfile($this->database))->canBypassPrivacy();
        $photos = [];
        foreach ($this->rows('SELECT id,profile_image_path,profile_visibility FROM users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $person) {
            $photos[(int) $person['id']] = $bypass || $person['profile_visibility'] === 'public' || (int) $person['id'] === $viewer ? $this->asset($person['profile_image_path']) : null;
        }
        foreach ($items as &$item) {
            $item['photo_url'] = $photos[(int) ($item[$idKey] ?? 0)] ?? null;
        }
        unset($item);
        $page[$list] = $items;
        return $page;
    }
}
