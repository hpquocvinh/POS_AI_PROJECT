<?php
// Cấu hình ứng dụng. Thông tin nhạy cảm được đọc từ biến môi trường hoặc local.php.
date_default_timezone_set('Asia/Ho_Chi_Minh');

$localConfigPath = __DIR__ . '/local.php';
$localConfig = is_file($localConfigPath) ? require $localConfigPath : [];
if (!is_array($localConfig)) {
    $localConfig = [];
}

if (!function_exists('appConfigValue')) {
    function appConfigValue($key, $default = '') {
        global $localConfig;
        $environmentValue = getenv($key);
        if ($environmentValue !== false) {
            return $environmentValue;
        }
        return array_key_exists($key, $localConfig) ? $localConfig[$key] : $default;
    }
}

define('APP_ENV', appConfigValue('APP_ENV', 'local'));
// Hosting yêu cầu URL cố định và tài khoản database riêng; không thay cấu hình local hiện có.
if (APP_ENV === 'production' && (!appConfigValue('BASE_URL') || stripos((string)appConfigValue('BASE_URL'),'https://')!==0 || !appConfigValue('DB_USER') || appConfigValue('DB_USER')==='root' || !appConfigValue('DB_PASS') || !appConfigValue('AI_API_KEY'))) {
    http_response_code(503); exit('Hệ thống đang được cấu hình. Vui lòng liên hệ quản trị viên.');
}
define('DB_HOST', appConfigValue('DB_HOST', 'localhost'));
define('DB_USER', appConfigValue('DB_USER', 'root'));
define('DB_PASS', appConfigValue('DB_PASS', ''));
define('DB_NAME', appConfigValue('DB_NAME', 'pos_ai_db'));

$requestScheme = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
$requestHost = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
if (!preg_match('/^[a-z0-9.-]+(?::[0-9]{1,5})?$/i', $requestHost)) $requestHost = 'localhost';
$scriptPath = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = dirname($scriptPath);
$basePath = ($basePath === '/' || $basePath === '.' ? '' : '/' . trim($basePath, '/'));
$defaultBaseUrl = $requestScheme . '://' . $requestHost . $basePath;
$configuredBaseUrl = (string)appConfigValue('BASE_URL', $defaultBaseUrl);
$configuredBaseHost = strtolower((string)(parse_url($configuredBaseUrl, PHP_URL_HOST) ?? ''));
$isLoopbackConfigured = in_array($configuredBaseHost, ['localhost', '127.0.0.1', '::1'], true);
$isLoopbackRequest = in_array(strtolower(preg_replace('/:[0-9]+$/', '', $requestHost)), ['localhost', '127.0.0.1', '::1'], true);
if ($isLoopbackConfigured && !$isLoopbackRequest) $configuredBaseUrl = $defaultBaseUrl;
// Chuẩn hóa dấu gạch chéo trong path để URL không sinh ra dạng host///controller.
$configuredBaseUrl = preg_replace('#(?<!:)/{2,}#', '/', $configuredBaseUrl);
define('BASE_URL', rtrim($configuredBaseUrl, '/'));
define('SHIFT_PASSWORDS', appConfigValue('SHIFT_PASSWORDS', []));
define('DEFAULT_CONTROLLER', 'DashboardController');
define('DEFAULT_ACTION', 'index');

define('SMTP_USER', appConfigValue('SMTP_USER', ''));
define('SMTP_PASS', appConfigValue('SMTP_PASS', ''));
define('SMTP_FROM_NAME', appConfigValue('SMTP_FROM_NAME', 'SMART F&B COFFEE & TEA'));
define('AI_API_URL', rtrim(appConfigValue('AI_API_URL', 'http://127.0.0.1:8000'), '/'));
define('AI_API_KEY', appConfigValue('AI_API_KEY', ''));
