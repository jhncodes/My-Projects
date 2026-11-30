<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.user.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$user = mobile_user($database);
$id = (int) $user['id'];
$id = (int) $user['id'];
mobile_permission($database, 'manage_own_profile');
mobile_csrf($database);
mobile_rate_limit($database, 'photo', 20, 3600);
try {
    (new User($database))->updateProfileImage($id, $_FILES['profile_image'] ?? null, $id);
} catch (DomainException $error) {
    throw new RequestFailure(422, 'invalid_image', $error->getMessage());
}
mobile_respond($database, ['data' => mobile_account_profile($database, $id)]);
mobile_method($database, 'GET');
$page = max(1, min(1000000, (int) ($_GET['page'] ?? 1)));
$query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
