<?php
// 缓存并发回源 worker：两个进程同时 remember 同一个 key
define('FP_SHOWERROR', false);
define('FP_DEBUG', false);
$fpRoot = dirname(__DIR__);
define('FP_IN', $fpRoot . '/fastphp/');
define('FP_ROOT', $fpRoot);
define('FP_DS', DIRECTORY_SEPARATOR);
define('FP_PATH', $fpRoot . '/app');

require $fpRoot . '/fastphp/functions.php';

$countFile = $argv[1];
$key       = $argv[2];
$outFile   = isset($argv[3]) ? $argv[3] : null;
$value     = \fast\Cache::remember($key, function() use ($countFile){
    file_put_contents($countFile, "x\n", FILE_APPEND | LOCK_EX);
    usleep(300000);
    return array('data' => 'computed');
}, 10);
if($outFile){file_put_contents($outFile, json_encode($value));}
echo json_encode($value, JSON_UNESCAPED_UNICODE);
