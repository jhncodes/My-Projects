<?php

declare (strict_types=1);
require_once __DIR__ . '/auth.php';
function permission_can_all(&$database, array $permissions): bool
{
    foreach ($permissions as $permission) {
        if (!auth_can($database, $permission)) {
            return false;
        }
    }
    return true;
}
function permission_can_correct_attendance(&$database): bool
{
    return auth_can_any($database, ['correct_class_attendance', 'manage_attendance']);
}
function permission_can_assign_seats(&$database): bool
{
    return auth_can_any($database, ['assign_class_seats', 'manage_seat_plans']);
}
function permission_can_manage_sms_settings(&$database): bool
{
    // View As replaces the effective roles, so Teacher preview never inherits admin access.
    return auth_has_role($database, 'Administrator') && auth_can($database, 'manage_sms_settings');
}
function permission_show_own_profile(&$database): bool
{
    return auth_can($database, 'manage_own_profile') && !auth_has_role($database, 'Administrator');
}
function permission_can_use_teacher_sms(&$database): bool
{
    return auth_has_role($database, 'Teacher') && auth_can($database, 'send_attendance_sms');
}
function permission_assert_action(&$database, string $action): void
{
    $actionPermissions = (require __DIR__ . '/../config/permissions.php')['actions'];
    if (in_array($action, ['update_sms_settings', 'test_sms_connection'], true) && !permission_can_manage_sms_settings($database)) {
        throw new DomainException('Only administrators may manage SMS settings.');
    }
    if ($action === 'manual_attendance' && permission_can_correct_attendance($database)) {
        return;
    }
    if (!isset($actionPermissions[$action]) || !permission_can_all($database, $actionPermissions[$action])) {
        throw new DomainException('You do not have permission to perform this action.');
    }
}
function permission_can_manage_campus_calendar(&$database): bool
{
    return permission_can_all($database, ['manage_academic_calendar', 'manage_attendance_policies']);
}
function permission_can_view_campus_calendar(&$database): bool
{
    return auth_can_any($database, ['view_schedule', 'view_events', 'manage_events', 'view_recollections', 'manage_recollections', 'manage_academic_calendar']);
}
function permission_require_action(&$database, string $action): void
{
    $actionPermissions = (require __DIR__ . '/../config/permissions.php')['actions'];
    if (in_array($action, ['update_sms_settings', 'test_sms_connection'], true) && !permission_can_manage_sms_settings($database)) {
        throw new DomainException('Only administrators may manage SMS settings.');
    }
    if (!isset($actionPermissions[$action])) {
        throw new DomainException('That action is not available.');
    }
    if ($action === 'manual_attendance') {
        auth_require_any_permission($database, ['correct_class_attendance', 'manage_attendance']);
        return;
    }
    foreach ($actionPermissions[$action] as $permission) {
        auth_require_permission($database, $permission);
    }
}
function permission_page_permissions(&$database, string $page, bool $admin, int $profileTarget = 0): array
{
    return match ($page) {
        'dashboard' => ['view_dashboard'],
        'users' => ['manage_users', 'manage_roles', 'manage_rfid'],
        'academics' => ['manage_academic_structure'],
        'rooms' => ['manage_rooms'],
        'attendance' => $admin ? ['manage_attendance', 'correct_class_attendance', 'manage_attendance_policies', 'manage_academic_calendar', 'manage_grading_settings', 'send_attendance_sms'] : ['view_attendance', 'manage_attendance', 'correct_class_attendance', 'send_attendance_sms'],
        'grades' => $admin ? ['manage_grades', 'manage_grading_settings'] : ['view_grades', 'manage_grades'],
        'schedule' => ['view_schedule'],
        'class-roster' => ['view_class_rosters'],
        'seat-plans' => ['manage_seat_plans', 'assign_class_seats'],
        'events' => ['view_events', 'manage_events'],
        'recollections' => $admin ? ['manage_recollections'] : ['view_recollections', 'manage_recollections'],
        'people' => ['view_people', 'manage_users'],
        'directory_profile' => $profileTarget === (int) (auth_user($database)['id'] ?? 0) ? ['manage_own_profile'] : ['view_people', 'manage_users'],
        'profile' => $profileTarget > 0 && $profileTarget !== (int) (auth_user($database)['id'] ?? 0) ? ['view_people', 'manage_users'] : ['manage_own_profile'],
        'messages' => ['view_messages', 'send_messages'],
        'sms' => !$admin && permission_can_use_teacher_sms($database) ? ['send_attendance_sms'] : [],
        'settings' => permission_can_manage_sms_settings($database) ? ['manage_own_settings', 'manage_sms_settings'] : ['manage_own_settings'],
        'compliance' => AUTH_COMPLIANCE_PERMISSIONS,
        'analytics' => ['view_analytics'],
        'audit-trail' => ['view_audit_logs'],
        'reports' => ['manage_reports', 'view_audit_logs'],
        default => [],
    };
}
function permission_flag(&$database, string $flag): bool
{
    return match ($flag) {
        'canViewCampusCalendar' => permission_can_view_campus_calendar($database),
        'canManageCampusCalendar' => permission_can_manage_campus_calendar($database),
        'canManageSmsSettings' => permission_can_manage_sms_settings($database),
        'canCorrectAttendance' => permission_can_correct_attendance($database),
        'canAssignSeats' => permission_can_assign_seats($database),
        'showOwnProfile' => permission_show_own_profile($database),
        default => false,
    };
}
