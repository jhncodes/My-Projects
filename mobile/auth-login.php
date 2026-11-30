<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../classes/class.mobile-student.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$input = mobile_write($database);
mobile_rate_limit($database, 'login', 15, 900);
$identifier = mobile_text($database, $input, 'identifier', 190);
$password = $input['password'] ?? '';
if (!is_string($password) || strlen($password) > 72) {
    throw new RequestFailure(422, 'validation', 'Enter your password.');
}
$user = (new MobileStudent($database))->loginCandidate($identifier);
$valid = password_verify($password, $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
if (!$user || !$valid) {
    throw new RequestFailure(401, 'invalid_credentials', 'School ID/email or password is incorrect.');
}
if ($user['status'] !== 'active') {
    throw new RequestFailure(403, 'account_inactive', 'Your account is awaiting school approval or is inactive. Please contact the school office.');
}
$roles = (new MobileStudent($database))->loginRoles($user);
session_regenerate_id(true);
$_SESSION = ['user_id' => (int) $user['id'], 'password_version' => hash('sha256', $user['password_hash']), 'expires_at' => time() + 28800];
mobile_respond($database, ['data' => ['csrf_token' => mobile_token($database)]]);
$user = mobile_user($database);
$id = (int) $user['id'];
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
