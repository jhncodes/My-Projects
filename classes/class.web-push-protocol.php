<?php

declare (strict_types=1);
/** RFC 8291 payload encryption and RFC 8292 VAPID, using native PHP/OpenSSL. */
final class WebPushProtocol
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
    public function decode(string $value, int $length): string
    {
        if (!preg_match('/\A[A-Za-z0-9_-]+\z/', $value)) {
            throw new DomainException('Invalid push key encoding.');
        }
        $bytes = base64_decode(strtr($value, '-_', '+/'), true);
        if ($bytes === false || strlen($bytes) !== $length || $this->encode($bytes) !== $value) {
            throw new DomainException('Invalid push key length.');
        }
        return $bytes;
    }
    public function generateKeys(): array
    {
        $key = $this->newKey();
        if (!openssl_pkey_export($key, $pem)) {
            throw new RuntimeException('Unable to export push keys.');
        }
        return ['public_key' => $this->encode($this->publicBytes($key)), 'private_key_pem' => $pem];
    }
    private function newKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (!$key) {
            throw new RuntimeException('P-256 support is required for Web Push.');
        }
        return $key;
    }
    public function publicBytes(OpenSSLAsymmetricKey $key): string
    {
        $details = openssl_pkey_get_details($key);
        if (!$details || ($details['ec']['curve_name'] ?? '') !== 'prime256v1' || !isset($details['ec']['x'], $details['ec']['y'])) {
            throw new DomainException('A P-256 push key is required.');
        }
        return "\x04" . str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT) . str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
    }
    public function importPublic(string $bytes): OpenSSLAsymmetricKey
    {
        if (strlen($bytes) !== 65 || $bytes[0] !== "\x04") {
            throw new DomainException('Invalid P-256 public key.');
        }
        // SubjectPublicKeyInfo: id-ecPublicKey / prime256v1 / uncompressed point.
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $bytes;
        $key = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n");
        if (!$key || !hash_equals($bytes, $this->publicBytes($key))) {
            throw new DomainException('Invalid push public key.');
        }
        return $key;
    }
    /** Only browser-operated HTTPS push endpoints may receive authenticated requests. */
    public function endpoint(string $endpoint, string $transport = 'webpush'): string
    {
        $url = parse_url($endpoint);
        if (strlen($endpoint) > 2048 || preg_match('/[\x00-\x20\x7f]/', $endpoint) || !$url || ($url['scheme'] ?? '') !== 'https' || isset($url['user'], $url['pass']) || isset($url['user']) || isset($url['pass']) || isset($url['fragment']) || isset($url['port']) && $url['port'] !== 443 || empty($url['path'])) {
            throw new DomainException('Invalid browser push endpoint.');
        }
        $host = strtolower($url['host'] ?? '');
        $allowed = in_array($host, ['fcm.googleapis.com', 'web.push.apple.com'], true) || str_ends_with($host, '.push.services.mozilla.com') || $host === 'push.services.mozilla.com' || str_ends_with($host, '.notify.windows.com');
        if ($transport === 'unifiedpush') {
            $hosts = array_filter(array_map('trim', explode(',', (string) (require BASE_PATH . '/config/services.php')['push_allowed_hosts'])));
            $allowed = in_array($host, $hosts, true) && !filter_var($host, FILTER_VALIDATE_IP) && $host !== 'localhost' && !str_ends_with($host, '.localhost') && str_contains($host, '.');
        }
        if (!$allowed) {
            throw new DomainException('Unsupported push service.');
        }
        return $endpoint;
    }
    public function subscription(array $input, string $transport = 'webpush'): array
    {
        if (!isset($input['endpoint'], $input['keys']['p256dh'], $input['keys']['auth']) || !is_string($input['endpoint']) || !is_string($input['keys']['p256dh']) || !is_string($input['keys']['auth'])) {
            throw new DomainException('Invalid browser push subscription.');
        }
        $public = $this->decode($input['keys']['p256dh'], 65);
        $this->importPublic($public);
        $this->decode($input['keys']['auth'], 16);
        return ['endpoint' => $this->endpoint($input['endpoint'], $transport), 'keys' => ['p256dh' => $input['keys']['p256dh'], 'auth' => $input['keys']['auth']]];
    }
    /** Optional fixed inputs support reproducible published interoperability vectors. */
    public function encrypt(string $payload, array $subscription, ?OpenSSLAsymmetricKey $sender = null, ?string $salt = null): string
    {
        if (strlen($payload) > 3993) {
            throw new DomainException('Push payload exceeds the Web Push limit.');
        }
        $receiver = $this->decode($subscription['keys']['p256dh'] ?? '', 65);
        $auth = $this->decode($subscription['keys']['auth'] ?? '', 16);
        $sender ??= $this->newKey();
        $senderPublic = $this->publicBytes($sender);
        $secret = openssl_pkey_derive($this->importPublic($receiver), $sender, 32);
        if ($secret === false || strlen($secret) !== 32) {
            throw new DomainException('Invalid push key agreement.');
        }
        $salt ??= random_bytes(16);
        if (strlen($salt) !== 16) {
            throw new DomainException('Invalid push salt.');
        }
        $keyPrk = hash_hmac('sha256', $secret, $auth, true);
        $ikm = hash_hmac('sha256', "WebPush: info\x00" . $receiver . $senderPublic . "\x01", $keyPrk, true);
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\x00\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\x00\x01", $prk, true), 0, 12);
        $encrypted = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($encrypted === false || strlen($tag) !== 16) {
            throw new RuntimeException('Push encryption failed.');
        }
        return $salt . pack('N', 4096) . "A" . $senderPublic . $encrypted . $tag;
    }
    public function authorization(string $endpoint, string $privatePem, string $subject, ?int $now = null, string $transport = 'webpush'): string
    {
        $this->endpoint($endpoint, $transport);
        if (!preg_match('~\A(?:mailto:[^\s@]+@[^\s@]+|https://[^\s]+)\z~', $subject) || strlen($subject) > 254) {
            throw new DomainException('Configure a valid VAPID contact URI.');
        }
        $key = openssl_pkey_get_private($privatePem);
        if (!$key) {
            throw new RuntimeException('Invalid private VAPID key.');
        }
        $public = $this->encode($this->publicBytes($key));
        $parts = parse_url($endpoint);
        $audience = 'https://' . strtolower($parts['host']);
        $header = $this->encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256'], JSON_THROW_ON_ERROR));
        $claims = $this->encode(json_encode(['aud' => $audience, 'exp' => ($now ?? time()) + 3600, 'sub' => $subject], JSON_THROW_ON_ERROR));
        $unsigned = $header . '.' . $claims;
        if (!openssl_sign($unsigned, $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('VAPID signing failed.');
        }
        return 'vapid t=' . $unsigned . '.' . $this->encode($this->joseSignature($der)) . ', k=' . $public;
    }
    /** OpenSSL ECDSA uses ASN.1 DER; ES256 requires fixed-width R || S. */
    private function joseSignature(string $der): string
    {
        $offset = 2;
        if (strlen($der) < 8 || ord($der[0]) !== 0x30 || ord($der[1]) !== strlen($der) - 2) {
            throw new RuntimeException('Invalid ECDSA signature.');
        }
        $result = '';
        for ($i = 0; $i < 2; $i++) {
            if (($der[$offset++] ?? '') !== "\x02") {
                throw new RuntimeException('Invalid ECDSA integer.');
            }
            $length = ord($der[$offset++] ?? "\x00");
            if ($length < 1 || $length > 33 || $offset + $length > strlen($der)) {
                throw new RuntimeException('Invalid ECDSA length.');
            }
            $part = ltrim(substr($der, $offset, $length), "\x00");
            if (strlen($part) > 32) {
                throw new RuntimeException('Invalid ECDSA component.');
            }
            $result .= str_pad($part, 32, "\x00", STR_PAD_LEFT);
            $offset += $length;
        }
        if ($offset !== strlen($der)) {
            throw new RuntimeException('Trailing ECDSA data.');
        }
        return $result;
    }
}
