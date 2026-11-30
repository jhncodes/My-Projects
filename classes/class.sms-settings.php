<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/class.phil-sms.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.philippine-phone.php';
require_once __DIR__ . '/class.audit.php';
const SMS_SETTINGS_FOOTER = 'This is an automated message. Please do not reply.';
const SMS_SETTINGS_TEMPLATE_DETAILS = ['student_name' => 'Student name', 'student_id' => 'Student ID', 'subject_code' => 'Subject code', 'section' => 'Section', 'term' => 'Semester & year', 'attendance_context' => 'Attendance summary'];
const SMS_SETTINGS_SENDER_ID = 'PhilSMS';
const SMS_SETTINGS_TEST_PHONE = '+639568473907';
const SMS_SETTINGS_TEST_MESSAGE = "Good day, this is a CampusTrack administration test message to verify SMS delivery.\n\n" . SMS_SETTINGS_FOOTER;
final class SmsSettings
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function testInstalled(): bool
    {
        if (!$this->installed()) {
            return false;
        }
        $pdo = database_open($this->database);
        return (int) mysqli_fetch_column(mysqli_query($pdo, "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sms_settings' AND COLUMN_NAME IN('test_phone_number','test_message','default_token_disabled')"), 0) === 3 && (bool) mysqli_fetch_column(mysqli_query($pdo, "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sms_test_messages'"), 0);
    }
    public function defaultCredentialPath(): string
    {
        return (string) (require BASE_PATH . '/config/services.php')['sms_credential_file'];
    }
    private function defaultCiphertext(): ?string
    {
        $path = $this->defaultCredentialPath();
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        return is_array($data) && ($data['version'] ?? 0) === 1 && is_string($data['token_ciphertext'] ?? null) ? $data['token_ciphertext'] : null;
    }
    public function installed(): bool
    {
        return (bool) mysqli_fetch_column(mysqli_query(database_open($this->database), "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sms_settings'"), 0);
    }
    public function raw(): array
    {
        if (!$this->installed()) {
            return ['enabled' => 0, 'sender_id' => SMS_SETTINGS_SENDER_ID, 'absence_threshold' => 4, 'revision' => 0, 'token_ciphertext' => null];
        }
        $settings = mysqli_fetch_assoc(mysqli_query(database_open($this->database), 'SELECT * FROM sms_settings WHERE id=1')) ?? false;
        if (!$settings) {
            throw new DomainException('Install the SMS database migration first.');
        }
        $settings += ['default_token_disabled' => 0, 'test_phone_number' => SMS_SETTINGS_TEST_PHONE, 'test_message' => SMS_SETTINGS_TEST_MESSAGE];
        $settings['test_message'] ??= SMS_SETTINGS_TEST_MESSAGE;
        // This PhilSMS account authorizes only this sender, regardless of legacy stored values.
        $settings['sender_id'] = SMS_SETTINGS_SENDER_ID;
        return $settings;
    }
    public function key(): string
    {
        $key = base64_decode((string) (require BASE_PATH . '/config/services.php')['sms_encryption_key'], true);
        if ($key === false || strlen($key) !== 32) {
            throw new DomainException('SMS encryption is not configured on the server.');
        }
        return $key;
    }
    public function encrypt(string $plain): string
    {
        if (!extension_loaded('openssl')) {
            throw new DomainException('Enable PHP OpenSSL before saving SMS credentials.');
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, 'campustrack-philsms');
        if ($cipher === false) {
            throw new DomainException('Could not securely save SMS credentials.');
        }
        return base64_encode($iv . $tag . $cipher);
    }
    public function token(?array $settings = null): string
    {
        if (!extension_loaded('openssl')) {
            throw new DomainException('Enable PHP OpenSSL for SMS credentials.');
        }
        $settings ??= $this->raw();
        $cipher = $settings['token_ciphertext'] ?? null;
        if (!$cipher && empty($settings['default_token_disabled'])) {
            $cipher = $this->defaultCiphertext();
        }
        $blob = base64_decode($cipher ?? '', true);
        if (!$blob || strlen($blob) < 29) {
            throw new DomainException('Add the PhilSMS API token in SMS settings.');
        }
        $plain = openssl_decrypt(substr($blob, 28), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, substr($blob, 0, 12), substr($blob, 12, 16), 'campustrack-philsms');
        if ($plain === false) {
            throw new DomainException('SMS credentials could not be decrypted. Replace the token in SMS settings.');
        }
        return $plain;
    }
    public function ready(?array $settings = null): bool
    {
        if (!extension_loaded('curl') || !extension_loaded('openssl')) {
            return false;
        }
        $settings ??= $this->raw();
        try {
            return (bool) $settings['enabled'] && $settings['sender_id'] !== '' && $this->token($settings) !== '';
        } catch (DomainException) {
            return false;
        }
    }
    public function publicSettings(): array
    {
        if (!permission_can_manage_sms_settings($this->database)) {
            throw new DomainException('Only administrators may view SMS settings.');
        }
        $s = $this->raw();
        $hasDefault = empty($s['default_token_disabled']) && $this->defaultCiphertext() !== null;
        $s['token_configured'] = !empty($s['token_ciphertext']) || $hasDefault;
        $s['token_source'] = !empty($s['token_ciphertext']) ? 'saved' : ($hasDefault ? 'server_default' : 'none');
        unset($s['token_ciphertext']);
        $s['test_available'] = $this->testInstalled();
        $s['api_endpoint'] = (new PhilSms($this->database))->baseUrl();
        $s['sender_locked'] = true;
        try {
            $this->key();
            $s['encryption_ready'] = true;
        } catch (DomainException) {
            $s['encryption_ready'] = false;
        }
        $s['ready'] = $this->ready();
        return $s;
    }
    public function validateTemplate(string $text, string $field): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        $title = $field === 'threshold_template' ? 'Attendance threshold message' : 'Dropped subject message';
        if (mb_strlen($text) > 1500) {
            throw new DomainException($title . ' must be at most 1,500 characters.');
        }
        $remaining = preg_replace_callback('/\{([^{}]*)\}/', fn(array $match): string => $this->validateTemplateDetail($title, $match), $text);
        if (strpbrk($remaining, '{}') !== false) {
            throw new DomainException($title . ' contains incomplete or nested detail brackets. Delete the broken detail and insert it using the chips.');
        }
        foreach (['student_name', 'student_id', 'subject_code'] as $key) {
            if (!str_contains($text, '{' . $key . '}')) {
                throw new DomainException($title . ' must include Student name, Student ID, and Subject code.');
            }
        }
        if ($field === 'threshold_template' && !str_contains($text, '{attendance_context}')) {
            throw new DomainException('Attendance threshold message must include Attendance summary.');
        }
        if (!str_ends_with($text, SMS_SETTINGS_FOOTER)) {
            throw new DomainException('Keep the automated-message footer at the end of ' . $title . '.');
        }
        return $text;
    }
    public function save(array $data, int $actor): array
    {
        if (!permission_can_manage_sms_settings($this->database) || (int) (auth_user($this->database)['id'] ?? 0) !== $actor) {
            throw new DomainException('Only administrators may manage SMS settings.');
        }
        if (!$this->installed()) {
            throw new DomainException('Install the SMS database migration first.');
        }
        $s = $this->raw();
        $sender = SMS_SETTINGS_SENDER_ID;
        $threshold = filter_var($data['absence_threshold'] ?? 4, FILTER_VALIDATE_INT);
        if (isset($data['sender_id']) && trim((string) $data['sender_id']) !== SMS_SETTINGS_SENDER_ID) {
            throw new DomainException('The Sender ID is fixed to PhilSMS for this account. Refresh settings before saving.');
        }
        if ($threshold === false || $threshold < 1 || $threshold > 100) {
            throw new DomainException('Choose an attendance threshold between 1 and 100.');
        }
        if ($sender !== '' && !preg_match('/\A(?:[A-Za-z0-9 ]{1,11}|\+?\d{10,15})\z/', $sender)) {
            throw new DomainException('Use your PhilSMS sender ID: up to 11 letters/numbers, or a valid phone number.');
        }
        $templates = [];
        foreach (['threshold_template', 'dropped_template'] as $field) {
            $templates[$field] = $this->validateTemplate((string) ($data[$field] ?? ''), $field);
        }
        $token = trim((string) ($data['api_token'] ?? ''));
        $cipher = $s['token_ciphertext'];
        $defaultDisabled = (int) ($s['default_token_disabled'] ?? 0);
        if (!empty($data['remove_token'])) {
            if (!$this->testInstalled() && $this->defaultCiphertext() !== null) {
                throw new DomainException('Install the SMS test-message migration before removing the default token.');
            }
            $cipher = null;
            $defaultDisabled = 1;
        } elseif ($token !== '') {
            if (strlen($token) > 1000 || preg_match('/[\r\n]/', $token)) {
                throw new DomainException('Enter a valid PhilSMS API token.');
            }
            $cipher = $this->encrypt($token);
        }
        $enabled = !empty($data['enabled']) ? 1 : 0;
        if ($enabled) {
            if (!extension_loaded('curl')) {
                throw new DomainException('Enable PHP cURL before enabling SMS.');
            }
            $this->token(['token_ciphertext' => $cipher, 'default_token_disabled' => $defaultDisabled]);
            if ($sender === '') {
                throw new DomainException('Set a sender ID before enabling SMS.');
            }
        }
        $testFields = '';
        $testValues = [];
        if ($this->testInstalled()) {
            $phone = (new PhilippinePhone($this->database))->normalize((string) ($data['test_phone_number'] ?? $s['test_phone_number']));
            if (!$phone) {
                throw new DomainException('Enter a Philippine mobile number for the SMS test recipient.');
            }
            $testMessage = trim((string) ($data['test_message'] ?? $s['test_message']));
            if ($testMessage === '' || mb_strlen($testMessage) > 1500 || !str_ends_with($testMessage, SMS_SETTINGS_FOOTER)) {
                throw new DomainException('Use a test message of up to 1,500 characters and keep the automated-message footer.');
            }
            $testFields = ',default_token_disabled=?,test_phone_number=?,test_message=?';
            $testValues = [$defaultDisabled, $phone, $testMessage];
        }
        database_query(database_open($this->database), 'UPDATE sms_settings SET enabled=?,token_ciphertext=?,sender_id=?,absence_threshold=?,threshold_template=?,dropped_template=?' . $testFields . ',revision=revision+1,updated_by=?,updated_at=NOW() WHERE id=1', array_merge([$enabled, $cipher, $sender, $threshold, $templates['threshold_template'], $templates['dropped_template']], $testValues, [$actor]));
        (new Audit($this->database))->log($actor, 'update_sms_settings', 'sms_settings', 1, 'SMS configuration updated; credentials redacted.');
        return $this->publicSettings();
    }
    private function validateTemplateDetail($title, array $match): string
    {
        if (!isset(SMS_SETTINGS_TEMPLATE_DETAILS[$match[1]])) {
            throw new DomainException($title . ' contains an unknown detail. Replace it using the detail chips.');
        }
        return '';
    }
}
