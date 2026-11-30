<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/class.deletion-conflict.php';
const SEAT_PLAN_CELL_TYPES = ['student_seat', 'teacher_table', 'label'];
final class SeatPlan
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function subjects(int $actorId): array
    {
        $hasGlobalAccess = auth_can($this->database, 'manage_seat_plans') && (auth_uses_admin_area($this->database) || auth_has_role($this->database, 'Administrator') || auth_can($this->database, 'manage_rooms') || auth_can($this->database, 'manage_academic_structure'));
        $joinType = $hasGlobalAccess ? 'LEFT JOIN' : 'JOIN';
        $whereSql = $hasGlobalAccess ? 'class_offerings.status = "active"' : 'teacher_assignments.teacher_id = :actor AND class_offerings.status = "active"';
        $params = $hasGlobalAccess ? [] : ['actor' => $actorId];
        $statement_sql = "SELECT class_offerings.id, courses.course_code, courses.title course_title,\r\n                    programs.code program_code, sections.name section_name,\r\n                    rooms.id room_id, rooms.room_code, rooms.room_name,\r\n                    room_seat_plans.id seat_plan_id, room_seat_plans.name seat_plan_name,\r\n                    COUNT(DISTINCT CONCAT(room_seat_plan_cells.grid_row, ':', room_seat_plan_cells.grid_column)) seat_count,\r\n                    GROUP_CONCAT(DISTINCT CONCAT(class_schedules.day_of_week, ' ',\r\n                        TIME_FORMAT(class_schedules.start_time, '%h:%i %p'), '-',\r\n                        TIME_FORMAT(class_schedules.end_time, '%h:%i %p'))\r\n                        ORDER BY FIELD(class_schedules.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), class_schedules.start_time\r\n                        SEPARATOR '|~|') schedule_summary\r\n             FROM class_offerings\r\n             {$joinType} teacher_assignments ON teacher_assignments.class_offering_id = class_offerings.id\r\n             JOIN courses ON courses.id = class_offerings.course_id\r\n             JOIN sections ON sections.id = class_offerings.section_id\r\n             JOIN programs ON programs.id = sections.program_id\r\n             LEFT JOIN class_schedules ON class_schedules.class_offering_id = class_offerings.id\r\n             LEFT JOIN rooms ON rooms.id = COALESCE(class_offerings.room_id,\r\n                (SELECT selected_schedule.room_id FROM class_schedules selected_schedule\r\n                 WHERE selected_schedule.class_offering_id = class_offerings.id AND selected_schedule.room_id IS NOT NULL\r\n                 ORDER BY selected_schedule.id LIMIT 1))\r\n             LEFT JOIN room_seat_plans ON room_seat_plans.room_id = rooms.id\r\n             LEFT JOIN room_seat_plan_cells ON room_seat_plan_cells.seat_plan_id = room_seat_plans.id\r\n             WHERE {$whereSql}\r\n             GROUP BY class_offerings.id, courses.course_code, courses.title, programs.code, sections.name,\r\n                      rooms.id, rooms.room_code, rooms.room_name, room_seat_plans.id, room_seat_plans.name\r\n             ORDER BY courses.course_code, sections.name";
        $statement = database_query(database_open($this->database), $statement_sql, $params);
        return array_map(static function (array $row): array {
            $row['id'] = (int) $row['id'];
            $row['room_id'] = $row['room_id'] === null ? null : (int) $row['room_id'];
            $row['seat_plan_id'] = $row['seat_plan_id'] === null ? null : (int) $row['seat_plan_id'];
            $row['seat_count'] = (int) $row['seat_count'];
            $row['schedules'] = $row['schedule_summary'] ? explode('|~|', $row['schedule_summary']) : [];
            unset($row['schedule_summary']);
            return $row;
        }, mysqli_fetch_all($statement, MYSQLI_ASSOC));
    }
    public function bootstrap(int $actorId): array
    {
        $pdo = database_open($this->database);
        $rooms = auth_can($this->database, 'manage_rooms') ? mysqli_fetch_all(mysqli_query($pdo, 'SELECT id, room_code, room_name, building, floor FROM rooms WHERE status = "active" ORDER BY room_code'), MYSQLI_ASSOC) : $this->teacherRooms($actorId);
        $presetStatement_sql = 'SELECT presets.id, presets.name, presets.row_count, presets.column_count, presets.visibility,
                    presets.created_by, CONCAT(users.first_name, " ", users.last_name) creator_name,
                    COUNT(cells.preset_id) cell_count
             FROM seat_plan_presets presets
             JOIN users ON users.id = presets.created_by
             LEFT JOIN seat_plan_preset_cells cells ON cells.preset_id = presets.id
             WHERE presets.visibility = "campus" OR presets.created_by = :actor
             GROUP BY presets.id ORDER BY presets.visibility, presets.name';
        $presetStatement = database_query($pdo, $presetStatement_sql, ['actor' => $actorId]);
        return ['rooms' => array_map([$this, 'roomSummary'], $rooms), 'presets' => mysqli_fetch_all($presetStatement, MYSQLI_ASSOC), 'can_create_campus_presets' => auth_can($this->database, 'manage_rooms'), 'actor_id' => $actorId];
    }
    public function roomPlan(int $roomId, int $actorId): array
    {
        $room = $this->accessibleRoom($roomId, $actorId);
        $pdo = database_open($this->database);
        $statement_sql = 'SELECT plans.id, plans.room_id, plans.name, plans.row_count, plans.column_count,
                    plans.based_on_preset_id, plans.updated_at,
                    CONCAT(users.first_name, " ", users.last_name) updated_by_name
             FROM room_seat_plans plans
             JOIN users ON users.id = plans.updated_by
             WHERE plans.room_id = :room LIMIT 1';
        $statement = database_query($pdo, $statement_sql, ['room' => $roomId]);
        $plan = mysqli_fetch_assoc($statement) ?? false;
        $cells = [];
        if ($plan) {
            $cellStatement_sql = 'SELECT grid_row, grid_column, cell_type, label, assigned_student_id, occupied_at
                 FROM room_seat_plan_cells WHERE seat_plan_id = :plan ORDER BY grid_row, grid_column';
            $cellStatement = database_query($pdo, $cellStatement_sql, ['plan' => $plan['id']]);
            $cells = mysqli_fetch_all($cellStatement, MYSQLI_ASSOC);
        }
        return ['room' => $this->roomSummary($room), 'plan' => $plan ?: ['id' => null, 'room_id' => $roomId, 'name' => $room['room_code'] . ' Seat Plan', 'row_count' => 10, 'column_count' => 10, 'based_on_preset_id' => null, 'updated_at' => null, 'updated_by_name' => null], 'cells' => $cells];
    }
    public function preset(int $presetId, int $actorId): array
    {
        $pdo = database_open($this->database);
        $statement_sql = 'SELECT presets.id, presets.name, presets.row_count, presets.column_count, presets.visibility,
                    presets.created_by, CONCAT(users.first_name, " ", users.last_name) creator_name
             FROM seat_plan_presets presets JOIN users ON users.id = presets.created_by
             WHERE presets.id = :id AND (presets.visibility = "campus" OR presets.created_by = :actor) LIMIT 1';
        $statement = database_query($pdo, $statement_sql, ['id' => $presetId, 'actor' => $actorId]);
        $preset = mysqli_fetch_assoc($statement) ?? false;
        if (!$preset) {
            throw new DomainException('That seat-plan preset is not available to you.');
        }
        $cells_sql = 'SELECT grid_row, grid_column, cell_type, label
             FROM seat_plan_preset_cells WHERE preset_id = :id ORDER BY grid_row, grid_column';
        $cells = database_query($pdo, $cells_sql, ['id' => $presetId]);
        return ['preset' => $preset, 'cells' => mysqli_fetch_all($cells, MYSQLI_ASSOC)];
    }
    public function saveRoomPlan(array $data, int $actorId): array
    {
        $this->assertLayoutManager();
        $roomId = (int) ($data['room_id'] ?? 0);
        $room = $this->accessibleRoom($roomId, $actorId);
        [$rows, $columns] = $this->dimensions($data);
        $name = $this->name($data['name'] ?? '', $room['room_code'] . ' Seat Plan');
        $cells = $this->cells($data['cells'] ?? '[]', $rows, $columns);
        $presetId = max(0, (int) ($data['based_on_preset_id'] ?? 0));
        if ($presetId > 0) {
            $this->preset($presetId, $actorId);
        }
        $pdo = database_open($this->database);
        $ownsTransaction = !transaction_active($pdo);
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            $existing_sql = 'SELECT id FROM room_seat_plans WHERE room_id = :room FOR UPDATE';
            $existing = database_query($pdo, $existing_sql, ['room' => $roomId]);
            $planId = (int) mysqli_fetch_column($existing, 0);
            if ($planId > 0) {
                database_query($pdo, 'UPDATE room_seat_plans SET name = :name, row_count = :rows, column_count = :columns,
                        based_on_preset_id = :preset, updated_by = :actor WHERE id = :id', ['name' => $name, 'rows' => $rows, 'columns' => $columns, 'preset' => $presetId ?: null, 'actor' => $actorId, 'id' => $planId]);
            } else {
                database_query($pdo, 'INSERT INTO room_seat_plans (room_id, name, row_count, column_count, based_on_preset_id, updated_by)
                     VALUES (:room, :name, :rows, :columns, :preset, :actor)', ['room' => $roomId, 'name' => $name, 'rows' => $rows, 'columns' => $columns, 'preset' => $presetId ?: null, 'actor' => $actorId]);
                $planId = (int) mysqli_insert_id($pdo);
            }
            database_query($pdo, 'DELETE FROM room_seat_plan_cells WHERE seat_plan_id = :plan', ['plan' => $planId]);
            $this->insertCells($pdo, 'room_seat_plan_cells', 'seat_plan_id', $planId, $cells);
            (new Audit($this->database))->log($actorId, 'save_room_seat_plan', 'room_seat_plan', $planId, $name);
            if ($ownsTransaction) {
                transaction_commit($pdo);
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $exception;
        }
        return $this->roomPlan($roomId, $actorId);
    }
    public function savePreset(array $data, int $actorId): array
    {
        $this->assertLayoutManager();
        [$rows, $columns] = $this->dimensions($data);
        $name = $this->name($data['name'] ?? '', 'Untitled Seat Plan');
        $cells = $this->cells($data['cells'] ?? '[]', $rows, $columns);
        $visibility = ($data['visibility'] ?? '') === 'campus' && auth_can($this->database, 'manage_rooms') ? 'campus' : 'personal';
        $pdo = database_open($this->database);
        $duplicate_sql = 'SELECT 1 FROM seat_plan_presets WHERE created_by = :actor AND name = :name';
        $duplicate = database_query($pdo, $duplicate_sql, ['actor' => $actorId, 'name' => $name]);
        if (mysqli_fetch_column($duplicate, 0)) {
            throw new DomainException('You already have a preset with that name.');
        }
        $ownsTransaction = !transaction_active($pdo);
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            database_query($pdo, 'INSERT INTO seat_plan_presets (name, row_count, column_count, visibility, created_by)
                 VALUES (:name, :rows, :columns, :visibility, :actor)', ['name' => $name, 'rows' => $rows, 'columns' => $columns, 'visibility' => $visibility, 'actor' => $actorId]);
            $presetId = (int) mysqli_insert_id($pdo);
            $this->insertCells($pdo, 'seat_plan_preset_cells', 'preset_id', $presetId, $cells);
            (new Audit($this->database))->log($actorId, 'create_seat_plan_preset', 'seat_plan_preset', $presetId, $name);
            if ($ownsTransaction) {
                transaction_commit($pdo);
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $exception;
        }
        return $this->preset($presetId, $actorId);
    }
    public function updatePreset(array $data, int $actorId): array
    {
        $this->assertLayoutManager();
        $presetId = (int) ($data['preset_id'] ?? 0);
        $preset = $this->manageablePreset($presetId, $actorId);
        $name = $this->name($data['name'] ?? '', $preset['name']);
        $visibility = ($data['visibility'] ?? '') === 'campus' && auth_can($this->database, 'manage_rooms') ? 'campus' : 'personal';
        try {
            database_query(database_open($this->database), 'UPDATE seat_plan_presets SET name = :name, visibility = :visibility WHERE id = :id', ['name' => $name, 'visibility' => $visibility, 'id' => $presetId]);
        } catch (mysqli_sql_exception $exception) {
            if ((int) ($exception->getCode() ?? 0) === 1062) {
                throw new DomainException('You already have a preset with that name.');
            }
            throw $exception;
        }
        (new Audit($this->database))->log($actorId, 'update_seat_plan_preset', 'seat_plan_preset', $presetId, $name);
        return $this->preset($presetId, $actorId);
    }
    public function deletePreset(int $presetId, int $actorId): void
    {
        $this->assertLayoutManager();
        $preset = $this->manageablePreset($presetId, $actorId);
        (new DeletionConflict($this->database))->assertClear('preset', $presetId);
        database_query(database_open($this->database), 'DELETE FROM seat_plan_presets WHERE id = :id', ['id' => $presetId]);
        (new Audit($this->database))->log($actorId, 'delete_seat_plan_preset', 'seat_plan_preset', $presetId, $preset['name']);
    }
    private function manageablePreset(int $presetId, int $actorId): array
    {
        if ($presetId < 1) {
            throw new DomainException('Select a preset first.');
        }
        $statement_sql = 'SELECT * FROM seat_plan_presets WHERE id = :id
             AND (created_by = :actor OR (visibility = "campus" AND :can_manage_campus = 1)) LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $presetId, 'actor' => $actorId, 'can_manage_campus' => auth_can($this->database, 'manage_rooms') ? 1 : 0]);
        $preset = mysqli_fetch_assoc($statement) ?? false;
        if (!$preset) {
            throw new DomainException('You can manage only your own presets or campus presets.');
        }
        return $preset;
    }
    private function teacherRooms(int $actorId): array
    {
        if (auth_can($this->database, 'manage_seat_plans')) {
            return mysqli_fetch_all(mysqli_query(database_open($this->database), 'SELECT DISTINCT id, room_code, room_name, building, floor FROM rooms WHERE status = "active" ORDER BY room_code'), MYSQLI_ASSOC);
        }
        $statement = mysqli_query(database_open($this->database), 'SELECT DISTINCT rooms.id, rooms.room_code, rooms.room_name, rooms.building, rooms.floor
             FROM rooms
             JOIN class_offerings ON class_offerings.status = "active"
             JOIN teacher_assignments ON teacher_assignments.class_offering_id = class_offerings.id
             LEFT JOIN class_schedules ON class_schedules.class_offering_id = class_offerings.id
             WHERE rooms.status = "active" AND teacher_assignments.teacher_id = ' . max(1, $actorId) . '
               AND (class_offerings.room_id = rooms.id OR class_schedules.room_id = rooms.id)
             ORDER BY rooms.room_code');
        return mysqli_fetch_all($statement, MYSQLI_ASSOC);
    }
    private function assertLayoutManager(): void
    {
        if (!auth_can($this->database, 'manage_seat_plans')) {
            throw new DomainException('Prepared layouts and presets can be edited only by a seat-plan manager.');
        }
    }
    private function accessibleRoom(int $roomId, int $actorId): array
    {
        if ($roomId < 1) {
            throw new DomainException('Select a room first.');
        }
        $pdo = database_open($this->database);
        if (auth_can($this->database, 'manage_seat_plans')) {
            $statement_sql = 'SELECT id, room_code, room_name, building, floor FROM rooms WHERE id = :id AND status = "active"';
            $statement = database_query($pdo, $statement_sql, ['id' => $roomId]);
        } else {
            $statement_sql = 'SELECT DISTINCT rooms.id, rooms.room_code, rooms.room_name, rooms.building, rooms.floor
                 FROM rooms JOIN class_offerings ON class_offerings.status = "active"
                 JOIN teacher_assignments ON teacher_assignments.class_offering_id = class_offerings.id
                 LEFT JOIN class_schedules ON class_schedules.class_offering_id = class_offerings.id
                 WHERE rooms.id = :room AND rooms.status = "active" AND teacher_assignments.teacher_id = :actor
                   AND (class_offerings.room_id = rooms.id OR class_schedules.room_id = rooms.id) LIMIT 1';
            $statement = database_query($pdo, $statement_sql, ['room' => $roomId, 'actor' => $actorId]);
        }
        $room = mysqli_fetch_assoc($statement) ?? false;
        if (!$room) {
            throw new DomainException('You can manage seat plans only for rooms assigned to your classes.');
        }
        return $room;
    }
    private function roomSummary(array $room): array
    {
        $location = trim(implode(' ', array_filter([$room['building'] ?? '', $room['floor'] ?? ''])));
        return ['id' => (int) $room['id'], 'code' => $room['room_code'], 'name' => $room['room_name'], 'location' => $location, 'label' => $room['room_code'] . ' — ' . $room['room_name']];
    }
    private function dimensions(array $data): array
    {
        $rows = (int) ($data['row_count'] ?? 10);
        $columns = (int) ($data['column_count'] ?? 10);
        if ($rows < 1 || $rows > 20 || $columns < 1 || $columns > 20) {
            throw new DomainException('Seat plans can contain between 1 and 20 rows and columns.');
        }
        return [$rows, $columns];
    }
    private function name(mixed $value, string $fallback): string
    {
        $name = normalize_title_case($value) ?: $fallback;
        if (mb_strlen($name) > 120) {
            throw new DomainException('Seat-plan names can contain up to 120 characters.');
        }
        return $name;
    }
    private function cells(mixed $json, int $rows, int $columns): array
    {
        try {
            $decoded = is_array($json) ? $json : json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new DomainException('The seat layout could not be read.');
        }
        if (!is_array($decoded)) {
            throw new DomainException('The seat layout could not be read.');
        }
        $cells = [];
        $defaults = ['student_seat' => 'Student Seat', 'teacher_table' => 'Teacher Table', 'label' => 'Label'];
        foreach ($decoded as $cell) {
            if (!is_array($cell)) {
                continue;
            }
            $row = (int) ($cell['row'] ?? $cell['row_number'] ?? 0);
            $column = (int) ($cell['column'] ?? $cell['column_number'] ?? 0);
            $type = (string) ($cell['type'] ?? $cell['cell_type'] ?? '');
            if ($row < 1 || $row > $rows || $column < 1 || $column > $columns || !in_array($type, SEAT_PLAN_CELL_TYPES, true)) {
                continue;
            }
            $label = normalize_title_case($cell['label'] ?? '') ?: $defaults[$type];
            if (mb_strlen($label) > 80) {
                $label = mb_substr($label, 0, 80);
            }
            $cells[$row . ':' . $column] = ['row' => $row, 'column' => $column, 'type' => $type, 'label' => $label];
        }
        return array_values($cells);
    }
    private function insertCells(mysqli $pdo, string $table, string $parentColumn, int $parentId, array $cells): void
    {
        $statement_sql = "INSERT INTO {$table} ({$parentColumn}, grid_row, grid_column, cell_type, label)\r\n             VALUES (:parent, :row, :column, :type, :label)";
        foreach ($cells as $cell) {
            $statement = database_query($pdo, $statement_sql, ['parent' => $parentId, 'row' => $cell['row'], 'column' => $cell['column'], 'type' => $cell['type'], 'label' => $cell['label']]);
        }
    }
}
