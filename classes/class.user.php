<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.upload.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/class.philippine-phone.php';
require_once __DIR__ . '/class.deletion-conflict.php';
final class User
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function findForManagement(int $userId): ?array
    {
        $statement_sql = 'SELECT users.id, users.school_id, users.first_name, users.middle_name, users.last_name,
                    users.email, users.phone_number, users.role_id, users.department_id, users.program_id, users.section_id,
                    users.profile_image_path,
                    users.status, roles.name AS role_name, departments.name AS department_name,
                    programs.name AS program_name, sections.name AS section_name, rfid_cards.uid AS rfid_uid,
                    (SELECT GROUP_CONCAT(user_roles.role_id ORDER BY (user_roles.role_id = users.role_id) DESC, assigned_roles.name SEPARATOR ",")
                     FROM user_roles JOIN roles assigned_roles ON assigned_roles.id = user_roles.role_id
                     WHERE user_roles.user_id = users.id) AS role_ids_csv,
                    (SELECT GROUP_CONCAT(assigned_roles.name ORDER BY (user_roles.role_id = users.role_id) DESC, assigned_roles.name SEPARATOR "||")
                     FROM user_roles JOIN roles assigned_roles ON assigned_roles.id = user_roles.role_id
                     WHERE user_roles.user_id = users.id) AS role_names_csv
             FROM users
             JOIN roles ON roles.id = users.role_id
             LEFT JOIN departments ON departments.id = users.department_id
             LEFT JOIN programs ON programs.id = users.program_id
             LEFT JOIN sections ON sections.id = users.section_id
             LEFT JOIN rfid_cards ON rfid_cards.user_id = users.id AND rfid_cards.status = "active"
             WHERE users.id = :id
             LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $userId]);
        $user = mysqli_fetch_assoc($statement) ?? false ?: null;
        return $user ? $this->expandRoleColumns($user) : null;
    }
    public function searchForSelection(string $query, int $limit = 20): array
    {
        $query = mb_substr(trim($query), 0, 100);
        if ($query === '') {
            return [];
        }
        $limit = max(1, min($limit, 50));
        $prefix = $query . '%';
        $statement_sql = 'SELECT users.id, users.school_id, users.first_name, users.last_name, users.email,
                    users.profile_image_path, roles.name AS role_name,
                    departments.name AS department_name, rfid_cards.uid AS rfid_uid,
                    (SELECT GROUP_CONCAT(assigned_roles.name ORDER BY (user_roles.role_id = users.role_id) DESC, assigned_roles.name SEPARATOR "||")
                     FROM user_roles JOIN roles assigned_roles ON assigned_roles.id = user_roles.role_id
                     WHERE user_roles.user_id = users.id) AS role_names_csv
             FROM users
             JOIN roles ON roles.id = users.role_id
             LEFT JOIN departments ON departments.id = users.department_id
             LEFT JOIN rfid_cards ON rfid_cards.user_id = users.id AND rfid_cards.status = "active"
             WHERE users.status = "active"
               AND (users.school_id LIKE :school_id OR users.email LIKE :email
                    OR users.first_name LIKE :first_name OR users.last_name LIKE :last_name
                    OR CONCAT_WS(" ", users.first_name, users.middle_name, users.last_name) LIKE :full_name)
             ORDER BY
                CASE WHEN users.school_id = :exact_school_id OR users.email = :exact_email THEN 0 ELSE 1 END,
                users.last_name, users.first_name
             LIMIT ' . $limit;
        $statement = database_query(database_open($this->database), $statement_sql, ['school_id' => $prefix, 'email' => $prefix, 'first_name' => $prefix, 'last_name' => $prefix, 'full_name' => $prefix, 'exact_school_id' => $query, 'exact_email' => $query]);
        return array_map([$this, 'expandRoleColumns'], mysqli_fetch_all($statement, MYSQLI_ASSOC));
    }
    public function create(array $data, int $actorId, ?array $profileImage = null): int
    {
        if (!filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Enter a valid email address.');
        }
        if (strlen((string) ($data['password'] ?? '')) < 8) {
            throw new DomainException('Passwords must contain at least 8 characters.');
        }
        $roleId = (int) ($data['role_id'] ?? 0);
        $firstName = normalize_person_name($data['first_name'] ?? '');
        $middleName = normalize_person_name($data['middle_name'] ?? '');
        $lastName = normalize_person_name($data['last_name'] ?? '');
        $roleIds = $this->roleIdsFromData($data);
        $departmentId = (int) ($data['department_id'] ?? 0) ?: null;
        $programId = (int) ($data['program_id'] ?? 0) ?: null;
        $sectionId = (int) ($data['section_id'] ?? 0) ?: null;
        $pdo = database_open($this->database);
        $this->assertRolesExist($pdo, $roleIds);
        $this->assertAcademicPlacement($pdo, $departmentId, $programId, $sectionId);
        $isAdministrator = in_array(1, $roleIds, true);
        if ($isAdministrator && $profileImage && (int) ($profileImage['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            throw new DomainException('Administrator accounts do not use profile pictures.');
        }
        $profileImagePath = $isAdministrator ? null : (new Upload($this->database))->storeImage($profileImage, 'profile');
        $profileImagePath ??= $isAdministrator ? null : '/assets/images/default-avatar.svg';
        $statement_sql = 'INSERT INTO users
                (school_id, first_name, middle_name, last_name, email, password_hash, role_id, department_id, program_id, section_id, profile_image_path, status)
             VALUES (:school_id, :first_name, :middle_name, :last_name, :email, :password_hash, :role_id, :department_id, :program_id, :section_id, :profile_image_path, "active")';
        transaction_begin($pdo);
        try {
            $statement = database_query($pdo, $statement_sql, ['school_id' => trim($data['school_id']), 'first_name' => $firstName, 'middle_name' => $middleName !== '' ? $middleName : null, 'last_name' => $lastName, 'email' => strtolower(trim($data['email'])), 'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT), 'role_id' => $roleId, 'department_id' => $departmentId, 'program_id' => $programId, 'section_id' => $sectionId, 'profile_image_path' => $profileImagePath]);
            $id = (int) mysqli_insert_id($pdo);
            $this->syncRoles($pdo, $id, $roleIds);
            (new Audit($this->database))->log($actorId, 'create_user', 'user', $id, json_encode(['school_id' => $data['school_id'], 'role_ids' => $roleIds], JSON_THROW_ON_ERROR));
            transaction_commit($pdo);
            return $id;
        } catch (mysqli_sql_exception $exception) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            (new Upload($this->database))->removeManaged($profileImagePath);
            if ((int) ($exception->getCode() ?? 0) === 1062) {
                throw new DomainException('The school ID or email is already in use.');
            }
            throw $exception;
        } catch (Throwable $exception) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            (new Upload($this->database))->removeManaged($profileImagePath);
            throw $exception;
        }
    }
    public function updateProfileImage(int $userId, ?array $profileImage, int $actorId): array
    {
        if ($userId < 1) {
            throw new DomainException('Select a valid user.');
        }
        $pdo = database_open($this->database);
        $statement_sql = 'SELECT users.profile_image_path,
                    EXISTS(SELECT 1 FROM user_roles WHERE user_roles.user_id = users.id AND user_roles.role_id = 1) AS is_administrator
             FROM users WHERE users.id = :id';
        $statement = database_query($pdo, $statement_sql, ['id' => $userId]);
        $current = mysqli_fetch_assoc($statement) ?? false;
        if (!$current) {
            throw new DomainException('The selected user could not be found.');
        }
        if ((bool) $current['is_administrator']) {
            throw new DomainException('Administrator accounts do not use profile pictures.');
        }
        $newPath = (new Upload($this->database))->storeImage($profileImage, 'profile');
        if ($newPath === null) {
            throw new DomainException('Select a JPG, PNG, or WebP profile picture.');
        }
        try {
            database_query($pdo, 'UPDATE users SET profile_image_path = :path WHERE id = :id', ['path' => $newPath, 'id' => $userId]);
            (new Audit($this->database))->log($actorId, 'update_profile_image', 'user', $userId);
        } catch (Throwable $exception) {
            (new Upload($this->database))->removeManaged($newPath);
            throw $exception;
        }
        (new Upload($this->database))->removeManaged($current['profile_image_path'] ?? null);
        return $this->findForManagement($userId) ?? throw new DomainException('Unable to reload the updated user.');
    }
    public function update(array $data, int $actorId): array
    {
        $userId = (int) ($data['user_id'] ?? 0);
        $schoolId = trim((string) ($data['school_id'] ?? ''));
        $firstName = normalize_person_name($data['first_name'] ?? '');
        $middleName = normalize_person_name($data['middle_name'] ?? '');
        $lastName = normalize_person_name($data['last_name'] ?? '');
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $phone = array_key_exists('phone_number', $data) ? (new PhilippinePhone($this->database))->normalize((string) $data['phone_number']) : null;
        $roleId = (int) ($data['role_id'] ?? 0);
        $roleIds = $this->roleIdsFromData($data);
        $departmentId = (int) ($data['department_id'] ?? 0) ?: null;
        $programId = (int) ($data['program_id'] ?? 0) ?: null;
        $sectionId = (int) ($data['section_id'] ?? 0) ?: null;
        $status = (string) ($data['status'] ?? '');
        if ($userId < 1 || $schoolId === '' || $firstName === '' || $lastName === '' || $email === '' || $roleId < 1) {
            throw new DomainException('Complete all required account fields.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Enter a valid email address.');
        }
        if (!in_array($status, ['active', 'inactive'], true)) {
            throw new DomainException('Select a valid account status.');
        }
        foreach (['School ID' => [$schoolId, 40], 'First name' => [$firstName, 80], 'Middle name' => [$middleName, 80], 'Last name' => [$lastName, 80], 'Email' => [$email, 190]] as $label => [$value, $maximum]) {
            if (mb_strlen($value) > $maximum) {
                throw new DomainException("{$label} is too long.");
            }
        }
        $pdo = database_open($this->database);
        $currentStatement_sql = 'SELECT id, role_id, status, profile_image_path, phone_number FROM users WHERE id = :id';
        $currentStatement = database_query($pdo, $currentStatement_sql, ['id' => $userId]);
        $current = mysqli_fetch_assoc($currentStatement) ?? false;
        if (!$current) {
            throw new DomainException('The selected user no longer exists.');
        }
        if (!array_key_exists('phone_number', $data)) {
            $phone = $current['phone_number'];
        }
        $currentRoleIds = $this->userRoleIds($pdo, $userId);
        if ($userId === $actorId && ($status !== 'active' || $roleIds !== $currentRoleIds || $roleId !== (int) $current['role_id'])) {
            throw new DomainException('You cannot deactivate your own account or change your own roles.');
        }
        $this->assertRolesExist($pdo, $roleIds);
        $this->assertAcademicPlacement($pdo, $departmentId, $programId, $sectionId);
        $wasAdministrator = in_array(1, $currentRoleIds, true);
        $isAdministrator = in_array(1, $roleIds, true);
        if ($wasAdministrator && $current['status'] === 'active' && (!$isAdministrator || $status !== 'active')) {
            $activeAdministrators = (int) mysqli_fetch_column(mysqli_query($pdo, 'SELECT COUNT(DISTINCT users.id) FROM users
                 JOIN user_roles ON user_roles.user_id = users.id AND user_roles.role_id = 1
                 WHERE users.status = "active"'), 0);
            if ($activeAdministrators <= 1) {
                throw new DomainException('At least one active administrator account must remain.');
            }
        }
        $ownsTransaction = !transaction_active($pdo);
        $profileImagePath = $isAdministrator ? null : ($current['profile_image_path'] ?: '/assets/images/default-avatar.svg');
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            $statement_sql = 'UPDATE users
                 SET school_id = :school_id, first_name = :first_name, middle_name = :middle_name,
                     last_name = :last_name, email = :email, phone_number = :phone_number, role_id = :role_id,
                     department_id = :department_id, program_id = :program_id,
                     section_id = :section_id, profile_image_path = :profile_image_path, status = :status
                 WHERE id = :id';
            $statement = database_query($pdo, $statement_sql, ['school_id' => $schoolId, 'first_name' => $firstName, 'middle_name' => $middleName !== '' ? $middleName : null, 'last_name' => $lastName, 'email' => $email, 'phone_number' => $phone, 'role_id' => $roleId, 'department_id' => $departmentId, 'program_id' => $programId, 'section_id' => $sectionId, 'profile_image_path' => $profileImagePath, 'status' => $status, 'id' => $userId]);
            $this->syncRoles($pdo, $userId, $roleIds);
            (new Audit($this->database))->log($actorId, 'update_user', 'user', $userId, json_encode(['primary_role_id' => $roleId, 'role_ids' => $roleIds, 'department_id' => $departmentId, 'program_id' => $programId, 'section_id' => $sectionId, 'status' => $status], JSON_THROW_ON_ERROR));
            if ($ownsTransaction) {
                transaction_commit($pdo);
            }
            if ($isAdministrator) {
                (new Upload($this->database))->removeManaged($current['profile_image_path'] ?? null);
            }
        } catch (mysqli_sql_exception $exception) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            if ((int) ($exception->getCode() ?? 0) === 1062) {
                throw new DomainException('The school ID or email is already in use.');
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $exception;
        }
        return $this->findForManagement($userId) ?? throw new DomainException('Unable to reload the updated user.');
    }
    public function resetPassword(int $userId, string $newPassword, int $actorId): void
    {
        if ($userId < 1) {
            throw new DomainException('Select a valid user.');
        }
        if (strlen($newPassword) < 8) {
            throw new DomainException('The new password must contain at least 8 characters.');
        }
        if (strlen($newPassword) > 255) {
            throw new DomainException('The new password is too long.');
        }
        $pdo = database_open($this->database);
        $statement_sql = 'SELECT id FROM users WHERE id = :id';
        $statement = database_query($pdo, $statement_sql, ['id' => $userId]);
        if (!mysqli_fetch_column($statement, 0)) {
            throw new DomainException('The selected user no longer exists.');
        }
        $ownsTransaction = !transaction_active($pdo);
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            database_query($pdo, 'UPDATE users SET password_hash = :hash WHERE id = :id', ['hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $userId]);
            (new Audit($this->database))->log($actorId, 'reset_password', 'user', $userId);
            if ($ownsTransaction) {
                transaction_commit($pdo);
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $exception;
        }
    }
    public function delete(int $userId, int $actorId, bool $removeImage = true): array
    {
        if ($userId < 1 || $userId === $actorId) {
            throw new DomainException($userId === $actorId ? 'You cannot delete your own signed-in account.' : 'Select a valid user.');
        }
        $pdo = database_open($this->database);
        $statement_sql = 'SELECT id, school_id, first_name, last_name, profile_image_path, role_id FROM users WHERE id = :id';
        $statement = database_query($pdo, $statement_sql, ['id' => $userId]);
        $user = mysqli_fetch_assoc($statement) ?? false;
        if (!$user) {
            throw new DomainException('The selected user could not be found.');
        }
        $administrator_sql = 'SELECT 1 FROM user_roles WHERE user_id = :id AND role_id = 1';
        $administrator = database_query($pdo, $administrator_sql, ['id' => $userId]);
        if ((int) $user['role_id'] === 1 || mysqli_fetch_column($administrator, 0)) {
            throw new DomainException('Administrator accounts cannot be permanently deleted. Deactivate the account if it should no longer be used.');
        }
        (new DeletionConflict($this->database))->assertClear('user', $userId);
        $label = trim($user['first_name'] . ' ' . $user['last_name']) . ' (' . $user['school_id'] . ')';
        try {
            database_query($pdo, 'DELETE FROM users WHERE id = :id', ['id' => $userId]);
        } catch (mysqli_sql_exception $exception) {
            if ((int) ($exception->getCode() ?? 0) === 1451) {
                (new DeletionConflict($this->database))->assertClear('user', $userId);
                throw new DomainException('This account gained a protected linked record while deletion was in progress. Refresh and try again.');
            }
            throw $exception;
        }
        (new Audit($this->database))->log($actorId, 'delete_user', 'user', $userId, $label);
        if ($removeImage) {
            (new Upload($this->database))->removeManaged($user['profile_image_path'] ?? null);
        }
        return ['id' => $userId, 'label' => $label];
    }
    private function roleIdsFromData(array $data): array
    {
        $primaryRoleId = (int) ($data['role_id'] ?? 0);
        if ($primaryRoleId < 1) {
            throw new DomainException('Select a valid primary role.');
        }
        $submitted = $data['role_ids'] ?? [];
        if (!is_array($submitted)) {
            $submitted = [$submitted];
        }
        $roleIds = array_values(array_unique(array_filter(array_map('intval', [$primaryRoleId, ...$submitted]), static fn(int $roleId): bool => $roleId > 0)));
        $roleIds = array_values(array_diff($roleIds, [$primaryRoleId]));
        sort($roleIds, SORT_NUMERIC);
        array_unshift($roleIds, $primaryRoleId);
        return $roleIds;
    }
    private function assertRolesExist(mysqli $pdo, array $roleIds): void
    {
        if ($roleIds === []) {
            throw new DomainException('Assign at least one role.');
        }
        $placeholders = implode(',', array_fill(0, count($roleIds), '?'));
        $statement_sql = "SELECT COUNT(*) FROM roles WHERE id IN ({$placeholders})";
        $statement = database_query($pdo, $statement_sql, $roleIds);
        if ((int) mysqli_fetch_column($statement, 0) !== count($roleIds)) {
            throw new DomainException('One or more selected roles no longer exist.');
        }
    }
    private function userRoleIds(mysqli $pdo, int $userId): array
    {
        $statement_sql = 'SELECT user_roles.role_id FROM user_roles
             JOIN users ON users.id = user_roles.user_id
             WHERE user_roles.user_id = :user_id
             ORDER BY (user_roles.role_id = users.role_id) DESC, user_roles.role_id';
        $statement = database_query($pdo, $statement_sql, ['user_id' => $userId]);
        return array_map('intval', array_column(mysqli_fetch_all($statement, MYSQLI_NUM), 0));
    }
    private function syncRoles(mysqli $pdo, int $userId, array $roleIds): void
    {
        database_query($pdo, 'DELETE FROM user_roles WHERE user_id = :user_id', ['user_id' => $userId]);
        $statement_sql = 'INSERT INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)';
        foreach ($roleIds as $roleId) {
            $statement = database_query($pdo, $statement_sql, ['user_id' => $userId, 'role_id' => $roleId]);
        }
    }
    private function expandRoleColumns(array $user): array
    {
        if (array_key_exists('role_ids_csv', $user)) {
            $user['role_ids'] = $user['role_ids_csv'] !== null && $user['role_ids_csv'] !== '' ? array_map('intval', explode(',', $user['role_ids_csv'])) : [(int) $user['role_id']];
            unset($user['role_ids_csv']);
        }
        $user['role_names'] = isset($user['role_names_csv']) && $user['role_names_csv'] !== '' ? explode('||', $user['role_names_csv']) : [$user['role_name']];
        $user['role_names_label'] = implode(', ', $user['role_names']);
        unset($user['role_names_csv']);
        return $user;
    }
    private function assertReferenceExists(mysqli $pdo, string $table, int $id, string $message): void
    {
        $allowedTables = ['roles', 'departments'];
        if (!in_array($table, $allowedTables, true)) {
            throw new DomainException('Invalid account reference.');
        }
        $statement_sql = "SELECT id FROM {$table} WHERE id = :id";
        $statement = database_query($pdo, $statement_sql, ['id' => $id]);
        if (!mysqli_fetch_column($statement, 0)) {
            throw new DomainException($message);
        }
    }
    private function assertAcademicPlacement(mysqli $pdo, ?int $departmentId, ?int $programId, ?int $sectionId): void
    {
        if ($departmentId !== null) {
            $this->assertReferenceExists($pdo, 'departments', $departmentId, 'Select a valid department.');
        }
        if ($programId !== null) {
            $statement_sql = 'SELECT department_id FROM programs WHERE id = :id';
            $statement = database_query($pdo, $statement_sql, ['id' => $programId]);
            $programDepartmentId = mysqli_fetch_column($statement, 0);
            if ($programDepartmentId === false || $departmentId === null || (int) $programDepartmentId !== $departmentId) {
                throw new DomainException('The selected program does not belong to the selected department.');
            }
        }
        if ($sectionId !== null) {
            $statement_sql = 'SELECT program_id FROM sections WHERE id = :id';
            $statement = database_query($pdo, $statement_sql, ['id' => $sectionId]);
            $sectionProgramId = mysqli_fetch_column($statement, 0);
            if ($sectionProgramId === false || $programId === null || (int) $sectionProgramId !== $programId) {
                throw new DomainException('The selected section does not belong to the selected program.');
            }
        }
    }
}
