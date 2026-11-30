<?php

declare (strict_types=1);
require_once __DIR__ . '/class.directory-profile.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.mobile-data.php';
require_once __DIR__ . '/../includes/errors.php';
final class MobileDirectory
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function people(int $id, string $query, int $page, string $role): array
    {
        $identityVisible = (new DirectoryProfile($this->database))->canBypassPrivacy() ? '1=1' : '(u.profile_visibility="public" OR u.id=' . $id . ')';
        $contactVisible = auth_can($this->database, 'manage_users') ? '1=1' : 'u.id=' . $id;
        $where = 'u.status="active" AND (u.first_name LIKE ? OR u.last_name LIKE ? OR CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) LIKE ? OR (' . $identityVisible . ' AND u.school_id LIKE ?) OR (' . $contactVisible . ' AND u.email LIKE ?))';
        $params = array_fill(0, 5, $query . '%');
        if ($role !== '') {
            $where .= ' AND EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.name=?)';
            $params[] = $role;
        }
        $total = (int) (new MobileData($this->database))->rows('SELECT COUNT(*) n FROM users u WHERE ' . $where, $params)[0]['n'];
        $pages = max(1, (int) ceil($total / 20));
        $page = min($page, $pages);
        $offset = ($page - 1) * 20;
        $items = (new MobileData($this->database))->rows('SELECT u.id,CASE WHEN ' . $identityVisible . ' THEN u.school_id END school_id,CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) name,r.name role,CASE WHEN ' . $identityVisible . ' THEN u.profile_image_path END profile_image_path FROM users u JOIN roles r ON r.id=u.role_id WHERE ' . $where . ' ORDER BY u.last_name,u.first_name,u.id LIMIT 20 OFFSET ' . $offset, $params);
        foreach ($items as &$item) {
            $item['photo_url'] = (new MobileData($this->database))->asset($item['profile_image_path']);
            unset($item['profile_image_path']);
        }
        unset($item);
        return compact('items', 'page', 'pages', 'total') + ['roles' => (new MobileData($this->database))->rows('SELECT id,name FROM roles ORDER BY name')];
    }
    public function selection(string $query, string $role): array
    {
        $where = 'u.status="active" AND (u.school_id LIKE ? OR CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) LIKE ?)';
        if ($role === 'Student') {
            $where .= ' AND EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.name="Student")';
        }
        return (new MobileData($this->database))->peoplePhotos(['items' => mb_strlen($query) >= 2 ? (new MobileData($this->database))->rows('SELECT u.id,u.school_id,CONCAT_WS(" ",u.first_name,u.middle_name,u.last_name) name FROM users u WHERE ' . $where . ' ORDER BY u.last_name,u.first_name LIMIT 25', [$query . '%', '%' . $query . '%']) : []], 'items', 'id');
    }
    public function requireLinkedScope(string $type, int $id, int $actor): void
    {
        if (auth_uses_admin_area($this->database)) {
            return;
        }
        if ($type === 'violation') {
            $student = (int) ((new MobileData($this->database))->rows('SELECT student_id FROM disciplinary_violations WHERE id=?', [$id])[0]['student_id'] ?? 0);
            if ($student !== $actor && !(new MobileData($this->database))->rows('SELECT 1 FROM class_enrollments e JOIN teacher_assignments t ON t.class_offering_id=e.class_offering_id WHERE e.student_id=? AND t.teacher_id=? LIMIT 1', [$student, $actor])) {
                throw new RequestFailure(403, 'forbidden', 'This disciplinary record is outside your student scope.');
            }
        }
        if ($type === 'teacher_time_off' && !(new MobileData($this->database))->rows('SELECT id FROM teacher_time_off WHERE id=? AND teacher_id=?', [$id, $actor])) {
            throw new RequestFailure(403, 'forbidden', 'This time-off record is outside your scope.');
        }
    }
}
