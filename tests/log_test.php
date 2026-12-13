<?php
// 日志器自检：写入、级别、异常记录、单行格式、请求编号、过期清理
define('FP_SHOWERROR', false);
$fpRoot = dirname(__DIR__);
define('FP_DEBUG', false);

$tmp = sys_get_temp_dir() . '/fp_log_' . getmypid() . '_' . mt_rand(1000, 9999);
@mkdir($tmp . '/config', 0777, true);
@mkdir($tmp . '/app', 0777, true);
file_put_contents($tmp . '/config/log.php', "<?php return array('enabled'=>true,'level'=>'debug','path'=>'storage/logs','keepDays'=>30);");

define('FP_IN', $fpRoot . '/fastphp/');
define('FP_ROOT', $tmp);
define('FP_DS', DIRECTORY_SEPARATOR);
define('FP_PATH', $tmp . '/app');

require FP_IN . 'functions.php';

$pass = 0; $fail = 0;
function t($name, $cond){
    global $pass, $fail;
    if($cond){echo "[ OK ] $name\n";$pass++;}else{echo "[FAIL] $name\n";$fail++;}
}

$dir  = $tmp . '/storage/logs';
$file = $dir . '/' . date('Y-m-d') . '.log';

// 1. 写入与目录自动创建
t('日志目录自动创建', is_dir($dir) === false);          // 写入前还不存在
$ok = \fast\Log::info('用户登录', array('uid' => 12));
t('Log::info 返回 true', $ok === true);
t('日志目录已创建', is_dir($dir) === true);
t('日志文件已生成', is_file($file) === true);

$lines = @file($file, FILE_IGNORE_NEW_LINES);
$last  = end($lines);

// 2. 行格式：[时间.毫秒] [级别] 消息 JSON
t('行格式含毫秒时间', preg_match('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{3}\]/', $last) === 1);
t('行内含级别 info', strpos($last, '[info]') !== false);
t('行内含中文消息', strpos($last, '用户登录') !== false);
t('行内含 JSON 上下文', strpos($last, '"uid":12') !== false);

// 3. 多行消息压成一行
$before = count($lines);
\fast\Log::warning("第一行\n第二行");
$lines2 = @file($file, FILE_IGNORE_NEW_LINES);
t('多行消息仍只占一行', count($lines2) === $before + 1);
t('换行转成字面 \\n', strpos(end($lines2), '第一行\\n第二行') !== false);

// 4. 异常记录
try {
    throw new RuntimeException('支付回调失败');
} catch (\Throwable $e) {
    \fast\Log::exception($e);
}
$lines3 = @file($file, FILE_IGNORE_NEW_LINES);
$last3  = end($lines3);
t('异常写入一条记录', count($lines3) === count($lines2) + 1);
t('记录异常消息', strpos($last3, '支付回调失败') !== false);
t('记录异常类名', strpos($last3, 'RuntimeException') !== false);
t('记录异常位置', strpos($last3, '"line"') !== false);
t('记录请求编号', strpos($last3, '"request_id"') !== false);

// 5. 请求编号稳定
t('requestId 同一请求内不变', \fast\Log::requestId() === \fast\Log::requestId());
t('requestId 以 R 开头', strpos(\fast\Log::requestId(), 'R') === 0);

// 6. 过期清理
$old = $dir . '/old.log';
file_put_contents($old, "old\n");
touch($old, time() - 40 * 86400);
$deleted = \fast\Log::clean(30);
t('clean 删除 40 天前的日志', $deleted === 1);
t('clean 保留当天日志', is_file($file));

// 7. 助手函数
t('log_info 助手可用', log_info('助手函数写入') === true);
$lines4 = @file($file, FILE_IGNORE_NEW_LINES);
t('助手函数内容落盘', strpos(end($lines4), '助手函数写入') !== false);

// 清理
foreach (glob($dir . '/*.log') as $f) { @unlink($f); }
@rmdir($dir);
@unlink($tmp . '/config/log.php');
@rmdir($tmp . '/config');
@rmdir($tmp . '/app');
@rmdir($tmp);

echo "通过 $pass 项，失败 $fail 项\n";
exit($fail ? 1 : 0);
