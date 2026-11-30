<?php

declare (strict_types=1);
require_once __DIR__ . '/../database/install.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/initialization.php';
database_install_learning_goals($database);
echo "Learning goals installed. Existing permission choices preserved.\n";
