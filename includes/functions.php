<?php

declare(strict_types=1);
require_once __DIR__ . '/values.php';
require_once __DIR__ . '/format.php';
function http_status(int $status): void
{
    http_response_code($status);
    // Apache needs an explicit reason phrase for this application status code.
    if ($status === 419) {
        header('HTTP/1.1 419 Page Expired', true, 419);
    }
}
function url(string $path = ''): string
{
    return (require BASE_PATH . '/config/app.php')['url'] . '/' . ltrim($path, '/');
}
function redirect(string $path): never
{
    $destination = str_starts_with($path, 'http') ? $path : url($path);
    $isFetchPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch';
    if ($isFetchPost) {
        $messages = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        $error = null;
        foreach ($messages as $message) {
            if (in_array($message['type'] ?? '', ['danger', 'error', 'warning'], true)) {
                $error = $message;
            }
        }
        $last = $error ?? ($messages ? $messages[array_key_last($messages)] : null);
        $loginRedirect = str_contains(parse_url($destination, PHP_URL_PATH) ?: '', '/auth/login.php');
        $ok = $error === null && !$loginRedirect;
        http_response_code($loginRedirect ? 401 : ($ok ? 200 : 422));
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode(['ok' => $ok, 'message' => (string) ($last['message'] ?? ($ok ? 'Changes saved.' : 'The action could not be completed.')), 'redirect' => $destination], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }
    $status = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 303 : 302;
    header('Location: ' . $destination, true, $status);
    exit;
}
function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}
function pull_flashes(): array
{
    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $messages;
}
function request_input(string $key, mixed $default = null): mixed
{
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}
