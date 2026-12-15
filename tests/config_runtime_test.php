<?php
// 运行时配置：config_set() / config_reset() 与 sc()/config() 的覆盖层合并
define('FP_SHOWERROR', false);
define('FP_DEBUG', false);
$fpRoot = dirname(__DIR__);
define('FP_IN', $fpRoot . '/fastphp/');
define('FP_ROOT', $fpRoot);
define('FP_DS', DIRECTORY_SEPARATOR);
// 应用配置夹具：验证「运行时 > 应用 config > 全局 config > 出厂默认」的优先级
$tmpApp = sys_get_temp_dir() . '/fp_rtconf_' . getmypid();
@mkdir($tmpApp . '/config', 0777, true);
file_put_contents($tmpApp . '/config/db.php', "<?php return array('port'=>3307,'host'=>'10.0.0.9');");
file_put_contents($tmpApp . '/config/app.php', "<?php return array('routeFallback'=>false);");
define('FP_PATH', $tmpApp);

require $fpRoot . '/fastphp/functions.php';

$fail = 0;
$pass = 0;
function t($name, $cond){
    global $fail, $pass;
    if($cond){echo "[ OK ] $name\n";$pass++;}else{echo "[FAIL] $name\n";$fail++;}
}

// 基线：文件层
t('基线 db.host 来自应用配置', sc('db', 'host') === '10.0.0.9');
t('基线 db.port 来自应用配置', sc('db', 'port') === 3307);
t('基线 captcha.width=110', config('captcha.width') === 110);
t('基线 upload.maxSize', config('upload.maxSize') === 2097152);
t('基线 routeFallback=false', config('routeFallback') === false);

// 单键写入：返回值是写入前的有效值
$old = config_set('db.host', '10.0.0.1');
t('config_set 返回旧值 10.0.0.9', $old === '10.0.0.9');
t('写入后 sc(key1,key2) 生效', sc('db', 'host') === '10.0.0.1');
t('写入后 config(点语法) 生效', config('db.host') === '10.0.0.1');
t('写入后 config() 全量里生效', config()['db']['host'] === '10.0.0.1');
t('未涉及的 db.port 不变', sc('db', 'port') === 3307);

// 顶层散键
config_set('routeFallback', true);
t('顶层散键可覆盖', config('routeFallback') === true);

// 批量写入
$olds = config_set(array('captcha.width' => 130, 'upload.maxSize' => 1024));
t('批量写入返回旧值数组', is_array($olds) && $olds['captcha.width'] === 110 && $olds['upload.maxSize'] === 2097152);
t('批量写入 captcha.width=130', config('captcha.width') === 130);
t('批量写入 upload.maxSize=1024', config('upload.maxSize') === 1024);

// 数组值深度合并：不整体替换上一层
config_set('db', array('host' => '10.0.0.2'));
t('数组值深度合并后 host 生效', sc('db', 'host') === '10.0.0.2');
t('数组值深度合并保留 port=3307', sc('db', 'port') === 3307);

// null 是合法值
config_set('view.jump', null);
t('写入 null 后读到 null', config('view.jump') === null);

// 撤销覆盖：回落到文件层
config_set('db.host', '10.0.0.3');
$beforeRemove = config_set('db.host', null, true);
t('撤销返回撤销前的有效值', $beforeRemove === '10.0.0.3');
t('撤销后回落应用配置 10.0.0.9', sc('db', 'host') === '10.0.0.9');
t('撤销后未写过的键仍正常', config('captcha.width') === 130);

// 撤销一个从未覆盖过的键：不报错，返回当前值
$never = config_set('image.quality', null, true);
t('撤销未覆盖的键返回当前值 90', $never === 90);
t('撤销未覆盖的键不影响配置', config('image.quality') === 90);

// 已实例化的对象不回溯（文档语义）
$up = upload();
config_set('upload.maxSize', 9999999);
t('已有 Upload 实例保持旧值', $up->config('maxSize') === 1024);
t('新建 Upload 实例读到新值', upload()->config('maxSize') === 9999999);

// reset 单键
config_reset('db.host');
t('config_reset(单键) 后回落', sc('db', 'host') === '10.0.0.9');
t('config_reset(单键) 后其它覆盖仍在', config('captcha.width') === 130);

// reset 全部
config_reset();
t('config_reset 清空覆盖', config()['captcha']['width'] === 110 && config('upload.maxSize') === 2097152);
t('config_reset 后 routeFallback 回落', config('routeFallback') === false);
t('config_reset 空参返回 true', config_reset() === true);

// 空 key 与异常输入
t('空 key 返回 null', config_set('', 'x') === null);
t('批量撤销数组', is_array(config_set(array('captcha.width', 'db.port'), null, true)));

// 全量配置是数组且包含运行时未污染的文件层键
t('sc() 全量返回数组', is_array(sc()));
t('sc() 全量包含 db.host', isset(sc()['db']['host']));

// 清理夹具
foreach (glob($tmpApp . '/config/*.php') as $f) { @unlink($f); }
@rmdir($tmpApp . '/config');
@rmdir($tmpApp);

echo "通过 $pass 项，失败 $fail 项\n";
exit($fail ? 1 : 0);
