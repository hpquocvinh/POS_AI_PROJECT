<?php
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
$httpsEnabled = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off');
$scriptDirectory = dirname($_SERVER['SCRIPT_NAME'] ?? '/');
$cookiePath = preg_replace('#/web_pos/public$#', '', $scriptDirectory);
if (!$cookiePath || $cookiePath === '.') {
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