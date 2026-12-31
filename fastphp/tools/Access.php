<?php
/**
 * 权限控制
 * FastPHP 2.x
 *
 * 参考 Typecho 的 Typecho_Access 设计思路重写：
 *   登录检查  checkLogin()
 *   权限检查  check() / can()        支持 post.add、post.*、* 、a|b、a&b
 *   资源归属  checkOwner()
 *   CSRF      token() / checkToken()
 *   IP 限制   checkIp()             支持 192.168.* 与 CIDR
 *   请求方法  checkMethod()
 *
 * 权限来源两选一（可共存，数据库优先）：
 *   1. 配置数组  'access' => array('groups' => array('admin' => array('*'), ...))
 *   2. 数据表    'access' => array('db' => 'usergroup')，字段 name / rights / allow_ip
 *
 * 不引入任何第三方依赖，session 不可用时自动降级到系统临时目录。
 */
namespace fast\tools;

class Access {

	// 单例
	protected static $instance = null;

	// 配置
	protected $conf = array(
		'session'   => 'user',      // 登录用户保存在 session 里的键名
		'uid'       => 'uid',       // 用户数组里的主键字段
		'group'     => 'group',     // 用户数组里的用户组字段
		'guest'     => 'guest',     // 未登录时视为的组
		'super'     => 'admin',     // 超级组名（该组默认拥有全部权限）
		'groups'    => array(),     // 组名 => 权限列表
		'db'        => null,        // 用户组表名，读取 name / rights / allow_ip
		'loginUrl'  => null,        // 未登录且是页面请求时的跳转地址
		'denyUrl'   => null,        // 无权限且是页面请求时的跳转地址
		'token'     => false,       // 是否启用 CSRF
		'tokenKey'  => '_token',    // 表单 / 参数里的 token 字段名
		'tokenTtl'  => 7200,        // token 有效期（秒）
		'tokenOnce' => true,        // token 是否一次性
		'ipAllow'   => array(),     // IP 白名单，非空时只有名单内可访问
		'ipDeny'    => array(),     // IP 黑名单
		'throw'     => false,       // true = 拒绝时抛 FastException 而不是直接终止（单元测试、内部调用用）
	);

	protected $user        = null;   // 当前用户
	protected $rights      = array();// 当前用户权限
	protected $loaded      = false;  // 权限是否已加载
	protected $sessionReady= false;  // session 是否已就绪
	protected $denied      = false;  // 是否已被拒绝

	public function __construct(array $conf = array()){
		$config = function_exists('sc') ? sc('access') : null;
		if(is_array($config)){$this->conf = array_merge($this->conf, $config);}
		if(!empty($conf)){$this->conf = array_merge($this->conf, $conf);}
	}

	/**
	 * 单例
	 */
	public static function instance($reset = false){
		if($reset || is_null(self::$instance)){self::$instance = new self();}
		return self::$instance;
	}

	/**
	 * 运行期追加配置
	 */
	public function configure(array $conf){
		$this->conf   = array_merge($this->conf, $conf);
		$this->loaded = false;
		$this->rights = array();
		return $this;
	}

	public function config($key = null){
		if(is_null($key)){return $this->conf;}
		return isset($this->conf[$key]) ? $this->conf[$key] : null;
	}

	/* ================= 登录态 ================= */

	/**
	 * 当前登录用户
	 * @return array|object|null
	 */
	public function user(){
		if(!is_null($this->user)){return $this->user;}
		$this->ensureSession();
		$user = isset($_SESSION[$this->conf['session']]) ? $_SESSION[$this->conf['session']] : null;
		if(is_array($user) && empty($user)){$user = null;}
		$this->user = $user;
		return $this->user;
	}

	/**
	 * 手动注入用户（单元测试、跨端登录态接管时用）
	 */
	public function setUser($user){
		$this->user   = $user;
		$this->loaded = false;
		$this->rights = array();
		return $this;
	}

	/**
	 * 登录：写入 session 并重建 session id，防止会话固定攻击
	 */
	public function login(array $user){
		$this->ensureSession();
		// ensureSession() 结尾会 session_write_close()，此处必须重新打开会话，
		// 否则 session_status() 恒为 NONE，session_regenerate_id() 一次都不会执行。
		$this->reopenSession();
		if(session_status() === PHP_SESSION_ACTIVE){@session_regenerate_id(true);}
		$this->sessionSet($this->conf['session'], $user);
		$this->user   = $user;
		$this->loaded = false;
		$this->rights = array();
		return $this;
	}

	/**
	 * 退出：销毁会话并换新 id，被窃取的旧 cookie 立即失效
	 */
	public function logout(){
		$this->ensureSession();
		$this->reopenSession();
		$_SESSION = array();
		if(session_status() === PHP_SESSION_ACTIVE){
			// 清掉会话 cookie，再销毁服务端数据
			if(!headers_sent() && ini_get('session.use_cookies')){
				$p = session_get_cookie_params();
				@setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
			}
			@session_destroy();
		}
		$this->sessionReady = false;
		$this->user   = null;
		$this->loaded = false;
		$this->rights = array();
		return $this;
	}

	/**
	 * 是否已登录
	 */
	public function isLogin(){
		$user = $this->user();
		return !empty($user) && (string)$this->uid() !== '0' && (string)$this->uid() !== '';
	}

	/**
	 * 当前用户 id，未登录返回 0
	 */
	public function uid(){
		$user = $this->user();
		if(empty($user)){return 0;}
		$uid = $this->field($user, $this->conf['uid']);
		return is_null($uid) ? 0 : $uid;
	}

	/**
	 * 当前用户组名，未登录返回 guest
	 */
	public function group(){
		if(!$this->isLogin()){return $this->conf['guest'];}
		$group = $this->field($this->user(), $this->conf['group']);
		return is_null($group) || $group === '' ? $this->conf['guest'] : $group;
	}

	/* ================= 权限 ================= */

	/**
	 * 当前用户的权限列表
	 */
	public function rights(){
		if($this->loaded){return $this->rights;}
		$this->loaded = true;
		$group = $this->group();

		// 1. 数据库优先
		if(!empty($this->conf['db'])){
			$row = $this->fetchGroupFromDb($group);
			if(!empty($row) && isset($row['rights'])){
				$this->rights = $this->splitRights($row['rights']);
				return $this->rights;
			}
		}

		// 2. 配置数组
		$groups = (array)$this->conf['groups'];
		if(isset($groups[$group])){
			$this->rights = $this->splitRights($groups[$group]);
		}
		return $this->rights;
	}

	/**
	 * 是否超级管理员
	 */
	public function isSuper(){
		if($this->group() === $this->conf['super']){return true;}
		$rights = $this->rights();
		return in_array('*', $rights, true) || in_array('all', $rights, true);
	}

	/**
	 * 权限判断（不抛异常，适合模板里用）
	 * @param string|array $rule 权限名，支持 post.add / post.* / * / a|b / a&b / 数组
	 */
	public function can($rule){
		if($this->isSuper()){return true;}
		return $this->matchRule($rule);
	}

	/**
	 * 权限检查，失败直接终止请求
	 * @param string|array $rule
	 * @param string|null  $message 自定义提示
	 */
	public function check($rule, $message = null){
		if($this->can($rule)){return true;}
		// 需要登录的规则用 401，便于前端区分「没登录」与「没权限」
		if($rule === '*' && !$this->isLogin()){
			$this->deny(is_null($message) ? '请先登录' : $message, 401);
			return false;
		}
		$this->deny(is_null($message) ? '没有操作权限' : $message, 403);
		return false;
	}

	/**
	 * 必须登录
	 */
	public function checkLogin($message = null){
		if($this->isLogin()){return true;}
		$this->deny(is_null($message) ? '请先登录' : $message, 401);
		return false;
	}

	/**
	 * 资源归属检查：非超级管理员只能操作自己的数据
	 * @param mixed $ownerId 数据记录里的作者 id
	 */
	public function checkOwner($ownerId, $message = null, $field = null){
		if($this->isSuper()){return true;}
		$this->checkLogin();
		$uid = $this->uid();
		if((string)$uid === (string)$ownerId){return true;}
		// 允许组级别放行：rights 里写了 post.edit.all
		if(!empty($field) && $this->can($field.'.all')){return true;}
		$this->deny(is_null($message) ? '不能操作他人的数据' : $message, 403);
		return false;
	}

	/**
	 * 只允许指定请求方法
	 * @param string|array $methods 'post' 或 array('post', 'put')
	 */
	public function checkMethod($methods, $message = null){
		$methods = array_map('strtoupper', (array)$methods);
		$current = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
		if(!empty($_POST['_method'])){$current = strtoupper($_POST['_method']);}
		if(in_array($current, $methods, true)){return true;}
		$this->deny(is_null($message) ? '请求方式不允许' : $message, 405);
		return false;
	}

	/* ================= CSRF ================= */

	/**
	 * 取指定动作的 token（没有则生成）
	 * @param string $action 动作名，可区分不同表单，避免一个 token 全站通用
	 */
	public function token($action = ''){
		$this->ensureSession();
		$store = $this->readTokenStore();
		$key   = $this->tokenKey($action);
		$now   = time();

		if(isset($store[$key]) && (int)$store[$key]['e'] > $now){
			return $store[$key]['v'];
		}

		$value = bin2hex(random_bytes(16));
		$store[$key] = array('v' => $value, 'e' => $now + (int)$this->conf['tokenTtl']);

		// 顺手清理过期项，避免 session 无限增长
		foreach($store as $k => $item){
			if(!is_array($item) || (int)$item['e'] <= $now){unset($store[$k]);}
		}
		$this->sessionSet('__fp_token', $store);
		return $value;
	}

	/**
	 * 校验 token
	 * @param string    $action
	 * @param bool|null $once 是否一次性，null 取配置
	 */
	public function checkToken($action = '', $once = null){
		if(!$this->conf['token']){return true;}
		$once  = is_null($once) ? (bool)$this->conf['tokenOnce'] : (bool)$once;
		$key   = $this->tokenKey($action);
		$store = $this->readTokenStore();
		$item  = isset($store[$key]) ? $store[$key] : null;
		$now   = time();
		if(!is_array($item) || !isset($item['v'], $item['e']) || (int)$item['e'] <= $now){
			if(isset($store[$key])){
				unset($store[$key]);
				$this->sessionSet('__fp_token', $store);
			}
			$this->deny('表单已过期，请刷新页面重试', 403);
			return false;
		}
		$expect= (string)$item['v'];
		$given = $this->tokenFromRequest();

		if($given === '' || !hash_equals($expect, $given)){
			$this->deny('表单已过期，请刷新页面重试', 403);
			return false;
		}
		if($once){
			unset($store[$key]);
			$this->sessionSet('__fp_token', $store);
		}
		return true;
	}

	/**
	 * 生成表单隐藏域
	 */
	public function tokenField($action = ''){
		$key = htmlspecialchars($this->conf['tokenKey'], ENT_QUOTES, 'UTF-8');
		$val = htmlspecialchars($this->token($action), ENT_QUOTES, 'UTF-8');
		return '<input type="hidden" name="'.$key.'" value="'.$val.'">';
	}

	/* ================= IP ================= */

	/**
	 * IP 限制检查
	 */
	public function checkIp($message = null){
		$ip    = $this->clientIp();
		$deny  = (array)$this->conf['ipDeny'];
		$allow = (array)$this->conf['ipAllow'];

		// 数据库里的 allow_ip 字段，逗号分隔
		if(!empty($this->conf['db'])){
			$row = $this->fetchGroupFromDb($this->group());
			if(!empty($row['allow_ip'])){
				$dbAllow = array_filter(array_map('trim', explode(',', $row['allow_ip'])));
				$allow   = array_merge($allow, $dbAllow);
			}
		}

		if(!empty($deny) && $this->ipInList($ip, $deny)){
			$this->deny(is_null($message) ? '当前 IP 已被禁止访问' : $message, 403);
			return false;
		}
		if(!empty($allow) && !$this->ipInList($ip, $allow)){
			$this->deny(is_null($message) ? '当前 IP 不在允许范围内' : $message, 403);
			return false;
		}
		return true;
	}

	public function clientIp(){
		if(class_exists('\fast\tools\Request')){
			return Request::instance()->ip();
		}
		return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
	}

	/**
	 * IP 是否命中列表，支持 192.168.1.5 / 192.168.* / 10.0.0.0/8
	 */
	public function ipInList($ip, array $list){
		$ipLong = ip2long($ip);
		if($ipLong === false){return false;}
		foreach($list as $item){
			$item = trim((string)$item);
			if($item === ''){continue;}
			if(strpos($item, '/') !== false){
				list($subnet, $bits) = explode('/', $item, 2);
				$bits     = (int)$bits;
				$subLong  = ip2long($subnet);
				if($subLong === false || $bits < 0 || $bits > 32){continue;}
				$mask = $bits === 0 ? 0 : (-1 << (32 - $bits));
				if(($ipLong & $mask) === ($subLong & $mask)){return true;}
				continue;
			}
			if(strpos($item, '*') !== false){
				// 9.9.* 匹配 9.9 开头的全部网段；只允许数字与点，避免通配被当成任意字符
				$pattern = '/^'.str_replace(
					array('.', '*'),
					array('\.', '\d{1,3}(\.\d{1,3})*'),
					$item
				).'$/';
				if(preg_match($pattern, $ip)){return true;}
				continue;
			}
			if($item === $ip){return true;}
		}
		return false;
	}

	/* ================= 拒绝输出 ================= */

	/**
	 * 统一拒绝：接口返回 JSON，页面跳转或抛出框架异常
	 */
	public function deny($message = '没有操作权限', $code = 403){
		if(!empty($this->conf['throw'])){throw new \FastException($message, (int)$code);}
		if($this->denied){exit;}
		$this->denied = true;
		if(!headers_sent()){http_response_code($code);}

		if($this->wantsJson()){
			if(!headers_sent()){header('Content-Type: application/json; charset=utf-8');}
			echo json_encode(
				array('code' => $code, 'msg' => $message, 'data' => null),
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			);
			exit;
		}

		$url = (int)$code === 401 ? $this->conf['loginUrl'] : $this->conf['denyUrl'];
		if(!empty($url) && !headers_sent()){
			// 配置项也可能来自环境变量 / 数据库，跳转前统一过白名单，非法回落站点根（M-3）
			if(class_exists('fast\\tools\\Url')){
				$url = Url::safeRedirect($url, '/');
			}else{
				$check = preg_replace('/[\x00-\x20\x7F]/', '', strtolower(trim((string)$url)));
				$ok = ($check !== '' && $check[0] !== '\\'
					&& !($check[0] === '/' && strlen($check) > 1 && ($check[1] === '/' || $check[1] === '\\'))
					&& ($check[0] === '/' || $check[0] === '?' || $check[0] === '#'));
				if(!$ok){$url = '/';}
			}
			header('Location: '.$url);
			exit;
		}
		// 页面模式且无跳转地址：抛异常走框架错误渲染，带上真实状态码，
		// 让 showBug() 能返回正确的 401/403 而不是一律 500。
		throw new \FastException($message, (int)$code);
	}

	protected function wantsJson(){
		// 与 Controller::wantsJson() 保持一致：FP_API 决定响应格式，未定义时兼容旧入口
		if(defined('FP_API')){
			if(FP_API){return true;}
		}elseif(defined('FP_AUTO_DISPLAY') && !FP_AUTO_DISPLAY){
			return true;
		}
		if(!empty($_SERVER['HTTP_X_REQUESTED_WITH'])
			&& strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'){return true;}
		if(isset($_SERVER['HTTP_ACCEPT']) && stripos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false){return true;}
		if(isset($_SERVER['CONTENT_TYPE']) && stripos($_SERVER['CONTENT_TYPE'], 'application/json') !== false){return true;}
		return false;
	}

	/* ================= 内部 ================= */

	/**
	 * 权限匹配
	 */
	protected function matchRule($rule){
		if(is_array($rule)){
			foreach($rule as $item){
				if($this->matchRule($item)){return true;}
			}
			return false;
		}

		$rule = trim((string)$rule);
		if($rule === ''){return false;}
		// * = 只要登录就行
		if($rule === '*'){return $this->isLogin();}

		if(strpos($rule, '|') !== false){
			foreach(explode('|', $rule) as $item){
				if($this->matchRule(trim($item))){return true;}
			}
			return false;
		}
		if(strpos($rule, '&') !== false){
			foreach(explode('&', $rule) as $item){
				if(!$this->matchRule(trim($item))){return false;}
			}
			return true;
		}

		$rights = $this->rights();
		foreach($rights as $right){
			$right = trim((string)$right);
			if($right === '' || $right === 'all'){continue;}
			if($right === '*' || $right === $rule){return true;}
			// 授权项是前缀通配：post.* 命中 post.add
			if(substr($right, -2) === '.*' && strpos($rule, substr($right, 0, -1)) === 0){return true;}
			// 注意：不能反着匹配。查询项是通配（check('post.*')）时，
			// 语义是「需要全部 post 权限」，只被授予 post.add 不应通过，
			// 否则窄权限能通过宽检查，权限判断方向就错了。
		}
		return false;
	}

	/**
	 * 权限字符串拆成数组
	 */
	protected function splitRights($rights){
		if(is_array($rights)){return array_values($rights);}
		$rights = trim((string)$rights);
		if($rights === ''){return array();}
		$list = preg_split('/[,|\s]+/', $rights);
		return array_values(array_filter(array_map('trim', $list), 'strlen'));
	}

	/**
	 * 从用户组表读一行，读不到返回 null
	 */
	protected function fetchGroupFromDb($group){
		static $cache = array();
		if(array_key_exists($group, $cache)){return $cache[$group];}
		$cache[$group] = null;
		if(empty($this->conf['db']) || !function_exists('db')){return null;}
		try{
			$row = db($this->conf['db'])->where('name = ?', array($group))->find();
			if(!empty($row)){$cache[$group] = $row;}
		}catch(\Exception $e){
			$cache[$group] = null;
		}
		return $cache[$group];
	}

	protected function field($data, $key){
		if(is_array($data)){return isset($data[$key]) ? $data[$key] : null;}
		if(is_object($data)){
			if(isset($data->$key)){return $data->$key;}
			if(method_exists($data, '__get')){return $data->$key;}
		}
		return null;
	}

	/* ---------- session ---------- */

	protected function ensureSession(){
		if($this->sessionReady){return;}
		if(session_status() === PHP_SESSION_ACTIVE){$this->sessionReady = true; return;}
		if(headers_sent()){$this->sessionReady = true; return;}

		$dir = defined('FP_SESSION_DIR') ? FP_SESSION_DIR : (defined('FP_ROOT') ? FP_ROOT.FP_DS.'storage'.FP_DS.'sessions' : './sessions');
		// 相对路径按入口文件所在目录解析，避免受 php-cgi 工作目录影响
		if(!preg_match('/^([A-Za-z]:[\\\\\/]|[\\\\\/])/', $dir)){
			$root = isset($_SERVER['SCRIPT_FILENAME']) ? dirname($_SERVER['SCRIPT_FILENAME']) : getcwd();
			$dir  = rtrim($root, '\\/').DIRECTORY_SEPARATOR.$dir;
		}
		if(!defined('FP_SESSION_TYPE') || FP_SESSION_TYPE === 'file'){
			if(!is_dir($dir)){@mkdir($dir, 0750, true);}
			if(!is_dir($dir) || !is_writable($dir)){
				$dir = rtrim(sys_get_temp_dir(), '\\/').DIRECTORY_SEPARATOR.'fp_sessions';
				if(!is_dir($dir)){@mkdir($dir, 0700, true);}
			}
			if(is_dir($dir) && is_writable($dir)){@session_save_path($dir);}
		}
		// 与 start_session() 共用同一份 cookie 安全属性（HttpOnly / SameSite / Secure）
		if(function_exists('fp_session_cookie_params')){fp_session_cookie_params();}
		@session_start();
		@session_write_close();
		$this->sessionReady = true;
	}

	/**
	 * 重新打开会话到 ACTIVE 状态（ensureSession() / sessionSet() 都会把会话关掉，
	 * 需要 session_regenerate_id() / session_destroy() 时必须先调它）
	 */
	protected function reopenSession(){
		if(session_status() === PHP_SESSION_ACTIVE){return true;}
		if(headers_sent()){return false;}
		if(function_exists('fp_session_cookie_params')){fp_session_cookie_params();}
		return @session_start();
	}

	protected function sessionSet($key, $value){
		$this->ensureSession();
		$wasActive = (session_status() === PHP_SESSION_ACTIVE);
		if(!$wasActive){
			if(headers_sent()){
				if(is_null($value)){unset($_SESSION[$key]);}else{$_SESSION[$key] = $value;}
				return $this;
			}
			if(function_exists('fp_session_cookie_params')){fp_session_cookie_params();}
			@session_start();
		}
		if(is_null($value)){unset($_SESSION[$key]);}else{$_SESSION[$key] = $value;}
		if(!$wasActive && session_status() === PHP_SESSION_ACTIVE){@session_write_close();}
		return $this;
	}

	protected function readTokenStore(){
		$this->ensureSession();
		$store = isset($_SESSION['__fp_token']) ? $_SESSION['__fp_token'] : array();
		return is_array($store) ? $store : array();
	}

	protected function tokenKey($action){
		return $action === null || $action === '' ? 'default' : (string)$action;
	}

	protected function tokenFromRequest(){
		$key = $this->conf['tokenKey'];
		if(class_exists('\fast\tools\Request')){
			$req = Request::instance();
			$val = $req->param($key, null);
			if(!is_null($val) && $val !== ''){return (string)$val;}
			foreach(array('X-CSRF-Token', 'X-Token') as $header){
				$val = $req->header($header);
				if(!is_null($val) && $val !== ''){return (string)$val;}
			}
			return '';
		}
		if(isset($_POST[$key])){return (string)$_POST[$key];}
		if(isset($_GET[$key])){return (string)$_GET[$key];}
		if(isset($_SERVER['HTTP_X_CSRF_TOKEN'])){return (string)$_SERVER['HTTP_X_CSRF_TOKEN'];}
		return '';
	}
}