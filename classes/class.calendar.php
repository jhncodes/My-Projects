<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.event-access.php';
require_once __DIR__ . '/class.event-audience.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/class.teacher-time-off.php';
require_once __DIR__ . '/class.recollection.php';
const CALENDAR_EVENT_COLORS = ['#175CD3', '#6941C6', '#0E7090', '#C11574', '#B54708', '#3538CD', '#067647', '#B42318'];
final class Calendar
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function entries(): array
    {
        $pdo = database_open($this->database);
        $events = auth_can($this->database, 'manage_events') ? mysqli_fetch_all(mysqli_query($pdo, 'SELECT events.id, events.title, events.description, events.event_date, events.end_date, events.start_time, events.end_time,
                    events.venue, events.meeting_url, events.banner_image_path, events.attendance_required, events.suspends_classes, events.check_in_start,
                    events.check_in_end, events.check_out_required, events.is_announcement, events.status,
                    (SELECT GROUP_CONCAT(device_id ORDER BY device_id) FROM event_scanners WHERE event_id = events.id) scanner_ids,
                    (SELECT target_type FROM event_target_groups WHERE event_id=events.id ORDER BY id LIMIT 1) target_type,
                    (SELECT target_id FROM event_target_groups WHERE event_id=events.id ORDER BY id LIMIT 1) target_id
             FROM events
             WHERE events.status <> "cancelled" AND ' . (new EventAccess($this->database))->manageCondition((int) auth_user($this->database)['id']) . ' ORDER BY events.event_date, events.start_time'), MYSQLI_ASSOC) : [];
        $recollections = auth_can($this->database, 'manage_recollections') ? mysqli_fetch_all(mysqli_query($pdo, 'SELECT recollections.id, recollections.title, recollections.type, recollections.date, recollections.end_date,
                    recollections.start_time, recollections.end_time, recollections.venue,
                    recollections.facilitator, recollections.attendance_required, recollections.status,
                    recollections.section_id, sections.name AS section_name
             FROM recollections
             JOIN sections ON sections.id = recollections.section_id
             WHERE recollections.status <> "cancelled"
             ORDER BY recollections.date, recollections.start_time'), MYSQLI_ASSOC) : [];
        $targets = (new EventAudience($this->database))->targetsByEventIds(array_column($events, 'id'));
        return [...array_map(fn(array $event): array => $this->eventEntry($event, $targets[(int) $event['id']] ?? []), $events), ...array_map([$this, 'recollectionEntry'], $recollections), ...permission_can_manage_campus_calendar($this->database) ? (new TeacherTimeOff($this->database))->allEntries() : (auth_can($this->database, 'view_schedule') ? (new TeacherTimeOff($this->database))->entriesForUser((int) auth_user($this->database)['id']) : [])];
    }
    public function entriesForUser(int $userId): array
    {
        $pdo = database_open($this->database);
        $eventStatement_sql = 'SELECT events.id, events.title, events.description, events.event_date, events.end_date, events.start_time, events.end_time,
                    events.venue, events.banner_image_path, events.attendance_required, events.suspends_classes, events.check_in_start,
                    events.check_in_end, events.check_out_required, events.is_announcement, events.status,
                    (SELECT GROUP_CONCAT(device_id ORDER BY device_id) FROM event_scanners WHERE event_id = events.id) scanner_ids,
                    (SELECT target_type FROM event_target_groups WHERE event_id=events.id ORDER BY id LIMIT 1) target_type,
                    (SELECT target_id FROM event_target_groups WHERE event_id=events.id ORDER BY id LIMIT 1) target_id
             FROM events
             WHERE ' . (new EventAccess($this->database))->visibleCondition($userId) . ' AND events.status <> "cancelled"
             ORDER BY events.event_date, events.start_time';
        $events = [];
        if (auth_can_any($this->database, ['view_events', 'manage_events'])) {
            $eventStatement = database_query($pdo, $eventStatement_sql, []);
            $events = mysqli_fetch_all($eventStatement, MYSQLI_ASSOC);
        }
        $recollectionStatement_sql = 'SELECT recollections.id, recollections.title, recollections.type, recollections.date, recollections.end_date,
                    recollections.start_time, recollections.end_time, recollections.venue,
                    recollections.facilitator, recollections.attendance_required, recollections.status,
                    recollections.section_id, sections.name AS section_name
             FROM recollections
             JOIN sections ON sections.id = recollections.section_id
             WHERE ' . (new Recollection($this->database))->involvementCondition($userId) . ' AND recollections.status <> "cancelled"
             ORDER BY recollections.date, recollections.start_time';
        $recollections = [];
        if (auth_can_any($this->database, ['view_recollections', 'manage_recollections'])) {
            $recollectionStatement = database_query($pdo, $recollectionStatement_sql, []);
            $recollections = mysqli_fetch_all($recollectionStatement, MYSQLI_ASSOC);
        }
        $targets = (new EventAudience($this->database))->targetsByEventIds(array_column($events, 'id'));
        return [...array_map(fn(array $event): array => $this->eventEntry($event, $targets[(int) $event['id']] ?? []), $events), ...array_map([$this, 'recollectionEntry'], $recollections), ...auth_can($this->database, 'view_schedule') ? (new TeacherTimeOff($this->database))->entriesForUser($userId) : []];
    }
    public function teacherTimeOffById(int $id, int $viewerId): array
    {
        return (new TeacherTimeOff($this->database))->entryById($id, $viewerId);
    }
    public function eventById(int $eventId): array
    {
        $statement_sql = 'SELECT events.id, events.title, events.description, events.event_date, events.end_date, events.start_time, events.end_time,
                    events.venue, events.meeting_url, events.banner_image_path, events.attendance_required, events.suspends_classes, events.check_in_start,
                    events.check_in_end, events.check_out_required, events.is_announcement, events.status,
                    (SELECT GROUP_CONCAT(device_id ORDER BY device_id) FROM event_scanners WHERE event_id = events.id) scanner_ids,
                    (SELECT target_type FROM event_target_groups WHERE event_id=events.id ORDER BY id LIMIT 1) target_type,
                    (SELECT target_id FROM event_target_groups WHERE event_id=events.id ORDER BY id LIMIT 1) target_id
             FROM events
             WHERE events.id = :id LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $eventId]);
        $event = mysqli_fetch_assoc($statement) ?? false;
        if (!$event) {
            throw new DomainException('The event could not be found.');
        }
        $targets = (new EventAudience($this->database))->targetsByEventIds([$eventId]);
        return $this->eventEntry($event, $targets[$eventId] ?? []);
    }
    public function recollectionById(int $recollectionId): array
    {
        $statement_sql = 'SELECT recollections.id, recollections.title, recollections.type, recollections.date, recollections.end_date,
                    recollections.start_time, recollections.end_time, recollections.venue,
                    recollections.facilitator, recollections.attendance_required, recollections.status,
                    recollections.section_id, sections.name AS section_name
             FROM recollections
             JOIN sections ON sections.id = recollections.section_id
             WHERE recollections.id = :id LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $recollectionId]);
        $recollection = mysqli_fetch_assoc($statement) ?? false;
        if (!$recollection) {
            throw new DomainException('The recollection or retreat could not be found.');
        }
        return $this->recollectionEntry($recollection);
    }
    private function eventEntry(array $event, array $targets = []): array
    {
        return ['id' => 'event-' . $event['id'], 'source_id' => (int) $event['id'], 'kind' => 'event', 'view_url' => (new EventAccess($this->database))->viewUrl((int) $event['id']), 'title' => $event['title'], 'description' => $event['description'] ?? '', 'from' => $event['event_date'] . 'T' . $event['start_time'], 'to' => ($event['end_date'] ?: $event['event_date']) . 'T' . $event['end_time'], 'location' => $event['venue'], 'group' => 'School events', 'color' => $this->eventColor((int) $event['id']), 'colorText' => '#ffffff', 'customTags' => ['kind' => 'event', 'status' => $event['status'], 'sourceId' => (int) $event['id'], 'viewUrl' => (new EventAccess($this->database))->viewUrl((int) $event['id']), 'endDate' => $event['end_date'] ?: null, 'meetingUrl' => $event['meeting_url'] ?? null, 'bannerImagePath' => $event['banner_image_path'] ?? null, 'audience' => $event['target_type'] ?? 'all_students', 'targetId' => isset($event['target_id']) ? (int) $event['target_id'] : null, 'targets' => $targets, 'attendanceRequired' => (bool) ($event['attendance_required'] ?? true), 'suspendsClasses' => (bool) ($event['suspends_classes'] ?? false), 'scannerIds' => array_values(array_filter(array_map('intval', explode(',', (string) ($event['scanner_ids'] ?? ''))))), 'checkOutRequired' => (bool) ($event['check_out_required'] ?? false), 'isAnnouncement' => (bool) ($event['is_announcement'] ?? false), 'checkInStart' => $event['check_in_start'] ?? null, 'checkInEnd' => $event['check_in_end'] ?? null]];
    }
    private function eventColor(int $eventId): string
    {
        return CALENDAR_EVENT_COLORS[max(0, $eventId - 1) % count(CALENDAR_EVENT_COLORS)];
    }
    private function recollectionEntry(array $item): array
    {
        return ['id' => 'recollection-' . $item['id'], 'source_id' => (int) $item['id'], 'kind' => 'recollection', 'title' => $item['title'], 'description' => $item['type'] . ' for ' . $item['section_name'], 'from' => $item['date'] . 'T' . $item['start_time'], 'to' => ($item['end_date'] ?: $item['date']) . 'T' . $item['end_time'], 'location' => $item['venue'], 'group' => 'Recollections & retreats', 'color' => '#f79009', 'colorText' => '#1f2937', 'customTags' => ['kind' => 'recollection', 'status' => $item['status'], 'sourceId' => (int) $item['id'], 'type' => $item['type'], 'endDate' => $item['end_date'] ?: $item['date'], 'sectionId' => (int) $item['section_id'], 'sectionName' => $item['section_name'], 'facilitator' => $item['facilitator'] ?? '', 'attendanceRequired' => (bool) ($item['attendance_required'] ?? true)]];
    }
}
