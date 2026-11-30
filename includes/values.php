<?php

declare (strict_types=1);
function private_storage_path_allowed(string $path): bool
{
    $resolved = realpath($path);
    $public = realpath(PUBLIC_PATH);
    $private = realpath(BASE_PATH . '/storage/private');
    if ($resolved === false || $public === false) {
        return false;
    }
    if ($private !== false && ($resolved === $private || str_starts_with($resolved, $private . DIRECTORY_SEPARATOR))) {
        return true;
    }
    return $resolved !== $public && !str_starts_with($resolved, $public . DIRECTORY_SEPARATOR);
}
function normalize_label_whitespace(mixed $value): string
{
    return trim((string) preg_replace('/\s+/u', ' ', trim((string) $value)));
}
function normalize_person_name(mixed $value): string
{
    $name = normalize_label_whitespace($value);
    if ($name === '') {
        return '';
    }
    $name = mb_convert_case(mb_strtolower($name, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    $name = (string) preg_replace_callback("/(?<=['’])(\\p{Ll})/u", static fn(array $match): string => mb_strtoupper($match[1], 'UTF-8'), $name);
    $name = (string) preg_replace_callback('/\bMc(\p{Ll})/u', static fn(array $match): string => 'Mc' . mb_strtoupper($match[1], 'UTF-8'), $name);
    $name = (string) preg_replace_callback('/\b(?:Ii|Iii|Iv|Vi{0,3}|Ix|X|Jr|Sr)\.?\b/u', static fn(array $match): string => mb_strtoupper(rtrim($match[0], '.'), 'UTF-8') . (str_ends_with($match[0], '.') ? '.' : ''), $name);
    return $name;
}
function normalize_title_case(mixed $value): string
{
    $label = normalize_label_whitespace($value);
    if ($label === '') {
        return '';
    }
    $label = mb_convert_case(mb_strtolower($label, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    $minorWords = ['a', 'an', 'and', 'as', 'at', 'but', 'by', 'for', 'from', 'in', 'nor', 'of', 'on', 'or', 'the', 'to', 'via', 'with'];
    $words = preg_split('/\s+/u', $label) ?: [];
    $lastIndex = count($words) - 1;
    foreach ($words as $index => &$word) {
        $plain = mb_strtolower(trim($word, "\"'()[]{}.,:;!?"), 'UTF-8');
        if ($index > 0 && $index < $lastIndex && in_array($plain, $minorWords, true)) {
            $word = (string) preg_replace('/\p{L}+/u', $plain, $word, 1);
        }
    }
    unset($word);
    $label = implode(' ', $words);
    $acronyms = ['AI', 'API', 'BSCS', 'BSEMC', 'BSIT', 'CAS', 'CBA', 'CCS', 'CED', 'COE', 'CON', 'CSS', 'CTH', 'HTML', 'ICT', 'IT', 'IoT', 'LAB', 'LEC', 'PHP', 'RFID', 'SQL', 'STEM', 'TVL', 'UI', 'USLS', 'UX'];
    foreach ($acronyms as $acronym) {
        $label = (string) preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($acronym, '/') . '(?![\p{L}\p{N}])/iu', $acronym, $label);
    }
    $label = (string) preg_replace_callback('/\b(?:Ii|Iii|Iv|Vi{0,3}|Ix|X)\b/u', static fn(array $match): string => mb_strtoupper($match[0], 'UTF-8'), $label);
    return $label;
}
function normalize_time(mixed $value, bool $allowEmpty = false): ?string
{
    $time = strtoupper(trim((string) $value));
    if ($time === '') {
        if ($allowEmpty) {
            return null;
        }
        throw new DomainException('Select a valid time.');
    }
    foreach (['!H:i:s', '!H:i', '!g:i A', '!h:i A'] as $format) {
        $parsed = date_create_immutable_from_format($format, $time);
        $errors = date_get_last_errors();
        if ($parsed && ($errors === false || $errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
            return $parsed->format('H:i:s');
        }
    }
    throw new DomainException('Select a valid time in AM/PM format.');
}
