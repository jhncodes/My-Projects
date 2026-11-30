<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.user.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/class.attendance.php';
require_once __DIR__ . '/class.academic-calendar.php';
require_once __DIR__ . '/class.compliance.php';
require_once __DIR__ . '/class.class-roster.php';
require_once __DIR__ . '/class.directory-profile.php';
require_once __DIR__ . '/class.grade.php';
require_once __DIR__ . '/class.shared-grade.php';
require_once __DIR__ . '/class.message.php';
require_once __DIR__ . '/class.recollection.php';
final class MemberActions
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function change_password(array $input, int $actorId, array $user = [], array $files = []): string
    {
        $pdo = database_open($this->database);
        try {
            if (!password_verify((string) $input['current_password'], $user['password_hash'])) {
                throw new DomainException('Current password is incorrect.');
            }
            if (strlen((string) $input['new_password']) < 8 || $input['new_password'] !== $input['confirm_password']) {
                throw new DomainException('New passwords must match and contain at least 8 characters.');
            }
            database_query($pdo, 'UPDATE users SET password_hash = :hash WHERE id = :id', ['hash' => password_hash($input['new_password'], PASSWORD_DEFAULT), 'id' => $actorId]);
            (new Audit($this->database))->log($actorId, 'change_password', 'user', $actorId);
            return 'Password changed.';
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function update_profile(array $input, int $actorId, array $user = [], array $files = []): string
    {
        $pdo = database_open($this->database);
        try {
            $email = trim((string) ($input['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new DomainException('Enter a valid email address.');
            }
            $statement_sql = 'SELECT id FROM users WHERE email = :email AND id <> :id';
            $statement = database_query($pdo, $statement_sql, ['email' => $email, 'id' => $actorId]);
            if (mysqli_fetch_column($statement, 0)) {
                throw new DomainException('That email address is already in use.');
            }
            $visibility = ($input['profile_visibility'] ?? 'public') === 'private' ? 'private' : 'public';
            database_query($pdo, 'UPDATE users SET email = :email, profile_visibility = :visibility WHERE id = :id', ['email' => $email, 'visibility' => $visibility, 'id' => $actorId]);
            if (isset($files['profile_image']) && (int) ($files['profile_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                (new User($this->database))->updateProfileImage($actorId, $files['profile_image'], $actorId);
            }
            (new Audit($this->database))->log($actorId, 'update_profile', 'user', $actorId, 'Updated contact information and profile visibility');
            return 'Profile settings updated.';
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
}
