<?php

declare (strict_types=1);
require_once __DIR__ . '/../classes/class.sms-settings.php';
// Secret arrives on stdin, never as a command-line argument or committed source.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/initialization.php';
try {
    $token = trim((string) stream_get_contents(STDIN));
    if ($token === '' || strlen($token) > 1000 || preg_match('/[\r\n]/', $token)) {
        throw new DomainException('Provide a valid PhilSMS token on standard input.');
    }
    $sender = SMS_SETTINGS_SENDER_ID;
    if (isset($argv[1]) && $argv[1] !== $sender) {
        throw new DomainException('This account uses the fixed PhilSMS sender.');
    }
    $path = (new SmsSettings($database))->defaultCredentialPath();
    if (is_file($path)) {
        throw new DomainException('Default credentials already exist. Replace the token through Administrator SMS settings.');
    }
    $cipher = (new SmsSettings($database))->encrypt($token);
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
        throw new RuntimeException('Could not create private credential storage.');
    }
    $file = fopen($path, 'x');
    if (!$file) {
        throw new RuntimeException('Could not create private credential storage.');
    }
    try {
        $data = json_encode(['version' => 1, 'sender_id' => $sender, 'token_ciphertext' => $cipher], JSON_THROW_ON_ERROR);
        if (fwrite($file, $data) !== strlen($data)) {
            throw new RuntimeException('Could not save private default credentials.');
        }
    } finally {
        fclose($file);
    }
    chmod($path, 0600);
    echo "Encrypted default token configured. No database changes or SMS sends were performed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, ($e instanceof DomainException ? $e->getMessage() : 'Could not configure private default credentials.') . "\n");
    exit(1);
}
