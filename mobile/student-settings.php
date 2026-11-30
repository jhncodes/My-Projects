<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
require_once __DIR__ . '/../includes/preferences.php';
$user = mobile_user($database);
$id = (int) $user['id'];
preferences_mobile($database, $user);
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
