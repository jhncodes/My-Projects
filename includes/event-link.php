<?php

declare(strict_types=1);

function event_meeting_url(mixed $value): ?string
{
    if (!is_string($value)) {
        throw new DomainException('Enter a valid meeting link.');
    }
    $url = trim($value);
    if ($url === '') {
        return null;
    }
    if (strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL)
        || preg_match('/[\x00-\x20\x7f]/', $url) || str_contains($url, '\\')) {
        throw new DomainException('Enter a complete meeting link starting with https:// or http:// (up to 2,048 characters).');
    }
    $parts = parse_url($url);
    if (!in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        throw new DomainException('Enter an HTTP or HTTPS meeting link without embedded sign-in credentials.');
    }
    return $url;
}
