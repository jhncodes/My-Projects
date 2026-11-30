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
$email = strtolower(mobile_text($database, $input, 'email', 190));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    throw new RequestFailure(422, 'validation', 'Enter a valid email address.');
}
try {
    (new MobileStudent($database))->updateEmail($id, $email);
} catch (mysqli_sql_exception $error) {
    if ((int) ($error->getCode() ?? 0) === 1062) {
        throw new RequestFailure(409, 'email_exists', 'This email is already in use.');
    }
    throw $error;
}
mobile_respond($database, ['data' => mobile_account_profile($database, $id)]);
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
