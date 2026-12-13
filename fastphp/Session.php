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

	protected static function ensure(){
		if(session_status() === PHP_SESSION_NONE && !headers_sent()){
			self::cookieParams();
			if(self::conf()['autostart'] && function_exists('start_session')){
				\start_session();
			}else{
				session_start();
			}
		}
	}

	/**
	 * 启动前设置 session cookie 属性：HttpOnly / SameSite / Secure
	 * 配置见 config/session.php；HTTPS 请求下 secure 自动为 true
	 */
	protected static function cookieParams(){
		static $done = false;
		if($done){return;}
		$done = true;
		if(headers_sent()){return;}
		$conf   = self::conf();
		$params = session_get_cookie_params();
		$life   = isset($conf['lifetime']) ? (int)$conf['lifetime'] : $params['lifetime'];
		$path   = (isset($conf['path']) && $conf['path'] !== '') ? $conf['path'] : $params['path'];
		$domain = isset($conf['domain']) ? $conf['domain'] : $params['domain'];
		$secure = !empty($conf['secure']) || (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off');
		$http   = array_key_exists('httponly', $conf) ? (bool)$conf['httponly'] : true;
		$same   = (isset($conf['samesite']) && $conf['samesite'] !== '') ? $conf['samesite'] : 'Lax';
		if(PHP_VERSION_ID >= 70300){
			session_set_cookie_params(array(
				'lifetime' => $life,
				'path'     => $path,
				'domain'   => $domain,
				'secure'   => $secure,
				'httponly' => $http,
				'samesite' => $same
			));
		}else{
			session_set_cookie_params($life, $path, $domain, $secure, $http);
		}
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
			if(!isset($flash[$name])){return null;}
			$val = $flash[$name];
			unset($flash[$name]);
			$_SESSION['__flash'] = $flash;
			return $val;
		}
		$flash[$name] = $value;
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
		$_SESSION = array();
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
