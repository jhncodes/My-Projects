<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
// Public entry point; implementation lives in Controller.
require_once __DIR__ . '/../includes/initialization.php';
auth_require_login($database);
try {
    csrf_verify();
    $roleId = filter_var($_POST['role_id'] ?? null, FILTER_VALIDATE_INT);
    if ($roleId === false || $roleId < 1) {
        throw new DomainException('Select a valid role.');
    }
    auth_set_preview_role($database, (int) $roleId);
    redirect(auth_uses_admin_area($database) ? '/admin/' : '/index/');
} catch (DomainException $exception) {
    flash('danger', $exception->getMessage());
    redirect('/admin/');
}
