<?php

declare (strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/management-page.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/preferences.php';
require_once __DIR__ . '/../classes/class.member-data.php';
require_once __DIR__ . '/page.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/../classes/class.attendance.php';
require_once __DIR__ . '/../classes/class.grade.php';
require_once __DIR__ . '/../classes/class.message.php';
require_once __DIR__ . '/../classes/class.member-actions.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/class.academic-calendar.php';
require_once __DIR__ . '/../classes/class.audit.php';
require_once __DIR__ . '/../classes/class.compliance.php';
require_once __DIR__ . '/../classes/class.class-roster.php';
require_once __DIR__ . '/../classes/class.directory-profile.php';
require_once __DIR__ . '/../classes/class.shared-grade.php';
require_once __DIR__ . '/../classes/class.recollection.php';
require_once __DIR__ . '/../classes/class.user.php';
require_once __DIR__ . '/../classes/class.user-preference.php';
const PORTAL_CONTROLLER_PAGES = ['dashboard', 'attendance', 'grades', 'schedule', 'class-roster', 'seat-plans', 'events', 'recollections', 'compliance', 'messages', 'sms', 'people', 'profile', 'directory_profile', 'settings', 'analytics'];
const PORTAL_CONTROLLER_PAGE_ACTIONS = ['attendance' => ['rfid_class_scan', 'manual_attendance', 'finalize_attendance'], 'grades' => ['save_grade'], 'messages' => ['send_message', 'mark_message_read'], 'profile' => ['update_profile', 'change_password']];
function member_handle(&$database, string $page): void
{
    $user = auth_require_login($database);
    $page = in_array($page, PORTAL_CONTROLLER_PAGES, true) ? $page : 'dashboard';
    if ($page === 'profile' && $_SERVER['REQUEST_METHOD'] === 'GET' && (int) ($_GET['id'] ?? $_GET['user_id'] ?? $user['id']) === (int) $user['id'] && auth_has_role($database, 'Administrator')) {
        redirect(auth_uses_admin_area($database) ? '/admin/?page=settings' : '/index/?page=settings');
    }
    if ($page === 'compliance' && auth_uses_admin_area($database)) {
        // Old portal bookmarks and forms use the same authorized workspace.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            management_handle($database, 'compliance');
            return;
        }
        redirect('/admin/?' . http_build_query(array_replace($_GET, ['page' => 'compliance'])));
    }
    auth_require_any_permission($database, permission_page_permissions($database, $page, false, (int) ($_GET['id'] ?? $_GET['user_id'] ?? 0)));
    if ($page === 'settings') {
        preferences_web($database, $user, false);
        return;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        member_handle_post($database, $page, $user);
    }
    $data = (new MemberData($database))->dataFor($page, $user, $_GET);
    $data['title'] = $page === 'directory_profile' ? 'Profile' : ucwords($page);
    $data['active'] = $page === 'directory_profile' ? 'profile' : $page;
    $data['user'] = $user;
    $viewName = $page === 'directory_profile' ? 'profile' : $page;
    page_render($database, 'portal/' . $viewName, $data);
}
function member_handle_post(&$database, string $page, array $user): never
{
    try {
        csrf_verify();
        $action = (string) ($_POST['action'] ?? '');
        if (!in_array($action, PORTAL_CONTROLLER_PAGE_ACTIONS[$page] ?? [], true)) {
            http_response_code(403);
            require __DIR__ . '/../pages/error-403.php';
            exit;
        }
        permission_require_action($database, $action);
        $actorId = (int) $user['id'];
        switch ($action) {
            case 'rfid_class_scan':
                if (!auth_can($database, 'manage_attendance')) {
                    throw new DomainException('You do not have permission to manage attendance.');
                }
                $result = (new Attendance($database))->recordRfidScan((int) $_POST['class_offering_id'], $_POST['uid'], $actorId, $_POST['attendance_date'] ?: null, $_POST['time_in'] ?: null);
                flash('success', $result['user']['first_name'] . ' recorded as ' . $result['status'] . '.');
                break;
            case 'manual_attendance':
                if (!permission_can_correct_attendance($database)) {
                    throw new DomainException('You do not have permission to correct attendance.');
                }
                (new Attendance($database))->recordManual((int) $_POST['class_offering_id'], (int) $_POST['student_id'], $_POST['attendance_date'], $_POST['status'], $actorId, $_POST['reason'], $_POST['time_in'] ?? null);
                flash('success', 'Attendance corrected.');
                break;
            case 'finalize_attendance':
                if (!auth_can($database, 'manage_attendance')) {
                    throw new DomainException('You do not have permission to manage attendance.');
                }
                $created = (new Attendance($database))->finalize((int) $_POST['class_offering_id'], $_POST['attendance_date'], $actorId);
                flash('success', "Attendance finalized; {$created} absence records created.");
                break;
            case 'save_grade':
                if (!auth_can($database, 'manage_grades')) {
                    throw new DomainException('You do not have permission to manage grades.');
                }
                (new Grade($database))->save($_POST, $actorId);
                flash('success', 'Grade saved.');
                break;
            case 'send_message':
                if (!auth_can($database, 'send_messages')) {
                    throw new DomainException('You do not have permission to send messages.');
                }
                (new Message($database))->send($_POST, $actorId, $_FILES['attachments'] ?? null);
                flash('success', 'Message sent.');
                break;
            case 'mark_message_read':
                (new Message($database))->change($actorId, [$_POST['message_id'] ?? ''], 'read');
                flash('success', 'Message marked as read.');
                break;
            case 'change_password':
                flash('success', (new MemberActions($database))->change_password($_POST, $actorId, $user, $_FILES));
                break;
            case 'update_profile':
                flash('success', (new MemberActions($database))->update_profile($_POST, $actorId, $user, $_FILES));
                break;
            default:
                throw new DomainException('Unknown form action.');
        }
    } catch (Throwable $exception) {
        flash('danger', (require BASE_PATH . '/config/app.php')['debug'] ? $exception->getMessage() : 'The action could not be completed.');
    }
    redirect('/index/' . ($page === 'dashboard' ? '' : '?page=' . $page));
}
