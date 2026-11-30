<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.audit.php';
final class Rfid
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function normalizeUid(string $uid): string
    {
        $uid = strtoupper(preg_replace('/[^A-Fa-f0-9]/', '', $uid) ?? '');
        if (!preg_match('/^[A-F0-9]{8,20}$/', $uid)) {
            throw new ScanRejection('RFID UID must contain 8 to 20 hexadecimal characters.', 'invalid_card_identifier');
        }
        return $uid;
    }
    public function assign(int $userId, string $uid, int $actorId, bool $allowReassignment = false): string
    {
        $uid = $this->normalizeUid($uid);
        $pdo = database_open($this->database);
        $ownsTransaction = !transaction_active($pdo);
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            $statement_sql = 'SELECT id FROM users WHERE id = :id AND status = "active"';
            $statement = database_query($pdo, $statement_sql, ['id' => $userId]);
            if (!mysqli_fetch_column($statement, 0)) {
                throw new DomainException('The selected user is not active.');
            }
            $statement_sql = 'SELECT * FROM rfid_cards WHERE uid = :uid FOR UPDATE';
            $statement = database_query($pdo, $statement_sql, ['uid' => $uid]);
            $existingUid = mysqli_fetch_assoc($statement) ?? false;
            if ($existingUid && $existingUid['user_id'] && (int) $existingUid['user_id'] !== $userId) {
                if (!$allowReassignment) {
                    throw new DomainException('That RFID card belongs to another user. Confirm reassignment to continue.');
                }
                $previousUserId = (int) $existingUid['user_id'];
                database_query($pdo, 'UPDATE rfid_cards SET user_id = NULL, status = "replaced" WHERE id = :id', ['id' => $existingUid['id']]);
                database_query($pdo, 'INSERT INTO rfid_assignment_history (rfid_card_id, user_id, action, performed_by, notes)
                     VALUES (:card_id, :user_id, "replaced", :actor_id, "Card reassigned to another user")', ['card_id' => $existingUid['id'], 'user_id' => $previousUserId, 'actor_id' => $actorId]);
                $existingUid['user_id'] = null;
            }
            $statement_sql = 'SELECT * FROM rfid_cards WHERE user_id = :user_id FOR UPDATE';
            $statement = database_query($pdo, $statement_sql, ['user_id' => $userId]);
            $current = mysqli_fetch_assoc($statement) ?? false;
            if ($current && (!$existingUid || (int) $current['id'] !== (int) $existingUid['id'])) {
                database_query($pdo, 'UPDATE rfid_cards SET user_id = NULL, status = "replaced" WHERE id = :id', ['id' => $current['id']]);
                database_query($pdo, 'INSERT INTO rfid_assignment_history (rfid_card_id, user_id, action, performed_by, notes)
                     VALUES (:card_id, :user_id, "replaced", :actor_id, "Replaced during RFID registration")', ['card_id' => $current['id'], 'user_id' => $userId, 'actor_id' => $actorId]);
            }
            if ($existingUid) {
                $cardId = (int) $existingUid['id'];
                database_query($pdo, 'UPDATE rfid_cards SET user_id = :user_id, status = "active", assigned_at = NOW() WHERE id = :id', ['user_id' => $userId, 'id' => $cardId]);
            } else {
                database_query($pdo, 'INSERT INTO rfid_cards (uid, user_id, status, assigned_at) VALUES (:uid, :user_id, "active", NOW())', ['uid' => $uid, 'user_id' => $userId]);
                $cardId = (int) mysqli_insert_id($pdo);
            }
            database_query($pdo, 'INSERT INTO rfid_assignment_history (rfid_card_id, user_id, action, performed_by, notes)
                 VALUES (:card_id, :user_id, "assigned", :actor_id, "RFID card assignment")', ['card_id' => $cardId, 'user_id' => $userId, 'actor_id' => $actorId]);
            (new Audit($this->database))->log($actorId, 'assign_rfid', 'rfid_card', $cardId, "Assigned {$uid} to user {$userId}");
            if ($ownsTransaction) {
                transaction_commit($pdo);
            }
            return $uid;
        } catch (Throwable $exception) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $exception;
        }
    }
    public function unassign(int $userId, int $actorId): bool
    {
        $pdo = database_open($this->database);
        $ownsTransaction = !transaction_active($pdo);
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            $statement_sql = 'SELECT id, uid FROM rfid_cards WHERE user_id = :user_id FOR UPDATE';
            $statement = database_query($pdo, $statement_sql, ['user_id' => $userId]);
            $card = mysqli_fetch_assoc($statement) ?? false;
            if (!$card) {
                if ($ownsTransaction) {
                    transaction_commit($pdo);
                }
                return false;
            }
            database_query($pdo, 'UPDATE rfid_cards SET user_id = NULL, status = "inactive" WHERE id = :id', ['id' => $card['id']]);
            database_query($pdo, 'INSERT INTO rfid_assignment_history (rfid_card_id, user_id, action, performed_by, notes)
                 VALUES (:card_id, :user_id, "deactivated", :actor_id, "Removed through user management")', ['card_id' => $card['id'], 'user_id' => $userId, 'actor_id' => $actorId]);
            (new Audit($this->database))->log($actorId, 'unassign_rfid', 'rfid_card', (int) $card['id'], "Removed {$card['uid']} from user {$userId}");
            if ($ownsTransaction) {
                transaction_commit($pdo);
            }
            return true;
        } catch (Throwable $exception) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $exception;
        }
    }
    public function userForUid(string $uid, ?string $capturedAt = null): array
    {
        if ($capturedAt !== null) {
            $statement = database_query(database_open($this->database), 'SELECT u.id,u.school_id,u.first_name,u.middle_name,u.last_name,u.status,c.uid
                FROM rfid_cards c
                LEFT JOIN rfid_assignment_history h ON h.id=(SELECT h2.id FROM rfid_assignment_history h2 WHERE h2.rfid_card_id=c.id AND h2.created_at<=:at_history ORDER BY h2.created_at DESC,h2.id DESC LIMIT 1)
                JOIN users u ON u.id=CASE WHEN h.id IS NOT NULL THEN IF(h.action="assigned",h.user_id,NULL) WHEN c.assigned_at<=:at_card AND c.status="active" THEN c.user_id ELSE NULL END
                WHERE c.uid=:uid AND u.status="active" LIMIT 1', ['at_history'=>$capturedAt,'at_card'=>$capturedAt,'uid'=>$this->normalizeUid($uid)]);
            $person=mysqli_fetch_assoc($statement);
            if (!$person) throw new ScanRejection('No active user was assigned to this card at the scan time.', 'unassigned_card');
            return $person;
        }
        $statement_sql = 'SELECT users.*, rfid_cards.uid
             FROM rfid_cards JOIN users ON users.id = rfid_cards.user_id
             WHERE rfid_cards.uid = :uid AND rfid_cards.status = "active" AND users.status = "active" LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['uid' => $this->normalizeUid($uid)]);
        $user = mysqli_fetch_assoc($statement) ?? false;
        if (!$user) {
            throw new DomainException('No active user is assigned to that RFID UID.');
        }
        // Scan responses need identity, never account credentials or SMS contact details.
        unset($user['phone_number'], $user['password_hash']);
        return $user;
    }
}
