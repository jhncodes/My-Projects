<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.directory-profile.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../classes/class.grade.php';
require_once __DIR__ . '/../includes/mobile-http.php';
require_once __DIR__ . '/../includes/auth.php';
$user = mobile_user($database);
$id = (int) $user['id'];
$id = (int) $user['id'];
null;
mobile_method($database, 'GET');
$page = max(1, min(1000000, (int) ($_GET['page'] ?? 1)));
$query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$target = (int) ($_GET['id'] ?? 0);
if ($target === $id) {
    mobile_permission($database, 'manage_own_profile');
}
$profile = (new DirectoryProfile($database))->profile(auth_user($database), $target, $_GET);
if (!$profile) {
    throw new RequestFailure(404, 'not_found', 'Profile not found.');
}
if (!empty($profile['is_private'])) {
    mobile_respond($database, ['data' => $profile]);
}
// The web hides this field in its template. JSON must enforce that boundary itself.
if (!$profile['can_view_contact']) {
    unset($profile['profile']['email']);
}
$profile['profile']['photo_url'] = mobile_asset($database, $profile['profile']['profile_image_path']);
unset($profile['profile']['profile_image_path']);
if (!empty($profile['can_view_grades'])) {
    $profile['grade_settings'] = (new Grade($database))->settings();
}
mobile_respond($database, ['data' => $profile]);
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
