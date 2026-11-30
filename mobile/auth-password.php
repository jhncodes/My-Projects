<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../classes/class.mobile-student.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$user = mobile_user($database);
$id = (int) $user['id'];
mobile_permission($database, 'manage_own_profile');
$input = mobile_write($database);
mobile_rate_limit($database, 'password', 10, 900);
$current = $input['current_password'] ?? '';
if (!is_string($current) || !password_verify($current, $user['password_hash'])) {
    throw new RequestFailure(422, 'validation', 'Your current password is incorrect.');
}
$password = mobile_password($database, $input, 'password');
if (($input['password_confirmation'] ?? null) !== $password) {
    throw new RequestFailure(422, 'validation', 'The new passwords do not match.');
}
$hash = password_hash($password, PASSWORD_DEFAULT);
(new MobileStudent($database))->updatePassword($id, $hash);
session_regenerate_id(true);
$_SESSION['password_version'] = hash('sha256', $hash);
unset($_SESSION['mobile_csrf']);
mobile_respond($database, ['data' => ['csrf_token' => mobile_token($database), 'message' => 'Password updated. Other mobile sessions will need to sign in again.']]);
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
