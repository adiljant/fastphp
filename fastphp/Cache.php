<?php
/**
 * Cache 门面（对齐 ThinkPHP 的 Cache）
 * ------------------------------------------------------------------
 * 用法：
 *     use fast\Cache;
 *
 *     Cache::set('hot', $data, 600);
 *     Cache::get('hot');
 *     Cache::has('hot');
 *     Cache::delete('hot');
 *     Cache::clear();
 *     Cache::remember('hot', function(){ return db('article')->select(); }, 600);
 *
 * 类型与连接参数读全局 config/cache.php（应用 app/config/cache.php 可覆盖）：
 *     type / host / port / password / pre
 * 缓存名统一加 config 里的 pre 前缀，与模型缓存 cache() 保持一致。
 */
namespace fast;

class Cache {

	protected static $stores = array();

	/**
	 * 取底层缓存对象（file / memcache / redis）
	 */
	public static function store($type = null){
		$conf = \sc('cache');
		if(empty($conf)){throw new \FastException('缓存设置错误');}
		if($type === null){$type = isset($conf['type']) ? $conf['type'] : 'file';}
		$type = strtolower($type);
		if(!isset(self::$stores[$type])){
			$class = 'fast\\tools\\caches\\'.ucfirst($type).'Cacher';
			if(!class_exists($class)){throw new \FastException('缓存类型不存在：'.$type);}
			self::$stores[$type] = $class::getInstance($conf);
		}
		return self::$stores[$type];
	}

	protected static function key($name){
		$conf = \sc('cache');
		$pre  = isset($conf['pre']) ? $conf['pre'] : '';
		return $pre.$name;
	}

	public static function get($name, $default = null){
		$value = self::store()->get(self::key($name));
		return $value === false ? $default : $value;
	}

	public static function set($name, $value, $expire = null){
		$conf   = \sc('cache');
		$expire = ($expire === null) ? (isset($conf['expire']) ? $conf['expire'] : 3600) : $expire;
		return self::store()->set(self::key($name), $value, $expire);
	}

	public static function has($name){
		return self::get($name, null) !== null;
	}

	public static function delete($name){
		return self::store()->removeCache(self::key($name));
	}

	public static function clear(){
		return self::store()->clearCache();
	}

	/**
	 * 自增（按数值读写，非原子，适用于低频计数）
	 */
	public static function inc($name, $step = 1, $expire = null){
		$value = (int)self::get($name, 0) + $step;
		self::set($name, $value, $expire);
		return $value;
	}

	public static function dec($name, $step = 1, $expire = null){
		return self::inc($name, -$step, $expire);
	}

	/**
	 * 有缓存则取，没有则执行回调并写入
	 */
	public static function remember($name, \Closure $callback, $expire = null){
		$value = self::get($name, null);
		if($value !== null){return $value;}
		$value = $callback();
		if($value !== null && $value !== false){self::set($name, $value, $expire);}
		return $value;
	}
}
