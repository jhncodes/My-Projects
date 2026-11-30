<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../classes/class.mobile-student.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$input = mobile_write($database);
mobile_rate_limit($database, 'registration', 5, 3600);
$fields = [];
foreach (['school_id' => 40, 'first_name' => 80, 'last_name' => 80, 'email' => 190] as $key => $max) {
    $fields[$key] = mobile_text($database, $input, $key, $max);
}
$fields['middle_name'] = mobile_text($database, $input, 'middle_name', 80, false) ?: null;
if (!filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
    throw new RequestFailure(422, 'validation', 'Enter a valid email address.');
}
$password = mobile_password($database, $input, 'password');
if (($input['password_confirmation'] ?? null) !== $password) {
    throw new RequestFailure(422, 'validation', 'The passwords do not match.');
}
(new MobileStudent($database))->register($fields, $password, $_SERVER['REMOTE_ADDR'] ?? null);
mobile_respond($database, ['data' => ['status' => 'pending_approval', 'message' => 'Registration received. The school must activate your account and assign your academic details before you can sign in.']], 201);
$user = mobile_user($database);
$id = (int) $user['id'];
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
