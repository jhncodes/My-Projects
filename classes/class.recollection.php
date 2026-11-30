<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/class.notification.php';
require_once __DIR__ . '/class.rfid.php';
require_once __DIR__ . '/class.deletion-conflict.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.recollection-roster.php';
const RECOLLECTION_ATTENDANCE_STATUSES = ['Attended', 'Late', 'Absent', 'Excused'];
final class Recollection
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function findForManagement(int $recollectionId): ?array
    {
        if ($recollectionId < 1) {
            return null;
        }
        $pdo = database_open($this->database);
        $statement_sql = 'SELECT * FROM recollections WHERE id = :id LIMIT 1';
        $statement = database_query($pdo, $statement_sql, ['id' => $recollectionId]);
        $record = mysqli_fetch_assoc($statement) ?? false;
        if (!$record) {
            return null;
        }
        $roles_sql = 'SELECT role_id FROM recollection_target_roles WHERE recollection_id = :id ORDER BY role_id';
        $roles = database_query($pdo, $roles_sql, ['id' => $recollectionId]);
        $users_sql = 'SELECT users.id, users.school_id identifier, CONCAT_WS(" ", users.first_name, users.middle_name, users.last_name) label
             FROM recollection_target_users JOIN users ON users.id = recollection_target_users.user_id
             WHERE recollection_target_users.recollection_id = :id ORDER BY users.last_name, users.first_name';
        $users = database_query($pdo, $users_sql, ['id' => $recollectionId]);
        $record['target_role_ids'] = array_map('intval', array_column(mysqli_fetch_all($roles, MYSQLI_NUM), 0));
        $record['target_users'] = mysqli_fetch_all($users, MYSQLI_ASSOC);
        return $record;
    }
    public function create(array $data, int $actorId): int
    {
        if (!in_array($data['type'] ?? '', ['Recollection', 'Retreat'], true)) {
            throw new DomainException('Invalid activity type.');
        }
        $schedule = $this->schedule($data);
        $startTime = $schedule['start_time'];
        $endTime = $schedule['end_time'];
        $title = normalize_title_case($data['title'] ?? '');
        $venue = normalize_title_case($data['venue'] ?? '');
        $facilitator = normalize_person_name($data['facilitator'] ?? '');
        if ($title === '' || $venue === '' || (int) ($data['section_id'] ?? 0) < 1) {
            throw new DomainException('Enter a title and venue, then select a section.');
        }
        if (mb_strlen($title) > 180 || mb_strlen($venue) > 180 || mb_strlen($facilitator) > 180) {
            throw new DomainException('One or more activity details are too long.');
        }
        $pdo = database_open($this->database);
        $ownsTransaction = !transaction_active($pdo);
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            $statement_sql = 'INSERT INTO recollections
                    (title, type, section_id, date, end_date, start_time, end_time, venue, facilitator, attendance_required, status, created_by)
                 VALUES (:title, :type, :section_id, :date, :end_date, :start_time, :end_time, :venue, :facilitator, :required, "scheduled", :created_by)';
            $statement = database_query($pdo, $statement_sql, ['title' => $title, 'type' => $data['type'], 'section_id' => (int) $data['section_id'], 'date' => $schedule['date'], 'end_date' => $schedule['end_date'], 'start_time' => $startTime, 'end_time' => $endTime, 'venue' => $venue, 'facilitator' => $facilitator, 'required' => isset($data['attendance_required']) ? 1 : 0, 'created_by' => $actorId]);
            $id = (int) mysqli_insert_id($pdo);
            $this->replaceTargets($id, $data);
            $this->syncParticipants($id);
            (new Audit($this->database))->log($actorId, 'create_recollection', 'recollection', $id, $data['title']);
            (new Notification($this->database))->afterActivity('recollection', $id);
            if ($ownsTransaction) {
                transaction_commit($pdo);
            }
            return $id;
        } catch (Throwable $exception) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $exception;
        }
    }
    public function update(int $recollectionId, array $data, int $actorId): void
    {
        if ($recollectionId < 1) {
            throw new DomainException('Select a valid recollection or retreat.');
        }
        if (!in_array($data['type'] ?? '', ['Recollection', 'Retreat'], true)) {
            throw new DomainException('Invalid activity type.');
        }
        // Older clients submit only date; do not collapse an existing multi-day activity.
        if (!array_key_exists('end_date', $data)) {
            $previous_sql = 'SELECT date,end_date FROM recollections WHERE id=?';
            $previous = database_query(database_open($this->database), $previous_sql, [$recollectionId]);
            $previous = mysqli_fetch_assoc($previous) ?? false;
            if ($previous && $previous['end_date'] && $previous['end_date'] !== $previous['date']) {
                $data['end_date'] = $previous['end_date'];
            }
        }
        $title = normalize_title_case($data['title'] ?? '');
        $schedule = $this->schedule($data);
        $date = $schedule['date'];
        $venue = normalize_title_case($data['venue'] ?? '');
        $facilitator = normalize_person_name($data['facilitator'] ?? '');
        $sectionId = (int) ($data['section_id'] ?? 0);
        $startTime = $schedule['start_time'];
        $endTime = $schedule['end_time'];
        if ($title === '' || $venue === '' || $sectionId < 1) {
            throw new DomainException('Enter a title and venue, then select a section.');
        }
        if (mb_strlen($title) > 180 || mb_strlen($venue) > 180 || mb_strlen($facilitator) > 180) {
            throw new DomainException('One or more activity details are too long.');
        }
        $pdo = database_open($this->database);
        $currentStatement_sql = 'SELECT status FROM recollections WHERE id = :id';
        $currentStatement = database_query($pdo, $currentStatement_sql, ['id' => $recollectionId]);
        $status = mysqli_fetch_column($currentStatement, 0);
        if ($status === false) {
            throw new DomainException('The recollection or retreat could not be found.');
        }
        if (!in_array($status, ['draft', 'scheduled'], true)) {
            throw new DomainException('Only draft or scheduled activities can be edited.');
        }
        $ownsTransaction = !transaction_active($pdo);
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            database_query($pdo, 'UPDATE recollections SET title = :title, type = :type, section_id = :section_id, date = :date, end_date = :end_date,
                    start_time = :start_time, end_time = :end_time, venue = :venue, facilitator = :facilitator,
                    attendance_required = :required WHERE id = :id', ['title' => $title, 'type' => $data['type'], 'section_id' => $sectionId, 'date' => $date, 'end_date' => $schedule['end_date'], 'start_time' => $startTime, 'end_time' => $endTime, 'venue' => $venue, 'facilitator' => $facilitator !== '' ? $facilitator : null, 'required' => isset($data['attendance_required']) ? 1 : 0, 'id' => $recollectionId]);
            if (isset($data['targets_submitted'])) {
                $this->replaceTargets($recollectionId, $data);
            }
            $this->syncParticipants($recollectionId);
            (new Audit($this->database))->log($actorId, 'update_recollection', 'recollection', $recollectionId, $title);
            (new Notification($this->database))->afterActivity('recollection', $recollectionId);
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
    public function recordRfidScan(int $recollectionId, string $uid, int $actorId): array
    {
        $pdo = database_open($this->database); $owns = !transaction_active($pdo);
        if ($owns) transaction_begin($pdo);
        try {
            if (!mysqli_fetch_column(database_query($pdo, 'SELECT id FROM recollections WHERE id=? FOR UPDATE', [$recollectionId]))) throw new DomainException('The activity could not be found.');
            $result = $this->saveRosterRfidScan($recollectionId, $uid, $actorId);
            (new Notification($this->database))->afterActivity('recollection', $recollectionId);
            (new RecollectionRoster($this->database))->invalidateReports();
            if ($owns) transaction_commit($pdo);
            return $result;
        } catch (Throwable $error) {
            if ($owns && transaction_active($pdo)) transaction_rollback($pdo);
            throw $error;
        }
    }
    private function saveRosterRfidScan(int $recollectionId, string $uid, int $actorId): array
    {
        $user = (new Rfid($this->database))->userForUid($uid);
        $pdo = database_open($this->database);
        $this->assertOpen($recollectionId);
        $this->syncParticipants($recollectionId);
        $statement_sql = 'SELECT id FROM recollection_participants WHERE recollection_id = :id AND user_id = :user_id AND ' . (new RecollectionRoster($this->database))->activeCondition('recollection_participants');
        $statement = database_query($pdo, $statement_sql, ['id' => $recollectionId, 'user_id' => $user['id']]);
        if (!mysqli_fetch_column($statement, 0)) {
            throw new DomainException('The scanned user is not assigned to this recollection or retreat.');
        }
        database_query($pdo, 'INSERT INTO recollection_attendance (recollection_id, user_id, time_in, status, source, recorded_by)
             VALUES (:id, :user_id, NOW(), "Attended", "rfid", :actor_id)
             ON DUPLICATE KEY UPDATE time_out = IF(time_in IS NULL, NULL, NOW()), time_in = COALESCE(time_in, NOW()),
                                     status = "Attended", source = "rfid", recorded_by = VALUES(recorded_by)', ['id' => $recollectionId, 'user_id' => $user['id'], 'actor_id' => $actorId]);
        (new Audit($this->database))->log($actorId, 'rfid_recollection_scan', 'recollection', $recollectionId, "User {$user['id']}");
        return $user;
    }
    public function recordManual(int $recollectionId, int $userId, string $status, int $actorId, string $reason): void
    {
        $pdo = database_open($this->database); $owns = !transaction_active($pdo);
        if ($owns) transaction_begin($pdo);
        try {
            if (!mysqli_fetch_column(database_query($pdo, 'SELECT id FROM recollections WHERE id=? FOR UPDATE', [$recollectionId]))) throw new DomainException('The activity could not be found.');
            $this->saveRosterManual($recollectionId, $userId, $status, $actorId, $reason);
            (new Notification($this->database))->afterActivity('recollection', $recollectionId);
            (new RecollectionRoster($this->database))->invalidateReports();
            if ($owns) transaction_commit($pdo);

        } catch (Throwable $error) {
            if ($owns && transaction_active($pdo)) transaction_rollback($pdo);
            throw $error;
        }
    }
    private function saveRosterManual(int $recollectionId, int $userId, string $status, int $actorId, string $reason): void
    {
        if (!in_array($status, RECOLLECTION_ATTENDANCE_STATUSES, true)) {
            throw new DomainException('Invalid activity attendance status.');
        }
        if (trim($reason) === '') {
            throw new DomainException('A correction reason is required.');
        }
        $pdo = database_open($this->database);
        $this->syncParticipants($recollectionId);
        $participant_sql = 'SELECT id FROM recollection_participants WHERE recollection_id = :activity AND user_id = :user AND (' . (new RecollectionRoster($this->database))->activeCondition('recollection_participants') . ' OR EXISTS(SELECT 1 FROM recollection_attendance existing WHERE existing.recollection_id=recollection_participants.recollection_id AND existing.user_id=recollection_participants.user_id))';
        $participant = database_query($pdo, $participant_sql, ['activity' => $recollectionId, 'user' => $userId]);
        if (!mysqli_fetch_column($participant, 0)) {
            throw new DomainException('The selected student is not assigned to this activity.');
        }
        $timeIn = in_array($status, ['Attended', 'Late'], true) ? date('Y-m-d H:i:s') : null;
        database_query($pdo, 'INSERT INTO recollection_attendance (recollection_id, user_id, time_in, status, source, recorded_by, notes)
             VALUES (:activity, :user, :time_in, :status, "manual", :actor, :reason)
             ON DUPLICATE KEY UPDATE time_in = COALESCE(time_in, VALUES(time_in)), status = VALUES(status),
                                     source = "manual", recorded_by = VALUES(recorded_by), notes = VALUES(notes)', ['activity' => $recollectionId, 'user' => $userId, 'time_in' => $timeIn, 'status' => $status, 'actor' => $actorId, 'reason' => trim($reason)]);
        (new Audit($this->database))->log($actorId, 'correct_recollection_attendance', 'recollection', $recollectionId, "User {$userId}: {$status}; {$reason}");
    }
    public function setStatus(int $recollectionId, string $status, int $actorId): void
    {
        $pdo = database_open($this->database); $owns = !transaction_active($pdo);
        if ($owns) transaction_begin($pdo);
        try {
            if (!mysqli_fetch_column(database_query($pdo, 'SELECT id FROM recollections WHERE id=? FOR UPDATE', [$recollectionId]))) throw new DomainException('The activity could not be found.');
            $this->saveRosterStatus($recollectionId, $status, $actorId);
            (new RecollectionRoster($this->database))->invalidateReports();
            if ($owns) transaction_commit($pdo);

        } catch (Throwable $error) {
            if ($owns && transaction_active($pdo)) transaction_rollback($pdo);
            throw $error;
        }
    }
    private function saveRosterStatus(int $recollectionId, string $status, int $actorId): void
    {
        if (!in_array($status, ['scheduled', 'open', 'closed', 'cancelled'], true)) {
            throw new DomainException('Invalid activity status.');
        }
        $pdo = database_open($this->database);
        $this->syncParticipants($recollectionId);
        if ($status === 'closed') {
            database_query($pdo, 'INSERT INTO recollection_attendance (recollection_id, user_id, status, source, recorded_by, notes)
                 SELECT participants.recollection_id, participants.user_id, "Absent", "system", :actor, "Missing when activity attendance closed"
                 FROM recollection_participants participants
                 JOIN recollections ON recollections.id = participants.recollection_id
                 LEFT JOIN recollection_attendance attendance ON attendance.recollection_id = participants.recollection_id AND attendance.user_id = participants.user_id
                 WHERE participants.recollection_id = :activity AND recollections.attendance_required = 1 AND attendance.id IS NULL AND ' . (new RecollectionRoster($this->database))->activeCondition('participants'), ['actor' => $actorId, 'activity' => $recollectionId]);
        }
        $statement_sql = 'UPDATE recollections SET status = :status WHERE id = :id';
        $statement = database_query($pdo, $statement_sql, ['status' => $status, 'id' => $recollectionId]);
        if (mysqli_affected_rows($pdo) === 0) {
            throw new DomainException('Activity not found or status unchanged.');
        }
        (new Audit($this->database))->log($actorId, 'set_recollection_status', 'recollection', $recollectionId, $status);
        (new Notification($this->database))->afterActivity('recollection', $recollectionId);
    }
    public function delete(int $recollectionId, int $actorId): array
    {
        $pdo = database_open($this->database);
        $statement_sql = 'SELECT id, title, status FROM recollections WHERE id = :id';
        $statement = database_query($pdo, $statement_sql, ['id' => $recollectionId]);
        $activity = mysqli_fetch_assoc($statement) ?? false;
        if (!$activity) {
            throw new DomainException('The selected activity could not be found.');
        }
        (new DeletionConflict($this->database))->assertClear('recollection', $recollectionId);
        if (!in_array($activity['status'], ['draft', 'scheduled', 'cancelled'], true)) {
            throw new DomainException('Activities with open or finalized attendance cannot be deleted. Cancel the activity to preserve its history.');
        }
        try {
            database_query($pdo, 'DELETE FROM recollections WHERE id = :id', ['id' => $recollectionId]);
        } catch (mysqli_sql_exception $exception) {
            if ((int) ($exception->getCode() ?? 0) === 1451) {
                (new DeletionConflict($this->database))->assertClear('recollection', $recollectionId);
                throw new DomainException('This activity gained protected history while deletion was in progress. Refresh and try again.');
            }
            throw $exception;
        }
        (new Audit($this->database))->log($actorId, 'delete_recollection', 'recollection', $recollectionId, (string) $activity['title']);
        (new Notification($this->database))->afterActivity('recollection', $recollectionId);
        return ['id' => $recollectionId, 'label' => $activity['title']];
    }
    /**
     * SQL predicate shared by portal lists and calendars. A person is involved when they are an
     * expected participant, were explicitly added, belong to a targeted role, teach a class in
     * the section, are enrolled in one of that section's classes, or created the activity.
     */
    public function involvementCondition(int $userId, string $alias = 'recollections'): string
    {
        if ($userId < 1 || !preg_match('/^[a-z_][a-z0-9_]*$/i', $alias)) {
            throw new DomainException('Invalid recollection visibility query.');
        }
        $viewer = (string) $userId;
        $preview = auth_preview_role($this->database);
        $effectiveViewer = auth_user($this->database);
        $roleMatch = $preview && (int) ($effectiveViewer['id'] ?? 0) === $userId ? 'visibility_roles.role_id = ' . (int) $preview['id'] : 'visibility_roles.role_id IN (SELECT visibility_user_roles.role_id FROM user_roles visibility_user_roles WHERE visibility_user_roles.user_id = ' . $viewer . ')';
        $involved = '(' . $alias . '.created_by = ' . $viewer . '
            OR EXISTS (SELECT 1 FROM recollection_participants visibility_participants
                       WHERE visibility_participants.recollection_id = ' . $alias . '.id
                         AND visibility_participants.user_id = ' . $viewer . ')
            OR EXISTS (SELECT 1 FROM recollection_target_users visibility_users
                       WHERE visibility_users.recollection_id = ' . $alias . '.id
                         AND visibility_users.user_id = ' . $viewer . ')
            OR EXISTS (SELECT 1 FROM recollection_target_roles visibility_roles
                       WHERE visibility_roles.recollection_id = ' . $alias . '.id
                         AND ' . $roleMatch . ')
            OR EXISTS (SELECT 1 FROM class_offerings visibility_offerings
                       JOIN teacher_assignments visibility_teachers ON visibility_teachers.class_offering_id = visibility_offerings.id
                       WHERE visibility_offerings.section_id = ' . $alias . '.section_id
                         AND visibility_offerings.status = "active"
                         AND visibility_teachers.teacher_id = ' . $viewer . ')
            OR EXISTS (SELECT 1 FROM class_offerings visibility_offerings
                       JOIN class_enrollments visibility_enrollments ON visibility_enrollments.class_offering_id = visibility_offerings.id
                       WHERE visibility_offerings.section_id = ' . $alias . '.section_id
                         AND visibility_offerings.status = "active"
                         AND visibility_enrollments.status = "enrolled"
                         AND visibility_enrollments.student_id = ' . $viewer . '))';
        return '((NOT EXISTS(SELECT 1 FROM recollection_roster_adjustments removed WHERE removed.recollection_id=' . $alias . '.id AND removed.user_id=' . $viewer . ' AND removed.excluded=1) AND ' . $involved . ') OR EXISTS(SELECT 1 FROM recollection_attendance historical WHERE historical.recollection_id=' . $alias . '.id AND historical.user_id=' . $viewer . '))';
    }
    private function replaceTargets(int $recollectionId, array $data): void
    {
        $pdo = database_open($this->database);
        $userIds = $this->positiveIds($data['other_user_ids'] ?? []);
        $roleIds = $this->positiveIds($data['other_role_ids'] ?? []);
        database_query($pdo, 'DELETE FROM recollection_target_users WHERE recollection_id = :id', ['id' => $recollectionId]);
        database_query($pdo, 'DELETE FROM recollection_target_roles WHERE recollection_id = :id', ['id' => $recollectionId]);
        $userStatement_sql = 'INSERT IGNORE INTO recollection_target_users (recollection_id, user_id)
             SELECT :activity, users.id FROM users WHERE users.id = :target AND users.status = "active"';
        foreach ($userIds as $userId) {
            $userStatement = database_query($pdo, $userStatement_sql, ['activity' => $recollectionId, 'target' => $userId]);
        }
        $roleStatement_sql = 'INSERT IGNORE INTO recollection_target_roles (recollection_id, role_id)
             SELECT :activity, roles.id FROM roles WHERE roles.id = :target';
        foreach ($roleIds as $roleId) {
            $roleStatement = database_query($pdo, $roleStatement_sql, ['activity' => $recollectionId, 'target' => $roleId]);
        }
    }
    private function positiveIds(mixed $values): array
    {
        if (!is_array($values)) {
            $values = [$values];
        }
        return array_values(array_unique(array_filter(array_map('intval', $values), static fn(int $id): bool => $id > 0)));
    }
    private function syncParticipants(int $recollectionId): void
    {
        if ($recollectionId < 1) {
            return;
        }
        $pdo = database_open($this->database);
        database_query($pdo, 'DELETE participants FROM recollection_participants participants
             LEFT JOIN recollection_attendance attendance
               ON attendance.recollection_id = participants.recollection_id AND attendance.user_id = participants.user_id
             WHERE participants.recollection_id = :activity AND attendance.id IS NULL AND NOT EXISTS(SELECT 1 FROM recollection_roster_adjustments rr WHERE rr.recollection_id=participants.recollection_id AND rr.user_id=participants.user_id)', ['activity' => $recollectionId]);
        database_query($pdo, 'INSERT IGNORE INTO recollection_participants (recollection_id, user_id)
             SELECT DISTINCT recollections.id, enrollments.student_id
             FROM recollections
             JOIN class_offerings ON class_offerings.section_id = recollections.section_id AND class_offerings.status = "active"
             JOIN class_enrollments enrollments ON enrollments.class_offering_id = class_offerings.id AND enrollments.status = "enrolled"
             JOIN users ON users.id = enrollments.student_id AND users.status = "active"
             WHERE recollections.id = :activity', ['activity' => $recollectionId]);
        database_query($pdo, 'INSERT IGNORE INTO recollection_participants (recollection_id, user_id)
             SELECT targets.recollection_id, targets.user_id
             FROM recollection_target_users targets
             JOIN users ON users.id = targets.user_id AND users.status = "active"
             WHERE targets.recollection_id = :activity', ['activity' => $recollectionId]);
        database_query($pdo, 'INSERT IGNORE INTO recollection_participants (recollection_id, user_id)
             SELECT targets.recollection_id, user_roles.user_id
             FROM recollection_target_roles targets
             JOIN user_roles ON user_roles.role_id = targets.role_id
             JOIN users ON users.id = user_roles.user_id AND users.status = "active"
             WHERE targets.recollection_id = :activity', ['activity' => $recollectionId]);
    }
    private function schedule(array $data): array
    {
        $date = trim((string) ($data['date'] ?? $data['start_date'] ?? ''));
        $endDate = trim((string) ($data['end_date'] ?? '')) ?: $date;
        foreach (['start' => $date, 'end' => $endDate] as $label => $value) {
            $parsed = date_create_immutable_from_format('!Y-m-d', $value);
            if (!$parsed || $parsed->format('Y-m-d') !== $value) {
                throw new DomainException('Select a valid activity ' . $label . ' date.');
            }
        }
        if ($endDate < $date) {
            throw new DomainException('The end date must be on or after the start date.');
        }
        $startTime = normalize_time($data['start_time'] ?? '');
        $endTime = normalize_time($data['end_time'] ?? '');
        if ($endDate . ' ' . $endTime <= $date . ' ' . $startTime) {
            throw new DomainException('The activity must end after its start date and time.');
        }
        return ['date' => $date, 'end_date' => $endDate, 'start_time' => $startTime, 'end_time' => $endTime];
    }
    private function assertOpen(int $recollectionId): void
    {
        $statement_sql = 'SELECT status FROM recollections WHERE id = :id';
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $recollectionId]);
        if (mysqli_fetch_column($statement, 0) !== 'open') {
            throw new DomainException('Open activity attendance before recording scans.');
        }
    }
}
