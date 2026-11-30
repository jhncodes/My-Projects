<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.academic-management.php';
require_once __DIR__ . '/class.user.php';
require_once __DIR__ . '/class.room.php';
require_once __DIR__ . '/class.event.php';
require_once __DIR__ . '/class.recollection.php';
require_once __DIR__ . '/class.upload.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.deletion-conflict.php';
require_once __DIR__ . '/class.audit.php';
require_once __DIR__ . '/class.seat-plan.php';
const BULK_DELETION_LIMIT = 100;
/** Each selected record uses its existing deletion rules. Blocked records are never retried. */
final class BulkDeletion
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function ids(mixed $input): array
    {
        if (is_string($input)) {
            $input = explode(',', $input);
        }
        if (!is_array($input) || !$input || count($input) > BULK_DELETION_LIMIT) {
            throw new DomainException('Select between 1 and 100 records.');
        }
        $ids = [];
        foreach ($input as $value) {
            if (!is_scalar($value) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value)) {
                throw new DomainException('One of the selected record IDs is invalid.');
            }
            $ids[] = (int) $value;
        }
        return array_values(array_unique($ids));
    }
    public function inspect(string $type, array $ids, int $actorId): array
    {
        $this->authorize($type);
        $items = [];
        foreach ($this->ids($ids) as $id) {
            $items[] = $this->item($type, $id, $actorId);
        }
        return $this->summary($type, $items);
    }
    public function delete(string $type, array $ids, int $actorId): array
    {
        $this->authorize($type);
        $ids = $this->ids($ids);
        $deleted = [];
        $remaining = [];
        $pdo = database_open($this->database);
        $table = match ($type) {
            'department' => 'departments',
            'program' => 'programs',
            'section' => 'sections',
            'course' => 'courses',
            'offering' => 'class_offerings',
            'user' => 'users',
            'room' => 'rooms',
            'device' => 'devices',
            'event' => 'events',
            'recollection' => 'recollections',
            'role' => 'roles',
            'preset' => 'seat_plan_presets',
        };
        foreach ($ids as $id) {
            $item = null;
            try {
                transaction_begin($pdo);
                // Lock the parent before inspecting dependencies. FK-backed concurrent inserts
                // wait here, including references whose existing FK uses ON DELETE CASCADE.
                $columns = $type === 'user' ? 'id,profile_image_path' : ($type === 'event' ? 'id,banner_image_path' : 'id');
                $lock_sql = 'SELECT ' . $columns . ' FROM ' . $table . ' WHERE id=:id FOR UPDATE';
                $lock = database_query($pdo, $lock_sql, ['id' => $id]);
                $record = mysqli_fetch_assoc($lock) ?? false;
                $item = $this->item($type, $id, $actorId);
                if ($item['blocked']) {
                    transaction_rollback($pdo);
                    $remaining[] = $item;
                    continue;
                }
                $result = match ($type) {
                    'department', 'program', 'section', 'course', 'offering' => (new AcademicManagement($this->database))->delete($type, $id, $actorId),
                    'user' => (new User($this->database))->delete($id, $actorId, false),
                    'room' => (new Room($this->database))->deleteRoom($id, $actorId),
                    'device' => (new Room($this->database))->deleteDevice($id, $actorId),
                    'event' => (new Event($this->database))->delete($id, $actorId, false),
                    'recollection' => (new Recollection($this->database))->delete($id, $actorId),
                    'role' => $this->deleteRole($id, $actorId),
                    'preset' => $this->deletePreset($id, $actorId),
                };
                transaction_commit($pdo);
                $deleted[] = $result;
                // Remove files only after the deletion and its audit entry commit.
                (new Upload($this->database))->removeManaged($record['profile_image_path'] ?? $record['banner_image_path'] ?? null);
            } catch (DeletionConflictException $exception) {
                if (transaction_active($pdo)) {
                    transaction_rollback($pdo);
                }
                $remaining[] = ['blocked' => true, 'restriction' => null] + $exception->payload();
            } catch (DomainException $exception) {
                if (transaction_active($pdo)) {
                    transaction_rollback($pdo);
                }
                $item ??= $this->item($type, $id, $actorId);
                $item['blocked'] = true;
                $item['restriction'] = $exception->getMessage();
                $remaining[] = $item;
            } catch (Throwable $exception) {
                if (transaction_active($pdo)) {
                    transaction_rollback($pdo);
                }
                error_log('Bulk deletion failed for ' . $type . ' #' . $id . ': ' . $exception->getMessage());
                // A concurrent dependency may have appeared since the initial check.
                $item = $this->item($type, $id, $actorId);
                if (!$item['blocked']) {
                    $item['blocked'] = true;
                    $item['restriction'] = 'This record could not be deleted. Refresh before trying again.';
                }
                $remaining[] = $item;
            }
        }
        $payload = $this->summary($type, $remaining);
        $payload['deleted'] = $deleted;
        $payload['ok'] = !$remaining;
        $payload['code'] = $remaining ? 'deletion_conflict' : 'deleted';
        $payload['message'] = count($deleted) . ' record' . (count($deleted) === 1 ? '' : 's') . ' deleted. ' . count($remaining) . ' retained.';
        return $payload;
    }
    private function authorize(string $type): void
    {
        if (!auth_can($this->database, (new DeletionConflict($this->database))->permissionFor($type))) {
            throw new DomainException('You do not have permission to delete these records.');
        }
    }
    private function item(string $type, int $id, int $actorId): array
    {
        try {
            // Scope checks run before identity or dependency queries, especially personal presets.
            $restriction = (new DeletionConflict($this->database))->restriction($type, $id, $actorId);
            $conflict = (new DeletionConflict($this->database))->inspect($type, $id);
            return ['blocked' => $restriction !== null || $conflict['total'] > 0, 'restriction' => $restriction] + $conflict;
        } catch (DomainException $exception) {
            return ['blocked' => true, 'restriction' => $exception->getMessage(), 'target' => ['type' => $type, 'id' => $id, 'label' => 'Selected record #' . $id], 'groups' => [], 'total' => 0];
        }
    }
    private function summary(string $type, array $items): array
    {
        $blocked = array_values(array_filter($items, static fn($item) => $item['blocked']));
        $groups = [];
        foreach ($blocked as $item) {
            foreach ($item['groups'] as $group) {
                $group['refresh_url'] = $item['refresh_url'];
                $group['source_key'] = $group['key'];
                $group['target_id'] = $item['target']['id'];
                $group['key'] = $type . '_' . $item['target']['id'] . '_' . $group['key'];
                $group['label'] = $item['target']['label'] . ' — ' . $group['label'];
                $groups[] = $group;
            }
        }
        return ['ok' => true, 'code' => 'deletion_conflict', 'bulk' => true, 'target' => ['type' => $type, 'label' => count($items) . ' selected records'], 'targets' => $items, 'blocked_count' => count($blocked), 'ready_count' => count($items) - count($blocked), 'message' => count($blocked) . ' records are blocked. Resolve the linked records below, or deactivate/cancel records whose history must be preserved.', 'total' => array_sum(array_column($blocked, 'total')), 'groups' => $groups, 'refresh_url' => $items ? url('/api/bulk-delete.php?' . http_build_query(['type' => $type, 'ids' => implode(',', array_column(array_column($items, 'target'), 'id'))])) : null];
    }
    public function deleteRole(int $id, int $actorId): array
    {
        $restriction = (new DeletionConflict($this->database))->restriction('role', $id, $actorId);
        if ($restriction !== null) {
            throw new DomainException($restriction);
        }
        $conflict = (new DeletionConflict($this->database))->inspect('role', $id);
        (new DeletionConflict($this->database))->assertClear('role', $id);
        try {
            database_query(database_open($this->database), 'DELETE FROM roles WHERE id=:id', ['id' => $id]);
        } catch (mysqli_sql_exception $exception) {
            if ((int) ($exception->getCode() ?? 0) === 1451) {
                (new DeletionConflict($this->database))->assertClear('role', $id);
            }
            throw $exception;
        }
        (new Audit($this->database))->log($actorId, 'delete_role', 'role', $id, $conflict['target']['label']);
        return ['id' => $id, 'label' => $conflict['target']['label']];
    }
    private function deletePreset(int $id, int $actorId): array
    {
        $preset = (new SeatPlan($this->database))->preset($id, $actorId);
        (new SeatPlan($this->database))->deletePreset($id, $actorId);
        return ['id' => $id, 'label' => $preset['preset']['name']];
    }
}
