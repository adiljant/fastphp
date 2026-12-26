<?php
/**
 * session
 *
 * prefix 只作用于 fast\Session 门面（Session::set/get/has/delete/flash）。
 * Access（登录态）、Captcha（验证码）、token()（表单令牌）、get_session()/set_session()
 * 仍直接读写 $_SESSION 原键名，不自动加前缀；如需完全隔离请分别配置各自的 session 键名
 * （access.session / captcha.session）或给不同应用分配不同的 session.name。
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
