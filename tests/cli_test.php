<?php
// CLI 入口自检：命令发现、参数透传、退出码、Web 入口拦截
$php = PHP_BINARY;
$cwd = dirname(__DIR__);

$pass = 0; $fail = 0;
function t($name, $cond){
    global $pass, $fail;
    if($cond){echo "[ OK ] $name\n";$pass++;}else{echo "[FAIL] $name\n";$fail++;}
}

function run_cli($args, $php, $cwd){
    $desc = array(1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
    $cmd  = escapeshellarg($php) . ' ' . $args;
    $proc = proc_open($cmd, $desc, $pipes, $cwd);
    if (!is_resource($proc)) { return array('', -1); }
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return array($out, proc_close($proc));
}

// 1. 命令列表
list($out, $code) = run_cli('cli.php list', $php, $cwd);
t('list 退出码 0', $code === 0);
t('list 列出 hello', strpos($out, 'hello') !== false);
t('list 含用法提示', strpos($out, 'php cli.php <命令>') !== false);

// 2. version
list($out, $code) = run_cli('cli.php version', $php, $cwd);
t('version 退出码 0', $code === 0);
t('version 输出版本号', preg_match('/FastPHP \d+\.\d+/', $out) === 1);

// 3. 示例命令 + 参数透传
list($out, $code) = run_cli('cli.php hello World', $php, $cwd);
t('hello 退出码 0', $code === 0);
t('hello 参数透传', strpos($out, 'Hello World') !== false);
t('hello 输出环境', strpos($out, 'development') !== false);

// 4. 业务失败退出码
list($out, $code) = run_cli('cli.php hello World --fail', $php, $cwd);
t('--fail 返回退出码 2', $code === 2);

// 5. 未知命令
list($out, $code) = run_cli('cli.php nosuch', $php, $cwd);
t('未知命令退出码 1', $code === 1);
t('未知命令有提示', strpos($out, '命令不存在') !== false);

// 6. help
list($out, $code) = run_cli('cli.php help hello', $php, $cwd);
t('help 退出码 0', $code === 0);
t('help 输出用法', strpos($out, 'php cli.php hello') !== false);

// 7. Web 入口在 CLI 下被拦截
list($out, $code) = run_cli('public/index.php', $php, $cwd);
t('php public/index.php 退出码 1', $code === 1);
t('提示改用 cli.php', strpos($out, 'php cli.php') !== false);
t('不再渲染欢迎页 HTML', strpos($out, '<!DOCTYPE html>') === false);

// 8. CLI 写日志（与 Web 共用 config/log.php）
$logFile = $cwd . '/storage/logs/' . date('Y-m-d') . '.log';
$before  = is_file($logFile) ? file_get_contents($logFile) : '';
run_cli('cli.php hello Logger', $php, $cwd);
$after = is_file($logFile) ? file_get_contents($logFile) : '';
t('CLI 写入日志', strpos($after, '命令 hello 执行') !== false);
t('日志新增内容', strlen($after) > strlen($before));

echo "通过 $pass 项，失败 $fail 项\n";
exit($fail ? 1 : 0);
