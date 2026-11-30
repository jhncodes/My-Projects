<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
mobile_method($database, 'GET');
mobile_respond($database, ['data' => ['api_version' => 2, 'authenticated' => !empty($_SESSION['user_id']), 'csrf_token' => mobile_token($database)] + (!empty($_SESSION['user_id']) ? mobile_capabilities($database) : ['roles' => [], 'permissions' => [], 'workspaces' => []])]);
$user = mobile_user($database);
$id = (int) $user['id'];
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
