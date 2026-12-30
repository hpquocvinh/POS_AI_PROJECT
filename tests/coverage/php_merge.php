<?php
require __DIR__.'/vendor/autoload.php';
$files=glob($argv[1].'/*.cov.php');
if (!$files) throw new RuntimeException('No PHP coverage collected');
$merged = require array_shift($files);
foreach ($files as $file) $merged->merge(require $file);
(new \SebastianBergmann\CodeCoverage\Report\Clover)->process($merged, $argv[1].'/php.xml');
(new \SebastianBergmann\CodeCoverage\Report\Html\Facade)->process($merged, $argv[1].'/php-html');
