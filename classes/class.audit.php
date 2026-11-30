<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
/** Server-owned connection metadata consumed by database audit triggers. */
final class Audit
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function configure(mysqli $pdo, ?int $actorId = null, ?string $systemName = null): void
    {
        $actorId ??= (int) ($_SESSION['user_id'] ?? 0);
        $name = $systemName ?: 'System';
        $schoolId = null;
        $role = $systemName ? 'Scanner' : 'System';
        if ($actorId > 0) {
            $statement_sql = 'SELECT users.id,CONCAT_WS(" ",first_name,middle_name,last_name) name,school_id,roles.name role FROM users JOIN roles ON roles.id=users.role_id WHERE users.id=?';
            $statement = database_query($pdo, $statement_sql, [$actorId]);
            if ($actor = mysqli_fetch_assoc($statement) ?? false) {
                $name = $actor['name'];
                $schoolId = $actor['school_id'];
                $role = $actor['role'];
                $preview = (int) ($_SESSION['admin_preview_role_id'] ?? 0);
                if ($preview > 0) {
                    $statement_sql = 'SELECT name FROM roles WHERE id=?';
                    $statement = database_query($pdo, $statement_sql, [$preview]);
                    if ($label = mysqli_fetch_column($statement, 0)) {
                        $role .= ' · View As ' . $label;
                    }
                }
            } else {
                $actorId = 0;
            }
        }
        $requestId = $_SERVER['CAMPUS_AUDIT_REQUEST_ID'] ??= bin2hex(random_bytes(16));
        database_query($pdo, 'SET @ct_actor_id=?,@ct_actor_name=?,@ct_actor_school_id=?,@ct_actor_role=?,@ct_request_id=?,@ct_ip=?', [$actorId ?: null, mb_substr($name, 0, 240), $schoolId, mb_substr($role, 0, 160), $requestId, mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null]);
    }
    private ?bool $extended = null;
    public function log(?int $userId, string $action, string $entityType, int|string|null $entityId = null, ?string $details = null): void
    {
        $pdo = database_open($this->database);
        $this->extended ??= (bool) mysqli_fetch_column(mysqli_query($pdo, 'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="audit_logs" AND COLUMN_NAME="search_text"'), 0);
        if ($this->extended) {
            if (str_contains($entityType, 'message')) {
                $details = 'Message activity recorded. Private content is not copied to the audit trail.';
            }
            if (str_contains($action, 'rfid') && $details !== null) {
                $details = 'RFID activity recorded. Card credentials are redacted.';
            }
            database_query($pdo, 'INSERT INTO audit_logs(user_id,action,entity_type,entity_id,details,ip_address,actor_id,actor_name,actor_school_id,actor_role,request_id,search_text) VALUES(?,?,?,?,?,?,@ct_actor_id,@ct_actor_name,@ct_actor_school_id,@ct_actor_role,@ct_request_id,CONCAT_WS(" ",?,?,?, ?,@ct_actor_name,@ct_actor_school_id))', [$userId, $action, $entityType, $entityId, $details, $_SERVER['REMOTE_ADDR'] ?? null, str_replace('_', ' ', $action), str_replace('_', ' ', $entityType), $entityId, $details]);
            return;
        }
        $statement_sql = 'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
             VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)';
        $statement = database_query($pdo, $statement_sql, ['user_id' => $userId, 'action' => $action, 'entity_type' => $entityType, 'entity_id' => $entityId, 'details' => $details, 'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null]);
    }
}
