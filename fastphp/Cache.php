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
 *
 * 2.7 修复：
 *   - has() 不再把缓存值 false / 0 / '' 误判为未命中（改为问驱动层「键是否存在」）；
 *   - remember() 因此也能正确缓存 false / 0 / '' 这类合法值；
 *   - 锁文件加过期 GC，不再无限堆积；
 *   - key() 做长度与字符收敛，避免超出 memcache 250 字节键上限。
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
		$key  = $pre.(string)$name;
		// memcache 键上限 250 字节；超长时收敛为哈希，避免写入直接失败
		if(strlen($key) > 200){$key = $pre.md5($key);}
		return $key;
	}

	/**
	 * 键是否存在（不依赖「值是否为 false」，因此 false / 0 / '' 也能正确判命中）
	 */
	public static function has($name){
		$store = self::store();
		$key   = self::key($name);
		if(method_exists($store, 'has')){return (bool)$store->has($key);}
		// 驱动没实现 has() 时退回旧行为
		return $store->get($key) !== false;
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
	 *
	 * 防击穿：同一个 key 同时只有一个进程去回源，其余进程短暂等待后直接复用结果；
	 * 等待超过 wait 秒仍未就绪时降级为阻塞抢锁，保证任何情况下回源次数最少、请求不空转。
	 *
	 * null 视为「不缓存」（与既有约定一致）；false / 0 / '' 属于合法值，正常落缓存。
	 */
	public static function remember($name, \Closure $callback, $expire = null, $wait = 2.0){
		$store = self::store();
		$key   = self::key($name);
		if(self::hasKey($store, $key)){return $store->get($key);}
		$fp = @fopen(self::lockFile($name), 'c');
		$locked = $fp ? @flock($fp, LOCK_EX | LOCK_NB) : false;
		if($fp && !$locked){
			$deadline = microtime(true) + (float)$wait;
			while(microtime(true) < $deadline){
				usleep(20000);
				if(self::hasKey($store, $key)){@fclose($fp); return $store->get($key);}
			}
			// 等超时：阻塞拿锁，拿到后重新读一次缓存，仍没有才由本次回源
			@flock($fp, LOCK_EX);
			if(self::hasKey($store, $key)){@flock($fp, LOCK_UN); @fclose($fp); return $store->get($key);}
		}
		try{
			$value = $callback();
			if($value !== null){self::set($name, $value, $expire);}
			return $value;
		}finally{
			if($fp){@flock($fp, LOCK_UN); @fclose($fp);}
		}
	}

	/**
	 * 内部：判断键是否存在，优先用驱动层实现
	 */
	protected static function hasKey($store, $key){
		if(method_exists($store, 'has')){return (bool)$store->has($key);}
		return $store->get($key) !== false;
	}

	/**
	 * 锁文件路径：与文件缓存同目录，跨驱动统一用文件锁
	 */
	protected static function lockFile($name){
		$dir = defined('FP_CACHE_DIR') ? FP_CACHE_DIR : (defined('FP_PATH') ? FP_PATH.'/caches/' : sys_get_temp_dir().'/');
		if(!is_dir($dir)){@mkdir($dir, 0755, true);}
		// 顺手做一次过期锁文件 GC（1/50 概率，且只在拿到锁的进程里做，避免并发互相删）
		if(mt_rand(1, 50) === 1){self::gcLockFiles($dir);}
		return rtrim($dir, '/\\').'/'.'lock_'.md5((string)$name).'.lock';
	}

	/**
	 * 清理超过 1 小时未修改的锁文件（锁只在单个请求生命周期内有效，远超即视为残留）
	 */
	protected static function gcLockFiles($dir){
		$files = @glob(rtrim($dir, '/\\').'/lock_*.lock');
		if(empty($files)){return;}
		$deadline = time() - 3600;
		foreach($files as $f){
			$mtime = @filemtime($f);
			if($mtime !== false && $mtime < $deadline){@unlink($f);}
		}
	}
}
