<?php
/**
 * 自建 Session Store（彻底脱离 PHP 原生 $_SESSION 与 php.ini）
 * ------------------------------------------------------------------
 * 参考 ThinkPHP 8 设计：
 *   - 统一由 DriverInterface 接管读写删与 GC（内置 FileDriver / CacheDriver）；
 *   - 服务端过期时间由 config/session.php 的 expire（秒）严格控制；
 *   - 客户端 Cookie 属性（lifetime / path / domain / secure / httponly / samesite）统一管理；
 *   - 默认 JSON 序列化（杜绝反序列化对象注入漏洞），可切换为 php（stdClass 白名单）；
 *   - 支持滑动续期：请求活跃且距到期不足阈值或发生写入时自动保存刷新 TTL；
 *   - 注册 shutdown 自动落盘，同时支持手动 save() 与常驻内存环境的 reset()；
 *   - 使用 random_bytes(16) 生成 CSPRNG 会话 ID，严格校验防路径穿越与会话固定攻击。
 */
namespace fast\session;

class Store {

	/** @var array */
	protected $config = array();

	/** @var DriverInterface|null */
	protected $driver = null;

	/** @var string */
	protected $id = '';

	/** @var array */
	protected $data = array();

	/** @var bool */
	protected $started = false;

	/** @var bool */
	protected $dirty = false;

	/** @var bool */
	protected $loadedFromStore = false;

	/** @var bool */
	protected $shutdownRegistered = false;

	/** @var bool 是否已下发/刷新本次请求的 Cookie */
	protected $cookieSent = false;

	/**
	 * @param array                $config
	 * @param DriverInterface|null $driver
	 */
	public function __construct(array $config = array(), DriverInterface $driver = null){
		$defaults = array(
			'type'           => 'file',      // file | cache | 自定义 DriverInterface 类名
			'store'          => '',          // type=cache 时的缓存驱动：file | redis | memcache
			'name'           => 'FPSESSID',  // Cookie 名称
			'prefix'         => '',          // Session 键名前缀（仅门面方法生效）
			'expire'         => 1440,        // 服务端过期时间（秒），默认 24 分钟
			'lifetime'       => 0,           // 客户端 Cookie 过期时间（秒）；0=关闭浏览器失效；null=跟随 expire
			'path'           => '/',
			'domain'         => '',
			'secure'         => false,       // true 或 HTTPS 请求时自动启用
			'httponly'       => true,
			'samesite'       => 'Lax',
			'serialize'      => 'json',      // json（推荐） | php
			'save_path'      => '',          // FileDriver 目录，留空走 FP_SESSION_DIR
			'gc_probability' => 1,
			'gc_divisor'     => 100,
			'autostart'      => false,
		);
		$this->config = array_merge($defaults, $config);
		$this->driver = $driver;
	}

	/**
	 * 获取配置
	 * @param string|null $key
	 * @param mixed       $default
	 * @return mixed
	 */
	public function getConfig($key = null, $default = null){
		if($key === null){return $this->config;}
		return array_key_exists($key, $this->config) ? $this->config[$key] : $default;
	}

	/**
	 * 解析并获取驱动实例
	 * @return DriverInterface
	 */
	public function getDriver(){
		if($this->driver !== null){
			return $this->driver;
		}
		$type = isset($this->config['type']) ? $this->config['type'] : 'file';
		if($type instanceof DriverInterface){
			$this->driver = $type;
			return $this->driver;
		}
		$low = is_string($type) ? strtolower(trim($type)) : 'file';
		if($low === 'cache' || $low === 'redis' || $low === 'memcache'){
			$store = (isset($this->config['store']) && $this->config['store'] !== '')
				? (string)$this->config['store']
				: ($low === 'cache' ? '' : $low);
			$this->driver = new CacheDriver(array(
				'store'  => $store,
				'prefix' => 'fp_sess:',
			));
		}elseif($low === 'file' || $low === ''){
			$path = isset($this->config['save_path']) ? (string)$this->config['save_path'] : '';
			$this->driver = new FileDriver(array('path' => $path));
		}elseif(is_string($type) && class_exists($type)){
			$inst = new $type($this->config);
			if(!$inst instanceof DriverInterface){
				throw new \InvalidArgumentException('Session driver must implement fast\\session\\DriverInterface');
			}
			$this->driver = $inst;
		}else{
			throw new \InvalidArgumentException('Unknown session driver type: '.(string)$type);
		}
		return $this->driver;
	}

	/**
	 * 注入自定义驱动（测试 / 扩展用）
	 */
	public function setDriver(DriverInterface $driver){
		$this->driver = $driver;
		return $this;
	}

	/**
	 * 校验会话 ID 是否合法
	 */
	public static function isValidId($id){
		return is_string($id) && preg_match('/^[A-Za-z0-9_-]{16,128}$/', $id) === 1;
	}

	/**
	 * 生成密码学安全的随机会话 ID
	 */
	protected function generateId(){
		try{
			return bin2hex(random_bytes(16));
		}catch(\Exception $e){
			return bin2hex(hash('sha256', uniqid('', true).microtime(true).mt_rand(), true));
		}
	}

	public function getId(){
		return $this->id;
	}

	public function setId($id){
		if(self::isValidId($id)){
			$this->id = $id;
		}else{
			$this->id = '';
		}
		return $this;
	}

	public function getName(){
		return (string)(isset($this->config['name']) && $this->config['name'] !== '' ? $this->config['name'] : 'FPSESSID');
	}

	public function isStarted(){
		return $this->started;
	}

	/**
	 * 获取当前 Cookie 参数（供调试、测试与安全检查使用）
	 * @return array
	 */
	public function cookieParams(){
		$expire = isset($this->config['expire']) ? (int)$this->config['expire'] : 1440;
		$life   = array_key_exists('lifetime', $this->config) ? $this->config['lifetime'] : 0;
		if($life === null){
			$life = $expire > 0 ? $expire : 0;
		}else{
			$life = (int)$life;
		}
		$path   = (isset($this->config['path']) && $this->config['path'] !== '') ? (string)$this->config['path'] : '/';
		$domain = isset($this->config['domain']) ? (string)$this->config['domain'] : '';
		$secure = !empty($this->config['secure']) || (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off');
		$http   = array_key_exists('httponly', $this->config) ? (bool)$this->config['httponly'] : true;
		$same   = (isset($this->config['samesite']) && $this->config['samesite'] !== '') ? (string)$this->config['samesite'] : 'Lax';
		return array(
			'lifetime' => $life,
			'path'     => $path,
			'domain'   => $domain,
			'secure'   => $secure,
			'httponly' => $http,
			'samesite' => $same,
		);
	}

	/**
	 * 下发 Session ID Cookie（仅在 headers 未发送且非 CLI 时执行）
	 */
	protected function sendCookie($expireOverride = null){
		if(PHP_SAPI === 'cli' || headers_sent()){
			return false;
		}
		$p = $this->cookieParams();
		if($expireOverride !== null){
			$expires = (int)$expireOverride;
		}else{
			$expires = $p['lifetime'] > 0 ? (time() + $p['lifetime']) : 0;
		}
		$name = $this->getName();
		$val  = $expireOverride !== null && $expireOverride < time() ? '' : $this->id;
		if(PHP_VERSION_ID >= 70300){
			$ok = @setcookie($name, $val, array(
				'expires'  => $expires,
				'path'     => $p['path'],
				'domain'   => $p['domain'],
				'secure'   => $p['secure'],
				'httponly' => $p['httponly'],
				'samesite' => $p['samesite'],
			));
		}else{
			$path = $p['path'].($p['samesite'] !== '' ? '; samesite='.$p['samesite'] : '');
			$ok = @setcookie($name, $val, $expires, $path, $p['domain'], $p['secure'], $p['httponly']);
		}
		$this->cookieSent = $ok;
		return $ok;
	}

	protected function serialize(array $data){
		$mode = isset($this->config['serialize']) ? strtolower((string)$this->config['serialize']) : 'json';
		if($mode === 'php'){
			return serialize($data);
		}
		$encoded = json_encode($data, JSON_UNESCAPED_UNICODE);
		return $encoded === false ? '{}' : $encoded;
	}

	protected function unserialize($raw){
		if(!is_string($raw) || $raw === ''){
			return array();
		}
		$mode = isset($this->config['serialize']) ? strtolower((string)$this->config['serialize']) : 'json';
		if($mode === 'php'){
			$data = @unserialize($raw, array('allowed_classes' => array('stdClass')));
			return is_array($data) ? $data : array();
		}
		$data = json_decode($raw, true);
		return is_array($data) ? $data : array();
	}

	/**
	 * 启动会话：读取 Cookie 中的 ID → 从驱动加载数据 → 校验服务端过期 → 注册 shutdown 保存
	 *
	 * @param string|null $id 显式指定会话 ID（可选）
	 * @return bool
	 */
	public function start($id = null){
		if($this->started){
			return true;
		}
		$name = $this->getName();
		if($id !== null && self::isValidId($id)){
			$this->id = $id;
		}elseif(self::isValidId($this->id)){
			// 已有外部 setId() 指定的合法 ID
		}elseif(isset($_COOKIE[$name]) && self::isValidId($_COOKIE[$name])){
			$this->id = (string)$_COOKIE[$name];
		}else{
			$this->id = $this->generateId();
		}

		$raw = $this->getDriver()->read($this->id);
		$this->loadedFromStore = ($raw !== '');
		if(!$this->loadedFromStore){
			// 严格模式：服务端查无此 ID（未签发或已过期被清理），立即换发新 CSPRNG ID 防会话固定
			$this->data = array();
			$this->id = $this->generateId();
		}else{
			$this->data = $this->unserialize($raw);
			// Store 级别过期校验（即使驱动本身不做 TTL 也能严格按 expire 踢出）
			$expire = isset($this->config['expire']) ? (int)$this->config['expire'] : 1440;
			$now = time();
			if($expire > 0 && isset($this->data['__fp_expire']) && $now >= (int)$this->data['__fp_expire']){
				$this->getDriver()->delete($this->id);
				$this->data = array();
				$this->loadedFromStore = false;
				$this->id = $this->generateId();
			}
		}

		$this->started = true;
		$this->dirty   = false;

		if(!$this->cookieSent){
			$this->sendCookie();
		}

		$this->registerShutdown();
		$this->maybeGc();
		return true;
	}

	protected function registerShutdown(){
		if($this->shutdownRegistered || PHP_SAPI === 'cli'){
			return;
		}
		$this->shutdownRegistered = true;
		$self = $this;
		register_shutdown_function(function() use ($self){
			if($self->isStarted()){
				$self->save();
			}
		});
	}

	protected function maybeGc(){
		$prob = isset($this->config['gc_probability']) ? (int)$this->config['gc_probability'] : 1;
		$div  = isset($this->config['gc_divisor']) ? (int)$this->config['gc_divisor'] : 100;
		if($prob <= 0 || $div <= 0){return;}
		if(mt_rand(1, $div) <= $prob){
			$expire = isset($this->config['expire']) ? (int)$this->config['expire'] : 1440;
			$this->getDriver()->gc($expire);
		}
	}

	protected function ensure(){
		if(!$this->started){
			$this->start();
		}
	}

	protected function key($name){
		$prefix = isset($this->config['prefix']) ? (string)$this->config['prefix'] : '';
		return $prefix === '' ? (string)$name : $prefix.(string)$name;
	}

	/**
	 * 获取会话数据
	 */
	public function get($name = null, $default = null){
		$this->ensure();
		if($name === null){
			return $this->all();
		}
		$key = $this->key($name);
		// 一次性 flash 数据：读后即删
		if(isset($this->data['__flash']) && is_array($this->data['__flash']) && array_key_exists($key, $this->data['__flash'])){
			$val = $this->data['__flash'][$key];
			unset($this->data['__flash'][$key]);
			if(empty($this->data['__flash'])){unset($this->data['__flash']);}
			$this->dirty = true;
			return $val;
		}
		return array_key_exists($key, $this->data) ? $this->data[$key] : $default;
	}

	/**
	 * 写入会话数据（支持单个键值或数组批量写入）
	 */
	public function set($name, $value = null){
		$this->ensure();
		if(is_array($name)){
			foreach($name as $k => $v){
				$this->data[$this->key($k)] = $v;
			}
		}else{
			$this->data[$this->key($name)] = $value;
		}
		$this->dirty = true;
		return true;
	}

	public function has($name){
		$this->ensure();
		$key = $this->key($name);
		if(array_key_exists($key, $this->data)){return true;}
		return isset($this->data['__flash']) && is_array($this->data['__flash']) && array_key_exists($key, $this->data['__flash']);
	}

	public function delete($name){
		$this->ensure();
		$key = $this->key($name);
		if(array_key_exists($key, $this->data)){
			unset($this->data[$key]);
			$this->dirty = true;
		}
		if(isset($this->data['__flash']) && is_array($this->data['__flash']) && array_key_exists($key, $this->data['__flash'])){
			unset($this->data['__flash'][$key]);
			if(empty($this->data['__flash'])){unset($this->data['__flash']);}
			$this->dirty = true;
		}
		return true;
	}

	public function pull($name, $default = null){
		$value = $this->get($name, $default);
		$this->delete($name);
		return $value;
	}

	public function flash($name, $value = null){
		$this->ensure();
		$key = $this->key($name);
		if($value === null){
			if(!isset($this->data['__flash']) || !is_array($this->data['__flash']) || !array_key_exists($key, $this->data['__flash'])){
				return null;
			}
			$val = $this->data['__flash'][$key];
			unset($this->data['__flash'][$key]);
			if(empty($this->data['__flash'])){unset($this->data['__flash']);}
			$this->dirty = true;
			return $val;
		}
		if(!isset($this->data['__flash']) || !is_array($this->data['__flash'])){
			$this->data['__flash'] = array();
		}
		$this->data['__flash'][$key] = $value;
		$this->dirty = true;
		return true;
	}

	/**
	 * 返回全部业务会话数据（自动隐藏内部 __fp_expire 元字段）
	 */
	public function all(){
		$this->ensure();
		$out = $this->data;
		unset($out['__fp_expire']);
		return $out;
	}

	/**
	 * 清空会话数据（存在 prefix 时仅清理当前前缀下的键及对应 flash）
	 */
	public function clear(){
		$this->ensure();
		$prefix = isset($this->config['prefix']) ? (string)$this->config['prefix'] : '';
		if($prefix === ''){
			$this->data = array();
			$this->dirty = true;
			return true;
		}
		foreach(array_keys($this->data) as $k){
			if($k === '__fp_expire' || $k === '__flash'){continue;}
			if(strpos($k, $prefix) === 0){
				unset($this->data[$k]);
				$this->dirty = true;
			}
		}
		if(isset($this->data['__flash']) && is_array($this->data['__flash'])){
			foreach(array_keys($this->data['__flash']) as $k){
				if(strpos($k, $prefix) === 0){
					unset($this->data['__flash'][$k]);
					$this->dirty = true;
				}
			}
			if(empty($this->data['__flash'])){unset($this->data['__flash']);}
		}
		return true;
	}

	/**
	 * 重新生成会话 ID（防会话固定攻击；登录成功后调用）
	 *
	 * @param bool $destroy 是否同时删除旧会话数据
	 * @return bool
	 */
	public function regenerate($destroy = false){
		$this->ensure();
		$oldId = $this->id;
		$this->id = $this->generateId();
		if($destroy && $oldId !== ''){
			$this->getDriver()->delete($oldId);
		}
		$this->dirty = true;
		$this->loadedFromStore = false;
		$this->sendCookie();
		return true;
	}

	/**
	 * 立即将当前会话数据持久化到驱动（刷新服务端过期时间戳）
	 *
	 * @return bool
	 */
	public function save(){
		if(!$this->started || $this->id === ''){
			return false;
		}
		$expire = isset($this->config['expire']) ? (int)$this->config['expire'] : 1440;
		$payloadData = $this->data;
		unset($payloadData['__fp_expire']);

		// 空会话且从未落盘过：不制造垃圾文件/键
		if(empty($payloadData) && !$this->loadedFromStore){
			$this->dirty = false;
			return true;
		}

		// 若已变为空会话且之前存在记录，直接删除
		if(empty($payloadData) && $this->loadedFromStore){
			$ok = $this->getDriver()->delete($this->id);
			$this->dirty = false;
			$this->loadedFromStore = false;
			return (bool)$ok;
		}

		// 滑动续期：活跃请求或有写入时刷新过期时间
		if($this->dirty || ($this->loadedFromStore && $expire > 0)){
			$this->data['__fp_expire'] = $expire > 0 ? (time() + $expire) : 0;
			$raw = $this->serialize($this->data);
			$ok  = $this->getDriver()->write($this->id, $raw, $expire);
			if($ok){
				$this->dirty = false;
				$this->loadedFromStore = true;
			}
			return (bool)$ok;
		}
		return true;
	}

	/**
	 * 销毁会话：删除服务端数据、清空内存并清除客户端 Cookie
	 */
	public function destroy(){
		$oldId = $this->id;
		if($oldId !== ''){
			$this->getDriver()->delete($oldId);
		}
		$this->data = array();
		$this->dirty = false;
		$this->loadedFromStore = false;
		$this->started = false;
		$this->sendCookie(time() - 42000);
		$this->id = '';
		$this->cookieSent = false;
		return true;
	}

	/**
	 * 无前缀读写删（供内部工具类 Access / Captcha / Validate / token() 使用）
	 */
	public function getRaw($name, $default = null){
		$this->ensure();
		$name = (string)$name;
		return array_key_exists($name, $this->data) ? $this->data[$name] : $default;
	}

	public function setRaw($name, $value){
		$this->ensure();
		$this->data[(string)$name] = $value;
		$this->dirty = true;
		return true;
	}

	public function deleteRaw($name){
		$this->ensure();
		$name = (string)$name;
		if(array_key_exists($name, $this->data)){
			unset($this->data[$name]);
			$this->dirty = true;
		}
		return true;
	}

	/**
	 * 重置进程内状态（供 Swoole / Workerman 等常驻内存环境在请求切换时调用）
	 */
	public function reset(){
		$this->id = '';
		$this->data = array();
		$this->started = false;
		$this->dirty = false;
		$this->loadedFromStore = false;
		$this->cookieSent = false;
	}
}
