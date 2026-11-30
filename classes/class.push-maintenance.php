<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transactions.php';
final class PushMaintenance
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function acquire(mysqli $pdo, array &$held): void
    {
        foreach (['campus_notification_generate', 'campus_notification_dispatch'] as $name) {
            $query_sql = 'SELECT GET_LOCK(?,5)';
            $query = database_query($pdo, $query_sql, [$name]);
            if (!mysqli_fetch_column($query, 0)) {
                throw new RuntimeException('Notification worker is busy; activation will retry on the next schedule.');
            }
            $held[] = $name;
        }
    }
    public function backup(mysqli $pdo, callable $write): void
    {
        try {
            $write("-- CampusTrack Web Push cutover: private scoped backup\nSET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n");
            transaction_begin($pdo);
            foreach (['notification_settings', 'notifications', 'notification_devices', 'notification_outbox', 'usage_analytics_daily'] as $table) {
                $exists_sql = 'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?';
                $exists = database_query($pdo, $exists_sql, [$table]);
                if (!mysqli_fetch_column($exists, 0)) {
                    continue;
                }
                $create = (mysqli_fetch_row(mysqli_query($pdo, 'SHOW CREATE TABLE `' . $table . '`')) ?? false)[1];
                $write("\nDROP TABLE IF EXISTS `{$table}`;\n{$create};\n");
                $rows = mysqli_query($pdo, 'SELECT * FROM `' . $table . '`');
                while ($row = mysqli_fetch_assoc($rows) ?? false) {
                    $columns = implode(',', array_map(static fn(string $column): string => '`' . str_replace('`', '``', $column) . '`', array_keys($row)));
                    $values = implode(',', array_map(static fn($value): string => $value === null ? 'NULL' : '\'' . mysqli_real_escape_string($pdo, (string) $value) . '\'', array_values($row)));
                    $write("INSERT INTO `{$table}` ({$columns}) VALUES ({$values});\n");
                }
            }
            transaction_commit($pdo);
            $write("\nSET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
        }
    }
    public function release(?mysqli $pdo, array $held): void
    {
        foreach (array_reverse($held) as $name) {
            try {
                $query_sql = 'SELECT RELEASE_LOCK(?)';
                $query = database_query($pdo, $query_sql, [$name]);
            } catch (Throwable) {
            }
        }
    }
}
