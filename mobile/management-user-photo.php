<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.user.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$actor = (int) mobile_user($database)['id'];
mobile_method($database, 'POST');
mobile_permission($database, 'manage_users');
mobile_csrf($database);
mobile_rate_limit($database, 'managed-user-photo', 20, 3600);
$id = (int) ($_POST['user_id'] ?? 0);
mobile_respond($database, ['data' => ['record' => (new User($database))->updateProfileImage($id, $_FILES['profile_image'] ?? null, $actor), 'message' => 'Profile picture updated.']]);
