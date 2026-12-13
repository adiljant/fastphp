<?php
/**
 * session
 *
 * prefix 用于同一域名下多个应用共用一个 session 时隔离键名。
 * autostart 为 true 时，第一次读写 session 会自动 session_start。
 */
return array(
	'prefix'    => '',
	'autostart' => false,
	'lifetime'  => 0,
	'path'      => '/',
	'domain'    => '',
	'secure'    => false,
	'httponly'  => true,
	'samesite'  => 'Lax'
);
