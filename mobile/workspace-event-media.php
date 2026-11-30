<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../classes/class.event.php';
require_once __DIR__ . '/../includes/mobile-http.php';
mobile_method($database, 'POST');
$actor = (int) mobile_user($database)['id'];
mobile_csrf($database);
mobile_permission($database, 'manage_events');
mobile_rate_limit($database, 'event-media', 20, 60);
if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    throw new RequestFailure(413, 'request_too_large', 'Choose fewer or smaller images.');
}
$data = mobile_workspace_event_input($database, $_POST);
$id = (int) ($data['id'] ?? 0);
$credentials = null;
if ($id) {
    (new Event($database))->update($id, $data, $actor, $_FILES['banner_image'] ?? null, $_FILES['event_images'] ?? null, $credentials);
} else {
    $id = (new Event($database))->create($data, $actor, $_FILES['banner_image'] ?? null, $_FILES['event_images'] ?? null, $credentials);
}
mobile_respond($database, ['data' => ['id' => $id, 'message' => 'Event saved.', 'credentials' => $credentials]]);
