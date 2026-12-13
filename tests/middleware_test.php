<?php
// 中间件管道自检：顺序、短路、闭包、对象、缺失类、路由级配置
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
$GLOBALS['mw_log'] = array();

class MwA {
    public function handle($request, $next){
        $GLOBALS['mw_log'][] = 'A';
        return $next();
    }
}
class MwB {
    public function handle($request, $next){
        $GLOBALS['mw_log'][] = 'B';
        return $next();
    }
}
class MwStop {
    public function handle($request, $next){
        $GLOBALS['mw_log'][] = 'stop';
        return 'blocked';
    }
}

$req = request();

// 1. 顺序：A → B → core
$GLOBALS['mw_log'] = array();
$out = middleware_pipeline(array('MwA', 'MwB'), $req, function(){
    $GLOBALS['mw_log'][] = 'core';
    return 'done';
});
t('管道顺序 A→B→core', $GLOBALS['mw_log'] === array('A', 'B', 'core'));
t('返回值透传', $out === 'done');

// 2. 短路：MwStop 返回字符串，core 不执行
$GLOBALS['mw_log'] = array();
$out2 = middleware_pipeline(array('MwA', 'MwStop'), $req, function(){
    $GLOBALS['mw_log'][] = 'core';
    return 'done';
});
t('中间件可短路', $out2 === 'blocked' && $GLOBALS['mw_log'] === array('A', 'stop'));

// 3. 闭包中间件
$GLOBALS['mw_log'] = array();
$out3 = middleware_pipeline(array(function($r, $next){
    $GLOBALS['mw_log'][] = 'closure';
    return $next();
}), $req, function(){
    $GLOBALS['mw_log'][] = 'core';
});
t('闭包中间件', $GLOBALS['mw_log'] === array('closure', 'core'));

// 4. 对象实例
$GLOBALS['mw_log'] = array();
middleware_pipeline(array(new MwB()), $req, function(){
    $GLOBALS['mw_log'][] = 'core';
});
t('对象实例中间件', $GLOBALS['mw_log'] === array('B', 'core'));

// 5. 空管道直接执行 core
$out5 = middleware_pipeline(array(), $req, function(){return 'raw';});
t('空管道等于 core', $out5 === 'raw');

// 6. 不存在的中间件类抛 FastException
$thrown = false;
try{
    middleware_pipeline(array('NoSuchMiddleware'), $req, function(){});
}catch(\FastException $e){
    $thrown = true;
}
t('缺失中间件抛 FastException', $thrown);

// 7. router.php 第三项 middleware 被收集
$list = middleware_resolve('index', 'api', array('middleware' => array('MwB')));
t('router extra 中间件被收集', in_array('MwB', $list, true) && end($list) === 'MwB');

// 8. 非法中间件（无 handle）抛异常
$thrown2 = false;
try{
    middleware_pipeline(array(new stdClass()), $req, function(){});
}catch(\FastException $e){
    $thrown2 = true;
}
t('非法中间件抛异常', $thrown2);

echo "通过 $pass 项，失败 $fail 项\n";
exit($fail ? 1 : 0);
