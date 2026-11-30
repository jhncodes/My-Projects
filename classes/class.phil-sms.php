<?php

declare (strict_types=1);
require_once __DIR__ . '/class.sms-settings.php';
/** Keep credentials and provider traffic entirely server-side. */
final class PhilSms
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function baseUrl(): string
    {
        $base = rtrim((string) (require BASE_PATH . '/config/services.php')['sms_api_url'], '/') . '/';
        // Never let a configurable URL forward the Bearer token to another host.
        if (!in_array($base, ['https://dashboard.philsms.com/api/v3/', 'https://app.philsms.com/api/v3/'], true)) {
            throw new DomainException('Configure an official PhilSMS HTTPS API endpoint on the server.');
        }
        return $base;
    }
    public function request(string $path, ?array $body = null, ?array $settings = null): array
    {
        if (!extension_loaded('curl')) {
            throw new DomainException('The server needs the PHP cURL extension for SMS.');
        }
        $token = (new SmsSettings($this->database))->token($settings);
        if (!preg_match('~\A(?:balance|sms/send|sms/[A-Za-z0-9._%-]+)\z~', $path)) {
            throw new DomainException('Invalid PhilSMS API action.');
        }
        $ch = curl_init($this->baseUrl() . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 25, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/json', 'Content-Type: application/json']]);
        if ($body !== null) {
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body, JSON_THROW_ON_ERROR)]);
        }
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false) {
            return ['ok' => false, 'ambiguous' => $body !== null && !in_array($errno, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT], true), 'error' => 'network_error', 'http' => $http];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return ['ok' => false, 'ambiguous' => $body !== null, 'error' => 'invalid_provider_response', 'http' => $http];
        }
        if ($http < 200 || $http >= 300 || ($data['status'] ?? '') !== 'success') {
            $error = $this->errorCode($http, $data);
            return ['ok' => false, 'ambiguous' => $body !== null && $http >= 500, 'error' => $error, 'http' => $http];
        }
        return ['ok' => true, 'data' => $data['data'] ?? [], 'http' => $http];
    }
    public function send(string $recipient, string $message, ?array $settings = null): array
    {
        $s = $settings ?? (new SmsSettings($this->database))->raw();
        return $this->request('sms/send', $this->payload($recipient, $message), $s);
    }
    public function payload(string $recipient, string $message): array
    {
        return ['recipient' => ltrim($recipient, '+'), 'sender_id' => SMS_SETTINGS_SENDER_ID, 'type' => $this->segments($message)['type'], 'message' => $message];
    }
    public function balance(): array
    {
        $result = $this->request('balance');
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return ['ok' => true, 'data' => $this->balanceData($result['data']), 'http' => $result['http']];
    }
    /** Classify known business failures without exposing raw provider/account objects. */
    public function errorCode(int $http, array $data): string
    {
        if ($http === 429) {
            return 'rate_limited';
        }
        if ($http === 401) {
            return 'credentials_rejected';
        }
        $parts = [];
        $this->collectErrorParts($data['message'] ?? '', $parts);
        $this->collectErrorParts($data['errors'] ?? [], $parts);
        $message = implode(' ', $parts);
        if (preg_match('/(?:sender(?:[ _-]?id)?|\bsid\b).*(?:invalid|not.*(?:approved|registered|found|allowed|available)|unapproved|unregistered|unavailable|restricted|pending|inactive|unauthori[sz]ed|does not exist)/is', $message)) {
            return 'sender_not_approved';
        }
        if (preg_match('/(?:invalid|unapproved|unauthori[sz]ed|unregistered).*sender/is', $message)) {
            return 'sender_not_approved';
        }
        if (preg_match('/(?:api[ _-]?token|credentials|authentication|unauthenticated|unauthori[sz]ed)/i', $message)) {
            return 'credentials_rejected';
        }
        if (preg_match('/(?:subscription|plan|account).*(?:expired|inactive|disabled|suspended|not.*active|not.*subscribed)|(?:active|purchase|select).*(?:subscription|plan).*required/i', $message)) {
            return 'account_inactive';
        }
        if (preg_match('/balance|insufficient.*(?:credit|unit)|not enough.*(?:credit|unit)/i', $message)) {
            return 'insufficient_balance';
        }
        if (preg_match('/(?:recipient|phone|mobile|destination).*(?:invalid|not.*valid|unsupported|required)/i', $message)) {
            return 'invalid_recipient';
        }
        if (preg_match('/(?:message[ _-]?type|sms[ _-]?type|\btype\b).*(?:invalid|unsupported|not.*allowed)/i', $message)) {
            return 'unsupported_message_type';
        }
        if (preg_match('/(?:message|content).*(?:required|too long|prohibited|blocked)/i', $message)) {
            return 'invalid_message';
        }
        return 'provider_rejected';
    }
    private function collectErrorParts(mixed $value, array &$parts, int $depth = 0): void
    {
        if ($depth > 3) {
            return;
        }
        if (is_string($value)) {
            $parts[] = mb_substr($value, 0, 400);
        } elseif (is_array($value)) {
            foreach ($value as $key => $child) {
                if (is_string($key)) {
                    $parts[] = $key;
                }
                $this->collectErrorParts($child, $parts, $depth + 1);
            }
        }
    }
    public function balanceData(mixed $data): array
    {
        $value = null;
        $kind = 'balance';
        if (is_scalar($data) && !is_bool($data)) {
            $value = $data;
        } elseif (is_array($data)) {
            $data = $data[0] ?? $data;
            if (!is_array($data)) {
                return ['balance' => is_scalar($data) && !is_bool($data) ? $data : null, 'kind' => $kind];
            }
            foreach (['remaining_balance', 'remaining_sms', 'remaining_sms_unit', 'remaining_units', 'remaining_unit', 'sms_unit', 'sms_units', 'balance', 'credit', 'remaining'] as $field) {
                if (isset($data[$field]) && is_scalar($data[$field]) && !is_bool($data[$field])) {
                    $value = $data[$field];
                    $kind = $field === 'remaining_balance' ? 'account_balance' : (str_contains($field, 'sms') || str_contains($field, 'unit') ? 'sms_units' : 'balance');
                    break;
                }
            }
        }
        // Expose only the balance, never an arbitrary provider account object.
        return ['balance' => $value, 'kind' => $kind];
    }
    public function segments(string $message): array
    {
        $basic = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞ ÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
        $extension = "^{}\\[~]|€\f";
        $length = 0;
        $unicode = false;
        foreach (preg_split('//u', $message, -1, PREG_SPLIT_NO_EMPTY) as $char) {
            if (mb_strpos($basic, $char) !== false) {
                $length++;
            } elseif (mb_strpos($extension, $char) !== false) {
                $length += 2;
            } else {
                $unicode = true;
                break;
            }
        }
        if ($unicode) {
            $length = (int) (strlen(mb_convert_encoding($message, 'UTF-16BE', 'UTF-8')) / 2);
        }
        $single = $unicode ? 70 : 160;
        $multi = $unicode ? 67 : 153;
        return ['type' => $unicode ? 'unicode' : 'plain', 'units' => $length, 'segments' => $length <= $single ? 1 : (int) ceil($length / $multi)];
    }
    public function uid(array $data): ?string
    {
        $candidate = $data['uid'] ?? $data[0]['uid'] ?? null;
        return is_scalar($candidate) && strlen((string) $candidate) <= 190 ? (string) $candidate : null;
    }
}
