<?php
/**
 * 权限控制（对应 FastPHP\tools\Access）
 *
 * 不配置时权限类照常可用，只是没有任何权限来源，check() 一律不通过。
 */
return array(
	'session'   => 'user',      // 登录用户保存在 session 里的键名
	'uid'       => 'uid',       // 用户数组里的主键字段
	'group'     => 'group',     // 用户数组里的用户组字段
	'guest'     => 'guest',     // 未登录时视为的组
	'super'     => 'admin',     // 超级组，拥有全部权限
	'groups'    => array(       // 组名 => 权限列表，支持 post.add、post.*、*
		'guest'  => array(),
		'user'   => array('post.add', 'post.edit.own', 'comment.add'),
		'editor' => array('post.*', 'comment.*'),
		'admin'  => array('*'),
	),
	'db'        => null,        // 可选：用户组表名，字段 name / rights / allow_ip
	'loginUrl'  => null,        // 未登录且是页面请求时的跳转地址
	'denyUrl'   => null,        // 无权限且是页面请求时的跳转地址
	'token'     => false,       // 是否启用 CSRF，开启后表单需要带 _token
	'tokenKey'  => '_token',
	'tokenTtl'  => 7200,
	'tokenOnce' => true,        // token 是否一次性
	'ipAllow'   => array(),     // IP 白名单，支持 192.168.* 与 10.0.0.0/8
	'ipDeny'    => array(),     // IP 黑名单
);
