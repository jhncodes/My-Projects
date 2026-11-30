<?php

declare (strict_types=1);
require_once __DIR__ . '/../database/web-push.php';
require_once __DIR__ . '/../config/database.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/initialization.php';
database_web_push_transfer($database, database_open($database));
echo "Web Push/UnifiedPush schema and first-party usage counters are ready. Legacy tokens are inactive.\n";
