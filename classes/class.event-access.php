<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
/** One scope for event pages, calendars, lookups, mutations and live tracking. */
final class EventAccess
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    private array $areas = [];
    private array $recipientContexts = [];
    public function viewUrl(int $id): string
    {
        $user = auth_user($this->database);
        $key = (int) ($user['id'] ?? 0) . ':' . implode(',', $user['role_ids'] ?? []);
        $this->areas[$key] ??= auth_uses_admin_area($this->database);
        return url(($this->areas[$key] ? '/admin/event.php?id=' : '/event.php?id=') . $id);
    }
    public function context(int $viewer): array
    {
        if ((int) (auth_user($this->database)['id'] ?? 0) === $viewer) {
            $user = auth_user($this->database);
            return ['roles' => $user['role_ids'], 'admin' => auth_has_role($this->database, 'Administrator'), 'manage' => auth_can($this->database, 'manage_events'), 'view' => auth_can_any($this->database, ['view_events', 'manage_events']), 'attendance' => auth_can($this->database, 'view_event_attendance'), 'all_events' => auth_can($this->database, 'view_all_events')];
        }
        if (isset($this->recipientContexts[$viewer])) {
            return $this->recipientContexts[$viewer];
        }
        $q_sql = 'SELECT DISTINCT r.id,r.name FROM roles r JOIN users u ON u.id=? AND u.status="active" WHERE r.id=u.role_id OR EXISTS(SELECT 1 FROM user_roles ur WHERE ur.user_id=u.id AND ur.role_id=r.id)';
        $q = database_query(database_open($this->database), $q_sql, [$viewer]);
        $roles = mysqli_fetch_all($q, MYSQLI_ASSOC);
        $permissions = auth_permissions_for_user($this->database, $viewer);
        return $this->recipientContexts[$viewer] = ['roles' => array_map('intval', array_column($roles, 'id')), 'admin' => in_array('Administrator', array_column($roles, 'name'), true), 'manage' => in_array('manage_events', $permissions, true), 'view' => array_intersect(['view_events', 'manage_events'], $permissions) !== [], 'attendance' => in_array('view_event_attendance', $permissions, true), 'all_events' => in_array('view_all_events', $permissions, true)];
    }
    public function manageCondition(int $viewer, string $alias = 'events'): string
    {
        $c = $this->context($viewer);
        if (!$c['manage']) {
            return '0=1';
        }
        if ($c['admin']) {
            return '1=1';
        }
        $roles = implode(',', array_map('intval', $c['roles'])) ?: '0';
        return "({$alias}.created_by=" . (int) $viewer . " AND {$alias}.management_role_id IN ({$roles}))";
    }
    public function visibleCondition(int $viewer, string $alias = 'events'): string
    {
        if (!$this->context($viewer)['view']) {
            return '0=1';
        }
        $published = $this->context($viewer)['all_events'] ? "{$alias}.status IN ('scheduled','open','closed','cancelled')" : '0=1';
        return '(' . $this->manageCondition($viewer, $alias) . ' OR ' . $published . " OR EXISTS(SELECT 1 FROM event_participants visible_ep WHERE visible_ep.event_id={$alias}.id AND visible_ep.user_id=" . (int) $viewer . '))';
    }
    public function canManage(array $event, int $viewer): bool
    {
        $c = $this->context($viewer);
        return $c['manage'] && ($c['admin'] || (int) $event['created_by'] === $viewer && in_array((int) ($event['management_role_id'] ?? 0), array_map('intval', $c['roles']), true));
    }
    /** The event must first pass visibleCondition; attendance access grants no mutations. */
    public function canViewAttendance(array $event, int $viewer): bool
    {
        return $this->canManage($event, $viewer) || $this->context($viewer)['attendance'];
    }
    public function requireManage(int $eventId, int $viewer): array
    {
        $q_sql = 'SELECT * FROM events WHERE id=? AND ' . $this->manageCondition($viewer);
        $q = database_query(database_open($this->database), $q_sql, [$eventId]);
        if (!$event = mysqli_fetch_assoc($q) ?? false) {
            throw new DomainException('This event is unavailable or outside your event management scope.');
        }
        return $event;
    }
    public function creationRole(int $viewer): int
    {
        $c = $this->context($viewer);
        if (!$c['manage']) {
            throw new DomainException('You do not have permission to manage events.');
        }
        $ids = implode(',', array_map('intval', $c['roles'])) ?: '0';
        $q = mysqli_query(database_open($this->database), 'SELECT r.id FROM roles r JOIN role_permissions rp ON rp.role_id=r.id JOIN permissions p ON p.id=rp.permission_id WHERE r.id IN (' . $ids . ') AND p.code="manage_events" ORDER BY r.name="Administrator" DESC,r.id LIMIT 1');
        return (int) mysqli_fetch_column($q, 0);
    }
}
