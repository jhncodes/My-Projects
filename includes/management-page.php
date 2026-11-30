<?php

declare (strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/../actions/export-compliance.php';
require_once __DIR__ . '/preferences.php';
require_once __DIR__ . '/member-page.php';
require_once __DIR__ . '/../classes/class.management-data.php';
require_once __DIR__ . '/page.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/../classes/class.user.php';
require_once __DIR__ . '/../classes/class.management-actions.php';
require_once __DIR__ . '/../classes/class.bulk-deletion.php';
require_once __DIR__ . '/../classes/class.room.php';
require_once __DIR__ . '/../classes/class.academic-management.php';
require_once __DIR__ . '/../classes/class.academic-calendar.php';
require_once __DIR__ . '/../classes/class.attendance.php';
require_once __DIR__ . '/../classes/class.event.php';
require_once __DIR__ . '/../classes/class.recollection.php';
require_once __DIR__ . '/../classes/class.grade.php';
require_once __DIR__ . '/../classes/class.message.php';
require_once __DIR__ . '/../classes/class.violation.php';
require_once __DIR__ . '/errors.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/class.audit.php';
require_once __DIR__ . '/../classes/class.audit-trail.php';
require_once __DIR__ . '/../classes/class.class-roster.php';
require_once __DIR__ . '/../classes/class.compliance.php';
require_once __DIR__ . '/../classes/class.dashboard.php';
require_once __DIR__ . '/../classes/class.deletion-conflict.php';
require_once __DIR__ . '/../classes/class.directory-profile.php';
require_once __DIR__ . '/../classes/class.user-preference.php';
const ADMIN_CONTROLLER_PAGE_PERMISSIONS = ['dashboard' => null, 'schedule' => 'view_schedule', 'users' => 'manage_users', 'academics' => 'manage_academic_structure', 'rooms' => 'manage_rooms', 'attendance' => 'manage_attendance', 'events' => ['view_events', 'manage_events'], 'recollections' => 'manage_recollections', 'compliance' => AUTH_COMPLIANCE_PERMISSIONS, 'grades' => 'manage_grades', 'messages' => 'send_messages', 'audit-trail' => 'view_audit_logs', 'analytics' => 'view_analytics', 'reports' => ['manage_reports', 'view_audit_logs'], 'profile' => null, 'directory_profile' => null, 'class-roster' => null, 'settings' => null];
const ADMIN_CONTROLLER_PAGE_ACTIONS = ['users' => ['create_user', 'create_role', 'update_role_metadata', 'delete_role', 'update_role_permissions'], 'academics' => ['create_course', 'create_section', 'toggle_course', 'toggle_section', 'create_offering', 'update_department_days_off', 'update_academic_calendar'], 'rooms' => ['create_room', 'create_device', 'toggle_room', 'toggle_device'], 'attendance' => ['rfid_class_scan', 'manual_attendance', 'finalize_attendance', 'update_attendance_settings', 'update_grading_settings', 'update_department_days_off', 'update_academic_calendar'], 'events' => ['create_event', 'event_scan', 'manual_event_attendance', 'set_event_status', 'cancel_event'], 'recollections' => ['create_recollection', 'recollection_scan', 'manual_recollection_attendance', 'set_recollection_status', 'cancel_recollection'], 'grades' => ['save_grade', 'reopen_grade', 'update_grading_settings'], 'messages' => ['send_message'], 'compliance' => ['issue_violation']];
function management_handle(&$database, string $page): void
{
    $user = auth_require_login($database);
    if (!auth_uses_admin_area($database)) {
        // Preserve academic bookmarks without forwarding administrative writes.
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && auth_has_any_role($database, ['Teacher', 'Student']) && in_array($page, ['dashboard', 'schedule', 'attendance', 'grades', 'events', 'recollections', 'compliance', 'analytics', 'messages', 'settings', 'profile', 'directory_profile', 'class-roster'], true)) {
            $query = $_GET;
            $query['page'] = $page;
            redirect('/index/?' . http_build_query($query));
        }
        http_response_code(403);
        require __DIR__ . '/../pages/error-403.php';
        exit;
    }
    $page = array_key_exists($page, ADMIN_CONTROLLER_PAGE_PERMISSIONS) ? $page : 'dashboard';
    auth_require_any_permission($database, permission_page_permissions($database, $page, true, (int) ($_GET['id'] ?? $_GET['user_id'] ?? 0)));
    if ($page === 'events' && !auth_can($database, 'manage_events')) {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            http_response_code(403); require __DIR__ . '/../pages/error-403.php'; return;
        }
        $data = (new MemberData($database))->dataFor('events', $user, $_GET);
        page_render($database, 'portal/events', $data + ['title'=>'Events','active'=>'events','user'=>$user]);
        return;
    }
    if ($page === 'profile' && (int) ($_GET['id'] ?? $_GET['user_id'] ?? 0) < 1) {
        redirect(permission_show_own_profile($database) ? '/index/?page=profile' : '/admin/?page=settings');
    }
    // Preserve old report links without keeping a second reporting workspace.
    if ($page === 'reports') {
        $query = $_GET;
        $query['page'] = 'compliance';
        if (isset($query['report_page'])) {
            $query['compliance_page'] = $query['report_page'];
            unset($query['report_page']);
        }
        if (isset($query['audit_q']) || isset($query['audit_entity']) || isset($query['audit_page'])) {
            $query['tab'] = 'audit';
        }
        redirect('/admin/?' . http_build_query($query));
    }
    if ($page === 'compliance' && ($_GET['export'] ?? '') === 'compliance_csv') {
        auth_require_permission($database, 'manage_reports');
        compliance_export_download($database, (int) ($_GET['section_id'] ?? 0) ?: null, (int) ($_GET['program_id'] ?? 0) ?: null, mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100));
    }
    if ($page === 'compliance' && $_SERVER['REQUEST_METHOD'] === 'GET' && (($_GET['tab'] ?? '') === 'audit' || !isset($_GET['tab']) && !isset($_GET['partial']) && !auth_can_any($database, AUTH_STUDENT_COMPLIANCE_PERMISSIONS) && auth_can($database, 'view_audit_logs'))) {
        auth_require_permission($database, 'view_audit_logs');
        redirect('/admin/?' . http_build_query(['page' => 'audit-trail', 'q' => $_GET['audit_q'] ?? '', 'entity' => $_GET['audit_entity'] ?? '']));
    }
    if ($page === 'audit-trail' && $_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
        echo 'Audit history is read-only.';
        return;
    }
    if ($page === 'audit-trail') {
        header('Cache-Control: no-store');
    }
    if ($page === 'compliance' && (($_GET['partial'] ?? '') === 'compliance' || $_SERVER['REQUEST_METHOD'] === 'POST')) {
        auth_require_any_permission($database, AUTH_STUDENT_COMPLIANCE_PERMISSIONS);
    }
    if ($page === 'settings') {
        preferences_web($database, $user, true);
        return;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        management_handle_post($database, $page, (int) $user['id']);
    }
    // The timetable keeps enrollment/assignment scope in either layout.
    if ($page === 'schedule') {
        member_handle($database, 'schedule');
        return;
    }
    // Campus management grants may route teachers/students through /admin/.
    // Their dashboard still uses their personal academic relationships.
    if ($page === 'dashboard' && in_array($user['role_name'], ['Teacher', 'Student'], true)) {
        member_handle($database, 'dashboard');
        return;
    }
    if ($page === 'compliance') {
        $tabPermissions = ['students' => AUTH_STUDENT_COMPLIANCE_PERMISSIONS, 'classes' => ['manage_reports'], 'events' => ['manage_reports']];
        $requestedTab = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : '';
        if (isset($tabPermissions[$requestedTab])) {
            auth_require_any_permission($database, $tabPermissions[$requestedTab]);
        }
    }
    if ($page === 'class-roster' && (int) ($_GET['offering_id'] ?? 0) < 1) {
        flash('warning', 'Select a class to view its roster.');
        redirect('/admin/?page=academics#academics-class-offerings');
    }
    $data = (new ManagementData($database))->dataFor($page, $_GET);
    $data['title'] = $page === 'audit-trail' ? 'Audit Trail' : ucwords(str_replace('_', ' ', $page));
    $data['active'] = $page;
    if ($page === 'users' && ($_GET['partial'] ?? '') === 'accounts') {
        auth_require_permission($database, 'manage_users');
        header('Content-Type: text/html; charset=UTF-8');
        page_partial($database, 'admin/partials/user_accounts', $data);
        return;
    }
    if ($page === 'compliance' && ($_GET['partial'] ?? '') === 'compliance') {
        header('Content-Type: text/html; charset=UTF-8');
        page_partial($database, 'admin/partials/compliance_table', $data);
        return;
    }
    page_render($database, 'admin/' . $page, $data);
}
function management_handle_post(&$database, string $page, int $actorId): never
{
    try {
        csrf_verify();
        $action = (string) ($_POST['action'] ?? '');
        if (!in_array($action, ADMIN_CONTROLLER_PAGE_ACTIONS[$page] ?? [], true)) {
            throw new DomainException('That action is not available on this page.');
        }
        permission_require_action($database, $action);
        switch ($action) {
            case 'create_user':
                foreach (['school_id', 'first_name', 'last_name', 'email', 'password', 'role_id'] as $field) {
                    if (trim((string) ($_POST[$field] ?? '')) === '') {
                        throw new DomainException('Complete all required user fields.');
                    }
                }
                (new User($database))->create($_POST, $actorId, $_FILES['profile_image'] ?? null);
                flash('success', 'User account created.');
                break;
            case 'update_role_permissions':
                flash('success', (new ManagementActions($database))->update_role_permissions($_POST, $actorId, [], $_FILES));
                redirect('/admin/?page=users&permission_role_id=' . (int) $_POST['role_id'] . '#users-role-permissions');
            case 'update_role_metadata':
                flash('success', (new ManagementActions($database))->update_role_metadata($_POST, $actorId, [], $_FILES));
                break;
            case 'delete_role':
                if (!auth_can($database, 'manage_roles')) {
                    throw new DomainException('You do not have permission to delete roles.');
                }
                $deletedRole = (new BulkDeletion($database))->deleteRole((int) ($_POST['role_id'] ?? 0), $actorId);
                flash('success', 'Role ' . $deletedRole['label'] . ' deleted.');
                break;
            case 'create_role':
                $createdRole = (new ManagementActions($database))->create_role($_POST, $actorId, [], $_FILES);
                flash('success', $createdRole['message']);
                redirect('/admin/?page=users&permission_role_id=' . $createdRole['id'] . '#users-role-permissions');
            case 'create_room':
                flash('success', (new ManagementActions($database))->create_room($_POST, $actorId, [], $_FILES));
                break;
            case 'create_device':
                $created = (new Room($database))->createDevice($_POST, $actorId);
                $_SESSION['_scanner_credentials'] = ['device_code' => $created['device']['device_code'], 'room_code' => $created['device']['room_code'] ?? null, 'api_key' => $created['api_key']];
                flash('success', 'Scanner created and ready to configure.');
                break;
            case 'toggle_room':
                flash('success', (new ManagementActions($database))->toggle_room($_POST, $actorId, [], $_FILES));
                break;
            case 'toggle_device':
                flash('success', (new ManagementActions($database))->toggle_device($_POST, $actorId, [], $_FILES));
                break;
            case 'create_course':
                flash('success', (new ManagementActions($database))->create_course($_POST, $actorId, [], $_FILES));
                break;
            case 'create_section':
                flash('success', (new ManagementActions($database))->create_section($_POST, $actorId, [], $_FILES));
                break;
            case 'toggle_course':
                flash('success', (new ManagementActions($database))->toggle_course($_POST, $actorId, [], $_FILES));
                break;
            case 'toggle_section':
                flash('success', (new ManagementActions($database))->toggle_section($_POST, $actorId, [], $_FILES));
                break;
            case 'create_offering':
                auth_require_permission($database, 'manage_teacher_assignments');
                $result = (new AcademicManagement($database))->createOffering($_POST, $actorId);
                flash('success', $result['created'] ? 'Class offering created with ' . $result['schedule_count'] . ' meeting schedule' . ($result['schedule_count'] === 1 ? '.' : 's.') : 'Added ' . $result['schedule_count'] . ' meeting schedule' . ($result['schedule_count'] === 1 ? ' to the existing offering.' : 's to the existing offering.'));
                break;
            case 'update_department_days_off':
                auth_require_permission($database, 'manage_academic_calendar');
                (new AcademicCalendar($database))->setDaysOff((int) $_POST['department_id'], $_POST['days_off'] ?? [], $actorId);
                flash('success', 'Department weekly schedule updated.');
                break;
            case 'update_academic_calendar':
                flash('success', (new ManagementActions($database))->update_academic_calendar($_POST, $actorId, [], $_FILES));
                break;
            case 'rfid_class_scan':
                $result = (new Attendance($database))->recordRfidScan((int) $_POST['class_offering_id'], $_POST['uid'], $actorId, $_POST['attendance_date'] ?: null, $_POST['time_in'] ?: null);
                flash('success', $result['user']['first_name'] . ' recorded as ' . $result['status'] . '.');
                break;
            case 'manual_attendance':
                (new Attendance($database))->recordManual((int) $_POST['class_offering_id'], (int) $_POST['student_id'], $_POST['attendance_date'], $_POST['status'], $actorId, $_POST['reason'], $_POST['time_in'] ?? null);
                flash('success', 'Attendance record saved.');
                break;
            case 'finalize_attendance':
                $created = (new Attendance($database))->finalize((int) $_POST['class_offering_id'], $_POST['attendance_date'], $actorId);
                flash('success', "Attendance finalized; {$created} missing students marked absent.");
                break;
            case 'update_attendance_settings':
                if (!auth_can($database, 'manage_attendance_policies')) {
                    throw new DomainException('You do not have permission to configure attendance policies.');
                }
                (new Attendance($database))->updateSettings((int) ($_POST['early_check_in_minutes'] ?? 10), (int) $_POST['grace_period_minutes'], (int) $_POST['absent_after_minutes'], (int) $_POST['tardies_per_absence'], $actorId);
                flash('success', 'Attendance rules updated.');
                break;
            case 'create_event':
                $scannerCredentials = null;
                (new Event($database))->create($_POST, $actorId, $_FILES['banner_image'] ?? null, $_FILES['event_images'] ?? null, $scannerCredentials);
                if ($scannerCredentials) {
                    $_SESSION['_scanner_credentials'] = ['device_code' => $scannerCredentials['device']['device_code'], 'room_code' => $scannerCredentials['device']['room_code'] ?? null, 'api_key' => $scannerCredentials['api_key']];
                }
                flash('success', 'Event created and participants assigned.');
                break;
            case 'event_scan':
                $user = (new Event($database))->recordRfidScan((int) $_POST['event_id'], $_POST['uid'], $actorId);
                flash('success', $user['first_name'] . ' checked in to the event.');
                break;
            case 'manual_event_attendance':
                (new Event($database))->recordManual((int) $_POST['event_id'], (int) $_POST['user_id'], $_POST['status'], $actorId, $_POST['reason']);
                flash('success', 'Event attendance corrected.');
                break;
            case 'set_event_status':
                (new Event($database))->setStatus((int) $_POST['event_id'], $_POST['status'], $actorId);
                flash('success', 'Event status updated.');
                break;
            case 'cancel_event':
                (new Event($database))->setStatus((int) $_POST['event_id'], 'cancelled', $actorId);
                flash('success', 'Event cancelled.');
                break;
            case 'create_recollection':
                (new Recollection($database))->create($_POST, $actorId);
                flash('success', 'Recollection or retreat scheduled.');
                break;
            case 'recollection_scan':
                $user = (new Recollection($database))->recordRfidScan((int) $_POST['recollection_id'], $_POST['uid'], $actorId);
                flash('success', $user['first_name'] . ' attendance recorded.');
                break;
            case 'manual_recollection_attendance':
                (new Recollection($database))->recordManual((int) $_POST['recollection_id'], (int) $_POST['user_id'], $_POST['status'], $actorId, $_POST['reason']);
                flash('success', 'Activity attendance corrected.');
                break;
            case 'set_recollection_status':
                (new Recollection($database))->setStatus((int) $_POST['recollection_id'], $_POST['status'], $actorId);
                flash('success', 'Activity status updated.');
                break;
            case 'cancel_recollection':
                (new Recollection($database))->setStatus((int) $_POST['recollection_id'], 'cancelled', $actorId);
                flash('success', 'Activity cancelled.');
                break;
            case 'save_grade':
                (new Grade($database))->save($_POST, $actorId);
                flash('success', 'Grade saved.');
                break;
            case 'reopen_grade':
                (new Grade($database))->reopen((int) $_POST['grade_id'], $actorId);
                flash('success', 'Grade reopened for editing.');
                break;
            case 'update_grading_settings':
                auth_require_permission($database, 'manage_grading_settings');
                (new Grade($database))->updateSettings($_POST, $actorId);
                flash('success', 'Grading system policies updated successfully.');
                break;
            case 'send_message':
                (new Message($database))->send($_POST, $actorId, $_FILES['attachments'] ?? null);
                flash('success', 'Message sent.');
                break;
            case 'issue_violation':
                if (!auth_can($database, 'manage_compliance')) {
                    throw new DomainException('You do not have permission to issue violations.');
                }
                (new Violation($database))->issue($_POST, $actorId, $_FILES['evidence'] ?? null);
                flash('success', 'Violation issued and added to the student’s compliance record.');
                break;
            default:
                throw new DomainException('Unknown form action.');
        }
    } catch (DomainException $exception) {
        if ($exception instanceof DeletionConflictException && str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')) {
            http_response_code(409);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode($exception->payload(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            exit;
        }
        flash('danger', $exception->getMessage());
    } catch (mysqli_sql_exception $exception) {
        error_log('Admin database action failed: ' . $exception->getMessage());
        flash('danger', 'The action could not be completed.');
    } catch (Throwable $exception) {
        flash('danger', (require BASE_PATH . '/config/app.php')['debug'] ? $exception->getMessage() : 'The action could not be completed.');
    }
    redirect('/admin/' . ($page === 'dashboard' ? '' : '?page=' . $page));
}
