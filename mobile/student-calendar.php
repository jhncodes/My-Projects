<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.calendar.php';
require_once __DIR__ . '/../classes/class.mobile-student.php';
require_once __DIR__ . '/../classes/class.academic-calendar.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
$user = mobile_user($database);
$id = (int) $user['id'];
$id = (int) $user['id'];
mobile_permission($database, 'view_schedule', 'view_events', 'manage_events', 'view_recollections', 'manage_recollections', 'manage_academic_calendar');
mobile_method($database, 'GET');
$page = max(1, min(1000000, (int) ($_GET['page'] ?? 1)));
$query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$entries = (new Calendar($database))->entriesForUser($id);
$eventIds = array_column(array_filter($entries, static fn(array $entry): bool => ($entry['kind'] ?? '') === 'event'), 'source_id');
$required = [];
if ($eventIds) {
    foreach ((new MobileStudent($database))->requiredEvents($id, $eventIds) as $participant) {
        $required[(int) $participant['event_id']] = (bool) $participant['is_required'];
    }
}
foreach ($entries as &$entry) {
    $entry['banner_url'] = mobile_asset($database, $entry['customTags']['bannerImagePath'] ?? null);
    if (($entry['kind'] ?? '') === 'event') {
        $entry['my_required'] = $required[(int) $entry['source_id']] ?? null;
    }
}
unset($entry);
mobile_respond($database, ['data' => ['entries' => $entries, 'policies' => (new AcademicCalendar($database))->policies()]]);
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
mobile_method($database, 'GET');
throw new RequestFailure(404, 'not_found', 'Endpoint not found.');
