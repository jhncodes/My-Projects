<?php

declare (strict_types=1);
require_once __DIR__ . '/../database/audit.php';
require_once __DIR__ . '/../config/database.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/initialization.php';
echo json_encode(database_audit_install($database, database_open($database)), JSON_THROW_ON_ERROR) . PHP_EOL;
