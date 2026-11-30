<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.user-preference.php';
require_once __DIR__ . '/class.academic-calendar.php';
require_once __DIR__ . '/class.sms-settings.php';
require_once __DIR__ . '/class.message-attachment.php';
require_once __DIR__ . '/class.attendance-alert.php';
require_once __DIR__ . '/class.search.php';
require_once __DIR__ . '/class.grade.php';
require_once __DIR__ . '/class.attendance.php';
require_once __DIR__ . '/class.analytics.php';
require_once __DIR__ . '/class.event-audience.php';
require_once __DIR__ . '/class.event-access.php';
require_once __DIR__ . '/class.event.php';
require_once __DIR__ . '/../config/database.php';
/** Prepare shared partial data before a template is rendered. */
final class PageData
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function forTemplate(string $template, array $input = [], array $provided = []): array
    {
        $user = auth_user($this->database);
        $actor = (int) ($user['id'] ?? 0);
        $data = ['defaultPreferences' => USER_PREFERENCE_DEFAULTS, 'weekDays' => ACADEMIC_CALENDAR_DAYS, 'smsTemplateDetails' => SMS_SETTINGS_TEMPLATE_DETAILS, 'smsFooter' => SMS_SETTINGS_FOOTER, 'studentCompliancePermissions' => AUTH_STUDENT_COMPLIANCE_PERMISSIONS, 'attachmentLimits' => (new MessageAttachment($this->database))->limits(), 'attendanceAlertsAllowed' => $actor > 0 && (new AttendanceAlert($this->database))->allowed($actor), 'eventManagement' => [], 'eventTargetsById' => [], 'eventTargetOptions' => ['departments' => [], 'programs' => [], 'sections' => []], 'analyticsSections' => [], 'analyticsWorkspaces' => []];
        if (!$user) {
            return $data;
        }
        $adminArea = str_starts_with($provided['viewRequestUri'] ?? '', '/admin');
        $data['preferences'] = (new UserPreference($this->database))->get($actor);
        $data['visibleNavigation'] = (new Search($this->database))->visibleNavigation($adminArea);
        $data['searchPages'] = (new Search($this->database))->pageIndex($adminArea);
        $data['viewGradingSettings'] = (new Grade($this->database))->settings();
        if (str_ends_with($template, '/attendance')) {
            $data['globalAttendancePolicyAccess'] = (new Attendance($this->database))->hasGlobalPolicyAccess($actor);
        }
        if (str_ends_with($template, '/analytics')) {
            $data['analyticsSections'] = (new Analytics($this->database))->sections();
            $data['analyticsWorkspaces'] = (new Analytics($this->database))->workspaces();
        }
        if (preg_match('#/(?:events|event|dashboard|attendance|schedule)$#', $template) && auth_can($this->database, 'manage_events')) {
            $data['eventTargetOptions'] = (new EventAudience($this->database))->options();
        }
        foreach ($provided['events'] ?? [] as $event) {
            $data['eventManagement'][(int) $event['id']] = (new EventAccess($this->database))->canManage($event, $actor);
        }
        if ($template === 'admin/events') {
            $data['eventTargetsById'] = (new EventAudience($this->database))->targetsByEventIds(array_column($provided['events'] ?? [], 'id'));
        }
        if (str_ends_with($template, '/dashboard') && auth_can_any($this->database, ['view_events', 'manage_events']) && !isset($provided['categorizedEvents'])) {
            $data['categorizedEvents'] = (new Event($this->database))->categorized($actor);
        }
        if (in_array($template, ['admin/events', 'portal/events', 'shared/event'], true) && auth_can($this->database, 'manage_events')) {
            $data['eventEditorDevices'] = mysqli_fetch_all(mysqli_query(database_open($this->database), 'SELECT id,device_code,name FROM devices WHERE status="active" ORDER BY name,device_code'), MYSQLI_ASSOC);
        }
        $id = (int) ($input['recipient_id'] ?? $input['recipient_user_id'] ?? $input['user_id'] ?? 0);
        if ($id > 0 && auth_user($this->database)) {
            try {
                $query_sql = 'SELECT id, school_id, first_name, last_name FROM users WHERE id = :id LIMIT 1';
                $query = database_query(database_open($this->database), $query_sql, ['id' => $id]);
                if ($person = mysqli_fetch_assoc($query) ?? false) {
                    $data['lookupInitialLabels'][$id] = trim($person['first_name'] . ' ' . $person['last_name']) . ' (' . $person['school_id'] . ')';
                }
            } catch (Throwable) {
                // The lookup remains usable without an initial label.
            }
        }
        return $data;
    }
}
