<?php
// Thu độ phủ theo tiến trình: mỗi fixture có thể dùng Database giả hoặc MariaDB độc lập.
require __DIR__.'/vendor/autoload.php';
$root = dirname(__DIR__, 2);
$filter = new \SebastianBergmann\CodeCoverage\Filter;
$filter->includeDirectory($root.'/web_pos/app');
$filter->includeFile($root.'/web_pos/config/config.php');
$filter->includeFile($root.'/web_pos/public/index.php');
$filter->includeFile($root.'/scripts/bootstrap_admin.php');
$coverage = new \SebastianBergmann\CodeCoverage\CodeCoverage(
    (new \SebastianBergmann\CodeCoverage\Driver\Selector)->forLineCoverage($filter), $filter
);
if (method_exists($coverage, 'includeUncoveredFiles')) $coverage->includeUncoveredFiles();
$coverage->start(basename($_SERVER['SCRIPT_FILENAME']));
$out = getenv('POS_COVERAGE_OUTPUT');
if (!$out) throw new RuntimeException('Missing POS_COVERAGE_OUTPUT');
register_shutdown_function(static function() use ($coverage, $out) {
    $coverage->stop();
    (new \SebastianBergmann\CodeCoverage\Report\PHP)->process($coverage, $out);
});
