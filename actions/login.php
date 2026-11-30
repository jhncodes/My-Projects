<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/class.user-preference.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/page.php';
// Public entry point; implementation lives in Controller.
require_once __DIR__ . '/../includes/initialization.php';
if ($user = auth_user($database)) {
    redirect((new UserPreference($database))->landingUrl((int) $user['id'], auth_uses_admin_area($database)));
}
$error = null;
$identifier = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    try {
        csrf_verify();
        if ($identifier === '' || $password === '') {
            $error = 'Enter your school ID or email and password.';
        } elseif (!auth_attempt($database, $identifier, $password)) {
            $error = 'The supplied credentials are invalid or the account is inactive.';
        } else {
            $user = auth_user($database);
            redirect((new UserPreference($database))->landingUrl((int) $user['id'], auth_uses_admin_area($database)));
        }
    } catch (Throwable $exception) {
        $error = (require BASE_PATH . '/config/app.php')['debug'] ? $exception->getMessage() : 'Unable to sign in right now.';
    }
}
page_render($database, 'auth/login', ['title' => 'Sign in', 'error' => $error, 'identifier' => $identifier], 'auth');
