<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.grade.php';
require_once __DIR__ . '/../classes/class.mobile-teacher.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
require_once __DIR__ . '/../includes/auth.php';
$user = mobile_user($database, null);
$id = (int) $user['id'];
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $input = mobile_write($database, 16384);
        mobile_rate_limit($database, 'teacher-write', 120, 60);
        $result = (new MobileTeacher($database))->write('grades', $input, $id);
    } else {
        mobile_method($database, 'GET');
        $result = (new MobileTeacher($database))->read('grades', $id, $_GET);
    }
    mobile_respond($database, ['data' => $result]);
} catch (DomainException $error) {
    throw new RequestFailure(422, 'validation', $error->getMessage());
}
