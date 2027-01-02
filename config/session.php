<?php
/**
 * session（自建 Session Store，彻底脱离原生 $_SESSION 与 php.ini）
 *
 * type     : 驱动类型，支持 file / cache（或实现 fast\session\DriverInterface 的类名）
 * store    : type=cache 时指定缓存后端（file / redis / memcache），留空跟随默认缓存配置
 * name     : 客户端 Session ID Cookie 名称
 * expire   : 服务端会话过期时间（秒），默认 1440（24 分钟）；支持滑动续期
 * lifetime : 客户端 Cookie 过期时间（秒）；0 = 关闭浏览器失效；null = 跟随 expire
 * serialize: 序列化方式，默认 json（推荐，防反序列化注入）；可选 php（仅允许 stdClass）
 * prefix   : 键名前缀，仅作用于 fast\Session 门面方法
 */
return array(
	'type'           => 'file',
	'store'          => '',
	'name'           => 'FPSESSID',
	'prefix'         => '',
	'autostart'      => false,
	'expire'         => 1440,
	'lifetime'       => 0,
	'path'           => '/',
	'domain'         => '',
	'secure'         => false,
	'httponly'       => true,
	'samesite'       => 'Lax',
	'serialize'      => 'json',
	'save_path'      => '',
	'gc_probability' => 1,
	'gc_divisor'     => 100
);
