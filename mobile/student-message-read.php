<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../classes/class.mobile-student.php';
require_once __DIR__ . '/../classes/class.message.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$user = mobile_user($database);
$id = (int) $user['id'];
mobile_permission($database, 'view_messages');
$input = mobile_write($database);
$messageId = filter_var($input['message_id'] ?? null, FILTER_VALIDATE_INT);
if (!$messageId || $messageId < 1) {
    throw new RequestFailure(422, 'validation', 'Select a valid message.');
}
if (!(new MobileStudent($database))->hasMessageRecipient($messageId, $id)) {
    throw new RequestFailure(404, 'not_found', 'Message not found.');
}
(new Message($database))->change($id, [$messageId], 'read');
mobile_respond($database, ['data' => ['message_id' => $messageId, 'read' => true]]);
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
