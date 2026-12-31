<?php
/**
 * 请求对象
 * FastPHP 2.x
 *
 * 统一接收 GET / POST / JSON / 路由参数，避免在控制器里直接摸 $_POST、$_GET。
 */
namespace fast\tools;

class Request {

	protected static $instance = null;

	protected $get     = array();
	protected $post    = array();
	protected $server  = array();
	protected $cookie  = array();
	protected $files   = array();
	protected $route   = array();
	protected $jsonData = null;
	protected $method  = null;
	protected $filter  = null;

	public function __construct($get = null, $post = null){
		$this->get    = is_array($get) ? $get : $_GET;
		$this->post   = is_array($post) ? $post : $_POST;
		$this->server = $_SERVER;
		$this->cookie = $_COOKIE;
		$this->files  = $_FILES;
	}

	public static function instance(){
		if(is_null(self::$instance)){self::$instance = new self();}
		return self::$instance;
	}

	/**
	 * 注入路径参数。
	 *
	 * 数值索引的路径段会同时以数字键（保持 $controller->gets 的下标语义）
	 * 和 param0 / param1 ... 形式暴露，方便 request()->param('param0') 取用。
	 * 关联数组（自定义路由的具名参数）原样保留。
	 */
	public function setRoute(array $route){
		$normalized = array();
		$i = 0;
		foreach($route as $k => $v){
			if(is_int($k)){
				$normalized[$k] = $v;
				$normalized['param'.$i] = $v;
				$i++;
			}else{
				$normalized[$k] = $v;
			}
		}
		$this->route = $normalized;
		return $this;
	}

	/**
	 * 路径参数（未经合并的原始路由段）
	 */
	public function route($name = null, $default = null){
		if(is_null($name)){return $this->route;}
		return array_key_exists($name, $this->route) ? $this->route[$name] : $default;
	}

	public function setFilter($callback){
		$this->filter = $callback;
		return $this;
	}

	/* ---------------- 请求方法 ---------------- */

	public function method(){
		if(!is_null($this->method)){return $this->method;}
		$method = isset($this->server['REQUEST_METHOD']) ? strtoupper($this->server['REQUEST_METHOD']) : 'GET';
		if($method === 'POST' && $this->post('_method')){
			$method = strtoupper($this->post('_method'));
		}
		$this->method = $method;
		return $method;
	}

	public function isGet(){return $this->method() === 'GET';}
	public function isPost(){return $this->method() === 'POST';}
	public function isPut(){return $this->method() === 'PUT';}
	public function isDelete(){return $this->method() === 'DELETE';}
	public function isPatch(){return $this->method() === 'PATCH';}
	public function isHead(){return $this->method() === 'HEAD';}
	public function isOptions(){return $this->method() === 'OPTIONS';}

	public function isAjax(){
		$xhr = $this->header('X-Requested-With');
		return $xhr && strtolower($xhr) === 'xmlhttprequest';
	}

	public function isPjax(){return $this->header('X-PJAX') ? true : false;}

	public function isJson(){
		$type = $this->header('Content-Type');
		return $type && stripos($type, 'json') !== false;
	}

	public function isMobile(){
		$ua = $this->header('User-Agent');
		if(!$ua){return false;}
		return (bool)preg_match('/(android|iphone|ipad|ipod|mobile|windows phone)/i', $ua);
	}

	/* ---------------- 取值 ---------------- */

	/**
	 * 合并取值：路由 > POST > GET
	 */
	public function param($name = null, $default = null){
		$data = array_merge($this->get, $this->json(), $this->post, $this->route);
		if(is_null($name)){return $this->applyFilter($data);}
		if(array_key_exists($name, $data)){return $this->applyFilter($data[$name]);}
		return $default;
	}

	public function get($name = null, $default = null){
		if(is_null($name)){return $this->applyFilter($this->get);}
		return array_key_exists($name, $this->get) ? $this->applyFilter($this->get[$name]) : $default;
	}

	public function post($name = null, $default = null){
		if(is_null($name)){return $this->applyFilter($this->post);}
		return array_key_exists($name, $this->post) ? $this->applyFilter($this->post[$name]) : $default;
	}

	public function put($name = null, $default = null){
		$data = $this->json();
		if(is_null($name)){return $this->applyFilter($data);}
		return array_key_exists($name, $data) ? $this->applyFilter($data[$name]) : $default;
	}

	public function cookie($name = null, $default = null){
		if(is_null($name)){return $this->cookie;}
		return array_key_exists($name, $this->cookie) ? $this->cookie[$name] : $default;
	}

	public function server($name = null, $default = null){
		if(is_null($name)){return $this->server;}
		return isset($this->server[$name]) ? $this->server[$name] : $default;
	}

	/**
	 * JSON 请求体
	 */
	public function json($name = null, $default = null){
		if(is_null($this->jsonData)){
			$this->jsonData = array();
			if($this->isJson() || in_array($this->method(), array('PUT', 'PATCH', 'DELETE'), true)){
				$raw = file_get_contents('php://input');
				if($raw !== '' && $raw !== false){
					$decoded = json_decode($raw, true);
					if(is_array($decoded)){$this->jsonData = $decoded;}
				}
			}
		}
		if(is_null($name)){return $this->jsonData;}
		// 支持点语法：json('data.items.0.id')
		if(strpos($name, '.') !== false){
			$value = $this->jsonData;
			foreach(explode('.', $name) as $seg){
				if(!is_array($value) || !array_key_exists($seg, $value)){return $default;}
				$value = $value[$seg];
			}
			return $value;
		}
		return array_key_exists($name, $this->jsonData) ? $this->jsonData[$name] : $default;
	}

	public function has($name){
		$data = array_merge($this->get, $this->json(), $this->post, $this->route);
		return array_key_exists($name, $data);
	}

	/**
	 * 只取指定字段
	 */
	public function only(array $names){
		$data = array_merge($this->get, $this->json(), $this->post, $this->route);
		$result = array();
		foreach($names as $name){
			if(array_key_exists($name, $data)){$result[$name] = $this->applyFilter($data[$name]);}
		}
		return $result;
	}

	/**
	 * 排除指定字段
	 */
	public function except(array $names){
		$data = array_merge($this->get, $this->json(), $this->post, $this->route);
		foreach($names as $name){unset($data[$name]);}
		return $this->applyFilter($data);
	}

	public function file($name = null){
		if(is_null($name)){return $this->files;}
		return isset($this->files[$name]) ? $this->files[$name] : null;
	}

	/**
	 * 表单令牌（对齐 ThinkPHP 的 Request::token）
	 */
	public function token($name = '__token__'){
		return function_exists('token') ? token($name) : '';
	}

	public function header($name = null){
		if(is_null($name)){return $this->server;}
		$norm = strtoupper(str_replace('-', '_', $name));
		$key  = 'HTTP_'.$norm;
		if(isset($this->server[$key])){return $this->server[$key];}
		$allowed = array('CONTENT_TYPE', 'CONTENT_LENGTH', 'CONTENT_MD5');
		if(in_array($norm, $allowed, true) && isset($this->server[$norm])){
			return $this->server[$norm];
		}
		return null;
	}

	/**
	 * 客户端 IP
	 * 安全默认：只信任 REMOTE_ADDR，防止伪造 X-Forwarded-For 绕过 IP 白名单/黑名单。
	 * 部署在可信代理（nginx / CDN）后面时，在入口文件 define('FP_TRUST_PROXY', TRUE) 才会读取 XFF。
	 */
	public function ip(){
		if(defined('FP_TRUST_PROXY') && FP_TRUST_PROXY){
			foreach(array('HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP') as $key){
				if(!empty($this->server[$key])){
					$ips = explode(',', $this->server[$key]);
					$ip  = trim($ips[0]);
					if(filter_var($ip, FILTER_VALIDATE_IP)){return $ip;}
				}
			}
		}
		return isset($this->server['REMOTE_ADDR']) && $this->server['REMOTE_ADDR'] !== '' ? $this->server['REMOTE_ADDR'] : '0.0.0.0';
	}

	public function url(){
		$proto  = (defined('FP_TRUST_PROXY') && FP_TRUST_PROXY && isset($this->server['HTTP_X_FORWARDED_PROTO'])) ? strtolower($this->server['HTTP_X_FORWARDED_PROTO']) : '';
		$scheme = ((!empty($this->server['HTTPS']) && strtolower($this->server['HTTPS']) !== 'off') || $proto === 'https') ? 'https' : 'http';
		$host   = isset($this->server['HTTP_HOST']) ? (string)$this->server['HTTP_HOST'] : '';
		// Host 头先过白名单校验（防 CRLF 注入 / 伪造同源），非法则回退 localhost
		if(class_exists('fast\\tools\\Url')){
			$host = Url::host($host);
		}elseif(!preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)*)(:\d{1,5})?$/', strtolower(trim($host)))){
			$host = '';
		}else{
			$host = strtolower(trim($host));
		}
		if($host === ''){$host = 'localhost';}
		$uri    = isset($this->server['REQUEST_URI']) ? (string)$this->server['REQUEST_URI'] : '/';
		$uri    = preg_replace('/[\x00-\x1F\x7F]/', '', $uri);
		return $scheme.'://'.$host.$uri;
	}

	public function pathinfo(){
		$uri  = isset($this->server['REQUEST_URI']) ? $this->server['REQUEST_URI'] : '/';
		$path = parse_url($uri, PHP_URL_PATH);
		return trim((string)$path, '/');
	}

	protected function applyFilter($value){
		if(is_null($this->filter)){return $value;}
		if(is_array($value)){
			$result = array();
			foreach($value as $k => $v){$result[$k] = $this->applyFilter($v);}
			return $result;
		}
		return call_user_func($this->filter, $value);
	}
}