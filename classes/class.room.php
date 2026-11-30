<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/class.deletion-conflict.php';
final class Room
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function createDevice(array $data, int $actorId): array
    {
        $deviceCode = strtoupper(trim((string) ($data['device_code'] ?? '')));
        $name = normalize_title_case($data['name'] ?? '');
        $roomId = (int) ($data['room_id'] ?? 0) ?: null;
        if ($deviceCode === '' || $name === '') {
            throw new DomainException('Enter a device code and name.');
        }
        $this->assertLength('Device code', $deviceCode, 60);
        $this->assertLength('Device name', $name, 120);
        if ($roomId !== null) {
            $room_sql = 'SELECT 1 FROM rooms WHERE id = :id AND status = "active"';
            $room = database_query(database_open($this->database), $room_sql, ['id' => $roomId]);
            if (!mysqli_fetch_column($room, 0)) {
                throw new DomainException('Select an active room.');
            }
        }
        $this->assertDeviceAssignmentAvailable($deviceCode, $roomId);
        $key = bin2hex(random_bytes(32));
        try {
            $pdo = database_open($this->database);
            database_query($pdo, 'INSERT INTO devices (device_code, name, room_id, api_key_hash, status) VALUES (:code, :name, :room, :hash, "active")', ['code' => $deviceCode, 'name' => $name, 'room' => $roomId, 'hash' => password_hash($key, PASSWORD_DEFAULT)]);
            $id = (int) mysqli_insert_id($pdo);
        } catch (mysqli_sql_exception $exception) {
            if ((int) ($exception->getCode() ?? 0) === 1062) {
                throw new DomainException('That device code was assigned by another request. Refresh the page and enter a unique code.');
            }
            throw $exception;
        }
        (new Audit($this->database))->log($actorId, 'create_device', 'device', $id, $deviceCode);
        return ['device' => $this->findDevice($id), 'api_key' => $key];
    }
    public function findRoom(int $roomId): ?array
    {
        $statement_sql = 'SELECT rooms.id, rooms.room_code, rooms.room_name, rooms.building, rooms.floor, rooms.status,
                    (SELECT GROUP_CONCAT(room_devices.device_code ORDER BY room_devices.device_code SEPARATOR ", ") FROM devices room_devices WHERE room_devices.room_id = rooms.id) device_code,
                    plans.id seat_plan_id, plans.name seat_plan_name,
                    plans.row_count seat_plan_rows, plans.column_count seat_plan_columns, plans.updated_at seat_plan_updated_at,
                    (SELECT COUNT(*) FROM room_seat_plan_cells WHERE room_seat_plan_cells.seat_plan_id = plans.id) seat_plan_cell_count
             FROM rooms
             LEFT JOIN room_seat_plans plans ON plans.room_id = rooms.id
             WHERE rooms.id = :id LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $roomId]);
        return mysqli_fetch_assoc($statement) ?? false ?: null;
    }
    public function updateRoom(array $data, int $actorId): array
    {
        $roomId = (int) ($data['room_id'] ?? 0);
        $roomCode = strtoupper(trim((string) ($data['room_code'] ?? '')));
        $roomName = normalize_title_case($data['room_name'] ?? '');
        $building = normalize_title_case($data['building'] ?? '');
        $floor = normalize_title_case($data['floor'] ?? '');
        if ($roomId < 1 || $roomCode === '' || $roomName === '') {
            throw new DomainException('Enter a room code and room name.');
        }
        $this->assertLength('Room code', $roomCode, 40);
        $this->assertLength('Room name', $roomName, 120);
        $this->assertLength('Building', $building, 120);
        $this->assertLength('Floor', $floor, 30);
        $pdo = database_open($this->database);
        if (!$this->findRoom($roomId)) {
            throw new DomainException('The selected room could not be found.');
        }
        try {
            database_query($pdo, 'UPDATE rooms SET room_code = :code, room_name = :name, building = :building, floor = :floor
                 WHERE id = :id', ['code' => $roomCode, 'name' => $roomName, 'building' => $building !== '' ? $building : null, 'floor' => $floor !== '' ? $floor : null, 'id' => $roomId]);
        } catch (mysqli_sql_exception $exception) {
            if ((int) ($exception->getCode() ?? 0) === 1062) {
                throw new DomainException('That room code is already in use.');
            }
            throw $exception;
        }
        (new Audit($this->database))->log($actorId, 'update_room', 'room', $roomId, $roomCode);
        return $this->findRoom($roomId) ?? throw new DomainException('Unable to reload the updated room.');
    }
    public function toggleRoom(int $roomId, int $actorId): array
    {
        if ($roomId < 1 || !$this->findRoom($roomId)) {
            throw new DomainException('The selected room could not be found.');
        }
        database_query(database_open($this->database), 'UPDATE rooms SET status = IF(status = "active", "inactive", "active") WHERE id = :id', ['id' => $roomId]);
        $room = $this->findRoom($roomId) ?? throw new DomainException('Unable to reload the updated room.');
        (new Audit($this->database))->log($actorId, 'toggle_room', 'room', $roomId, (string) $room['status']);
        return $room;
    }
    public function deleteRoom(int $roomId, int $actorId): array
    {
        $room = $this->findRoom($roomId);
        if (!$room) {
            throw new DomainException('The selected room could not be found.');
        }
        $pdo = database_open($this->database);
        (new DeletionConflict($this->database))->assertClear('room', $roomId);
        $seatPlanCount = $this->countReferences('room_seat_plans', 'room_id', $roomId);
        try {
            database_query($pdo, 'DELETE FROM rooms WHERE id = :id', ['id' => $roomId]);
        } catch (mysqli_sql_exception $exception) {
            if ((int) ($exception->getCode() ?? 0) === 1451) {
                (new DeletionConflict($this->database))->assertClear('room', $roomId);
                throw new DomainException('This room gained a linked record while deletion was in progress. Refresh and try again.');
            }
            throw $exception;
        }
        (new Audit($this->database))->log($actorId, 'delete_room', 'room', $roomId, json_encode(['room' => $room['room_code'], 'deleted_seat_plans' => $seatPlanCount], JSON_THROW_ON_ERROR));
        return ['id' => $roomId, 'label' => $room['room_code'] . ' — ' . $room['room_name']];
    }
    public function findDevice(int $deviceId): ?array
    {
        $statement_sql = 'SELECT devices.id, devices.device_code, devices.name, devices.room_id, devices.status,
                    (devices.api_key_hash IS NOT NULL) has_api_key,
                    devices.last_seen_at, rooms.room_code
             FROM devices LEFT JOIN rooms ON rooms.id = devices.room_id
             WHERE devices.id = :id LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $deviceId]);
        return mysqli_fetch_assoc($statement) ?? false ?: null;
    }
    public function updateDevice(array $data, int $actorId): array
    {
        $deviceId = (int) ($data['device_id'] ?? 0);
        $deviceCode = strtoupper(trim((string) ($data['device_code'] ?? '')));
        $name = normalize_title_case($data['name'] ?? '');
        $roomId = (int) ($data['room_id'] ?? 0) ?: null;
        if ($deviceId < 1 || $deviceCode === '' || $name === '') {
            throw new DomainException('Enter a device code and name.');
        }
        $this->assertLength('Device code', $deviceCode, 60);
        $this->assertLength('Device name', $name, 120);
        $pdo = database_open($this->database);
        if (!$this->findDevice($deviceId)) {
            throw new DomainException('The selected scanner could not be found.');
        }
        if ($roomId !== null) {
            $room_sql = 'SELECT 1 FROM rooms WHERE id = :id AND status = "active"';
            $room = database_query($pdo, $room_sql, ['id' => $roomId]);
            if (!mysqli_fetch_column($room, 0)) {
                throw new DomainException('Select an active room.');
            }
        }
        $this->assertDeviceAssignmentAvailable($deviceCode, $roomId, $deviceId);
        try {
            database_query($pdo, 'UPDATE devices SET device_code = :code, name = :name, room_id = :room WHERE id = :id', ['code' => $deviceCode, 'name' => $name, 'room' => $roomId, 'id' => $deviceId]);
        } catch (mysqli_sql_exception $exception) {
            if ((int) ($exception->getCode() ?? 0) === 1062) {
                throw new DomainException('That device code was assigned by another request. Refresh the page and enter a unique code.');
            }
            throw $exception;
        }
        (new Audit($this->database))->log($actorId, 'update_device', 'device', $deviceId, $deviceCode);
        return $this->findDevice($deviceId) ?? throw new DomainException('Unable to reload the updated scanner.');
    }
    public function toggleDevice(int $deviceId, int $actorId): array
    {
        if ($deviceId < 1 || !$this->findDevice($deviceId)) {
            throw new DomainException('The selected scanner could not be found.');
        }
        database_query(database_open($this->database), 'UPDATE devices SET status = IF(status = "active", "inactive", "active") WHERE id = :id', ['id' => $deviceId]);
        $device = $this->findDevice($deviceId) ?? throw new DomainException('Unable to reload the updated scanner.');
        (new Audit($this->database))->log($actorId, 'toggle_device', 'device', $deviceId, (string) $device['status']);
        return $device;
    }
    public function deleteDevice(int $deviceId, int $actorId): array
    {
        $device = $this->findDevice($deviceId);
        if (!$device) {
            throw new DomainException('The selected scanner could not be found.');
        }
        (new DeletionConflict($this->database))->assertClear('device', $deviceId);
        database_query(database_open($this->database), 'DELETE FROM devices WHERE id = :id', ['id' => $deviceId]);
        (new Audit($this->database))->log($actorId, 'delete_device', 'device', $deviceId, (string) $device['device_code']);
        return ['id' => $deviceId, 'label' => $device['device_code'] . ' — ' . $device['name']];
    }
    private function countReferences(string $table, string $column, int $id): int
    {
        $allowed = ['devices.room_id', 'class_offerings.room_id', 'class_schedules.room_id', 'room_seat_plans.room_id'];
        if (!in_array("{$table}.{$column}", $allowed, true)) {
            throw new DomainException('Invalid facility dependency check.');
        }
        $statement_sql = "SELECT COUNT(*) FROM {$table} WHERE {$column} = :id";
        $statement = database_query(database_open($this->database), $statement_sql, ['id' => $id]);
        return (int) mysqli_fetch_column($statement, 0);
    }
    private function assertDeviceAssignmentAvailable(string $deviceCode, ?int $roomId, ?int $exceptDeviceId = null): void
    {
        $pdo = database_open($this->database);
        $codeQuery = 'SELECT device_code, name FROM devices WHERE device_code = :code';
        $codeParameters = ['code' => $deviceCode];
        if ($exceptDeviceId !== null) {
            $codeQuery .= ' AND id <> :except_id';
            $codeParameters['except_id'] = $exceptDeviceId;
        }
        $codeQuery .= ' LIMIT 1';
        $codeStatement_sql = $codeQuery;
        $codeStatement = database_query($pdo, $codeStatement_sql, $codeParameters);
        $existingDevice = mysqli_fetch_assoc($codeStatement) ?? false;
        if ($existingDevice) {
            throw new DomainException("A scanner with device code {$deviceCode} already exists. Edit that scanner or enter a unique device code.");
        }
        // Multiple scanners may serve one room to reduce queues. Device codes remain unique.
    }
    private function assertLength(string $label, string $value, int $maximum): void
    {
        if (mb_strlen($value) > $maximum) {
            throw new DomainException("{$label} cannot exceed {$maximum} characters.");
        }
    }
}
