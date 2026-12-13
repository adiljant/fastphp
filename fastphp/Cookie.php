<?php
/**
 * Cookie 门面（对齐 ThinkPHP 的 Cookie）
 * ------------------------------------------------------------------
 * 用法：
 *     use fast\Cookie;
 *     Cookie::set('theme', 'dark', 3600);     // 3600 秒后过期；0 表示会话级
 *     Cookie::forever('lang', 'zh');          // 长期保存
 *     Cookie::get('theme', 'light');
 *     Cookie::has('theme');
 *     Cookie::delete('theme');
 *
 * 配置读全局 config/cookie.php（应用 app/config/cookie.php 可覆盖）：
 *     prefix / expire / path / domain / secure / httponly
 */
namespace fast;

class Cookie {

	protected static $conf = null;

	protected static function conf(){
		if(self::$conf === null){
			$config = function_exists('sc') ? sc('cookie') : null;
			if(!is_array($config)){$config = array();}
			$defaults = array(
				'prefix'   => '',
				'expire'   => 0,
				'path'     => '/',
				'domain'   => '',
				'secure'   => false,
				'httponly' => true,
			);
			self::$conf = array_merge($defaults, $config);
		}
		return self::$conf;
	}

	protected static function key($name){
		$prefix = self::conf()['prefix'];
		return $prefix === '' ? $name : $prefix.$name;
	}

	protected static function expireTime($expire){
		$expire = (int)$expire;
		if($expire === 0){return 0;}
		// 大于当前时间视作绝对时间戳，否则按秒数换算
		return $expire > time() ? $expire : time() + $expire;
	}

	/**
	 * 读取，$name 为空时返回全部
	 */
	public static function get($name = null, $default = null){
		if($name === null){return isset($_COOKIE) ? $_COOKIE : array();}
		$key = self::key($name);
		return array_key_exists($key, $_COOKIE) ? $_COOKIE[$key] : $default;
	}

	public static function has($name){
		return isset($_COOKIE[self::key($name)]);
	}

	/**
	 * 写入
	 * @param string $name
	 * @param mixed  $value
	 * @param int    $expire 0 表示会话级；小于当前时间的数值按秒数处理
	 */
	public static function set($name, $value = '', $expire = null, $path = null, $domain = null, $secure = null, $httpOnly = null){
		$conf   = self::conf();
		$expire = ($expire === null) ? $conf['expire'] : $expire;
		$path   = ($path === null) ? $conf['path'] : $path;
		$domain = ($domain === null) ? $conf['domain'] : $domain;
		$secure = ($secure === null) ? (bool)$conf['secure'] : (bool)$secure;
		$httpOnly = ($httpOnly === null) ? (bool)$conf['httponly'] : (bool)$httpOnly;
		$key    = self::key($name);
		$time   = self::expireTime($expire);
		$_COOKIE[$key] = $value;              // CLI / 已输出时仍保证当前请求内可读
		if(headers_sent()){return false;}
		setcookie($key, $value, $time, $path, $domain, $secure, $httpOnly);
		return true;
	}

	/**
	 * 长期保存（默认一年）
	 */
	public static function forever($name, $value = '', $seconds = 31536000){
		return self::set($name, $value, $seconds);
	}

	public static function delete($name, $path = null, $domain = null){
		$conf = self::conf();
		$key  = self::key($name);
		unset($_COOKIE[$key]);
		if(headers_sent()){return false;}
		setcookie($key, '', time() - 3600, $path === null ? $conf['path'] : $path, $domain === null ? $conf['domain'] : $domain);
		return true;
	}

	/**
	 * 清空当前前缀下的所有 cookie
	 */
	public static function clear(){
		$prefix = self::conf()['prefix'];
		foreach($_COOKIE as $k => $v){
			if($prefix === '' || strpos($k, $prefix) === 0){
				self::delete($prefix === '' ? $k : substr($k, strlen($prefix)));
			}
		}
		return true;
	}
}
