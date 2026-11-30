<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$user = mobile_user($database);
$id = (int) $user['id'];
mobile_method($database, 'GET');
mobile_permission($database, 'manage_own_profile');
mobile_respond($database, ['data' => mobile_account_profile($database, $id)]);
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
