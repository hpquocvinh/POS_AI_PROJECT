<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
$httpsEnabled = (
    !empty($_SERVER['HTTPS']) &&
    strtolower((string) $_SERVER['HTTPS']) !== 'off'
);

$scriptName = str_replace(
    '\\',
    '/',
    (string) ($_SERVER['SCRIPT_NAME'] ?? '/')
);

$scriptDirectory = dirname($scriptName);

$cookiePath = preg_replace(
    '#/web_pos/public$#i',
    '',
    $scriptDirectory
);

$cookiePath = str_replace('\\', '/', (string) $cookiePath);

if (
    $cookiePath === '' ||
    $cookiePath === '.' ||
    $cookiePath === '/' ||
    $cookiePath === '\\'
) {
    $cookiePath = '/';
}

$cookiePath = '/' . trim($cookiePath, '/');

if ($cookiePath === '') {
    $cookiePath = '/';
}

session_set_cookie_params([
    'lifetime' => 0,
    'path' => $cookiePath,
    'secure' => $httpsEnabled,
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_start();

define('APP_PATH', dirname(__DIR__) . '/app');

require_once "../config/config.php";
require_once "../app/Core/Database.php";
require_once "../app/Core/Controller.php";
require_once "../app/Core/App.php";
require_once "../app/Helpers/AuditLogger.php";

$app = new App();