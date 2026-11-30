<?php

declare (strict_types=1);
require_once __DIR__ . '/../classes/class.web-push-protocol.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/initialization.php';
$subject = rtrim((string) (require BASE_PATH . '/config/app.php')['url'], '/');
if (!filter_var($subject, FILTER_VALIDATE_URL) || parse_url($subject, PHP_URL_SCHEME) !== 'https') {
    throw new RuntimeException('Set the application URL to your public HTTPS website before generating VAPID keys.');
}
$path = (string) (require BASE_PATH . '/config/services.php')['push_key_file'] ?: BASE_PATH . '/storage/private/web-push-vapid.json';
$directory = realpath(dirname($path));
if (!$directory) {
    mkdir(dirname($path), 0700, true);
    $directory = realpath(dirname($path));
}
if (!$directory || !private_storage_path_allowed($directory)) {
    throw new RuntimeException('VAPID keys must be in protected private storage.');
}
$file = fopen($path, 'x');
if (!$file) {
    throw new RuntimeException('Key file already exists or cannot be created. Existing VAPID keys must not be overwritten.');
}
$complete = false;
try {
    if (!chmod($path, 0600)) {
        throw new RuntimeException('Could not restrict access to VAPID keys.');
    }
    $keys = (new WebPushProtocol($database))->generateKeys();
    $keys['subject'] = $subject;
    $json = json_encode($keys, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    if (fwrite($file, $json) !== strlen($json)) {
        throw new RuntimeException('Could not save VAPID keys.');
    }
    $complete = true;
} finally {
    fclose($file);
    if (!$complete) {
        unlink($path);
    }
    // Only the new file opened exclusively by this command.
}
echo "VAPID keys created privately. Set the signing-key path in the private PHP settings file. No secret keys printed.\n";
