<?php

declare (strict_types=1);
/** Open the request's native connection on its first database operation. */
function database_open(&$database): mysqli
{
    if ($database instanceof mysqli) {
        return $database;
    }
    $config = require __DIR__ . '/connection.php';
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $connection = mysqli_init();
    mysqli_options($connection, MYSQLI_OPT_INT_AND_FLOAT_NATIVE, true);
    mysqli_real_connect($connection, $config['host'], $config['username'], $config['password'], $config['database'], (int) $config['port']);
    mysqli_set_charset($connection, $config['charset']);
    $zone = new DateTimeZone((require __DIR__ . '/app.php')['timezone']);
    $offset = (new DateTimeImmutable('now', $zone))->format('P');
    mysqli_execute_query($connection, 'SET SESSION time_zone = ?', [$offset]);
    $database = $connection;
    try {
        require_once __DIR__ . '/../classes/class.audit.php';
        (new Audit($database))->configure($database);
    } catch (Throwable $error) {
        mysqli_close($connection);
        $database = null;
        throw $error;
    }
    return $database;
}
/** Bind named or positional values to a native MySQLi prepared query.
 * SQL literals, identifiers and comments are copied without interpreting colons.
 * This helper returns native results; transaction and fetch operations stay explicit.
 */
function database_query(mysqli $database, string $sql, array $parameters = []): mysqli_result|bool
{
    if (array_is_list($parameters)) {
        return mysqli_execute_query($database, $sql, $parameters);
    }
    $values = [];
    $query = preg_replace_callback('~\'(?:\'\'|\\\\.|[^\'\\\\])*\'|"(?:""|\\\\.|[^"\\\\])*"|`(?:``|[^`])*`|/\*.*?\*/|--[^\r\n]*|\#[^\r\n]*|(?<!:):([A-Za-z_][A-Za-z0-9_]*)~s', function (array $match) use ($parameters, &$values): string {
        if (!isset($match[1]) || $match[1] === '') {
            return $match[0];
        }
        $key = array_key_exists($match[1], $parameters) ? $match[1] : ':' . $match[1];
        if (!array_key_exists($key, $parameters)) {
            throw new LogicException('A prepared query parameter is missing.');
        }
        $values[] = $parameters[$key];
        return '?';
    }, $sql);
    if ($query === null) {
        throw new LogicException('The prepared query could not be parsed.');
    }
    return mysqli_execute_query($database, $query, $values ?: array_values($parameters));
}
