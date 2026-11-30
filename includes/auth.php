<?php

declare (strict_types=1);
require_once __DIR__ . '/../classes/class.auth-records.php';
require_once __DIR__ . '/../classes/class.audit.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/class.notification.php';
const AUTH_STUDENT_COMPLIANCE_PERMISSIONS = ['view_compliance', 'manage_compliance', 'manage_reports'];
const AUTH_COMPLIANCE_PERMISSIONS = [...AUTH_STUDENT_COMPLIANCE_PERMISSIONS, 'view_audit_logs'];
$GLOBALS['auth_user'] ??= null;
$GLOBALS['auth_actualUser'] ??= null;
$GLOBALS['auth_permissions'] ??= null;
function auth_attempt(&$database, string $identifier, string $password): bool
{
    $user = (new AuthRecords($database))->loginCandidate($identifier);
    if (!$user || !password_verify($password, $user['password_hash'])) {
        return false;
    }
    $user = auth_attach_roles($database, $user);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    (new Audit($database))->configure(database_open($database), (int) $user['id']);
    $GLOBALS['auth_user'] = $user;
    $GLOBALS['auth_actualUser'] = $user;
    $GLOBALS['auth_permissions'] = null;
    return true;
}
function auth_user(&$database): ?array
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    if ($GLOBALS['auth_user'] !== null) {
        return $GLOBALS['auth_user'];
    }
    $user = auth_actual_user($database);
    if (!$user) {
        return $GLOBALS['auth_user'] = null;
    }
    $preview = auth_preview_role($database);
    if ($preview) {
        $user['role_id'] = $preview['id'];
        $user['role_name'] = $preview['name'];
        $user['roles'] = [$preview];
        $user['role_ids'] = [$preview['id']];
        $user['role_names'] = [$preview['name']];
        $user['role_names_label'] = $preview['name'] . ' preview';
    }
    return $GLOBALS['auth_user'] = $user;
}
function auth_actual_user(&$database): ?array
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    if ($GLOBALS['auth_actualUser'] !== null) {
        return $GLOBALS['auth_actualUser'];
    }
    $user = (new AuthRecords($database))->activeUser((int) $_SESSION['user_id']);
    return $GLOBALS['auth_actualUser'] = $user ? auth_attach_roles($database, $user) : null;
}
function auth_permissions(&$database): array
{
    if ($GLOBALS['auth_permissions'] !== null) {
        return $GLOBALS['auth_permissions'];
    }
    $user = auth_user($database);
    if (!$user) {
        return $GLOBALS['auth_permissions'] = [];
    }
    return $GLOBALS['auth_permissions'] = (new AuthRecords($database))->rolePermissions($user);
}
function auth_can(&$database, string $permission): bool
{
    return in_array($permission, auth_permissions($database), true);
}
/** Background delivery uses the recipient's roles; interactive delivery honors View As. */
function auth_permissions_for_user(&$database, int $userId): array
{
    if ((int) (auth_user($database)['id'] ?? 0) === $userId) {
        return auth_permissions($database);
    }
    return (new AuthRecords($database))->recipientPermissions($userId);
}
function auth_can_any(&$database, array $permissions): bool
{
    return array_intersect(auth_permissions($database), $permissions) !== [];
}
function auth_has_role(&$database, string $role): bool
{
    $user = auth_user($database);
    return $user !== null && in_array($role, $user['role_names'] ?? [$user['role_name']], true);
}
function auth_has_any_role(&$database, array $roles): bool
{
    $user = auth_user($database);
    return $user !== null && array_intersect($roles, $user['role_names'] ?? [$user['role_name']]) !== [];
}
function auth_uses_admin_area(&$database): bool
{
    // Academic roles use the portal. Explicit additional administrative roles
    // remain additive, and View As evaluates only the selected role.
    $preview = auth_preview_role($database);
    if ($preview) {
        if (in_array($preview['name'], ['Administrator', 'Staff', 'Event Coordinator'], true)) {
            return true;
        }
        // A preview has only this role, matching the non-preview role exclusion below.
        if (in_array($preview['name'], ['Teacher', 'Student'], true)) {
            return false;
        }
        $adminPermissions = ['manage_users', 'manage_roles', 'manage_rfid', 'manage_academic_structure', 'manage_teacher_assignments', 'manage_rooms', 'manage_events', 'manage_recollections', 'view_compliance', 'manage_compliance', 'manage_grades', 'manage_attendance', 'manage_reports', 'manage_attendance_policies', 'manage_academic_calendar', 'manage_grading_settings', 'view_audit_logs'];
        return array_intersect(auth_permissions($database), $adminPermissions) !== [];
    }
    $user = auth_actual_user($database);
    if (!$user) {
        return false;
    }
    if (array_intersect($user['role_names'] ?? [], ['Administrator', 'Staff', 'Event Coordinator']) !== []) {
        return true;
    }
    $adminPermissions = ['manage_users', 'manage_roles', 'manage_rfid', 'manage_academic_structure', 'manage_teacher_assignments', 'manage_rooms', 'manage_events', 'manage_recollections', 'view_compliance', 'manage_compliance', 'manage_grades', 'manage_attendance', 'manage_reports', 'manage_attendance_policies', 'manage_academic_calendar', 'manage_grading_settings', 'view_audit_logs'];
    return (new AuthRecords($database))->administrativeRole($user, $adminPermissions);
}
function auth_preview_role(&$database): ?array
{
    $roleId = (int) ($_SESSION['admin_preview_role_id'] ?? 0);
    $actual = auth_actual_user($database);
    if ($roleId < 1 || !$actual || !in_array('Administrator', $actual['role_names'] ?? [], true)) {
        return null;
    }
    return (new AuthRecords($database))->role($roleId);
}
function auth_viewable_roles(&$database): array
{
    $actual = auth_actual_user($database);
    if (!$actual || !in_array('Administrator', $actual['role_names'] ?? [], true)) {
        return [];
    }
    return (new AuthRecords($database))->roles();
}
function auth_set_preview_role(&$database, ?int $roleId): void
{
    $actual = auth_actual_user($database);
    if (!$actual || !in_array('Administrator', $actual['role_names'] ?? [], true)) {
        throw new DomainException('Only administrators can preview another role.');
    }
    if ($roleId === null || $roleId === 1) {
        unset($_SESSION['admin_preview_role_id']);
    } else {
        if (!(new AuthRecords($database))->roleExists($roleId)) {
            throw new DomainException('That role is no longer available.');
        }
        $_SESSION['admin_preview_role_id'] = $roleId;
    }
    $GLOBALS['auth_user'] = null;
    $GLOBALS['auth_permissions'] = null;
}
function auth_attach_roles(&$database, array $user): array
{
    $roles = (new AuthRecords($database))->assignedRoles($user);
    if (!in_array((int) $user['role_id'], array_map('intval', array_column($roles, 'id')), true)) {
        array_unshift($roles, ['id' => (int) $user['role_id'], 'name' => $user['role_name']]);
    }
    $user['roles'] = $roles;
    $user['role_ids'] = array_map(static fn(array $role): int => (int) $role['id'], $roles);
    $user['role_names'] = array_column($roles, 'name');
    $user['role_names_label'] = implode(', ', $user['role_names']);
    return $user;
}
function auth_require_login(&$database): array
{
    $user = auth_user($database);
    if (!$user) {
        flash('warning', 'Please sign in to continue.');
        redirect('/auth/login.php');
    }
    return $user;
}
function auth_require_permission(&$database, string $permission): void
{
    auth_require_login($database);
    if (!auth_can($database, $permission)) {
        http_response_code(403);
        require __DIR__ . '/../pages/error-403.php';
        exit;
    }
}
function auth_require_any_permission(&$database, array $permissions): void
{
    auth_require_login($database);
    if (!auth_can_any($database, $permissions)) {
        http_response_code(403);
        require __DIR__ . '/../pages/error-403.php';
        exit;
    }
}
function auth_logout(&$database): void
{
    try {
        (new Notification($database))->revokeSession();
    } catch (Throwable) {
        error_log('Could not revoke push session');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    $GLOBALS['auth_user'] = null;
    $GLOBALS['auth_actualUser'] = null;
    $GLOBALS['auth_permissions'] = null;
}
