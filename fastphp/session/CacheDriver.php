<?php
/**
 * 缓存型 Session 驱动
 * ------------------------------------------------------------------
 * 直接复用 FastPHP 内置缓存层（FileCacher / RedisCacher / MemcacheCacher），
 * 过期时间由缓存自身的 TTL 精确控制，适合分布式部署与 Redis 集中存储。
 */
namespace fast\session;

class CacheDriver implements DriverInterface {

	/** @var object|null 缓存实例（需提供 getCache / setCache / removeCache） */
	protected $cacher = null;

	/** @var string */
	protected $store;

	/** @var string */
	protected $prefix;

	/**
	 * @param array $options
	 *   - store   string 指定缓存类型（file / redis / memcache），留空走当前默认缓存配置
	 *   - cacher  object 直接传入缓存驱动实例（方便单元测试与自定义注入）
	 *   - prefix  string 缓存键前缀，默认 'fp_sess:'
	 */
	public function __construct(array $options = array()){
		$this->store  = isset($options['store']) ? trim((string)$options['store']) : '';
		$this->prefix = isset($options['prefix']) ? (string)$options['prefix'] : 'fp_sess:';
		if(isset($options['cacher']) && is_object($options['cacher'])){
			$this->cacher = $options['cacher'];
		}
	}

	protected function key($id){
		$id = (string)$id;
		if(!preg_match('/^[A-Za-z0-9_-]{16,128}$/', $id)){
			return null;
		}
		return $this->prefix.$id;
	}

	protected function cacher(){
		if($this->cacher !== null){
			return $this->cacher;
		}
		if($this->store !== ''){
			$type = strtolower($this->store);
			$map = array(
				'file'     => 'fast\\tools\\caches\\FileCacher',
				'redis'    => 'fast\\tools\\caches\\RedisCacher',
				'memcache' => 'fast\\tools\\caches\\MemcacheCacher',
			);
			$conf = function_exists('sc') ? sc('cache') : array();
			if(!is_array($conf)){$conf = array();}
			if(isset($map[$type]) && class_exists($map[$type])){
				$cls = $map[$type];
				$this->cacher = $cls::getInstance($conf);
				return $this->cacher;
			}
		}
		if(class_exists('fast\\tools\\Cache')){
			$this->cacher = \fast\tools\Cache::getCacher();
			return $this->cacher;
		}
		return null;
	}

	public function read($id){
		$key = $this->key($id);
		if($key === null){return '';}
		$c = $this->cacher();
		if(!$c){return '';}
		if(method_exists($c, 'getCache')){
			$val = $c->getCache($key);
		}elseif(method_exists($c, 'get')){
			$val = $c->get($key);
		}else{
			return '';
		}
		return is_string($val) ? $val : '';
	}

	public function write($id, $data, $expire){
		$key = $this->key($id);
		if($key === null){return false;}
		$c = $this->cacher();
		if(!$c){return false;}
		$expire = (int)$expire;
		if($expire < 0){$expire = 0;}
		if(method_exists($c, 'setCache')){
			$c->setCache($key, (string)$data, $expire);
			return true;
		}
		if(method_exists($c, 'set')){
			return (bool)$c->set($key, (string)$data, $expire);
		}
		return false;
	}

	public function delete($id){
		$key = $this->key($id);
		if($key === null){return false;}
		$c = $this->cacher();
		if(!$c){return false;}
		if(method_exists($c, 'removeCache')){
			$c->removeCache($key);
			return true;
		}
		if(method_exists($c, 'delete')){
			return (bool)$c->delete($key);
		}
		return false;
	}

	public function gc($maxLifetime){
		// Redis / Memcache 原生按 TTL 过期；FileCacher 读取时自动判断过期。
		return 0;
	}
}
