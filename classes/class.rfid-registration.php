<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.rfid.php';
final class RfidRegistration
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function start(int $userId, int $deviceId, int $actorId): array
    {
        $pdo = database_open($this->database);
        $user_sql = 'SELECT id FROM users WHERE id = :id AND status = "active"';
        $user = database_query($pdo, $user_sql, ['id' => $userId]);
        if (!mysqli_fetch_column($user, 0)) {
            throw new DomainException('Select an active user.');
        }
        $device_sql = 'SELECT id FROM devices WHERE id = :id AND status = "active" AND api_key_hash IS NOT NULL';
        $device = database_query($pdo, $device_sql, ['id' => $deviceId]);
        if (!mysqli_fetch_column($device, 0)) {
            throw new DomainException('Select an active scanner with an API key.');
        }
        database_query($pdo, 'UPDATE rfid_registration_requests SET status = "cancelled" WHERE requested_by = :actor AND status IN ("pending", "captured")', ['actor' => $actorId]);
        $token = bin2hex(random_bytes(32));
        database_query($pdo, 'INSERT INTO rfid_registration_requests (request_token, user_id, device_id, requested_by, expires_at)
             VALUES (:token, :user, :device, :actor, DATE_ADD(NOW(), INTERVAL 2 MINUTE))', ['token' => $token, 'user' => $userId, 'device' => $deviceId, 'actor' => $actorId]);
        return ['request_token' => $token, 'status' => 'pending', 'expires_in' => 120];
    }
    public function status(string $token, int $actorId): array
    {
        $request = $this->owned($token, $actorId);
        if ($request['status'] === 'pending' && !(bool) $request['is_active']) {
            database_query(database_open($this->database), 'UPDATE rfid_registration_requests SET status = "expired" WHERE id = :id', ['id' => $request['id']]);
            $request['status'] = 'expired';
        }
        $result = ['status' => $request['status'], 'expires_at' => $request['expires_at']];
        if ($request['status'] === 'captured' && $request['uid']) {
            $result['uid'] = $request['uid'];
            $owner_sql = 'SELECT users.id, users.school_id, CONCAT(users.first_name, " ", users.last_name) name
                 FROM rfid_cards JOIN users ON users.id = rfid_cards.user_id
                 WHERE rfid_cards.uid = :uid AND rfid_cards.status = "active" AND users.id <> :user LIMIT 1';
            $owner = database_query(database_open($this->database), $owner_sql, ['uid' => $request['uid'], 'user' => $request['user_id']]);
            $existing = mysqli_fetch_assoc($owner) ?? false ?: null;
            $result['requires_reassignment'] = $existing !== null;
            if ($existing) {
                $result['current_owner'] = $existing;
            }
        }
        return $result;
    }
    public function complete(string $token, int $actorId, bool $allowReassignment): array
    {
        $pdo = database_open($this->database);
        transaction_begin($pdo);
        try {
            $request = $this->owned($token, $actorId, true);
            if ($request['status'] !== 'captured' || !$request['uid']) {
                throw new DomainException('Scan a card before confirming the assignment.');
            }
            if (!(bool) $request['is_active']) {
                throw new DomainException('This registration request expired. Start another scan.');
            }
            $uid = (new Rfid($this->database))->assign((int) $request['user_id'], (string) $request['uid'], $actorId, $allowReassignment);
            database_query($pdo, 'UPDATE rfid_registration_requests SET status = "completed", completed_at = NOW() WHERE id = :id', ['id' => $request['id']]);
            transaction_commit($pdo);
            return ['status' => 'completed', 'uid' => $uid, 'user_id' => (int) $request['user_id']];
        } catch (Throwable $exception) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $exception;
        }
    }
    public function cancel(string $token, int $actorId): void
    {
        $request = $this->owned($token, $actorId);
        if (in_array($request['status'], ['pending', 'captured'], true)) {
            database_query(database_open($this->database), 'UPDATE rfid_registration_requests SET status = "cancelled" WHERE id = :id', ['id' => $request['id']]);
        }
    }
    public function capture(int $deviceId, string $uid): ?array
    {
        $pdo = database_open($this->database);
        database_query($pdo, 'UPDATE rfid_registration_requests SET status = "expired" WHERE status = "pending" AND expires_at <= NOW()', []);
        $statement_sql = 'SELECT id, request_token FROM rfid_registration_requests
             WHERE device_id = :device AND status = "pending" AND expires_at > NOW()
             ORDER BY created_at DESC LIMIT 1 FOR UPDATE';
        $statement = database_query($pdo, $statement_sql, ['device' => $deviceId]);
        $request = mysqli_fetch_assoc($statement) ?? false;
        if (!$request) {
            return null;
        }
        $uid = (new Rfid($this->database))->normalizeUid($uid);
        database_query($pdo, 'UPDATE rfid_registration_requests SET uid = :uid, status = "captured", captured_at = NOW() WHERE id = :id', ['uid' => $uid, 'id' => $request['id']]);
        return ['mode' => 'registration', 'message' => 'Card captured. Confirm the assignment in the web application.'];
    }
    private function owned(string $token, int $actorId, bool $lock = false): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            throw new DomainException('Invalid registration request.');
        }
        $statement_sql = 'SELECT *, expires_at > NOW() AS is_active
             FROM rfid_registration_requests
             WHERE request_token = :token AND requested_by = :actor
             LIMIT 1' . ($lock ? ' FOR UPDATE' : '');
        $statement = database_query(database_open($this->database), $statement_sql, ['token' => $token, 'actor' => $actorId]);
        $request = mysqli_fetch_assoc($statement) ?? false;
        if (!$request) {
            throw new DomainException('The registration request could not be found.');
        }
        return $request;
    }
}
