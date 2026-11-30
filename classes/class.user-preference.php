<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.search.php';
require_once __DIR__ . '/../includes/transactions.php';
const USER_PREFERENCE_DEFAULTS = ['start_page' => 'home', 'theme_mode' => 'system', 'accent_theme' => 'blue', 'reduced_motion' => false, 'compact_mode' => false, 'push_enabled' => true, 'notify_attendance' => true, 'notify_events' => true, 'notify_recollections' => true, 'notify_messages' => true];
final class UserPreference
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function get(int $userId): array
    {
        try {
            $query_sql = 'SELECT * FROM user_preferences WHERE user_id=?';
            $query = database_query(database_open($this->database), $query_sql, [$userId]);
            $row = mysqli_fetch_assoc($query) ?? false;
        } catch (mysqli_sql_exception $error) {
            if ($error->getSqlState() === '42S02') {
                return USER_PREFERENCE_DEFAULTS;
            }
            throw $error;
        }
        if (!$row) {
            return USER_PREFERENCE_DEFAULTS;
        }
        $result = USER_PREFERENCE_DEFAULTS;
        foreach (array_keys($result) as $key) {
            if (is_bool($result[$key])) {
                $result[$key] = (bool) $row[$key];
            } else {
                $result[$key] = (string) $row[$key];
            }
        }
        return $result;
    }
    public function update(int $userId, array $input): array
    {
        permission_assert_action($this->database, 'update_settings');
        if ((int) (auth_user($this->database)['id'] ?? 0) !== $userId) {
            throw new DomainException('You can change only your own settings.');
        }
        $current = $this->get($userId);
        $value = static fn(string $key): mixed => array_key_exists($key, $input) ? $input[$key] : $current[$key];
        $settings = ['start_page' => (string) $value('start_page'), 'theme_mode' => (string) $value('theme_mode'), 'accent_theme' => (string) $value('accent_theme'), 'reduced_motion' => $this->flag($value('reduced_motion')), 'compact_mode' => $this->flag($value('compact_mode')), 'push_enabled' => $this->flag($value('push_enabled')), 'notify_attendance' => $this->flag($value('notify_attendance')), 'notify_events' => $this->flag($value('notify_events')), 'notify_recollections' => $this->flag($value('notify_recollections')), 'notify_messages' => $this->flag($value('notify_messages'))];
        if (!in_array($settings['start_page'], ['home', 'attendance', 'schedule', 'messages', 'more'], true)) {
            throw new DomainException('Choose a valid start page.');
        }
        if (!in_array($settings['theme_mode'], ['system', 'light', 'dark'], true)) {
            throw new DomainException('Choose a valid display mode.');
        }
        if (!in_array($settings['accent_theme'], ['blue', 'green', 'purple', 'orange'], true)) {
            throw new DomainException('Choose a valid accent color.');
        }
        $sql = 'INSERT INTO user_preferences (user_id,start_page,theme_mode,accent_theme,reduced_motion,compact_mode,push_enabled,notify_attendance,notify_events,notify_recollections,notify_messages)
                VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE start_page=VALUES(start_page),theme_mode=VALUES(theme_mode),accent_theme=VALUES(accent_theme),reduced_motion=VALUES(reduced_motion),compact_mode=VALUES(compact_mode),push_enabled=VALUES(push_enabled),notify_attendance=VALUES(notify_attendance),notify_events=VALUES(notify_events),notify_recollections=VALUES(notify_recollections),notify_messages=VALUES(notify_messages)';
        database_query(database_open($this->database), $sql, [$userId, $settings['start_page'], $settings['theme_mode'], $settings['accent_theme'], (int) $settings['reduced_motion'], (int) $settings['compact_mode'], (int) $settings['push_enabled'], (int) $settings['notify_attendance'], (int) $settings['notify_events'], (int) $settings['notify_recollections'], (int) $settings['notify_messages']]);
        if (!$settings['push_enabled']) {
            database_query(database_open($this->database), 'UPDATE notification_devices SET active=0 WHERE user_id=?', [$userId]);
        }
        return $settings;
    }
    public function allowsKind(int $userId, string $kind, string $targetType = ''): bool
    {
        $grants = auth_permissions_for_user($this->database, $userId);
        if (!in_array('manage_own_notifications', $grants, true)) {
            return false;
        }
        $required = match ($kind) {
            'attendance' => ['view_attendance', 'manage_attendance'],
            'message' => ['view_messages'],
            'activity', 'activity_update' => $targetType === 'recollection' ? ['view_recollections', 'manage_recollections'] : ['view_events', 'manage_events'],
            default => [],
        };
        if ($required && !array_intersect($required, $grants)) {
            return false;
        }
        $settings = $this->get($userId);
        return match ($kind) {
            'attendance' => $settings['notify_attendance'],
            'activity', 'activity_update' => $targetType === 'recollection' ? $settings['notify_recollections'] : $settings['notify_events'],
            'message' => $settings['notify_messages'],
            default => true,
        };
    }
    public function landingUrl(int $userId, bool $admin): string
    {
        $page = $this->get($userId)['start_page'];
        $page = in_array($page, ['attendance', 'schedule', 'messages'], true) ? $page : 'dashboard';
        // A role change may make a previously saved portal landing page unavailable.
        $navigation = (new Search($this->database))->visibleNavigation($admin);
        if (!isset($navigation[$page])) {
            $page = array_key_first($navigation) ?? 'dashboard';
        }
        $base = $admin ? '/admin/' : '/index/';
        return $page === 'dashboard' ? $base : $base . '?page=' . $page;
    }
    private function flag(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true' || $value === 'on';
    }
    public function saveForWeb(array $input, int $actorId): string
    {
        $pdo = database_open($this->database);
        try {
            $this->update($actorId, $input);
            $visibility = ($input['profile_public'] ?? '0') === '1' ? 'public' : 'private';
            database_query($pdo, 'UPDATE users SET profile_visibility=? WHERE id=?', [$visibility, $actorId]);
            return 'Settings saved.';
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
}
