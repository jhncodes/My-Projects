<?php

declare (strict_types=1);
function csrf_token(): string
{
    return $_SESSION['_csrf_token'] ??= bin2hex(random_bytes(32));
}
function csrf_field(): string
{
    $token = csrf_token();
    ob_start();
    try {
        require __DIR__ . '/part-csrf-field.php';
        return (string) ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw $error;
    }
}
function csrf_verify(): void
{
    $provided = (string) ($_POST['_token'] ?? '');
    if ($provided === '' || !hash_equals(csrf_token(), $provided)) {
        throw new RuntimeException('The form session expired. Please try again.');
    }
}
