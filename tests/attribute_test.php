<?php
/**
 * 请求方法属性测试（PHP 8）：#[Get] / #[Post] / #[Method(...)]
 * 运行：php tests\attribute_test.php
 */
require dirname(__DIR__).'/fastphp/helpers.php';
require dirname(__DIR__).'/fastphp/tools/attribute/Method.php';
require dirname(__DIR__).'/fastphp/tools/attribute/Post.php';

class AttributeFixture {

	#[\fast\tools\attribute\Post]
	public function save(){}

	#[\fast\tools\attribute\Get]
	public function show(){}

	#[\fast\tools\attribute\Method('POST', 'PUT')]
	public function update(){}

	#[\fast\tools\attribute\Method(array('PATCH'))]
	public function patch(){}

	public function plain(){}
}

$pass = 0;
$fail = 0;
function ok($title, $cond, $extra = ''){
	global $pass, $fail;
	if($cond){$pass++; echo "[ OK ] {$title}\n";}
	else{$fail++; echo "[FAIL] {$title}".($extra !== '' ? "  -> {$extra}" : '')."\n";}
}

if(PHP_VERSION_ID < 80000){
	echo "SKIP：PHP ".PHP_VERSION." 不支持属性，method_attribute_methods() 按设计返回空数组\n";
	exit(0);
}

$cases = array(
	'save'   => array('POST'),
	'show'   => array('GET'),
	'update' => array('POST', 'PUT'),
	'patch'  => array('PATCH'),
	'plain'  => array(),
);
foreach($cases as $method => $expect){
	$actual = method_attribute_methods('AttributeFixture', $method);
	ok("#[{$method}] => ".($expect ? implode('/', $expect) : '无限制'), $actual === $expect, json_encode($actual));
}

$post = new \fast\tools\attribute\Post();
ok('Post 属性实例 methods = [POST]', $post->methods === array('POST'));
$multi = new \fast\tools\attribute\Method('get', array('post', 'PUT'));
ok('Method 属性参数归一化', $multi->methods === array('GET', 'POST', 'PUT'), json_encode($multi->methods));
ok('不存在的方法返回空数组', method_attribute_methods('AttributeFixture', 'nope') === array());

echo "\n结果：{$pass} 通过，{$fail} 失败\n";
exit($fail > 0 ? 1 : 0);
