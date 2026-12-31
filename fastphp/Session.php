<?php
/**
 * Session 门面（对齐 ThinkPHP 的 Session）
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
 *
 * 配置读全局 config/session.php（应用 app/config/session.php 可覆盖）：
 *     prefix / autostart
 * 未配置时回退常量 FP_SESSION_START。
 */
namespace fast;

class Session {

	protected static $conf = null;

	protected static function conf(){
		if(self::$conf === null){
			$config = function_exists('sc') ? sc('session') : null;
			if(!is_array($config)){$config = array();}
			$defaults = array(
				'prefix'    => '',
				'autostart' => (defined('FP_SESSION_START') && FP_SESSION_START),
				'lifetime'  => 0,
				'path'      => '/',
				'domain'    => '',
				'secure'    => false,
				'httponly'  => true,
				'samesite'  => 'Lax'
			);
			self::$conf = array_merge($defaults, $config);
		}
		return self::$conf;
	}

	/**
	 * 保证会话处于 ACTIVE 状态。
	 *
	 * 注意：全局助手 start_session() 默认会在启动后立刻 session_write_close()，
	 * 之后写 $_SESSION 不落盘。本门面必须保持会话打开，
	 * 否则 set() / flash() / delete() 的写入会静默丢失，regenerate() / destroy() 也永远返回 false。
	 */
	protected static function ensure(){
		if(session_status() === PHP_SESSION_ACTIVE){return;}
		if(headers_sent()){return;}
		self::cookieParams();
		if(function_exists('start_session') && defined('FP_SESSION_TYPE') && defined('FP_SESSION_DIR')){
			// keepOpen = true：启动后不关闭会话
			\start_session(true);
		}else{
			session_start();
		}
	}

	/**
	 * 启动前设置 session cookie 属性：HttpOnly / SameSite / Secure
	 * 与全局助手 start_session()/set_session() 共用同一份实现（helpers.php 的 fp_session_cookie_params），
	 * 保证两个入口的安全属性一致。
	 */
	protected static function cookieParams(){
		if(function_exists('fp_session_cookie_params')){\fp_session_cookie_params();}
	}

	protected static function key($name){
		$prefix = self::conf()['prefix'];
		return $prefix === '' ? $name : $prefix.$name;
	}

	/**
	 * 主动启动会话（默认在首次读写时自动启动）
	 */
	public static function start(){
		self::ensure();
		return true;
	}

	/**
	 * 是否已启动
	 */
	public static function started(){
		return session_status() === PHP_SESSION_ACTIVE;
	}

	/**
	 * 读取，$name 为空时返回全部
	 */
	public static function get($name = null, $default = null){
		self::ensure();
		if($name === null){return isset($_SESSION) ? $_SESSION : array();}
		$key = self::key($name);
		// 一次性数据（flash）：读到即清除，和 ThinkPHP 的 Session::get 一致
		if(isset($_SESSION['__flash'][$key])){
			$val = $_SESSION['__flash'][$key];
			unset($_SESSION['__flash'][$key]);
			return $val;
		}
		return array_key_exists($key, $_SESSION) ? $_SESSION[$key] : $default;
	}

	/**
	 * 写入：Session::set('uid', 7) / Session::set(array('uid' => 7, 'name' => 'a'))
	 */
	public static function set($name, $value = null){
		self::ensure();
		if(is_array($name)){
			foreach($name as $k => $v){$_SESSION[self::key($k)] = $v;}
			return true;
		}
		$_SESSION[self::key($name)] = $value;
		return true;
	}

	public static function has($name){
		self::ensure();
		return isset($_SESSION[self::key($name)]) || isset($_SESSION['__flash'][self::key($name)]);
	}

	public static function delete($name){
		self::ensure();
		unset($_SESSION[self::key($name)]);
		return true;
	}

	/**
	 * 取走并删除
	 */
	public static function pull($name, $default = null){
		$value = self::get($name, $default);
		self::delete($name);
		return $value;
	}

	/**
	 * 一次性数据：写入后，下一次读取返回并自动清除
	 *   Session::flash('msg', '保存成功')
	 *   Session::flash('msg')          // 返回 '保存成功'，并清除
	 */
	public static function flash($name, $value = null){
		self::ensure();
		$flash = isset($_SESSION['__flash']) ? $_SESSION['__flash'] : array();
		if($value === null){
			$key = self::key($name);
			if(!isset($flash[$key])){return null;}
			$val = $flash[$key];
			unset($flash[$key]);
			$_SESSION['__flash'] = $flash;
			return $val;
		}
		$flash[self::key($name)] = $value;
		$_SESSION['__flash'] = $flash;
		return true;
	}

	/**
	 * 全部数据
	 */
	public static function all(){
		self::ensure();
		return isset($_SESSION) ? $_SESSION : array();
	}

	/**
	 * 清空
	 */
	public static function clear(){
		self::ensure();
		$prefix = self::conf()['prefix'];
		if($prefix === ''){
			$_SESSION = array();
			return true;
		}
		foreach(array_keys($_SESSION) as $k){
			if(strpos($k, $prefix) === 0){unset($_SESSION[$k]);}
		}
		if(isset($_SESSION['__flash']) && is_array($_SESSION['__flash'])){
			foreach(array_keys($_SESSION['__flash']) as $k){
				if(strpos($k, $prefix) === 0){unset($_SESSION['__flash'][$k]);}
			}
		}
		return true;
	}

	/**
	 * 重新生成 session id（登录成功后建议调用）
	 */
	public static function regenerate($destroy = false){
		self::ensure();
		if(session_status() === PHP_SESSION_ACTIVE){return session_regenerate_id($destroy);}
		return false;
	}

	/**
	 * 销毁会话
	 */
	public static function destroy(){
		self::ensure();
		$_SESSION = array();
		if(session_status() === PHP_SESSION_ACTIVE){return session_destroy();}
		return false;
	}
}
