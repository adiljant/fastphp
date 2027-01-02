<?php
/**
 * Session 门面（基于自建 \fast\session\Store + DriverInterface）
 * ------------------------------------------------------------------
 * 用法：
 *     use fast\Session;
 *     Session::set('uid', 7);
 *     Session::get('uid');
 *     Session::has('uid');
 *     Session::delete('uid');
 *     Session::clear();
 *     Session::flash('msg', '保存成功');      // 一次性：下一次读取后自动删除
 *     Session::pull('msg');
 *     Session::save();                        // 立即落盘（通常 shutdown 自动调用）
 *     Session::regenerate(true);              // 更换会话 ID 并销毁旧记录
 *     Session::destroy();                     // 销毁会话并清除 Cookie
 *
 * 彻底脱离 PHP 原生 $_SESSION 与 php.ini 的 session.gc_maxlifetime。
 * 配置读全局 config/session.php（应用 app/config/session.php 可覆盖）：
 *     type / store / name / expire / lifetime / serialize / save_path
 *     prefix / autostart / path / domain / secure / httponly / samesite
 *     gc_probability / gc_divisor
 */
namespace fast;

if(!interface_exists('fast\\session\\DriverInterface', false)){
	require_once __DIR__.'/session/DriverInterface.php';
}
if(!class_exists('fast\\session\\FileDriver', false)){
	require_once __DIR__.'/session/FileDriver.php';
}
if(!class_exists('fast\\session\\CacheDriver', false)){
	require_once __DIR__.'/session/CacheDriver.php';
}
if(!class_exists('fast\\session\\Store', false)){
	require_once __DIR__.'/session/Store.php';
}

use fast\session\Store;
use fast\session\DriverInterface;

class Session {

	/** @var Store|null */
	protected static $store = null;

	/**
	 * 获取配置（兼容 FP_SESSION_TYPE / FP_SESSION_DIR / FP_SESSION_START 常量兜底）
	 * @return array
	 */
	protected static function buildConfig(){
		$config = function_exists('sc') ? sc('session') : null;
		if(!is_array($config)){$config = array();}

		$defaultType = 'file';
		$defaultStore = '';
		if(defined('FP_SESSION_TYPE') && FP_SESSION_TYPE !== ''){
			$t = strtolower((string)FP_SESSION_TYPE);
			if($t === 'redis' || $t === 'memcache'){
				$defaultType = 'cache';
				$defaultStore = $t;
			}else{
				$defaultType = 'file';
			}
		}

		$defaults = array(
			'type'           => $defaultType,
			'store'          => $defaultStore,
			'name'           => 'FPSESSID',
			'prefix'         => '',
			'autostart'      => (defined('FP_SESSION_START') && FP_SESSION_START),
			'expire'         => 1440,
			'lifetime'       => 0,
			'path'           => '/',
			'domain'         => '',
			'secure'         => false,
			'httponly'       => true,
			'samesite'       => 'Lax',
			'serialize'      => 'json',
			'save_path'      => (defined('FP_SESSION_DIR') ? FP_SESSION_DIR : ''),
			'gc_probability' => 1,
			'gc_divisor'     => 100,
		);
		return array_merge($defaults, $config);
	}

	/**
	 * 获取底层 Session Store 单例
	 * @return Store
	 */
	public static function store(){
		if(self::$store === null){
			self::$store = new Store(self::buildConfig());
		}
		return self::$store;
	}

	/**
	 * 替换或注入 Store（单元测试 / 常驻内存环境使用）
	 * @param array|Store          $storeOrConfig
	 * @param DriverInterface|null $driver
	 * @return Store
	 */
	public static function init($storeOrConfig = array(), DriverInterface $driver = null){
		if($storeOrConfig instanceof Store){
			self::$store = $storeOrConfig;
		}else{
			$cfg = is_array($storeOrConfig) ? array_merge(self::buildConfig(), $storeOrConfig) : self::buildConfig();
			self::$store = new Store($cfg, $driver);
		}
		return self::$store;
	}

	/**
	 * 获取底层驱动实例
	 * @return DriverInterface
	 */
	public static function driver(){
		return self::store()->getDriver();
	}

	/**
	 * 获取当前会话 ID
	 * @return string
	 */
	public static function id(){
		return self::store()->getId();
	}

	/**
	 * 获取 Cookie 参数
	 * @return array
	 */
	public static function cookieParams(){
		return self::store()->cookieParams();
	}

	/**
	 * 主动启动会话
	 * @param string|null $id
	 * @return bool
	 */
	public static function start($id = null){
		return self::store()->start($id);
	}

	/**
	 * 是否已启动
	 * @return bool
	 */
	public static function started(){
		return self::store()->isStarted();
	}

	/**
	 * 读取业务会话数据（受 prefix 影响），$name 为空时返回全部
	 */
	public static function get($name = null, $default = null){
		return self::store()->get($name, $default);
	}

	/**
	 * 写入业务会话数据（受 prefix 影响）
	 */
	public static function set($name, $value = null){
		return self::store()->set($name, $value);
	}

	public static function has($name){
		return self::store()->has($name);
	}

	public static function delete($name){
		return self::store()->delete($name);
	}

	public static function pull($name, $default = null){
		return self::store()->pull($name, $default);
	}

	public static function flash($name, $value = null){
		return self::store()->flash($name, $value);
	}

	public static function all(){
		return self::store()->all();
	}

	public static function clear(){
		return self::store()->clear();
	}

	/**
	 * 重新生成 session id（登录成功后建议调用）
	 */
	public static function regenerate($destroy = false){
		return self::store()->regenerate($destroy);
	}

	/**
	 * 立即落盘（写入驱动并刷新服务端过期时间）
	 */
	public static function save(){
		return self::store()->save();
	}

	/**
	 * 销毁会话
	 */
	public static function destroy(){
		return self::store()->destroy();
	}

	/**
	 * 重置当前进程内存态（Swoole / Workerman 每次请求结束调用）
	 */
	public static function reset(){
		if(self::$store !== null){
			self::$store->reset();
		}
		self::$store = null;
	}

	/* ---------- 内部无前缀读写（供 Access / Captcha / token() / 全局助手使用） ---------- */

	public static function getRaw($name, $default = null){
		return self::store()->getRaw($name, $default);
	}

	public static function setRaw($name, $value){
		return self::store()->setRaw($name, $value);
	}

	public static function deleteRaw($name){
		return self::store()->deleteRaw($name);
	}
}
