<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';
// Public entry point; implementation lives in Controller.
require_once __DIR__ . '/../includes/initialization.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}
csrf_verify();
auth_logout($database);
redirect('/auth/login.php');
