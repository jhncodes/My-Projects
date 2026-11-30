<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.mobile-student.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../classes/class.class-roster.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$user = mobile_user($database);
$id = (int) $user['id'];
$id = (int) $user['id'];
mobile_permission($database, 'view_class_rosters');
mobile_method($database, 'GET');
$page = max(1, min(1000000, (int) ($_GET['page'] ?? 1)));
$query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$offering = (int) ($_GET['offering_id'] ?? 0);
if (!(new MobileStudent($database))->isEnrolled($id, $offering)) {
    throw new RequestFailure(403, 'forbidden', 'This class is not in your enrolled subjects.');
}
$result = (new ClassRoster($database))->roster($offering, $id, $query, $page, 24);
foreach ($result['students'] as &$student) {
    unset($student['email'], $student['profile_url'], $student['profile_image_url']);
    $student['photo_url'] = mobile_asset($database, $student['profile_image_path']);
    unset($student['profile_image_path']);
}
unset($student);
$result = mobile_people_photos($database, $result, 'students', 'id');
mobile_respond($database, ['data' => $result]);
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
