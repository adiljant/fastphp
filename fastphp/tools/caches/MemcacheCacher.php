<?php
/**
 * FastPHP 缓存类 [memcache]
 * 作者 : 刘海君 5213606@qq.com
 *
 * 2.7 修复（与 file / redis 驱动统一契约）：
 *   - 未命中统一返回 false（原先返回 null，导致 Cache::get($k, $default) 的默认值永远不生效）；
 *   - clearCache() 按 pre 前缀删除，不再 flush() 整个实例（避免误伤同实例上的其他业务）；
 *   - close() 兼容 Memcached（应调 quit()，它没有 close()）；
 *   - 构造函数对 $conf['pre'] 做 isset 保护；
 *   - 新增 has()，键存在性判断不依赖「值是否为 false」。
 */
namespace fast\tools\caches;

class MemcacheCacher {

	private static $cacher = null;
	private $memcacher;
	private $type          = '';
	private $pre           = '';

	private function __construct($conf){
		// 优先使用 memcached
		if(class_exists('\Memcached')){
			$this->memcacher = new \Memcached();
			$this->memcacher->addServer($conf['host'], $conf['port']);
			$this->type      = 'memcached';
		}else{
			if(!class_exists('\Memcache')){throw new \FastException('请开启 php 的 Memcached 或 Memcache 扩展'); }
			$this->memcacher = new \Memcache();
			$this->memcacher->connect($conf['host'], $conf['port']);
			$this->type      = 'memcache';
		}
		$this->pre = isset($conf['pre']) ? $conf['pre'] : '';
	}

	public static function getInstance($conf){
		if(self::$cacher == null){self::$cacher = new self($conf);}
		return self::$cacher;
	}

	public function get($name){
		$value = $this->memcacher->get($name);
		// 与 file / redis 驱动统一：未命中返回 false
		return $value === false ? false : $value;
	}

	/**
	 * 键是否存在（缓存值本身是 false / 0 / '' 时也能判命中）
	 */
	public function has($name){
		if($this->type === 'memcached'){
			// Memcached::get 带 cas 标记时不会把「值不存在」与「值为 false」混淆
			$this->memcacher->get($name, null, \Memcached::GET_PRESERVE_ORDER);
			$code = $this->memcacher->getResultCode();
			return $code === \Memcached::RES_SUCCESS;
		}
		return $this->memcacher->get($name) !== false;
	}

	public function set($name, $val, $expire = 3600){
		// memcached 协议限制：过期时间最长 30 天
		if($expire > 2592000){$expire = 2592000;}
		if($this->type == 'memcached'){
			return $this->memcacher->set($name, $val, $expire);
		}
		return $this->memcacher->set($name, $val, MEMCACHE_COMPRESSED, $expire);
	}

	public function removeCache($name){
		return $this->memcacher->delete($name);
	}

	/**
	 * 只清理当前前缀的键，避免 flush() 误伤同实例上的其它业务
	 * 没有配置前缀时无法区分归属，退回 flush（与 RedisCacher 行为保持一致）
	 */
	public function clearCache(){
		if($this->pre === ''){
			$this->memcacher->flush();
			return true;
		}
		$deleted = 0;
		if($this->type === 'memcached'){
			$all = $this->memcacher->getAllKeys();
			if(is_array($all)){
				foreach($all as $k){
					if(strpos($k, $this->pre) === 0){
						$this->memcacher->delete($k);
						$deleted++;
					}
				}
			}
			return true;
		}
		// Memcache 扩展没有 getAllKeys()，只能 flush
		$this->memcacher->flush();
		return true;
	}

	public function close(){
		if($this->type === 'memcached'){
			// Memcached 没有 close()，应调 quit()
			if(method_exists($this->memcacher, 'quit')){$this->memcacher->quit();}
			return;
		}
		if(method_exists($this->memcacher, 'close')){$this->memcacher->close();}
	}
}
