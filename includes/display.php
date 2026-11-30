<?php

declare (strict_types=1);
function display_user(array $access): ?array
{
    return $access['user'];
}
function display_can(array $access, string $permission): bool
{
    return in_array($permission, $access['permissions'], true);
}
function display_can_any(array $access, array $permissions): bool
{
    return array_intersect($permissions, $access['permissions']) !== [];
}
function display_can_all(array $access, array $permissions): bool
{
    return array_diff($permissions, $access['permissions']) === [];
}
function display_has_role(array $access, string $role): bool
{
    return display_has_any_role($access, [$role]);
}
function display_has_any_role(array $access, array $roles): bool
{
    return array_intersect($roles, $access['user']['role_names'] ?? [$access['user']['role_name'] ?? '']) !== [];
}
function display_uses_admin_area(array $access): bool
{
    return $access['flags']['usesAdminArea'] ?? false;
}
function display_preview_role(array $access): ?array
{
    return $access['preview'];
}
function display_viewable_roles(array $access): array
{
    return $access['roles'];
}
function display_can_view_campus_calendar(array $access): bool
{
    return $access['flags']['canViewCampusCalendar'] ?? false;
}
function display_can_manage_campus_calendar(array $access): bool
{
    return $access['flags']['canManageCampusCalendar'] ?? false;
}
function display_can_manage_sms_settings(array $access): bool
{
    return $access['flags']['canManageSmsSettings'] ?? false;
}
function display_can_correct_attendance(array $access): bool
{
    return $access['flags']['canCorrectAttendance'] ?? false;
}
function display_can_assign_seats(array $access): bool
{
    return $access['flags']['canAssignSeats'] ?? false;
}
function display_show_own_profile(array $access): bool
{
    return $access['flags']['showOwnProfile'] ?? false;
}
