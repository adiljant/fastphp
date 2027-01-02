<?php
require_once dirname(__DIR__) . '/fastphp/Session.php';
/**
 * 验证器 captcha 规则测试
 * 运行：php tests\captcha_validate_test.php
 */
define('FP_DS', DIRECTORY_SEPARATOR);
if(!defined('FP_IN')){define('FP_IN', dirname(__DIR__).FP_DS.'fastphp'.FP_DS);}
if(!class_exists('FastException')){
	class FastException extends \Exception{}
}
// 最小配置桩：让 Captcha 能读到 ttl / session
if(!function_exists('sc')){
	function sc($key = null){
		$all = array('captcha' => array('session' => 'fp_captcha', 'ttl' => 300));
		if($key === null){return $all;}
		$keys = explode('.', $key);
		$val = $all;
		foreach($keys as $k){
			if(!is_array($val) || !array_key_exists($k, $val)){return array();}
			$val = $val[$k];
		}
		return $val;
	}
}

$base = FP_IN.'tools'.FP_DS;
require $base.'ValidateException.php';
require $base.'Validate.php';
require $base.'Captcha.php';

use fast\tools\Validate;

$pass = 0; $fail = 0;
function ok($title, $cond, $extra = ''){
	global $pass, $fail;
	if($cond){$pass++; echo "[ OK ] {$title}\n";}
	else{$fail++; echo "[FAIL] {$title}".($extra !== '' ? "  -> {$extra}" : "")."\n";}
}

/* ---------------- 1. 正确 / 错误 / 空值 ---------------- */
\fast\Session::clear(); \fast\Session::setRaw('fp_captcha', array('code' => 'ab3d', 'time' => time()));
$v = new Validate(array('captcha' => 'require|captcha'));
ok('正确验证码通过', $v->check(array('captcha' => 'ab3d')) === true, $v->getError());
ok('通过后立即销毁（防重复提交）', \fast\Session::getRaw('fp_captcha') === null);

\fast\Session::clear(); \fast\Session::setRaw('fp_captcha', array('code' => 'ab3d', 'time' => time()));
$v = new Validate(array('captcha' => 'captcha'));
ok('错误验证码被拦', $v->check(array('captcha' => 'zzzz')) === false);
ok('错误验证码不销毁答案', \fast\Session::getRaw('fp_captcha') !== null);

$v = new Validate(array('captcha' => 'captcha'));
ok('空值被拦', $v->check(array('captcha' => '')) === false);
ok('字段缺失被拦', $v->check(array()) === false);

/* ---------------- 2. 大小写不敏感 ---------------- */
\fast\Session::clear(); \fast\Session::setRaw('fp_captcha', array('code' => 'abcd', 'time' => time()));
$v = new Validate(array('captcha' => 'captcha'));
ok('大小写不敏感', $v->check(array('captcha' => 'ABCD')) === true);

/* ---------------- 3. 自定义 session 键（规则参数） ---------------- */
\fast\Session::clear(); \fast\Session::setRaw('login_captcha', array('code' => 'x9y7', 'time' => time()));
$v = new Validate(array('captcha' => 'captcha:login_captcha'));
ok('规则参数指定 session 键', $v->check(array('captcha' => 'x9y7')) === true);
ok('指定键通过后同样销毁', \fast\Session::getRaw('login_captcha') === null);

/* ---------------- 4. 过期 ---------------- */
\fast\Session::clear(); \fast\Session::setRaw('fp_captcha', array('code' => 'ab3d', 'time' => time() - 400));
$v = new Validate(array('captcha' => 'captcha'));
ok('超过 ttl 视为失效', $v->check(array('captcha' => 'ab3d')) === false);
ok('过期答案被清掉', \fast\Session::getRaw('fp_captcha') === null);

/* ---------------- 5. 多验证码共存 ---------------- */
\fast\Session::clear();
\fast\Session::setRaw('fp_captcha', array('code' => 'aaa1', 'time' => time()));
\fast\Session::setRaw('login_captcha', array('code' => 'bbb2', 'time' => time()));
$v1 = new Validate(array('captcha' => 'captcha'));
$v2 = new Validate(array('captcha' => 'captcha:login_captcha'));
ok('两个键互不影响（登录）', $v1->check(array('captcha' => 'aaa1')) === true);
ok('两个键互不影响（默认键仍在）', \fast\Session::getRaw('login_captcha') !== null && \fast\Session::getRaw('fp_captcha') === null);

/* ---------------- 6. 自定义错误信息 ---------------- */
\fast\Session::clear(); \fast\Session::setRaw('fp_captcha', array('code' => 'ab3d', 'time' => time()));
$v = new Validate(array('captcha' => 'captcha'), array('captcha.captcha' => '请填写正确的图形验证码'));
ok('自定义错误文案生效', $v->check(array('captcha' => 'nope')) === false && $v->getError() === '请填写正确的图形验证码', $v->getError());

\fast\Session::clear();

echo "----------------------------\n";
echo "通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail > 0 ? 1 : 0);
