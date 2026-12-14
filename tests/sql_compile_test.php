<?php
/**
 * FastPHP 2.x 离线 SQL 编译测试
 * 不连接数据库，只验证 Query 生成 SQL 与绑定参数是否正确。
 * 运行：php tests\sql_compile_test.php
 */
define('FP_DS', DIRECTORY_SEPARATOR);
$base = dirname(__DIR__).FP_DS.'fastphp';
// 框架运行时由 functions.php 提供，这里为离线测试补一个同名异常
if(!class_exists('FastException')){
	class FastException extends \Exception{}
}
require $base.FP_DS.'tools'.FP_DS.'Connection.php';
require $base.FP_DS.'tools'.FP_DS.'Query.php';

use fast\tools\Query;

$pass = 0; $fail = 0;
function check($title, $sql, $expect, $bind = null, $expectBind = null){
	global $pass, $fail;
	$ok = (trim($sql) === trim($expect));
	if($ok && !is_null($expectBind)){
		$ok = ($bind === $expectBind);
	}
	if($ok){ $pass++; echo "[ OK ] {$title}\n"; }
	else{
		$fail++;
		echo "[FAIL] {$title}\n   实际 SQL: {$sql}\n";
		if(!is_null($expectBind)){ echo "   实际绑定: ".json_encode($bind, JSON_UNESCAPED_UNICODE)."\n"; }
		echo "   期望 SQL: {$expect}\n";
		if(!is_null($expectBind)){ echo "   期望绑定: ".json_encode($expectBind, JSON_UNESCAPED_UNICODE)."\n"; }
	}
}

// 1 基础
$q = new Query('user');
check('基础 select', $q->toSql(), 'SELECT * FROM `user`');

// 2 数组条件
$q = new Query('user');
$q->where(array('status' => 1, 'age' => array('>=' => 18)));
check('数组条件 + 比较运算符', $q->toSql(), 'SELECT * FROM `user` WHERE `status` = ? AND `age` >= ?', $q->getBindings(), array(1, 18));

// 3 in / null / between
$q = new Query('user');
$q->where(array('id' => array('in' => array(1, 2, 3)), 'deleted_at' => array('null' => true), 'score' => array('between' => array(60, 100))));
check('in + null + between',
	$q->toSql(),
	'SELECT * FROM `user` WHERE `id` IN (?, ?, ?) AND `deleted_at` IS NULL AND `score` BETWEEN ? AND ?',
	$q->getBindings(), array(1, 2, 3, 60, 100));

// 4 简写 in 与 not in
$q = new Query('user');
$q->where(array('id' => array(1, 2), 'type' => array('not in' => array('a', 'b'))));
check('列表即 IN / not in',
	$q->toSql(),
	'SELECT * FROM `user` WHERE `id` IN (?, ?) AND `type` NOT IN (?, ?)',
	$q->getBindings(), array(1, 2, 'a', 'b'));

// 5 or
$q = new Query('user');
$q->where('status', 1)->whereOr(array('vip' => 1, 'score' => array('>' => 100)));
check('whereOr 组合',
	$q->toSql(),
	'SELECT * FROM `user` WHERE `status` = ? AND ( `vip` = ? OR `score` > ? )',
	$q->getBindings(), array(1, 1, 100));

// 6 条件分组
$q = new Query('user');
$q->where('status', 1)->whereGroup(function($w){ $w->where('a', 1)->orWhere('b', 2); });
check('whereGroup 嵌套',
	$q->toSql(),
	'SELECT * FROM `user` WHERE `status` = ? AND ( `a` = ? OR `b` = ? )',
	$q->getBindings(), array(1, 1, 2));

// 7 1.x 原生写法兼容
$q = new Query('user');
$q->where('id = ? and status = ?', array(7, 1));
check('1.x where(raw, bind) 兼容',
	$q->toSql(),
	'SELECT * FROM `user` WHERE id = ? and status = ?',
	$q->getBindings(), array(7, 1));

// 8 field / order / limit
$q = new Query('user');
$q->field('id, name, age')->order('id desc')->limit(10, 20);
check('字段 / 排序 / 分页',
	$q->toSql(),
	'SELECT `id`, `name`, `age` FROM `user` ORDER BY `id` DESC LIMIT 20, 10');

// 9 关联查询 SQL
$q = new Query('article', 'a');
$q->leftJoin('user u', 'a.user_id = u.id')->field('a.id, a.title, u.name')->where('a.status', 1)->order('a.id desc');
check('leftJoin',
	$q->toSql(),
	'SELECT `a`.`id`, `a`.`title`, `u`.`name` FROM `article` AS `a` LEFT JOIN `user` AS `u` ON `a`.`user_id` = `u`.`id` WHERE `a`.`status` = ? ORDER BY `a`.`id` DESC',
	$q->getBindings(), array(1));

// 10 软删除条件
$q = new Query('user');
$q->softDelete('deleted_at', 'int')->where('status', 1);
check('软删除自动条件',
	$q->toSql(),
	'SELECT * FROM `user` WHERE ( `status` = ? ) AND ( `deleted_at` IS NULL OR `deleted_at` = 0 )',
	$q->getBindings(), array(1));

$q = new Query('user');
$q->softDelete('deleted_at', 'int')->withTrashed()->where('status', 1);
check('withTrashed 取消软删除条件',
	$q->toSql(),
	'SELECT * FROM `user` WHERE `status` = ?',
	$q->getBindings(), array(1));

// 11 危险字符拦截
try{
	$q = new Query('user');
	$q->where('id; drop table user', 1);
	echo "[FAIL] 危险字段未被拦截\n"; $fail++;
}catch(\Exception $e){
	$pass++; echo "[ OK ] 危险字段被拦截: ".$e->getMessage()."\n";
}

// 12 EXISTS 子查询（whereHas 底层）
$sub = new Query('comment', null, null, '');
$sub->whereRaw('`comment`.`article_id` = `article`.`id`')->where('status', 1);
$q = new Query('article');
$q->where('cate_id', 1)->whereExists($sub);
check('whereExists 子查询',
	$q->toSql(),
	'SELECT * FROM `article` WHERE `cate_id` = ? AND EXISTS (SELECT 1 FROM `comment` WHERE `comment`.`article_id` = `article`.`id` AND `status` = ?)',
	$q->getBindings(), array(1, 1));

$q = new Query('article');
$q->whereNotExists(function($w){ $w->table('comment')->whereRaw('`comment`.`article_id` = `article`.`id`'); });
check('whereNotExists 闭包写法',
	$q->toSql(),
	'SELECT * FROM `article` WHERE NOT EXISTS (SELECT 1 FROM `comment` WHERE `comment`.`article_id` = `article`.`id`)');

echo "\n----------------------------\n";
echo "通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail > 0 ? 1 : 0);