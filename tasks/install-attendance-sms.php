<?php

declare (strict_types=1);
require_once __DIR__ . '/../database/install.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/initialization.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../database/audit.php';
database_install_attendance_sms($database);
echo "Attendance SMS installed. Existing configuration and grants are preserved; new installations start with sending disabled.\n";
