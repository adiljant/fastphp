<?php
// 缓存门面与 remember 防击穿自检
define('FP_SHOWERROR', false);
define('FP_DEBUG', false);
$fpRoot = dirname(__DIR__);
define('FP_IN', $fpRoot . '/fastphp/');
define('FP_ROOT', $fpRoot);
define('FP_DS', DIRECTORY_SEPARATOR);
define('FP_PATH', $fpRoot . '/app');

require $fpRoot . '/fastphp/functions.php';

use fast\Cache;

$pass = 0; $fail = 0;
function t($name, $cond){
    global $pass, $fail;
    if($cond){echo "[ OK ] $name\n";$pass++;}else{echo "[FAIL] $name\n";$fail++;}
}

Cache::clear();

// 1. 基本读写
Cache::set('k1', 'v1', 10);
t('set/get', Cache::get('k1') === 'v1');
t('has 命中', Cache::has('k1') === true);

// 2. 数组与对象
Cache::set('k2', array('a' => 1, 'b' => array(2, 3)), 10);
t('数组往返', Cache::get('k2') === array('a' => 1, 'b' => array(2, 3)));
$obj = new stdClass(); $obj->n = 42;
Cache::set('k3', $obj, 10);
t('对象往返', Cache::get('k3')->n === 42);

// 3. 过期
Cache::set('k4', 'expired', -10);
t('过期返回默认', Cache::get('k4', 'dft') === 'dft');

// 4. 删除
Cache::delete('k1');
t('delete', Cache::has('k1') === false);

// 5. remember：首次执行回调，第二次命中
$runs = 0;
$v = Cache::remember('rk1', function() use (&$runs){$runs++; return 'calc';}, 10);
t('remember 首次回源', $v === 'calc' && $runs === 1);
$v2 = Cache::remember('rk1', function() use (&$runs){$runs++; return 'calc2';}, 10);
t('remember 二次命中不回调', $v2 === 'calc' && $runs === 1);

// 6. 回调返回 null 不写缓存
$v3 = Cache::remember('rk2', function(){return null;}, 10);
t('null 不落缓存', $v3 === null && Cache::has('rk2') === false);

// 7. 并发回源：两个进程同时 remember 同一个 key，回调只应执行一次
Cache::delete('rk_concurrent');
@mkdir($fpRoot . '/build', 0777, true);
$countFile = $fpRoot . '/build/cache_worker_count.txt';
$out1File  = $fpRoot . '/build/cache_worker_out1.txt';
$out2File  = $fpRoot . '/build/cache_worker_out2.txt';
@unlink($countFile); @unlink($out1File); @unlink($out2File);
$php    = PHP_BINARY;                       // 与主进程同版本，CI 矩阵下行为一致
$worker = __DIR__ . '/_cache_worker.php';
$descr  = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
$opt    = DIRECTORY_SEPARATOR === '\\' ? array('bypass_shell' => true) : array();
$cmd1   = escapeshellarg($php) . ' ' . escapeshellarg($worker) . ' ' . escapeshellarg($countFile) . ' rk_concurrent ' . escapeshellarg($out1File);
$cmd2   = escapeshellarg($php) . ' ' . escapeshellarg($worker) . ' ' . escapeshellarg($countFile) . ' rk_concurrent ' . escapeshellarg($out2File);
$p1 = proc_open($cmd1, $descr, $pipes1, null, null, $opt);
$p2 = proc_open($cmd2, $descr, $pipes2, null, null, $opt);
for($i = 0; $i < 200; $i++){
    if(is_file($out1File) && is_file($out2File)){break;}
    usleep(50000);
}
proc_close($p1); proc_close($p2);
$out1 = is_file($out1File) ? file_get_contents($out1File) : '';
$out2 = is_file($out2File) ? file_get_contents($out2File) : '';

$lines = is_file($countFile) ? count(array_filter(explode("\n", file_get_contents($countFile)))) : 0;
t('并发回源只执行一次', $lines === 1);
echo 'OUT1=['.$out1."] OUT2=[".$out2."]\n";
t('进程1拿到结果', json_decode($out1, true) === array('data' => 'computed'));
t('进程2拿到结果', json_decode($out2, true) === array('data' => 'computed'));
t('并发结果已落缓存', Cache::get('rk_concurrent') === array('data' => 'computed'));

@unlink($countFile); @unlink($out1File); @unlink($out2File);
Cache::clear();
echo "通过 $pass 项，失败 $fail 项\n";
exit($fail ? 1 : 0);
