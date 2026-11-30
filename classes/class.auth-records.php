<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
final class AuthRecords
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function loginCandidate(string $identifier): array|false
    {
        $statement_sql = 'SELECT users.*, roles.name AS role_name
             FROM users
             JOIN roles ON roles.id = users.role_id
             WHERE (users.school_id = :school_id OR users.email = :email)
               AND users.status = "active"
             LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['school_id' => $identifier, 'email' => $identifier]);
        $user = mysqli_fetch_assoc($statement) ?? false;
        return $user;
    }
    public function activeUser(int $userId): ?array
    {
        $statement_sql = 'SELECT users.*, roles.name AS role_name,
                    departments.name AS department_name, programs.name AS program_name,
                    sections.name AS section_name
             FROM users
             JOIN roles ON roles.id = users.role_id
             LEFT JOIN departments ON departments.id = users.department_id
             LEFT JOIN programs ON programs.id = users.program_id
             LEFT JOIN sections ON sections.id = users.section_id
             WHERE users.id = :id AND users.status = "active" LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $userId]);
        $user = mysqli_fetch_assoc($statement) ?? false ?: null;
        return $user;
    }
    public function rolePermissions(array $user): array
    {
        $statement_sql = 'SELECT DISTINCT permissions.code
             FROM role_permissions
             JOIN permissions ON permissions.id = role_permissions.permission_id
             WHERE role_permissions.role_id IN (' . implode(',', array_fill(0, count($user['role_ids']), '?')) . ')';
        $statement = database_query(database_open($this->database), $statement_sql, $user['role_ids']);
        return array_column(mysqli_fetch_all($statement, MYSQLI_NUM), 0);
    }
    public function recipientPermissions(int $userId): array
    {
        $query_sql = 'SELECT DISTINCT p.code FROM permissions p JOIN role_permissions rp ON rp.permission_id=p.id
             JOIN users u ON u.id=? AND u.status="active"
             WHERE rp.role_id=u.role_id OR EXISTS(SELECT 1 FROM user_roles ur WHERE ur.user_id=u.id AND ur.role_id=rp.role_id)';
        $query = database_query(database_open($this->database), $query_sql, [$userId]);
        return array_column(mysqli_fetch_all($query, MYSQLI_NUM), 0);
    }
    public function administrativeRole(array $user, array $adminPermissions): bool
    {
        $placeholders = implode(',', array_fill(0, count($adminPermissions), '?'));
        $rolePlaceholders = implode(',', array_fill(0, count($user['role_ids']), '?'));
        $statement_sql = "SELECT 1 FROM roles\r\n             JOIN role_permissions ON role_permissions.role_id = roles.id\r\n             JOIN permissions ON permissions.id = role_permissions.permission_id\r\n             WHERE roles.id IN ({$rolePlaceholders})\r\n               AND roles.name NOT IN ('Teacher', 'Student')\r\n               AND permissions.code IN ({$placeholders}) LIMIT 1";
        $statement = database_query(database_open($this->database), $statement_sql, [...$user['role_ids'], ...$adminPermissions]);
        return (bool) mysqli_fetch_column($statement, 0);
    }
    public function role(int $roleId): ?array
    {
        $statement_sql = 'SELECT id, name FROM roles WHERE id = :id LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $roleId]);
        $role = mysqli_fetch_assoc($statement) ?? false;
        return $role ? ['id' => (int) $role['id'], 'name' => (string) $role['name']] : null;
    }
    public function roles(): array
    {
        return mysqli_fetch_all(mysqli_query(database_open($this->database), 'SELECT id, name, description FROM roles ORDER BY id = 1 DESC, name'), MYSQLI_ASSOC);
    }
    public function roleExists(int $roleId): bool
    {
        $statement_sql = 'SELECT 1 FROM roles WHERE id = :id';
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $roleId]);
        return (bool) mysqli_fetch_column($statement, 0);
    }
    public function assignedRoles(array $user): array
    {
        $statement_sql = 'SELECT roles.id, roles.name
             FROM user_roles
             JOIN roles ON roles.id = user_roles.role_id
             WHERE user_roles.user_id = :user_id
             ORDER BY (roles.id = :primary_role_id) DESC, roles.name';
        $statement = database_query(database_open($this->database), $statement_sql, ['user_id' => $user['id'], 'primary_role_id' => $user['role_id']]);
        $roles = mysqli_fetch_all($statement, MYSQLI_ASSOC);
        return $roles;
    }
}
