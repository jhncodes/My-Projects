<?php

declare (strict_types=1);
// Native MySQLi has no inTransaction method. Track only explicit transaction
// ownership on each connection; never retain connections in this weak map.
$GLOBALS['database_transactions'] ??= new WeakMap();
function transaction_active(mysqli $database): bool
{
    return $GLOBALS['database_transactions'][$database] ?? false;
}
function transaction_begin(mysqli $database): bool
{
    if (transaction_active($database)) {
        throw new LogicException('A transaction is already active on this connection.');
    }
    $ok = mysqli_begin_transaction($database);
    if ($ok) {
        $GLOBALS['database_transactions'][$database] = true;
    }
    return $ok;
}
function transaction_commit(mysqli $database): bool
{
    if (!transaction_active($database)) {
        throw new LogicException('No transaction is active on this connection.');
    }
    $ok = mysqli_commit($database);
    if ($ok) {
        unset($GLOBALS['database_transactions'][$database]);
    }
    return $ok;
}
function transaction_rollback(mysqli $database): bool
{
    if (!transaction_active($database)) {
        throw new LogicException('No transaction is active on this connection.');
    }
    $ok = mysqli_rollback($database);
    if ($ok) {
        unset($GLOBALS['database_transactions'][$database]);
    }
    return $ok;
}
