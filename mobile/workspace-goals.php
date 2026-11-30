<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.learning-goal.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$user = mobile_user($database);
$actor = (int) $user['id'];
$write = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$input = $write ? mobile_write($database, 524288) : $_GET;
if (!$write) {
    mobile_method($database, 'GET');
}
if ($write) {
    mobile_rate_limit($database, 'workspace-write', 120, 60);
}
$action = (string) ($input['action'] ?? '');
$mode = (string) ($input['mode'] ?? 'list');
$id = (int) ($input['id'] ?? 0);
$page = max(1, (int) ($input['page'] ?? 1));
$q = mb_substr(trim((string) ($input['q'] ?? '')), 0, 180);
$data = $write ? match ($action) {
    'save' => (new LearningGoal($database))->save($input),
    'archive' => (new LearningGoal($database))->archive($input),
    default => throw new DomainException('Choose a valid goal action.'),
} : (new LearningGoal($database))->listing();
mobile_respond($database, ['data' => $data]);
