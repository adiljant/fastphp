<?php
// 验证 config/ 目录三层合并（出厂 → 全局 config/ → 应用 app/config/）
define('FP_SHOWERROR', false);
define('FP_DEBUG', false);
$fpRoot = dirname(__DIR__);
define('FP_IN', $fpRoot . '/fastphp/');
define('FP_ROOT', $fpRoot);
define('FP_DS', DIRECTORY_SEPARATOR);
// 应用配置夹具自建在临时目录：app/config/ 不入库，CI 检出后没有该目录
$tmpApp = sys_get_temp_dir() . '/fp_appconf_' . getmypid();
@mkdir($tmpApp . '/config', 0777, true);
file_put_contents($tmpApp . '/config/db.php', "<?php return array('port'=>3307,'dbname'=>'fastphp_test','pwd'=>'','charset'=>'utf8mb4');");
file_put_contents($tmpApp . '/config/cache.php', "<?php return array('pre'=>'fp_test_');");
file_put_contents($tmpApp . '/config/access.php', "<?php return array('token'=>true);");
file_put_contents($tmpApp . '/config/app.php', "<?php return array('routeFallback'=>false);");
define('FP_PATH', $tmpApp);

require $fpRoot . '/fastphp/functions.php';

$fail = 0;
$pass = 0;
function t($name, $cond){
    global $fail, $pass;
    if($cond){echo "[ OK ] $name\n";$pass++;}else{echo "[FAIL] $name\n";$fail++;}
}

// 全局 config/ 生效
t('全局 db.host', sc('db', 'host') === '127.0.0.1');
t('全局 captcha.width=110', sc('captcha', 'width') === 110);
t('全局 upload.maxSize', sc('upload', 'maxSize') === 2097152);
t('全局 image.quality=90', sc('image', 'quality') === 90);
t('全局 view.layout=null', sc('view', 'layout') === null);
t('全局 access.guest', sc('access', 'guest') === 'guest');

// 应用 app/config/ 覆盖全局
t('应用覆盖 db.port=3307', sc('db', 'port') === 3307);
t('应用覆盖 db.dbname', sc('db', 'dbname') === 'fastphp_test');
t('应用覆盖 db.pwd 为空', sc('db', 'pwd') === '');
t('应用未写的 db.charset 保留全局? 应用写了 utf8mb4', sc('db', 'charset') === 'utf8mb4');
t('应用覆盖 cache.pre', sc('cache', 'pre') === 'fp_test_');
t('应用未写的 cache.host 保留全局', sc('cache', 'host') === '127.0.0.1');
t('应用覆盖 routeFallback=false', sc('routeFallback') === false);
t('全局 allowCacheType 保留', is_array(sc('allowCacheType')) && in_array('redis', sc('allowCacheType')));
t('应用覆盖 access.token=true', sc('access', 'token') === true);

// 工具层读到的是合并结果
t('Captcha 读全局 110', (new \fast\tools\Captcha())->option('width') === 110);
t('Upload 读全局 savePath', upload()->config('savePath') === 'public/upload');
t('Image 读全局 quality', (function(){
    $src = sys_get_temp_dir().'/fp_q.png';
    $im = imagecreatetruecolor(10, 10); imagepng($im, $src); imagedestroy($im);
    return (new \fast\tools\Image($src))->option('quality') === 90;
})());

// config() 助手：点语法
t('config() 空参返回全量', is_array(config()) && count(config()) > 5);
t('config(db.host)', config('db.host') === '127.0.0.1');
t('config(captcha.ttl)', config('captcha.ttl') === 300);
t('config(view.layout)', config('view.layout') === null);
t('config(不存在) 返回 null', config('nope.nope') === null);
t('config(顶层散键)', config('routeFallback') === false);

// 目录缺失时安静返回空数组
t('config_load 缺失目录返回空数组', config_load($fpRoot . '/__none__') === array());

// 清理夹具
foreach (glob($tmpApp . '/config/*.php') as $f) { @unlink($f); }
@rmdir($tmpApp . '/config');
@rmdir($tmpApp);

echo "通过 $pass 项，失败 $fail 项\n";
exit($fail ? 1 : 0);