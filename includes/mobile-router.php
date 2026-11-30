<?php

declare (strict_types=1);
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
$prefix = '/controller/mobile/http/';
$routes = require __DIR__ . '/../config/mobile-routes.php';
$route = str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : '';
if (!isset($routes[$route])) {
    http_response_code(404);
    exit;
}
$target = dirname(__DIR__) . '/' . $routes[$route];
if (!is_file($target)) {
    http_response_code(503);
    exit;
}
require $target;
