<?php
/**
 * session
 *
 * prefix 只作用于 fast\Session 门面；Access / Captcha / token() / get_session() 不自动加前缀。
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
