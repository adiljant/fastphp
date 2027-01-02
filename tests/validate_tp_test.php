<?php
require_once dirname(__DIR__) . '/fastphp/Session.php';
/**
 * 验证器测试（对齐 ThinkPHP 的验证器特性）
 * 运行：php tests\validate_tp_test.php
 */
define('FP_DS', DIRECTORY_SEPARATOR);
$base = dirname(__DIR__).FP_DS.'fastphp';
if(!class_exists('FastException')){
	class FastException extends \Exception{}
}
require $base.FP_DS.'tools'.FP_DS.'ValidateException.php';
require $base.FP_DS.'tools'.FP_DS.'Validate.php';

use fast\tools\Validate;

$pass = 0; $fail = 0;
function ok($title, $cond, $extra = ''){
	global $pass, $fail;
	if($cond){$pass++; echo "[ OK ] {$title}\n";}
	else{$fail++; echo "[FAIL] {$title}".($extra !== '' ? "  -> {$extra}" : '')."\n";}
}

/* ---------------- 1. 验证规则 ---------------- */
$v = Validate::make(array('name' => 'require|max:5'));
ok('字符串规则 require 通过', $v->check(array('name' => 'abc')) === true);
ok('字符串规则 max 拦截', (new Validate(array('name' => 'require|max:5')))->check(array('name' => 'abcdef')) === false);

$v = new Validate(array('name' => array('require', 'max' => 5)));
ok('数组规则（关联写法）', $v->check(array('name' => 'abc')) === true);

$v = new Validate(array('name' => array('require', 'max:5')));
ok('数组规则（列表写法）', $v->check(array('name' => 'abcdef')) === false);

$v = new Validate(array('pwd' => array(function($value, $data, $field){
	return $value === 'secret' ? true : '密码不对';
})));
ok('闭包规则通过', $v->check(array('pwd' => 'secret')) === true);
$v2 = new Validate(array('pwd' => array(function($value){return $value === 'secret' ? true : '密码不对';})));
ok('闭包规则失败并回填文案', $v2->check(array('pwd' => 'x')) === false && $v2->getError() === '密码不对');

/* ---------------- 2. 错误信息 ---------------- */
$v = new Validate(array('name' => 'require'), array('name' => '名称必须填写'));
ok('字段级错误信息', $v->check(array()) === false && $v->getError() === '名称必须填写');

$v = new Validate(array('name' => 'max:5'), array('name.max' => '名称最多 5 个字'));
ok('规则级错误信息', $v->check(array('name' => 'abcdef')) === false && $v->getError() === '名称最多 5 个字');

$v = new Validate(array('name' => 'require'));
$v->field(array('name' => '用户名'));
ok(':field 使用字段描述', $v->check(array()) === false && strpos($v->getError(), '用户名') !== false, $v->getError());

$v = (new Validate(array('name' => 'require', 'email' => 'email')))->batch();
ok('批量验证收集多条', $v->check(array('name' => '', 'email' => 'x')) === false && count($v->getErrors()) === 2);

/* ---------------- 3. 验证场景 ---------------- */
$v = Validate::make(array(
	'name'  => 'require|max:20',
	'email' => 'email',
	'mobile'=> 'mobile',
));
$v->scene('edit', array('name'));
ok('场景只验证列出的字段', $v->check(array('name' => 'ok', 'email' => 'bad')) === true);

$v2 = Validate::make(array(
	'name'  => 'require|max:20',
	'email' => 'email',
));
$v2->scene('api', array('name' => 'require|max:3'));
ok('场景内覆盖规则', $v2->check(array('name' => 'abcd')) === false);

/* ---------------- 4. 动态 only / remove / append ---------------- */
$v = Validate::make(array('a' => 'require', 'b' => 'require', 'c' => 'require'));
$v->only(array('a'));
ok('only 只验证指定字段', $v->check(array('a' => 1)) === true);

$v = Validate::make(array('a' => 'require', 'b' => 'require'));
$v->remove(array('b'));
ok('remove 排除字段', $v->check(array('a' => 1)) === true);

$v = Validate::make(array('a' => 'require'));
$v->append('a', 'max:3');
ok('append 追加规则生效', $v->check(array('a' => 'abcd')) === false);

/* ---------------- 5. 内置规则 ---------------- */
$cases = array(
	array('integer', '123', true),      array('integer', '12.3', false),
	array('float', '12.3', true),       array('float', 'abc', false),
	array('boolean', '1', true),        array('boolean', 'yes2', false),
	array('number', '3.14', true),      array('number', 'pi', false),
	array('array', array(1), true),     array('array', 'x', false),
	array('json', '{"a":1}', true),     array('json', '{a:1}', false),
	array('accepted', 'on', true),      array('accepted', 'no', false),
	array('email', 'a@b.com', true),    array('email', 'a@@b', false),
	array('mobile', '13800001111', true), array('mobile', '12345', false),
	array('url', 'https://a.com/x', true), array('url', 'a.com', false),
	array('ip', '192.168.1.1', true),   array('ip', '999.1.1.1', false),
	array('ipv4', '10.0.0.1', true),    array('ipv4', '::1', false),
	array('ipv6', '::1', true),         array('ipv6', '10.0.0.1', false),
	array('macAddr', '00:11:22:33:44:55', true), array('macAddr', '00-11-22', false),
	array('date', '2026-12-12', true),  array('date', 'not-a-date', false),
	array('dateFormat:Y-m-d', '2026-12-12', true), array('dateFormat:Y-m-d', '2026/12/12', false),
	array('alpha', 'abc', true),        array('alpha', 'ab1', false),
	array('alphaNum', 'ab12', true),    array('alphaNum', 'ab-12', false),
	array('alphaDash', 'ab-12_', true), array('alphaDash', 'ab 12', false),
	array('chs', '验证器', true),        array('chs', 'abc', false),
	array('chsAlpha', '验证a', true),    array('chsAlpha', '验证1', false),
	array('chsAlphaNum', '验证1', true), array('chsAlphaNum', '验证 1', false),
	array('chsDash', '验证-1_', true),   array('chsDash', '验证 1', false),
	array('lower', 'abc', true),        array('lower', 'Abc', false),
	array('upper', 'ABC', true),        array('upper', 'AbC', false),
	array('xdigit', '1a2F', true),      array('xdigit', 'zz', false),
	array('cntrl', "\n\t", true),       array('cntrl', 'a', false),
	array('graph', 'abc!', true),       array('graph', "ab c", false),
	array('space', "  \t", true),       array('space', 'a b', false),
	array('in:a,b', 'a', true),         array('in:a,b', 'c', false),
	array('notIn:a,b', 'c', true),      array('notIn:a,b', 'a', false),
	array('between:1,10', '5', true),   array('between:1,10', '11', false),
	array('notBetween:1,10', '11', true), array('notBetween:1,10', '5', false),
	array('length:2,4', 'abc', true),   array('length:2,4', 'abcde', false),
	array('max:3', 'abc', true),        array('max:3', 'abcd', false),
	array('min:3', 'abc', true),        array('min:3', 'ab', false),
	array('eq:5', '5', true),           array('eq:5', '6', false),
	array('gt:5', '6', true),           array('gt:5', '5', false),
	array('egt:5', '5', true),          array('egt:5', '4', false),
	array('lt:5', '4', true),           array('lt:5', '5', false),
	array('elt:5', '5', true),          array('elt:5', '6', false),
	array('regex:/^\d+$/', '123', true), array('regex:/^\d+$/', '12a', false),
);
foreach($cases as $c){
	list($rule, $value, $expect) = $c;
	$v = new Validate(array('f' => $rule));
	$got = $v->check(array('f' => $value));
	ok('规则 '.$rule.' ← '.var_export($value, true), $got === $expect, $v->getError());
}

// 关联字段：confirm / different / requireIf / requireWith
$v = new Validate(array('pwd' => 'require|confirm:pwd2'));
ok('confirm 两次输入一致', $v->check(array('pwd' => 'a', 'pwd2' => 'a')) === true);
ok('confirm 不一致被拦', $v->check(array('pwd' => 'a', 'pwd2' => 'b')) === false);

$v = new Validate(array('a' => 'different:b'));
ok('different 不同值通过', $v->check(array('a' => 1, 'b' => 2)) === true);

$v = new Validate(array('note' => 'requireIf:type,1'));
ok('requireIf 未命中条件时放行', $v->check(array('type' => '2', 'note' => '')) === true);
ok('requireIf 命中条件时必填', $v->check(array('type' => '1', 'note' => '')) === false);

$v = new Validate(array('reason' => 'requireWith:title'));
ok('requireWith 关联字段为空时放行', $v->check(array('title' => '', 'reason' => '')) === true);
ok('requireWith 关联字段有值时必填', $v->check(array('title' => 'x', 'reason' => '')) === false);

/* ---------------- 6. 文件规则 ---------------- */
// 夹具必须是真实图片：image 规则现在会解析文件头（getimagesize），
// 原先拿 __FILE__（PHP 源码）冒充 a.png 能通过，正是这个修复要拦的伪造场景。
$fpTmpPng = sys_get_temp_dir().'/fp_validate_'.getmypid().'.png';
$fpIm = imagecreatetruecolor(8, 8);
imagepng($fpIm, $fpTmpPng);
imagedestroy($fpIm);
$file = array('name' => 'a.png', 'tmp_name' => $fpTmpPng, 'size' => filesize($fpTmpPng), 'type' => 'image/png', 'error' => 0);
$v = new Validate(array('avatar' => 'file|image|fileExt:png,jpg|fileSize:2048'));
ok('文件四项规则通过', $v->check(array('avatar' => $file)) === true, $v->getError());

$v = new Validate(array('avatar' => 'fileExt:gif'));
ok('fileExt 拒绝不存在的后缀', $v->check(array('avatar' => $file)) === false);

$v = new Validate(array('avatar' => 'fileSize:0'));
ok('fileSize 超出限制被拦', $v->check(array('avatar' => $file)) === false);

// 伪造 size 的绕过：真实文件比限制大，但客户端上报 size 很小
$fpBig = sys_get_temp_dir().'/fp_validate_big_'.getmypid().'.bin';
file_put_contents($fpBig, str_repeat('x', 8192));
$fake = array('name' => 'b.png', 'tmp_name' => $fpBig, 'size' => 100, 'type' => 'image/png', 'error' => 0);
$v = new Validate(array('avatar' => 'fileSize:1'));
ok('filesize 拒绝伪造的客户端 size', $v->check(array('avatar' => $fake)) === false, $v->getError());

// 伪装成 .png 的 PHP 源码：image 规则必须拦下
$fakeImg = array('name' => 'c.png', 'tmp_name' => __FILE__, 'size' => 100, 'type' => 'image/png', 'error' => 0);
$v = new Validate(array('avatar' => 'image'));
ok('image 拒绝伪装成 png 的脚本文件', $v->check(array('avatar' => $fakeImg)) === false, $v->getError());
@unlink($fpTmpPng);
@unlink($fpBig);

/* ---------------- 7. 自定义扩展规则 ---------------- */
Validate::extend('even', function($value, $rule, $data, $field){
	return ((int)$value % 2 === 0) ? true : $field.' 必须是偶数';
});
$v = new Validate(array('n' => 'even'));
ok('extend 注册规则通过', $v->check(array('n' => 4)) === true);
$v2 = new Validate(array('n' => 'even'));
ok('extend 自定义错误文案', $v2->check(array('n' => 5)) === false && $v2->getError() === 'n 必须是偶数');

/* ---------------- 8. 表单令牌 ---------------- */
\fast\Session::setRaw('__token__', 'abc123');
$v = new Validate(array('__token__' => 'require|token'));
ok('令牌一致通过', $v->check(array('__token__' => 'abc123')) === true);
ok('令牌不一致被拦', (new Validate(array('__token__' => 'token')))->check(array('__token__' => 'xxx')) === false);
ok('令牌缺失被拦', (new Validate(array('__token__' => 'token')))->check(array()) === false);
\fast\Session::clear();

/* ---------------- 9. 对象数据 ---------------- */
$v = new Validate(array('name' => 'require'));
ok('非数组数据直接返回 false', $v->check('not-array') === false);

echo "----------------------------\n";
echo "通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail > 0 ? 1 : 0);