<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../classes/class.mobile-student.php';
require_once __DIR__ . '/../classes/class.audit.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$user = mobile_user($database);
$id = (int) $user['id'];
mobile_permission($database, 'manage_own_profile');
$input = mobile_write($database);
if (!array_key_exists('is_profile_public', $input) || !is_bool($input['is_profile_public'])) {
    throw new RequestFailure(422, 'validation', 'Choose whether your profile is public or private.');
}
$visibility = $input['is_profile_public'] ? 'public' : 'private';
(new MobileStudent($database))->setVisibility($id, $visibility);
(new Audit($database))->log($id, 'update_profile_visibility', 'user', $id, 'Set profile visibility to ' . $visibility);
mobile_respond($database, ['data' => ['is_profile_public' => $input['is_profile_public']]]);
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
