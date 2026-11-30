<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.recollection-roster.php';
require_once __DIR__ . '/class.event-access.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/class.grade.php';
require_once __DIR__ . '/class.attendance.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.directory-profile.php';
final class DirectoryLookup
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function search(array $input, array $currentUser): array
    {
        $context = (string) ($input['context'] ?? '');
        $pdo = database_open($this->database);
        if ($context === 'event_sections') {
            $this->permission('manage_events');
            $eventId = max(0, (int) ($input['event_id'] ?? 0));
            if ($eventId < 1) {
                throw new DomainException('Select an event first.');
            }
            (new EventAccess($this->database))->requireManage($eventId, (int) $currentUser['id']);
            $statement_sql = 'SELECT sections.id, sections.name, COUNT(*) participant_count
                 FROM event_participants
                 JOIN users ON users.id = event_participants.user_id
                 JOIN sections ON sections.id = users.section_id
                 WHERE event_participants.event_id = :event AND users.status = "active"
                 GROUP BY sections.id, sections.name ORDER BY sections.name';
            $statement = database_query($pdo, $statement_sql, ['event' => $eventId]);
            $options = array_map(static fn(array $row): array => ['value' => (string) $row['id'], 'label' => $row['name'] . ' (' . $row['participant_count'] . ')'], mysqli_fetch_all($statement, MYSQLI_ASSOC));
            $unassigned_sql = 'SELECT COUNT(*) FROM event_participants
                 JOIN users ON users.id = event_participants.user_id
                 WHERE event_participants.event_id = :event AND users.status = "active" AND users.section_id IS NULL';
            $unassigned = database_query($pdo, $unassigned_sql, ['event' => $eventId]);
            $unassignedCount = (int) mysqli_fetch_column($unassigned, 0);
            if ($unassignedCount > 0) {
                $options[] = ['value' => 'none', 'label' => "No assigned section ({$unassignedCount})"];
            }
            return ['ok' => true, 'options' => $options];
        }
        $query = mb_substr(trim((string) ($input['q'] ?? '')), 0, 100);
        if (mb_strlen($query) < 2) {
            return ['ok' => true, 'items' => [], 'pagination' => ['page' => 1, 'pages' => 1, 'total' => 0], 'message' => 'Type at least 2 characters.'];
        }
        $page = max(1, (int) ($input['page'] ?? 1));
        $perPage = 20;
        $params = [];
        $joins = ' JOIN roles ON roles.id = users.role_id
                   LEFT JOIN departments ON departments.id = users.department_id
                   LEFT JOIN programs ON programs.id = users.program_id
                   LEFT JOIN sections ON sections.id = users.section_id';
        $where = ['users.status = "active"'];
        switch ($context) {
            case 'event_participants':
                $this->permission('manage_events');
                (new EventAccess($this->database))->requireManage((int) ($input['event_id'] ?? 0), (int) $currentUser['id']);
                $eventId = max(0, (int) ($input['event_id'] ?? 0));
                $sectionId = (string) ($input['section_id'] ?? '');
                if ($eventId < 1 || $sectionId !== 'none' && (int) $sectionId < 1) {
                    throw new DomainException('Select an event and section first.');
                }
                $joins .= ' JOIN event_participants scope ON scope.user_id = users.id';
                $where[] = 'scope.event_id = :scope_id';
                $params['scope_id'] = $eventId;
                if ($sectionId === 'none') {
                    $where[] = 'users.section_id IS NULL';
                } else {
                    $where[] = 'users.section_id = :section_id';
                    $params['section_id'] = (int) $sectionId;
                }
                break;
            case 'recollection_participants':
                $this->permission('manage_recollections');
                $scopeId = max(0, (int) ($input['recollection_id'] ?? 0));
                if ($scopeId < 1) {
                    throw new DomainException('Select an activity first.');
                }
                $joins .= ' JOIN recollection_participants scope ON scope.user_id = users.id';
                $where[] = 'scope.recollection_id = :scope_id AND ' . (new RecollectionRoster($this->database))->activeCondition('scope');
                $params['scope_id'] = $scopeId;
                break;
            case 'recollection_students':
                $this->permission('manage_recollections');
                $where[] = 'EXISTS(SELECT 1 FROM roles roster_role WHERE LOWER(roster_role.name)="student" AND (roster_role.id=users.role_id OR EXISTS(SELECT 1 FROM user_roles roster_ur WHERE roster_ur.user_id=users.id AND roster_ur.role_id=roster_role.id)))';
                break;
            case 'recollection_invitees':
                $this->permission('manage_recollections');
                break;
            case 'event_target_people':
                $this->permission('manage_events');
                break;
            case 'class_enrollments':
            case 'grade_enrollments':
                if ($context === 'grade_enrollments') {
                    $this->permission('manage_grades');
                } elseif (!permission_can_correct_attendance($this->database)) {
                    throw new RequestFailure(403, 'forbidden', 'You do not have permission to search class rosters.');
                }
                $scopeId = max(0, (int) ($input['class_offering_id'] ?? 0));
                if ($scopeId < 1) {
                    throw new DomainException('Select a class first.');
                }
                if (!($context === 'grade_enrollments' ? (new Grade($this->database))->hasGlobalAccess((int) $currentUser['id']) : (new Attendance($this->database))->hasGlobalAccess((int) $currentUser['id']))) {
                    $access_sql = 'SELECT 1 FROM teacher_assignments WHERE class_offering_id = :offering AND teacher_id = :teacher LIMIT 1';
                    $access = database_query($pdo, $access_sql, ['offering' => $scopeId, 'teacher' => $currentUser['id']]);
                    if (!mysqli_fetch_column($access, 0)) {
                        throw new DomainException('You can search only your assigned classes.');
                    }
                }
                $joins .= ' JOIN class_enrollments scope ON scope.student_id = users.id';
                $where[] = 'scope.class_offering_id = :scope_id';
                $where[] = 'scope.status = "enrolled"';
                $params['scope_id'] = $scopeId;
                break;
            case 'users':
                $this->permission('send_messages');
                $where[] = 'users.id <> :current_user_id';
                $params['current_user_id'] = (int) $currentUser['id'];
                break;
            case 'directory':
                $this->permission('view_people');
                $directoryRole = mb_substr(trim((string) ($input['role'] ?? '')), 0, 80);
                if ($directoryRole !== '') {
                    $where[] = 'EXISTS(SELECT 1 FROM user_roles directory_user_roles JOIN roles directory_roles ON directory_roles.id = directory_user_roles.role_id WHERE directory_user_roles.user_id = users.id AND directory_roles.name = :directory_role)';
                    $params['directory_role'] = $directoryRole;
                }
                break;
            case 'teachers':
                $this->permission('manage_academic_structure');
                $where[] = 'EXISTS(SELECT 1 FROM user_roles WHERE user_roles.user_id = users.id AND user_roles.role_id = 2)';
                break;
            case 'academic_students':
                $this->permission('manage_academic_structure');
                $where[] = 'EXISTS(SELECT 1 FROM user_roles WHERE user_roles.user_id = users.id AND user_roles.role_id = 3)';
                break;
            default:
                throw new DomainException('That lookup is not available.');
        }
        $prefix = $context === 'event_target_people' ? '%' . $query . '%' : $query . '%';
        $limitedContact = in_array($context, ['directory', 'users'], true) && !auth_can($this->database, 'manage_users');
        $limitedIdentity = $limitedContact && !(new DirectoryProfile($this->database))->canBypassPrivacy();
        $identityVisible = $limitedIdentity ? '(users.profile_visibility="public" OR users.id=' . (int) $currentUser['id'] . ')' : '1=1';
        $contactVisible = $limitedContact ? 'users.id=' . (int) $currentUser['id'] : '1=1';
        $where[] = '(' . $identityVisible . ' AND users.school_id LIKE :school_id OR ' . $contactVisible . ' AND users.email LIKE :email OR users.first_name LIKE :first_name OR users.last_name LIKE :last_name OR CONCAT_WS(" ", users.first_name, users.middle_name, users.last_name) LIKE :full_name)';
        foreach (['school_id', 'email', 'first_name', 'last_name', 'full_name'] as $field) {
            $params[$field] = $prefix;
        }
        $fromSql = ' FROM users' . $joins . ' WHERE ' . implode(' AND ', $where);
        $count_sql = 'SELECT COUNT(DISTINCT users.id)' . $fromSql;
        $count = database_query($pdo, $count_sql, $params);
        $total = (int) mysqli_fetch_column($count, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $statement_sql = 'SELECT DISTINCT users.id, CASE WHEN ' . $identityVisible . ' THEN users.school_id END school_id, users.first_name, users.middle_name, users.last_name,
                    CASE WHEN ' . $contactVisible . ' THEN users.email END email,
                    CASE WHEN ' . $identityVisible . ' THEN users.profile_image_path END profile_image_path, roles.name role_name,
                    CASE WHEN ' . $identityVisible . ' THEN departments.code END department_code,
                    CASE WHEN ' . $identityVisible . ' THEN programs.code END program_code,
                    CASE WHEN ' . $identityVisible . ' THEN sections.name END section_name,
                    (SELECT GROUP_CONCAT(assigned_roles.name ORDER BY (assigned_user_roles.role_id = users.role_id) DESC, assigned_roles.name SEPARATOR "||")
                     FROM user_roles assigned_user_roles JOIN roles assigned_roles ON assigned_roles.id = assigned_user_roles.role_id
                     WHERE assigned_user_roles.user_id = users.id) role_names_csv' . $fromSql . " ORDER BY users.last_name, users.first_name LIMIT {$perPage} OFFSET {$offset}";
        $statement = database_query($pdo, $statement_sql, $params);
        $items = array_map(static fn(array $row): array => ['id' => (int) $row['id'], 'label' => trim($row['first_name'] . ' ' . ($row['middle_name'] ? $row['middle_name'] . ' ' : '') . $row['last_name']), 'identifier' => $row['school_id'], 'role' => str_replace('||', ', ', (string) ($row['role_names_csv'] ?? $row['role_name'])), 'email' => $row['email'], 'profile_image_path' => $row['profile_image_path'], 'department_code' => $row['department_code'], 'program_code' => $row['program_code'], 'section_name' => $row['section_name'], 'profile_url' => url('/index/?page=profile&user_id=' . $row['id'])], mysqli_fetch_all($statement, MYSQLI_ASSOC));
        return ['ok' => true, 'items' => $items, 'pagination' => ['page' => $page, 'pages' => $pages, 'total' => $total]];
    }
    private function permission(string $permission): void
    {
        if (!auth_can($this->database, $permission)) {
            throw new RequestFailure(403, 'forbidden', 'You do not have permission to search this directory.');
        }
    }
}
