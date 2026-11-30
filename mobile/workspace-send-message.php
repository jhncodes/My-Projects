<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../classes/class.message.php';
require_once __DIR__ . '/../includes/mobile-http.php';
mobile_method($database, 'POST');
$actor = (int) mobile_user($database)['id'];
mobile_csrf($database);
mobile_permission($database, 'send_messages');
mobile_rate_limit($database, 'mail-send', 30, 60);
if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    throw new RequestFailure(413, 'request_too_large', 'Choose fewer or smaller attachments.');
}
$data = $_POST;
if (empty($data['is_announcement'])) {
    unset($data['is_announcement']);
}
$id = (new Message($database))->send($data, $actor, $_FILES['attachments'] ?? null);
mobile_respond($database, ['data' => ['id' => $id, 'message' => 'Message sent.']]);
