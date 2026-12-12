<?php
/**
 * 缓存
 *
 * type 取值必须在 config/app.php 的 allowCacheType 里。
 */
return array(
	'type'     => 'file',        // file / memcache / redis
	'host'     => '127.0.0.1',   // memcache、redis 需要
	'password' => '',            // 为空代表不需要密码
	'port'     => '6379',        // redis 端口
	'pre'      => 'fastphp_',    // 键名前缀，多站点共用一个 redis 时必须区分
);
