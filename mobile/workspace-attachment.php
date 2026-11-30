<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.message-attachment.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$actor = (int) mobile_user($database)['id'];
mobile_method($database, 'GET');
mobile_permission($database, 'view_messages');
$record = (new MessageAttachment($database))->find($actor, (int) ($_GET['id'] ?? 0));
$path = (new MessageAttachment($database))->path($record['storage_name']);
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $record['original_name']) . '"');
header('Content-Length: ' . filesize($path));
session_write_close();
readfile($path);
