<?php
/**
 * FastPHP 2.0 单元测试（不依赖数据库）
 * 运行：php tests\unit_test.php
 */
define('FP_DS', DIRECTORY_SEPARATOR);
$base = dirname(__DIR__).FP_DS.'FastPHP';
if(!class_exists('FastException')){
	class FastException extends \Exception{}
}
require $base.FP_DS.'tools'.FP_DS.'Connection.php';
require $base.FP_DS.'tools'.FP_DS.'Query.php';
require $base.FP_DS.'tools'.FP_DS.'Collection.php';
require $base.FP_DS.'tools'.FP_DS.'Model.php';
require $base.FP_DS.'tools'.FP_DS.'Validate.php';
require $base.FP_DS.'tools'.FP_DS.'Request.php';
require $base.FP_DS.'tools'.FP_DS.'Response.php';

use FastPHP\tools\Collection;
use FastPHP\tools\Validate;
use FastPHP\tools\Request;
use FastPHP\tools\Response;

$pass = 0; $fail = 0;
function ok($title, $cond, $extra = ''){
	global $pass, $fail;
	if($cond){$pass++; echo "[ OK ] {$title}\n";}
	else{$fail++; echo "[FAIL] {$title}".($extra !== '' ? "  -> {$extra}" : '')."\n";}
}

/* ---------------- 数据集 ---------------- */
$c = new Collection(array(3, 1, 2));
ok('Collection count', count($c) === 3);
ok('Collection 数组访问', $c[0] === 3);
ok('Collection first/last', $c->first() === 3 && $c->last() === 2);
ok('Collection column 风格取值', $c->sum() === 6);
$mapped = $c->map(function($v){return $v * 2;})->all();
ok('Collection map', $mapped === array(6, 2, 4));
$filtered = $c->filter(function($v){return $v > 1;})->all();
ok('Collection filter + values', $filtered === array(3, 2));
ok('Collection json', json_encode($c) === '[3,1,2]');

/* ---------------- 验证器 ---------------- */
$v = Validate::make(array(
	'name'  => 'require|max:5',
	'email' => 'require|email',
	'age'   => 'integer|between:1,120',
	'mobile'=> 'mobile',
));
ok('验证器：合法数据通过', $v->check(array('name' => '张三', 'email' => 'a@b.com', 'age' => 20, 'mobile' => '13800138000')));
ok('验证器：空值被拦截', !$v->check(array('name' => '', 'email' => 'a@b.com', 'age' => 20)));
ok('验证器：错误文案', strpos($v->getError(), 'name') !== false, $v->getError());
ok('验证器：邮箱格式', !$v->check(array('name' => '张三', 'email' => 'not-mail', 'age' => 20)));

$v2 = Validate::make(array('age' => 'integer|between:1,120'))->batch();
$v2->check(array('age' => 200));
ok('验证器：between 越界', !$v2->check(array('age' => 200)));

$v3 = Validate::make(array(
	'name'  => 'require',
	'age'   => 'integer',
	'title' => 'require',
))->scene('edit', array('name', 'age'));
ok('验证器：场景只校验指定字段', $v3->check(array('name' => 'x', 'age' => 1)));

$v4 = Validate::make(array('pwd' => 'require|confirm:pwd2'));
ok('验证器：confirm 一致', $v4->check(array('pwd' => '123456', 'pwd2' => '123456')));
ok('验证器：confirm 不一致', !$v4->check(array('pwd' => '123456', 'pwd2' => '123')));

/* ---------------- 模型 ---------------- */
class User extends \FastPHP\tools\Model {
	protected $table = 'user';
	protected $pk    = 'id';
	protected $autoWriteTimestamp = true;
	protected $casts = array('age' => 'int', 'score' => 'float', 'status' => 'bool', 'tags' => 'json');
	protected $json  = array('extra');
	protected $map   = array('user_name' => 'name');
	protected $hidden = array('password');

	protected function getTitleAttr($value){return strtoupper((string)$value);}
	protected function setNameAttr($value){return trim((string)$value);}
	protected function onBeforeInsert($model){$model->setAttr('hooked', 1);}

	public function testTimestamp($type){$this->applyTimestamp($type);}
	public function testFire($event){$this->fire($event);}
}

$m = new User();
$m->setRawData(array(
	'id' => 1,
	'user_name' => 'FastPHP',
	'password' => 'secret',
	'age' => '18',
	'score' => '9.5',
	'status' => '1',
	'tags' => '["a","b"]',
	'extra' => '{"k":"v"}',
	'title' => 'hello',
));
ok('模型：int 转换', $m->age === 18);
ok('模型：float 转换', $m->score === 9.5);
ok('模型：bool 转换', $m->status === true);
ok('模型：json 字段', $m->tags === array('a', 'b'));
ok('模型：JSON 字段 extra', $m->extra === array('k' => 'v'));
ok('模型：获取器', $m->title === 'HELLO');
ok('模型：字段映射读取', $m->name === 'FastPHP');

$arr = $m->toArray();
ok('模型：toArray 使用别名', isset($arr['name']) && $arr['name'] === 'FastPHP');
ok('模型：hidden 字段被隐藏', !isset($arr['password']));
ok('模型：toArray 中获取器生效', $arr['title'] === 'HELLO');

$m->setAttr('name', '  ab  ');
ok('模型：修改器（映射别名写入）', $m->getData()['name'] === 'ab');

$m->testTimestamp('insert');
ok('模型：自动时间戳 insert', !empty($m->getData()['create_time']) && !empty($m->getData()['update_time']));
$m->testFire('before_insert');
ok('模型：事件 onBeforeInsert', $m->getData()['hooked'] === 1);

ok('模型：数组访问', $m['age'] === 18);
ok('模型：json 输出', strpos($m->toJson(), '"name":"ab"') !== false, $m->toJson());

/* ---------------- 请求 / 响应 ---------------- */
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/admin/user/index?id=9';
$req = new Request(array('id' => 9, 'kw' => 'abc'), array('title' => 'hi', '_method' => 'PUT'));
ok('请求：方法覆盖', $req->method() === 'PUT');
ok('请求：get', $req->get('id') === 7 || $req->get('id') === 9);
ok('请求：post', $req->post('title') === 'hi');
ok('请求：param 合并', $req->param('kw') === 'abc');
ok('请求：has', $req->has('title') === true && $req->has('none') === false);
ok('请求：only', $req->only(array('title')) === array('title' => 'hi'));

$res = Response::json(array('name' => '中文', 'url' => 'http://a.com/x'));
ok('响应：json 头', $res->getHeaders()['Content-Type'] === 'application/json; charset=utf-8');
ok('响应：中文不转义', strpos((string)$res, '中文') !== false);
ok('响应：状态码', Response::make('', 404)->getCode() === 404);
$r2 = Response::make('x')->code(201)->header('X-Test', '1');
ok('响应：链式设置', $r2->getCode() === 201 && $r2->getHeaders()['X-Test'] === '1');

echo "\n----------------------------\n";
echo "通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail > 0 ? 1 : 0);