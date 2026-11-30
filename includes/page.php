<?php

declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/display.php';
require_once __DIR__ . '/../classes/class.page-data.php';
function page_prepare(&$database, string $template, array $data): array
{
    $user = auth_user($database);
    $flags = [];
    foreach (['canViewCampusCalendar', 'canManageCampusCalendar', 'canManageSmsSettings', 'canCorrectAttendance', 'canAssignSeats', 'showOwnProfile'] as $method) {
        $flags[$method] = $user ? permission_flag($database, $method) : false;
    }
    $flags['usesAdminArea'] = $user ? auth_uses_admin_area($database) : false;
    $data['viewAccess'] = ['user' => $user, 'permissions' => $user ? auth_permissions($database) : [], 'flags' => $flags, 'preview' => $user ? auth_preview_role($database) : null, 'roles' => $user ? auth_viewable_roles($database) : []];
    $data['viewApp'] = require BASE_PATH . '/config/app.php';
    $data['viewRequestUri'] = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $data['viewInput'] = $_GET;
    if (in_array($template, ['admin/rooms', 'admin/events'], true)) {
        $data['scannerCredentials'] = $_SESSION['_scanner_credentials'] ?? null;
        unset($_SESSION['_scanner_credentials']);
    }
    $data['csrfToken'] = csrf_token();
    $data['csrfField'] = csrf_field();
    $data += (new PageData($database))->forTemplate($template, $_GET, $data);
    $data['viewFlashes'] = pull_flashes();
    return $data;
}
function page_file(string $identifier): string
{
    $pages = require __DIR__ . '/../config/pages.php';
    if (!isset($pages[$identifier])) {
        throw new RuntimeException('Page not found.');
    }
    $file = dirname(__DIR__) . '/' . $pages[$identifier];
    if (!is_file($file)) {
        throw new RuntimeException('Page not found.');
    }
    return $file;
}
function page_partial(&$database, string $template, array $data = []): void
{
    $data = page_prepare($database, $template, $data);
    page_include($database, $template, $data);
}
function page_render(&$database, string $template, array $data = [], string $layout = 'app'): void
{
    $data = page_prepare($database, $template, $data);
    page_output($database, $template, $data, $layout);
}
function page_include(&$database, string $template, array $data = []): void
{
    $pageFile = page_file($template);
    extract($data, EXTR_SKIP);
    require $pageFile;
}
function page_capture(&$database, string $template, array $data = []): string
{
    ob_start();
    try {
        page_include($database, $template, $data);
        return (string) ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw $error;
    }
}
function page_output(&$database, string $template, array $data = [], string $layout = 'app'): void
{
    if (!in_array($layout, ['app', 'auth'], true)) {
        throw new RuntimeException('Page layout not found.');
    }
    $data += ['viewApp' => ['name' => 'CampusTrack', 'mode' => 'production', 'timezone' => 'Asia/Taipei'], 'viewFlashes' => [], 'csrfToken' => '', 'csrfField' => ''];
    $pageFile = page_file($template);
    extract($data, EXTR_SKIP);
    require __DIR__ . ($layout === 'auth' ? '/login-header.php' : '/header.php');
    require $pageFile;
    require __DIR__ . ($layout === 'auth' ? '/login-footer.php' : '/footer.php');
}
