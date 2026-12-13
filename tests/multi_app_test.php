<?php
// 多入口回归：根 index.php / admin/ / api/ 三个应用共存
// 重点：站点根 FP_ROOT 与入口所在目录无关，子应用不会各自生成 config/
define('FP_ENV', 'production');
$fpRoot = dirname(__DIR__);

$pass = 0; $fail = 0; $skip = 0;
function t($name, $cond){
    global $pass, $fail;
    if($cond){echo "[ OK ] $name\n";$pass++;}else{echo "[FAIL] $name\n";$fail++;}
}
function skip($name, $why){
    global $skip;
    echo "[SKIP] $name（$why）\n"; $skip++;
}

// 1) 目录结构：2.x 单数 controller、无 1.x 的 router.php
t('admin/app/controller 存在', is_dir($fpRoot . '/admin/app/controller'));
t('admin/app/controllers 已移除', !is_dir($fpRoot . '/admin/app/controllers'));
t('api/app/controller 存在', is_dir($fpRoot . '/api/app/controller'));
t('api/app/controllers 已移除', !is_dir($fpRoot . '/api/app/controllers'));
t('无 1.x 路由占位文件', !is_file($fpRoot . '/admin/app/router.php') && !is_file($fpRoot . '/api/app/router.php'));
t('admin 控制器用 2.x 命名空间', strpos(file_get_contents($fpRoot . '/admin/app/controller/index.php'), 'namespace app\controller;') !== false);
t('api 控制器用 2.x 命名空间', strpos(file_get_contents($fpRoot . '/api/app/controller/index.php'), 'namespace app\controller;') !== false);

// 2) FP_ROOT 与入口位置无关：以 admin/index.php 的身份加载框架
$probe = sys_get_temp_dir() . '/fp_multi_' . getmypid() . '.php';
$body = '<?php' . "\n"
      . '$_SERVER["SCRIPT_FILENAME"] = ' . var_export($fpRoot . '/admin/index.php', true) . ';' . "\n"
      . 'define("FP_CLI", true);' . "\n"
      . 'require ' . var_export($fpRoot . '/fastphp/FastPHP.php', true) . ';' . "\n"
      . '$_mw = sc("middleware");' . "\n"
      . 'echo FP_ROOT, "|", FP_PATH, "|", (is_array($_mw) && empty($_mw["global"]) ? "empty" : "mw");' . "\n";
file_put_contents($probe, $body);
$out = trim((string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($probe) . ' 2>&1'));
@unlink($probe);
$parts = explode('|', $out);
t('子入口的 FP_ROOT 等于站点根', isset($parts[0]) && realpath($parts[0]) === realpath($fpRoot));
t('子入口的 FP_PATH 等于 admin/app', isset($parts[1]) && realpath($parts[1]) === realpath($fpRoot . '/admin/app'));
t('全局配置不再内置应用级中间件', isset($parts[2]) && $parts[2] === 'empty');

// 3) 三入口 HTTP 冒烟：PHP 内置服务器 + 空闲端口探测；Windows 用 taskkill 收尾，避免 proc_close 卡住
function pick_port(){
    for($p = 8070; $p < 8120; $p++){
        $fp = @fsockopen('127.0.0.1', $p, $errno, $errstr, 0.2);
        if(!$fp){ return $p; }
        @fclose($fp);
    }
    return 0;
}

$port = pick_port();
if($port > 0 && function_exists('proc_open')){
    $srvLog = sys_get_temp_dir() . '/fp_srv_' . getmypid() . '.log';
    $cmd  = escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($fpRoot);
    $desc = array(1 => array('file', $srvLog, 'w'), 2 => array('file', $srvLog, 'a'));
    $proc = @proc_open($cmd, $desc, $pipes);
    if(is_resource($proc)){
        $ready = false;
        for($i = 0; $i < 20; $i++){
            usleep(300000);
            $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.5);
            if($fp){ @fclose($fp); $ready = true; break; }
        }
        if($ready){
            $ctx = stream_context_create(array('http' => array('timeout' => 10, 'ignore_errors' => true)));
            foreach(array(
                'root'  => '/index.php?pathInfo=index',
                'admin' => '/admin/index.php?pathInfo=index',
                'api'   => '/api/index.php?pathInfo=index',
            ) as $name => $path){
                $html = @file_get_contents('http://127.0.0.1:' . $port . $path, false, $ctx);
                if($html === false){ skip("$name 入口返回 200", '请求失败'); continue; }
                t("$name 入口返回正常页", strpos($html, '出错了') === false && strlen($html) > 40);
                if($name === 'admin'){ t('admin 入口是后台示例页', strpos($html, '后台应用示例') !== false); }
                if($name === 'api'){ t('api 入口输出 JSON', strpos($html, 'code') !== false); }
                if(strpos($html, '出错了') !== false){
                    echo '        ' . $name . ' 输出：' . substr(str_replace("\n", ' ', $html), 0, 200) . "\n";
                }
            }
        }else{
            skip('三入口 HTTP 探测', '内置服务器未就绪');
        }
        $st = @proc_get_status($proc);
        if(PHP_OS_FAMILY === 'Windows' && isset($st['pid'])){
            @exec('taskkill /F /T /PID ' . $st['pid'] . ' >NUL 2>&1');
        }else{
            @proc_terminate($proc, 9);
        }
        @proc_close($proc);
        @unlink($srvLog);
    }else{
        skip('三入口 HTTP 探测', 'proc_open 失败');
    }
}else{
    skip('三入口 HTTP 探测', '端口或 proc_open 不可用');
}

t('子应用没有生成自己的 config/', !is_dir($fpRoot . '/admin/config') && !is_dir($fpRoot . '/api/config'));

echo "通过 $pass 项，失败 $fail 项，跳过 $skip 项\n";
exit($fail ? 1 : 0);
