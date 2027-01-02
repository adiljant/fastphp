<?php
/**
 * FastPHP 2.x 权限控制单元测试（不依赖数据库、不依赖 web 环境）
 * 运行：php tests\access_test.php
 */
define('FP_DS', DIRECTORY_SEPARATOR);
$base = dirname(__DIR__).FP_DS.'fastphp';
if(!class_exists('FastException')){class FastException extends \Exception{}}
require $base.FP_DS.'tools'.FP_DS.'Access.php';

use fast\tools\Access;

if(class_exists('fast\\Session')){\fast\Session::reset();}

$pass = 0; $fail = 0;
function ok($title, $cond, $extra = ''){
	global $pass, $fail;
	if($cond){$pass++; echo "[ OK ] {$title}\n";}
	else{$fail++; echo "[FAIL] {$title}".($extra !== '' ? "  -> {$extra}" : '')."\n";}
}
function expect_throw($fn){
	try{$fn();}catch(\FastException $e){return true;}catch(\Throwable $e){return false;}
	return false;
}

$conf = array(
	'groups' => array(
		'guest'  => array(),
		'user'   => array('post.add', 'post.edit.own', 'comment.add'),
		'editor' => array('post.*', 'comment.*'),
		'admin'  => array('*'),
	),
	'super'  => 'admin',
	'throw'  => true,
	'token'  => true,
	'ipDeny' => array('1.2.3.4', '9.9.*'),
	'ipAllow'=> array(),
);

/* ---------------- 游客 ---------------- */
$a = new Access($conf);
ok('游客 group = guest', $a->group() === 'guest');
ok('游客未登录', $a->isLogin() === false);
ok('游客 uid = 0', (string)$a->uid() === '0');
ok('游客无 post.add', $a->can('post.add') === false);
ok('游客 checkLogin 抛异常', expect_throw(function() use ($a){$a->checkLogin();}));
ok('游客 check 抛异常', expect_throw(function() use ($a){$a->check('post.add');}));
ok('游客 * 不通过', $a->can('*') === false);

/* ---------------- 普通用户 ---------------- */
$a->setUser(array('uid' => 2, 'name' => '张三', 'group' => 'user'));
ok('登录后 isLogin', $a->isLogin() === true);
ok('uid 取值', (int)$a->uid() === 2);
ok('精确权限命中', $a->can('post.edit.own') === true);
ok('未授权权限拒绝', $a->can('post.delete') === false);
ok('* 表示已登录', $a->can('*') === true);

/* ---------------- 编辑（前缀通配） ---------------- */
$a->setUser(array('uid' => 3, 'group' => 'editor'));
ok('post.* 命中 post.add', $a->can('post.add') === true);
ok('post.* 命中多级 post.edit.own', $a->can('post.edit.own') === true);
ok('查询 post.* 也成立', $a->can('post.*') === true);
ok('comment.* 命中 comment.delete', $a->can('comment.delete') === true);
ok('未授权模块拒绝', $a->can('user.manage') === false);
ok('竖线 a|b', $a->can('post.add|user.manage') === true);
ok('竖线全不中', $a->can('user.manage|role.manage') === false);
ok('与号 a&b', $a->can('post.add&user.manage') === false);
ok('与号全中', $a->can('post.add&comment.add') === true);
ok('数组任一', $a->can(array('user.manage', 'comment.add')) === true);
ok('数组全不中', $a->can(array('user.manage', 'role.manage')) === false);

/* ---------------- 超级管理员 ---------------- */
$a->setUser(array('uid' => 1, 'group' => 'admin'));
ok('admin isSuper', $a->isSuper() === true);
ok('admin 任意权限', $a->can('anything.at.all') === true);

/* ---------------- 权限字符串拆分 ---------------- */
$b = new Access(array('groups' => array('mix' => 'a.b, c.d|e.f')));
$b->setUser(array('uid' => 9, 'group' => 'mix'));
ok('字符串权限拆分 - 逗号', $b->can('a.b') === true);
ok('字符串权限拆分 - 竖线', $b->can('e.f') === true);
ok('字符串权限拆分 - 未含项', $b->can('x.y') === false);

$c = new Access(array('groups' => array('none' => '')));
$c->setUser(array('uid' => 10, 'group' => 'none'));
ok('空权限串 = 无权限', $c->rights() === array());

/* ---------------- 登录 / 退出 ---------------- */
$d = new Access(array('groups' => array('user' => array('post.add')), 'throw' => true));
$d->login(array('uid' => 7, 'group' => 'user'));
ok('login 后 isLogin', $d->isLogin() === true);
$sessUser = \fast\Session::getRaw('user');
ok('login 写入 session', is_array($sessUser) && (int)$sessUser['uid'] === 7);
$d->logout();
ok('logout 后未登录', $d->isLogin() === false);

/* ---------------- 资源归属 ---------------- */
$e = new Access($conf);
$e->setUser(array('uid' => 2, 'group' => 'editor'));
ok('checkOwner 本人通过', $e->checkOwner(2) === true);
ok('checkOwner 他人拒绝', expect_throw(function() use ($e){$e->checkOwner(3);}));
$e->setUser(array('uid' => 1, 'group' => 'admin'));
ok('checkOwner 超管放行', $e->checkOwner(999) === true);
$e->setUser(array('uid' => 2, 'group' => 'user'));
ok('checkOwner 未登录拒绝', expect_throw(function(){
	$f = new Access(array('throw' => true));
	$f->checkOwner(2);
}));

/* ---------------- CSRF token ---------------- */
$t = new Access(array('token' => true, 'throw' => true, 'tokenOnce' => true));
$tk = $t->token('post_add');
ok('token 长度 32', strlen($tk) === 32, $tk);
ok('同动作重复取相同', $t->token('post_add') === $tk);
ok('不同动作不同', $t->token('comment_add') !== $tk);
ok('不同动作各自有效', strlen($t->token('comment_add')) === 32);

$_POST['_token'] = $tk;
ok('正确 token 通过', $t->checkToken('post_add') === true);
ok('一次性 token 用完失效', expect_throw(function() use ($t, $tk){
	$_POST['_token'] = $tk;
	$t->checkToken('post_add');
}));
$_POST['_token'] = 'deadbeef';
ok('错误 token 拒绝', expect_throw(function() use ($t){$t->checkToken('comment_add');}));
unset($_POST['_token']);

$t2 = new Access(array('token' => true, 'throw' => true, 'tokenOnce' => false));
$tk2 = $t2->token('edit');
$_POST['_token'] = $tk2;
ok('可复用 token 第一次', $t2->checkToken('edit') === true);
ok('可复用 token 第二次', $t2->checkToken('edit') === true);
unset($_POST['_token']);

$t3 = new Access(array('token' => false, 'throw' => true));
ok('未启用 CSRF 直接放行', $t3->checkToken('any') === true);

$t4 = new Access(array('token' => true, 'throw' => true));
$field = $t4->tokenField('demo');
ok('tokenField 含隐藏域', strpos($field, 'type="hidden"') !== false && strpos($field, 'name="_token"') !== false);

/* ---------------- IP ---------------- */
$ip = new Access(array('throw' => true, 'ipDeny' => array('1.2.3.4', '9.9.*'), 'ipAllow' => array()));
ok('IP 通配命中', $ip->ipInList('9.9.9.9', array('9.9.*')) === true);
ok('IP 通配不中', $ip->ipInList('8.8.8.8', array('9.9.*')) === false);
ok('CIDR 命中', $ip->ipInList('10.0.0.9', array('10.0.0.0/8')) === true);
ok('CIDR 不中', $ip->ipInList('11.0.0.9', array('10.0.0.0/8')) === false);
ok('CIDR /32', $ip->ipInList('192.168.1.5', array('192.168.1.5/32')) === true);
ok('精确 IP', $ip->ipInList('1.2.3.4', array('1.2.3.4')) === true);

$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
ok('黑名单命中拒绝', expect_throw(function() use ($ip){$ip->checkIp();}));
$_SERVER['REMOTE_ADDR'] = '8.8.8.8';
ok('黑名单未命中放行', $ip->checkIp() === true);

$ip2 = new Access(array('throw' => true, 'ipAllow' => array('10.0.0.0/8')));
ok('白名单外拒绝', expect_throw(function() use ($ip2){$ip2->checkIp();}));
$_SERVER['REMOTE_ADDR'] = '10.1.2.3';
ok('白名单内放行', $ip2->checkIp() === true);

/* ---------------- 请求方法 ---------------- */
$_SERVER['REQUEST_METHOD'] = 'GET';
$m = new Access(array('throw' => true));
ok('GET 允许', $m->checkMethod('get') === true);
ok('POST 拒绝', expect_throw(function() use ($m){$m->checkMethod('post');}));
ok('多方法允许', $m->checkMethod(array('get', 'post')) === true);

/* ---------------- 数据库权限（最后测，避免影响前面） ---------------- */
function db($table, $conf = 'db'){
	return new class {
		private $group = null;
		public function where($field, $params){
			$this->group = isset($params[0]) ? $params[0] : null;
			return $this;
		}
		public function find(){
			if($this->group === 'vip'){
				return array('name' => 'vip', 'rights' => 'vip.enter, vip.download', 'allow_ip' => '');
			}
			return null;
		}
	};
}
$dbAcc = new Access(array('db' => 'usergroup', 'throw' => true, 'groups' => array('vip' => array('nothing'))));
$dbAcc->setUser(array('uid' => 20, 'group' => 'vip'));
ok('数据库权限生效', $dbAcc->can('vip.enter') === true);
ok('数据库优先于配置', $dbAcc->can('nothing') === false);
ok('数据库未授权项拒绝', $dbAcc->can('vip.delete') === false);

$dbAcc2 = new Access(array('db' => 'usergroup', 'throw' => true, 'groups' => array('plain' => array('plain.read'))));
$dbAcc2->setUser(array('uid' => 21, 'group' => 'plain'));
ok('库中无该组时回落配置', $dbAcc2->can('plain.read') === true);

/* ---------------- 汇总 ---------------- */
echo "\n----------------------------------------\n";
echo "通过 {$pass} / ".($pass + $fail)." 项\n";
if($fail > 0){echo "失败 {$fail} 项\n"; exit(1);}
echo "全部通过\n";