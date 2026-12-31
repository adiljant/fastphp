<?php
/**
 * FastPHP 缓存类 [redis]
 * FastPHP 2.x
 */
namespace fast\tools\caches;

class RedisCacher {

	private static $cacher = null;
	private $rdCacher;
	private $pre = '';

	private function __construct($conf){
		if(!class_exists('\Redis')){
			throw new \FastException('请开启 php 的 redis 扩展');
		}
		$this->rdCacher = new \Redis();
		$port = empty($conf['port']) ? 6379 : $conf['port'];
		$timeout = isset($conf['timeout']) ? (float)$conf['timeout'] : 2.5;
		if(!$this->rdCacher->connect($conf['host'], $port, $timeout)){
			throw new \FastException('redis 连接失败');
		}
		if(!empty($conf['password'])){
			$this->rdCacher->auth($conf['password']);
		}
		if(isset($conf['database']) && (int)$conf['database'] > 0){
			$this->rdCacher->select((int)$conf['database']);
		}
		$this->pre = isset($conf['pre']) ? $conf['pre'] : '';
	}

	public static function getInstance($conf){
		if(self::$cacher == null){self::$cacher = new self($conf);}
		return self::$cacher;
	}

	public function get($name){
		$cacheData = $this->rdCacher->get($name);
		if($cacheData === false || $cacheData === null || $cacheData === ''){return false;}
		// 禁止实例化任意类（防共享 Redis / 未授权访问时的 POP 链）；
		// 缓存里若存了对象会得到 __PHP_Incomplete_Class，建议只缓存数组与标量（2.7.2 M-9）
		$val = @unserialize($cacheData, array('allowed_classes' => false));
		return $val === false ? false : $val;
	}

	/**
	 * 键是否存在（与 get() 分开：缓存值本身是 false / 0 / '' 时也能判命中）
	 */
	public function has($name){
		return (bool)$this->rdCacher->exists($name);
	}

	public function set($name, $val, $expire = 3600){
		$expire = (int)$expire;
		if($expire < 1){$expire = 1;}
		return $this->rdCacher->setex($name, $expire, serialize($val));
	}

	public function removeCache($name){
		return $this->rdCacher->del($name);
	}

	/**
	 * 只清理当前前缀的键，避免 flushAll 误伤同库其它业务
	 */
	public function clearCache(){
		if($this->pre === ''){return $this->rdCacher->flushDb();}
		$iterator = null;
		while(true){
			$keys = $this->rdCacher->scan($iterator, $this->pre.'*', 500);
			if($keys === false){break;}
			if(!empty($keys)){$this->rdCacher->del($keys);}
			if($iterator === 0){break;}
		}
		return true;
	}

	public function close(){
		$this->rdCacher->close();
	}
}