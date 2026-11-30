<?php

declare (strict_types=1);
require_once __DIR__ . '/class.web-push-protocol.php';
/** Private signing-key provisioning. Existing files are validated, never replaced. */
final class PushKey
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function ensure(string $path, string $subject): array
    {
        if (parse_url($subject, PHP_URL_SCHEME) !== 'https' || !filter_var($subject, FILTER_VALIDATE_URL)) {
            throw new DomainException('A public HTTPS application URL is required.');
        }
        $directory = dirname($path);
        if (!is_dir($directory)) {
            $default = BASE_PATH . '/storage/private';
            $parent = realpath(dirname($directory));
            if ($directory !== $default && (!$parent || !private_storage_path_allowed($parent))) {
                throw new DomainException('Signing keys require private storage.');
            }
            if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('Cannot create private storage.');
            }
        }
        $directory = realpath($directory);
        if (!$directory || !private_storage_path_allowed($directory) || is_link($path)) {
            throw new DomainException('Signing keys require protected private storage.');
        }
        $path = $directory . DIRECTORY_SEPARATOR . basename($path);
        $lock = fopen($directory . '/.web-push-key.lock', 'c');
        if (!$lock) {
            throw new RuntimeException('Key lock unavailable.');
        }
        try {
            if (!chmod($directory . '/.web-push-key.lock', 0600) || !flock($lock, LOCK_EX)) {
                throw new RuntimeException('Cannot lock key provisioning.');
            }
            $created = false;
            if (!is_file($path)) {
                $keys = (new WebPushProtocol($this->database))->generateKeys();
                $keys['subject'] = $subject;
                $stream = fopen($path, 'x');
                if (!$stream) {
                    throw new RuntimeException('Key file cannot be created exclusively.');
                }
                $complete = false;
                try {
                    $json = json_encode($keys, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
                    if (!chmod($path, 0600) || fwrite($stream, $json) !== strlen($json) || !fflush($stream)) {
                        throw new RuntimeException('Cannot save signing keys.');
                    }
                    $complete = true;
                    $created = true;
                } finally {
                    fclose($stream);
                    if (!$complete) {
                        unlink($path);
                    }
                }
            }
            $bytes = file_get_contents($path);
            $keys = json_decode($bytes, true, 8, JSON_THROW_ON_ERROR);
            $private = openssl_pkey_get_private($keys['private_key_pem'] ?? '');
            if (!$private || empty($keys['public_key']) || empty($keys['subject']) || !hash_equals($keys['public_key'], (new WebPushProtocol($this->database))->encode((new WebPushProtocol($this->database))->publicBytes($private)))) {
                throw new RuntimeException('Existing signing keys are invalid; restore them instead of overwriting.');
            }
            $backup = $directory . '/web-push-vapid.recovery.json';
            if (!is_file($backup)) {
                $stream = fopen($backup, 'x');
                if (!$stream) {
                    throw new RuntimeException('Cannot create private recovery copy.');
                }
                $complete = false;
                try {
                    if (!chmod($backup, 0600) || fwrite($stream, $bytes) !== strlen($bytes) || !fflush($stream)) {
                        throw new RuntimeException('Cannot save private recovery copy.');
                    }
                    $complete = true;
                } finally {
                    fclose($stream);
                    if (!$complete) {
                        unlink($backup);
                    }
                }
            }
            return ['created' => $created, 'publicKey' => $keys['public_key'], 'recovery_copy_present' => is_file($backup)];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
