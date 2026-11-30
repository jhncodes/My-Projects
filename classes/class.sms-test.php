<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.sms-settings.php';
require_once __DIR__ . '/class.phil-sms.php';
require_once __DIR__ . '/class.philippine-phone.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.audit.php';
/** Explicit admin-only diagnostics, independent of routine attendance sending. */
final class SmsTest
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    private function authorize(int $actor): void
    {
        if (!permission_can_manage_sms_settings($this->database) || auth_preview_role($this->database) !== null || (int) (auth_user($this->database)['id'] ?? 0) !== $actor) {
            throw new DomainException('Only administrators outside View As may send test messages.');
        }
        if (!(new SmsSettings($this->database))->testInstalled()) {
            throw new DomainException('Install the SMS test-message migration first.');
        }
    }
    private function configuration(): array
    {
        $s = (new SmsSettings($this->database))->raw();
        if (!extension_loaded('curl')) {
            throw new DomainException('Enable PHP cURL before testing SMS delivery.');
        }
        if (!preg_match('/\A(?:[A-Za-z0-9 ]{1,11}|\+?\d{10,15})\z/', $s['sender_id'])) {
            throw new DomainException('Save a valid registered Sender ID before sending a test message.');
        }
        $token = (new SmsSettings($this->database))->token($s);
        return [$s, hash('sha256', json_encode([$s['revision'], $s['sender_id'], (new PhilSms($this->database))->baseUrl(), hash('sha256', $token)], JSON_THROW_ON_ERROR))];
    }
    public function review(int $actor, array $input): array
    {
        $this->authorize($actor);
        [$settings, $fingerprint] = $this->configuration();
        $recipient = (new PhilippinePhone($this->database))->normalize((string) ($input['recipient'] ?? $settings['test_phone_number']));
        $message = trim((string) ($input['message'] ?? $settings['test_message']));
        if (!$recipient) {
            throw new DomainException('Enter a Philippine mobile number for the test recipient.');
        }
        if ($message === '' || mb_strlen($message) > 1500 || !str_ends_with($message, SMS_SETTINGS_FOOTER)) {
            throw new DomainException('Use a test message of up to 1,500 characters with the automated-message footer.');
        }
        $token = bin2hex(random_bytes(24));
        $reviews = $_SESSION['sms_test_reviews'] ?? [];
        foreach ($reviews as $key => $review) {
            if ($review['expires'] < time()) {
                unset($reviews[$key]);
            }
        }
        if (count($reviews) >= 3) {
            array_shift($reviews);
        }
        $reviews[$token] = ['actor' => $actor, 'expires' => time() + 600, 'recipient' => $recipient, 'message' => $message, 'fingerprint' => $fingerprint];
        $_SESSION['sms_test_reviews'] = $reviews;
        return ['review_token' => $token, 'recipient' => $recipient, 'message' => $message, 'sender_id' => $settings['sender_id'], 'segments' => (new PhilSms($this->database))->segments($message), 'routine_sending_enabled' => (bool) $settings['enabled']];
    }
    private function publicRow(array $row): array
    {
        if ($row['status'] === 'sending' && strtotime($row['created_at']) < time() - 90) {
            $row['status'] = 'unknown';
            $row['error_code'] = 'network_error';
        }
        return array_intersect_key($row, array_flip(['id', 'recipient', 'message', 'status', 'provider_uid', 'error_code', 'created_at', 'updated_at']));
    }
    public function send(int $actor, string $token, ?callable $transport = null): array
    {
        $this->authorize($actor);
        if (!preg_match('/\A[a-f0-9]{48}\z/', $token)) {
            throw new DomainException('Review the test message before sending.');
        }
        $pdo = database_open($this->database);
        $key = hash('sha256', $actor . ':' . $token);
        $find_sql = 'SELECT * FROM sms_test_messages WHERE review_key=? AND actor_id=?';
        $find = database_query($pdo, $find_sql, [$key, $actor]);
        if ($existing = mysqli_fetch_assoc($find) ?? false) {
            return $this->publicRow($existing);
        }
        $review = $_SESSION['sms_test_reviews'][$token] ?? null;
        if (!$review || $review['actor'] !== $actor || $review['expires'] < time()) {
            throw new DomainException('This test review expired. Review the test message again.');
        }
        [, $fingerprint] = $this->configuration();
        if (!hash_equals($review['fingerprint'], $fingerprint)) {
            throw new DomainException('SMS settings changed. Review the test message again.');
        }
        transaction_begin($pdo);
        try {
            // Serialize claims across administrators; duplicate requests cannot create another send.
            mysqli_fetch_column(mysqli_query($pdo, 'SELECT id FROM sms_settings WHERE id=1 FOR UPDATE'), 0);
            $find = database_query($pdo, $find_sql, [$key, $actor]);
            if ($existing = mysqli_fetch_assoc($find) ?? false) {
                transaction_commit($pdo);
                return $this->publicRow($existing);
            }
            [$dispatchSettings, $fingerprint] = $this->configuration();
            if (!hash_equals($review['fingerprint'], $fingerprint)) {
                throw new DomainException('SMS settings changed. Review the test message again.');
            }
            if (mysqli_fetch_column(mysqli_query($pdo, 'SELECT id FROM sms_test_messages WHERE created_at>DATE_SUB(NOW(),INTERVAL 60 SECOND) LIMIT 1'), 0)) {
                throw new DomainException('Wait one minute before sending another test message.');
            }
            database_query($pdo, 'INSERT INTO sms_test_messages(review_key,actor_id,recipient,message) VALUES(?,?,?,?)', [$key, $actor, $review['recipient'], $review['message']]);
            $id = (int) mysqli_insert_id($pdo);
            transaction_commit($pdo);
        } catch (Throwable $e) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $e;
        }
        // Once claimed, never automatically retry an interrupted/ambiguous provider request.
        try {
            $result = $transport ? $transport($review['recipient'], $review['message']) : (new PhilSms($this->database))->send($review['recipient'], $review['message'], $dispatchSettings);
        } catch (Throwable) {
            $result = ['ok' => false, 'ambiguous' => true, 'error' => 'network_error'];
        }
        $uid = $result['ok'] ?? false ? (new PhilSms($this->database))->uid(is_array($result['data'] ?? null) ? $result['data'] : []) : null;
        $status = $result['ok'] ?? false ? $uid ? 'accepted' : 'unknown' : (!empty($result['ambiguous']) ? 'unknown' : 'failed');
        $error = $result['ok'] ?? false ? $uid ? null : 'missing_provider_id' : $result['error'] ?? 'provider_rejected';
        $knownErrors = ['network_error', 'missing_provider_id', 'credentials_rejected', 'rate_limited', 'insufficient_balance', 'provider_rejected', 'invalid_provider_response', 'sender_not_approved', 'account_inactive', 'invalid_recipient', 'invalid_message', 'unsupported_message_type'];
        if ($error !== null && !in_array($error, $knownErrors, true)) {
            $error = 'provider_rejected';
        }
        database_query($pdo, 'UPDATE sms_test_messages SET status=?,provider_uid=?,error_code=?,updated_at=NOW() WHERE id=?', [$status, $uid, $error, $id]);
        (new Audit($this->database))->log($actor, 'send_test_sms', 'sms_test_messages', $id, 'Administrator SMS diagnostic: ' . $status . '. Credentials and message details redacted.');
        $find = database_query($pdo, $find_sql, [$key, $actor]);
        return $this->publicRow(mysqli_fetch_assoc($find) ?? false);
    }
    public function history(int $actor): array
    {
        $this->authorize($actor);
        $pdo = database_open($this->database);
        return array_map($this->publicRow(...), mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM sms_test_messages ORDER BY id DESC LIMIT 5'), MYSQLI_ASSOC));
    }
}
