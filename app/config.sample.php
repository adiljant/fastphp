<?php
/**
 * 应用配置示例 —— 复制为 config.php 后按自己的环境修改
 * ------------------------------------------------------------------
 *   Windows : copy app\config.sample.php app\config.php
 *   Linux   : cp app/config.sample.php app/config.php
 *
 * config.php 已列在 .gitignore，本地环境差异不会进仓库。
 */
/**
 * FastPHP 2.0 测试站点配置
 * 说明：2.0 起 app/config.php 会覆盖 fastphp/config.php 中的同名配置，
 *       因此多入口（app / admin / api）可以各自连不同的库。
 */
return array(
	'db' => array(
		'databaseType' => 'mysql',
		'host'         => '127.0.0.1',
		'port'         => 3306,
		'user'         => 'root',
		'pwd'          => '',
		'dbname'       => 'fastphp',
		'charset'      => 'utf8mb4',
		'pre'          => 'fp_',
	),
	'cache' => array(
		'type' => 'file',
		'pre'  => 'fp_test_',
	),
	// 测试站点：错误路由直接返回 404，避免把错误 url 当首页内容输出
	'routeFallback' => false,
	// 权限控制（Access）
	'access' => array(
		'session'   => 'user',
		'uid'       => 'uid',
		'group'     => 'group',
		'guest'     => 'guest',
		'super'     => 'admin',
		'groups'    => array(
			'guest'  => array(),
			'user'   => array('post.add', 'post.edit.own', 'comment.add'),
			'editor' => array('post.*', 'comment.*'),
			'admin'  => array('*'),
		),
		'token'     => true,
		'tokenKey'  => '_token',
		'tokenTtl'  => 7200,
		'tokenOnce' => true,
		'ipAllow'   => array(),
		'ipDeny'    => array(),
	),
);