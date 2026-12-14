<?php
/**
 * cookie
 *
 * expire 为 0 表示会话级，其它值按秒数计算。
 */
return array(
	'prefix'   => '',
	'expire'   => 0,
	'path'     => '/',
	'domain'   => '',
	'secure'   => false,
	'httponly' => true,
	'samesite' => 'Lax'
);
