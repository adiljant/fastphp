<?php
/**
 * FastPHP 缓存类 [redis]
 * FastPHP 2.0
 */
namespace FastPHP\tools\caches;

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
		if(!$this->rdCacher->connect($conf['host'], $port)){
			throw new \FastException('redis 连接失败');
		}
		if(!empty($conf['password'])){
			$this->rdCacher->auth($conf['password']);
		}
		$this->pre = isset($conf['pre']) ? $conf['pre'] : '';
	}

	public static function getInstance($conf){
		if(self::$cacher == null){self::$cacher = new self($conf);}
		return self::$cacher;
	}

	public function get($name){
		$cacheData = $this->rdCacher->get($name);
		if($cacheData === false || $cacheData === null || $cacheData === ''){return null;}
		return unserialize($cacheData);
	}

	public function set($name, $val, $expire = 3600){
		$expire = (int)$expire;
		if($expire < 1){$expire = 1;}
		if($expire > 2592000){$expire = 2592000;}
		return $this->rdCacher->setex($name, $expire, serialize($val));
	}

	public function removeCache($name){
		return $this->rdCacher->delete($name);
	}

	/**
	 * 只清理当前前缀的键，避免 flushAll 误伤同库其它业务
	 */
	public function clearCache(){
		if($this->pre === ''){return $this->rdCacher->flushDb();}
		$iterator = null;
		while(true){
			$keys = $this->rdCacher->scan($iterator, $this->pre.'*', 500);
			if(!empty($keys)){$this->rdCacher->delete($keys);}
			if($iterator === 0){break;}
		}
		return true;
	}

	public function close(){
		$this->rdCacher->close();
	}
}