<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
require_once __DIR__ . '/../includes/auth.php';
$user = mobile_user($database);
$actor = (int) $user['id'];
$write = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$input = $write ? mobile_write($database, 524288) : $_GET;
if (!$write) {
    mobile_method($database, 'GET');
}
if ($write) {
    mobile_rate_limit($database, 'workspace-write', 120, 60);
}
$action = (string) ($input['action'] ?? '');
$mode = (string) ($input['mode'] ?? 'list');
$id = (int) ($input['id'] ?? 0);
$page = max(1, (int) ($input['page'] ?? 1));
$q = mb_substr(trim((string) ($input['q'] ?? '')), 0, 180);
$data = mobile_workspace_preview($database, $input, $write);
mobile_respond($database, ['data' => $data]);
function mobile_workspace_preview(&$database, array $input, bool $write): array
{
    if (!$write) {
        return mobile_capabilities($database);
    }
    $roles = auth_viewable_roles($database);
    if (!$roles) {
        throw new RequestFailure(403, 'forbidden', 'Only administrators can preview roles.');
    }
    $role = (int) ($input['role_id'] ?? 0);
    if ($role && !in_array($role, array_map('intval', array_column($roles, 'id')), true)) {
        throw new DomainException('Choose an available role.');
    }
    if ($role) {
        $_SESSION['admin_preview_role_id'] = $role;
    } else {
        unset($_SESSION['admin_preview_role_id']);
    }
    // The following request rebuilds Auth's cached role and permissions.
    return ['message' => $role ? 'Role preview started.' : 'Role preview ended.'];
}
