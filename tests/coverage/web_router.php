<?php
// Router CHỈ phục vụ fixture CI; không dùng khi triển khai ứng dụng.
if (PHP_SAPI !== 'cli-server' || getenv('POS_COVERAGE_DB') !== 'pos_coverage_test' || getenv('DB_NAME') !== 'pos_coverage_test') {
    http_response_code(403); exit;
}
$public = dirname(__DIR__, 2) . '/web_pos/public';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = is_string($path) ? $path : '/';
$real = realpath($public . rawurldecode($path));
if ($real && is_file($real) && str_starts_with($real, $public . DIRECTORY_SEPARATOR) && !str_ends_with(strtolower($real), '.php')) return false;
$dir = getenv('POS_COVERAGE_HTTP_DIR');
if (!$dir || !is_dir($dir)) throw new RuntimeException('Missing HTTP coverage directory');
putenv('POS_COVERAGE_OUTPUT=' . $dir . '/http-' . bin2hex(random_bytes(8)) . '.cov.php');
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_GET['url'] = trim($path, '/');
require __DIR__ . '/php_prepend.php';
chdir($public);
require $public . '/index.php';
