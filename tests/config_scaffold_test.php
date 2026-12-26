<?php
// 验证脚手架：新项目首次运行会生成 config/ 与 app/config/
$fpRoot = dirname(__DIR__);
define('FP_SHOWERROR', false);
define('FP_DEBUG', false);
$tmpRoot = sys_get_temp_dir() . '/fp_root_' . getmypid();
$tmpApp  = sys_get_temp_dir() . '/fp_app_' . getmypid();
@mkdir($tmpRoot, 0777, true);
@mkdir($tmpApp, 0777, true);

define('FP_IN', $fpRoot . '/fastphp/');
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

require $fpRoot . '/fastphp/functions.php';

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
t('生成文件数 = 模板数', count(glob($confDir . '/*.php')) === count(glob($fpRoot . '/fastphp/templates/config/*.php')));
t('生成 log.php', is_file($confDir . '/log.php'));

// config_load() 是「文件名即配置项名」：markdown.php 返回的数组整体成为 sc('markdown')，
// 所以文件里必须直接平铺键，不能再套一层 'markdown'（多套一层会让用户改配置静默不生效）。
$md = include $confDir . '/markdown.php';
t('markdown.php 平铺键（sc(markdown) 直接可读）', !isset($md['markdown']) && array_key_exists('allowHtml', $md) && array_key_exists('breaks', $md));

$appGen = include $confDir . '/app.php';
t('app.php 含 middleware.global 段', isset($appGen['middleware']['global']));

$drift = array();
foreach (glob($fpRoot . '/config/*.php') as $cf) {
    if (basename($cf) === 'db.local.php') { continue; }   // 本机凭据文件，不属于模板对照范围
    $tpl = $fpRoot . '/fastphp/templates/config/' . basename($cf);
    if (!is_file($tpl)) { $drift[] = basename($cf); continue; }
    $ka = array_keys((array)include $cf);
    $kb = array_keys((array)include $tpl);
    sort($ka); sort($kb);
    if ($ka !== $kb) { $drift[] = basename($cf); }
}
t('模板与仓库 config 顶层键一致', count($drift) === 0);

// 已存在的值不被覆盖
file_put_contents($confDir . '/db.php', "<?php return array('host' => 'myhost');");
init_config();
$db = include $confDir . '/db.php';
t('已存在的配置不被重复生成覆盖', isset($db['host']) && $db['host'] === 'myhost');

// create_app：应用配置目录
require $fpRoot . '/fastphp/create.php';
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