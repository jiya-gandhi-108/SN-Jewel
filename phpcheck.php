<?php
// Temporary error display - delete after fixing
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

try {
    require_once __DIR__ . '/config/db.php';
    require_once __DIR__ . '/config/jwt.php';
} catch (Throwable $e) {
    die(json_encode(['error_in' => 'config', 'message' => $e->getMessage(), 'line' => $e->getLine(), 'file' => $e->getFile()]));
}

header('Content-Type: application/json');

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri = preg_replace('#^/api#', '', $uri);
$uri = rtrim($uri, '/');
if ($uri === '') $uri = '/';

$files = ['auth','products','cart','orders','reviews','banners','upload','crm'];
foreach ($files as $f) {
    try {
        require_once __DIR__ . "/api/$f.php";
    } catch (Throwable $e) {
        die(json_encode(['error_in' => "api/$f.php", 'message' => $e->getMessage(), 'line' => $e->getLine()]));
    }
}

echo json_encode(['uri' => $uri, 'method' => $_SERVER['REQUEST_METHOD'], 'status' => 'router_ok', 'php_version' => PHP_VERSION]);
