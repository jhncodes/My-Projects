<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../classes/class.violation.php';
require_once __DIR__ . '/../includes/mobile-http.php';
mobile_method($database, 'POST');
$actor = (int) mobile_user($database)['id'];
mobile_permission($database, 'manage_compliance');
mobile_csrf($database);
mobile_rate_limit($database, 'violation-write', 30, 60);
if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    throw new RequestFailure(413, 'request_too_large', 'Choose smaller evidence files.');
}
$id = (new Violation($database))->issue($_POST, $actor, $_FILES['evidence'] ?? null);
mobile_respond($database, ['data' => ['id' => $id, 'message' => 'Violation recorded.']]);
