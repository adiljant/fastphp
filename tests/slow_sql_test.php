<?php
/**
 * 慢 SQL 日志自检
 *
 * 默认连 MySQL 127.0.0.1:3307（CI 用测试实例，连不上自动 SKIP）；
 * 本地有可用库时用环境变量覆盖：
 *   FP_TEST_DB_PORT / FP_TEST_DB_HOST / FP_TEST_DB_USER / FP_TEST_DB_PWD / FP_TEST_DB_NAME
 * 例：$env:FP_TEST_DB_PORT=3306; $env:FP_TEST_DB_USER='testframework_com'; ...
 */
define('FP_SHOWERROR', false);
define('FP_DEBUG', false);
$fpRoot = dirname(__DIR__);
define('FP_IN', $fpRoot . '/fastphp/');
define('FP_ROOT', $fpRoot);
define('FP_DS', DIRECTORY_SEPARATOR);
define('FP_PATH', $fpRoot . '/app');

require $fpRoot . '/fastphp/functions.php';

$pass = 0; $fail = 0;
function t($name, $cond){
    global $pass, $fail;
    if($cond){echo "[ OK ] $name\n";$pass++;}else{echo "[FAIL] $name\n";$fail++;}
}

function env_or($key, $default){
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
}

$logFile = $fpRoot . '/storage/logs/slow.log';
@unlink($logFile);
$dir = dirname($logFile);
if(!is_dir($dir)){mkdir($dir, 0777, true);}

$conf = array(
    'databaseType' => 'mysql',
    'host'         => env_or('FP_TEST_DB_HOST', '127.0.0.1'),
    'port'         => (int)env_or('FP_TEST_DB_PORT', 3307),
    'user'         => env_or('FP_TEST_DB_USER', 'root'),
    'pwd'          => env_or('FP_TEST_DB_PWD', ''),
    'dbname'       => env_or('FP_TEST_DB_NAME', 'fastphp_test'),
    'charset'      => 'utf8mb4',
    'pre'          => '',
    'slowSql'      => 100
);

try {
    $conn = \fast\tools\Connection::getInstance($conf, 'slowtest');
    $conn->query('SELECT SLEEP(0.3)');
    $conn->query('SELECT 1');
} catch (\Throwable $e) {
    echo "SKIP：MySQL 测试实例不可用（" . $e->getMessage() . "），跳过慢 SQL 测试\n";
    @unlink($logFile);
    exit(0);
}

t('慢 SQL 已落盘', is_file($logFile));
$log = is_file($logFile) ? file_get_contents($logFile) : '';
t('日志包含慢语句', strpos($log, 'SLEEP(0.3)') !== false);
t('快语句不落盘', substr_count($log, 'SELECT 1') === 0);
t('日志带耗时', preg_match('/[\d.]+ms/', $log) === 1);

// 阈值 0 关闭
@unlink($logFile);
$conf['slowSql'] = 0;
\fast\tools\Connection::reset();
$conn2 = \fast\tools\Connection::getInstance($conf, 'slowtest2');
$conn2->query('SELECT SLEEP(0.2)');
t('slowSql=0 不落盘', !is_file($logFile));

@unlink($logFile);
echo "通过 $pass 项，失败 $fail 项\n";
exit($fail ? 1 : 0);
