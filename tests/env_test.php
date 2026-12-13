<?php
// 运行环境自检：FP_ENV → FP_DEBUG / FP_SHOWERROR 推导，显式常量覆盖仍然有效
$php = PHP_BINARY;
$fpRoot = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/fp_env_' . getmypid();
@mkdir($tmp . '/app', 0777, true);

$pass = 0; $fail = 0;
function t($name, $cond){
    global $pass, $fail;
    if($cond){echo "[ OK ] $name\n";$pass++;}else{echo "[FAIL] $name\n";$fail++;}
}

function env_probe($define, $tmp, $php){
    global $fpRoot;
    $code = "<?php\n"
        . $define . "\n"
        . "define('FP_IN', " . var_export($fpRoot . '/fastphp/', true) . ");\n"
        . "define('FP_ROOT', '" . str_replace('\\', '/', $tmp) . "');\n"
        . "define('FP_DS', DIRECTORY_SEPARATOR);\n"
        . "define('FP_PATH', '" . str_replace('\\', '/', $tmp) . "/app');\n"
        . "require " . var_export($fpRoot . '/fastphp/functions.php', true) . ";\n"
        . "echo json_encode(array('env'=>FP_ENV,'debug'=>FP_DEBUG,'show'=>FP_SHOWERROR,'dev'=>fp_env_is_dev()));\n";
    $file = $tmp . '/probe_' . md5($define) . '.php';
    file_put_contents($file, $code);
    $out = array();
    exec('"' . $php . '" "' . $file . '" 2>&1', $out, $codeExit);
    return array(implode("\n", $out), $codeExit);
}

// production：调试与报错都关
list($out, $code) = env_probe("define('FP_ENV', 'production');", $tmp, $php);
$data = json_decode($out, true);
t('production 退出码 0', $code === 0);
t('production 推导 debug=false', is_array($data) && $data['debug'] === false);
t('production 推导 showError=false', is_array($data) && $data['show'] === false);
t('production fp_env_is_dev=false', is_array($data) && $data['dev'] === false);

// development：调试与报错都开
list($out, $code) = env_probe("define('FP_ENV', 'development');", $tmp, $php);
$data = json_decode($out, true);
t('development 推导 debug=true', is_array($data) && $data['debug'] === true);
t('development 推导 showError=true', is_array($data) && $data['show'] === true);
t('development fp_env_is_dev=true', is_array($data) && $data['dev'] === true);

// 未定义：安全默认 production
list($out, $code) = env_probe('', $tmp, $php);
$data = json_decode($out, true);
t('未定义 FP_ENV 默认 production', is_array($data) && $data['env'] === 'production');
t('未定义时 debug=false', is_array($data) && $data['debug'] === false);

// 显式常量覆盖环境推导（老入口文件兼容）
list($out, $code) = env_probe("define('FP_ENV', 'production');\ndefine('FP_DEBUG', true);", $tmp, $php);
$data = json_decode($out, true);
t('显式 FP_DEBUG=true 覆盖环境', is_array($data) && $data['debug'] === true);

list($out, $code) = env_probe("define('FP_ENV', 'production');\ndefine('FP_SHOWERROR', true);", $tmp, $php);
$data = json_decode($out, true);
t('显式 FP_SHOWERROR=true 覆盖环境', is_array($data) && $data['show'] === true);

// 清理
foreach (glob($tmp . '/*.php') as $f) { @unlink($f); }
@rmdir($tmp . '/app');
@rmdir($tmp);

echo "通过 $pass 项，失败 $fail 项\n";
exit($fail ? 1 : 0);
