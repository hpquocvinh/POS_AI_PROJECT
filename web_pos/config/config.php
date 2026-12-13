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

define('DB_HOST', appConfigValue('DB_HOST', 'localhost'));
define('DB_USER', appConfigValue('DB_USER', 'root'));
define('DB_PASS', appConfigValue('DB_PASS', ''));
define('DB_NAME', appConfigValue('DB_NAME', 'pos_ai_db'));

define('BASE_URL', appConfigValue('BASE_URL', 'http://localhost/POS_AI_PROJECT/web_pos/public'));
define('SHIFT_PASSWORDS', appConfigValue('SHIFT_PASSWORDS', []));
define('DEFAULT_CONTROLLER', 'DashboardController');
define('DEFAULT_ACTION', 'index');

define('SMTP_USER', appConfigValue('SMTP_USER', ''));
define('SMTP_PASS', appConfigValue('SMTP_PASS', ''));
define('SMTP_FROM_NAME', appConfigValue('SMTP_FROM_NAME', 'SMART F&B COFFEE & TEA'));
define('AI_API_URL', rtrim(appConfigValue('AI_API_URL', 'http://127.0.0.1:8000'), '/'));
define('AI_API_KEY', appConfigValue('AI_API_KEY', ''));
