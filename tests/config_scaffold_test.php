<?php
// 验证脚手架：新项目首次运行会生成 config/ 与 app/config/
define('FP_SHOWERROR', false);
define('FP_DEBUG', false);
$tmpRoot = sys_get_temp_dir() . '/fp_root_' . getmypid();
$tmpApp  = sys_get_temp_dir() . '/fp_app_' . getmypid();
@mkdir($tmpRoot, 0777, true);
@mkdir($tmpApp, 0777, true);

define('FP_IN', 'D:/phpgrace/fastphp/');
define('FP_ROOT', $tmpRoot);
define('FP_PATH', $tmpApp);
define('FP_DS', DIRECTORY_SEPARATOR);
define('FP_CONTROLLER', 'controller');
define('FP_MODEL', 'model');
define('FP_VALIDATOR', 'validate');
define('FP_VIEW', 'views');
define('FP_LANG_PACKAGE', 'lang');
define('FP_CONF', 'config.php');
define('FP_CONF_DIR', 'config');
define('FP_VIEW_TYPE', 'dir');

require 'D:/phpgrace/fastphp/functions.php';

$pass = 0;
$fail = 0;
function t($name, $cond){
    global $pass, $fail;
    if($cond){echo "[ OK ] $name\n";$pass++;}else{echo "[FAIL] $name\n";$fail++;}
}

init_config();

$confDir = $tmpRoot . '/config';
t('init_config 生成全局 config 目录', is_dir($confDir));
t('生成 db.php', is_file($confDir . '/db.php'));
t('生成 app.php', is_file($confDir . '/app.php'));
t('生成 captcha.php', is_file($confDir . '/captcha.php'));
t('生成文件数 = 模板数', count(glob($confDir . '/*.php')) === count(glob('D:/phpgrace/fastphp/templates/config/*.php')));
t('生成 log.php', is_file($confDir . '/log.php'));

// 已存在的值不被覆盖
file_put_contents($confDir . '/db.php', "<?php return array('host' => 'myhost');");
init_config();
$db = include $confDir . '/db.php';
t('已存在的配置不被重复生成覆盖', isset($db['host']) && $db['host'] === 'myhost');

// create_app：应用配置目录
require 'D:/phpgrace/fastphp/create.php';
create_app();
t('create_app 生成 app/config 目录', is_dir($tmpApp . '/config'));
t('create_app 生成 app/config/app.php', is_file($tmpApp . '/config/app.php'));
t('不再生成单文件 config.php', !is_file($tmpApp . '/config.php'));
$appConf = include $tmpApp . '/config/app.php';
t('app.php 是空数组', is_array($appConf) && $appConf === array());

echo "通过 $pass 项，失败 $fail 项\n";

// 清理
foreach (glob($confDir . '/*.php') as $f) { @unlink($f); }
@rmdir($confDir);
@unlink($tmpApp . '/config/app.php');
@unlink($tmpApp . '/config/index.html');
@rmdir($tmpApp . '/config');
@rmdir($tmpRoot);
exit($fail ? 1 : 0);