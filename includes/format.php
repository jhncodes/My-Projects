<?php

declare (strict_types=1);
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function format_time(mixed $value, string $fallback = '—'): string
{
    $time = trim((string) $value);
    if ($time === '') {
        return $fallback;
    }
    try {
        return (new DateTimeImmutable($time))->format('g:i A');
    } catch (Throwable) {
        return $fallback;
    }
}
function format_datetime(mixed $value, string $fallback = '—'): string
{
    $dateTime = trim((string) $value);
    if ($dateTime === '') {
        return $fallback;
    }
    try {
        return (new DateTimeImmutable($dateTime))->format('M j, Y · g:i A');
    } catch (Throwable) {
        return $fallback;
    }
}
