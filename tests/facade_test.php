<?php
// 门面类自检：fast\Session / fast\Cookie / fast\Cache / fast\Db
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

// ---------- Session ----------
\fast\Session::start();
t('Session 启动', \fast\Session::started() === true);
\fast\Session::set('uid', 7);
t('Session set/get', \fast\Session::get('uid') === 7);
t('Session has', \fast\Session::has('uid') === true);
t('Session get 默认值', \fast\Session::get('none', 'def') === 'def');
\fast\Session::flash('msg', '保存成功');
t('Session flash 首次可读', \fast\Session::get('msg') === '保存成功');
t('Session flash 读后消失', \fast\Session::has('msg') === false);
\fast\Session::set('tmp', 1);
t('Session pull 取后删除', \fast\Session::pull('tmp') === 1 && !\fast\Session::has('tmp'));
t('Session all 返回数组', is_array(\fast\Session::all()));
\fast\Session::delete('uid');
t('Session delete', \fast\Session::has('uid') === false);
\fast\Session::clear();
t('Session clear', \fast\Session::all() === array());

$cookie = \fast\Session::cookieParams();
t('Session cookie HttpOnly', !empty($cookie['httponly']));
t('Session cookie SameSite=Lax', isset($cookie['samesite']) && $cookie['samesite'] === 'Lax');
t('Session cookie path=/', isset($cookie['path']) && $cookie['path'] === '/');

// ---------- Cookie ----------
$_COOKIE = array();
\fast\Cookie::set('token', 'abc');
t('Cookie 同步 $_COOKIE', \fast\Cookie::get('token') === 'abc');
t('Cookie has', \fast\Cookie::has('token') === true);
t('Cookie 默认值', \fast\Cookie::get('none', 'x') === 'x');
\fast\Cookie::forever('keep', 'v1');
t('Cookie forever', \fast\Cookie::get('keep') === 'v1');
\fast\Cookie::delete('token');
t('Cookie delete', \fast\Cookie::has('token') === false);
\fast\Cookie::clear();
t('Cookie clear', \fast\Cookie::get('keep', null) === null);

// ---------- Cache ----------
$key = 'facade_test_'.uniqid();
\fast\Cache::set($key, array('a' => 1), 60);
t('Cache set/get 数组', \fast\Cache::get($key) === array('a' => 1));
t('Cache has', \fast\Cache::has($key) === true);
\fast\Cache::inc('facade_inc_'.uniqid());
$ik = 'facade_inc_fixed';
\fast\Cache::delete($ik);
\fast\Cache::inc($ik);
\fast\Cache::inc($ik);
t('Cache inc 累加', (int)\fast\Cache::get($ik) === 2);
\fast\Cache::dec($ik);
t('Cache dec 递减', (int)\fast\Cache::get($ik) === 1);
$rk = 'facade_remember_'.uniqid();
$v1 = \fast\Cache::remember($rk, function(){return 'hit';}, 60);
$v2 = \fast\Cache::remember($rk, function(){return 'miss';}, 60);
t('Cache remember 命中缓存', $v1 === 'hit' && $v2 === 'hit');
\fast\Cache::delete($key);
t('Cache delete', \fast\Cache::has($key) === false);
\fast\Cache::delete($ik); \fast\Cache::delete($rk);

// ---------- Db（不连库，只验门面与配置） ----------
t('Db 读配置 host', \fast\Db::getConfig('host') === '127.0.0.1');
// prefix 来自配置（本地 app/config/db.php 与 CI 全局 config/db.php 可能不同），断言一致性而不是写死
$confPrefix = config('db.pre');
t('Db 读配置 prefix', \fast\Db::getTablePrefix() === (is_null($confPrefix) ? '' : $confPrefix));
t('Db 读取不存在的配置返回 null', \fast\Db::getConfig('nope') === null);
t('Db 门面实例是 tools\Table', \fast\Db::name('article') instanceof \fast\tools\Table);

// ---------- 顶层别名 ----------
t('fast\Validate 可用', class_exists('fast\Validate'));
t('fast\Request 可用', class_exists('fast\Request'));
t('fast\Response 可用', class_exists('fast\Response'));
t('fast\View 可用', class_exists('fast\View'));
t('fast\Image 可用', class_exists('fast\Image'));

\fast\Cache::clear();          // 清掉本次测试写入的缓存文件，避免污染仓库
echo "通过 $pass 项，失败 $fail 项\n";
exit($fail ? 1 : 0);
