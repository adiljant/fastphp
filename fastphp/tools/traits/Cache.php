<?php
/**
 * 控制器级缓存：cache / getCacher / clearCache / removeCache
 * FastPHP 2.x · fast\Controller 的组成 trait
 *
 * 由 fast\Controller 通过 use 组合，不要在项目里直接 use 本 trait。
 */
namespace fast\tools\traits;

trait Cache {

	/**
	 * 返回缓存对象（与 fast\Model::getCacher() 契约一致：始终返回实例，已初始化则复用）
	 * 2.7.2 修：原实现首次与后续都 return null，外部拿不到 cacher。
	 */
	protected function getCacher(){
		if($this->cacher !== null && $this->cacher !== false){return $this->cacher;}
		$config         = sc('cache');
		if(empty($config)){throw new \FastException('缓存设置错误');}
		if(!in_array($config['type'], sc('allowCacheType'))){throw new \FastException('缓存类型错误');}
		$type           = strtolower($config['type']);
		$className      = 'fast\\tools\\caches\\'.ucfirst($type).'Cacher';
		$this->cacher   = $className::getInstance($config);
		return $this->cacher;
	}
	
	// 进行缓存工作

	protected function cache($name, $id = null, $queryMethod = null, $timer = 3600, $isSuper = true){
		if(empty($queryMethod)){throw new \FastException('cache() 缺少用于取数的方法名');}
		if(FP_CLOSE_CACHE){
			$queryRes    = $this->$queryMethod();
			$this->$name = $queryRes;
			return false;
		}
		$cacher = $this->getCacher();
		$this->cacheName = cache_name($name, $id, $isSuper);
		// 用 has() 判命中：0 / '' / false / array() 都是合法缓存值，不能被 if($cachedRes) 当成未命中（2.7.2 M-2）
		if(method_exists($cacher, 'has') && $cacher->has($this->cacheName)){
			$this->$name = $cacher->get($this->cacheName);
			return true;
		}
		if(!method_exists($cacher, 'has')){
			$cachedRes = $cacher->get($this->cacheName);
			if($cachedRes !== null && $cachedRes !== false){$this->$name = $cachedRes; return true;}
		}
		$queryRes = $this->$queryMethod();
		// null 不缓存，避免「没取到」被固化下来（与 fast\Model::cache() 一致）
		if($queryRes !== null){
			$cacher->set($this->cacheName, $queryRes, $timer);
		}
		$this->$name = $queryRes;
		return false;
	}
	
	// 清除全部缓存

	public function clearCache(){
		$this->getCacher();
		$this->cacher->clearCache();
	}
	
	// 清除指定缓存

	public function removeCache($name, $id = null, $isSuper = true){
		$this->getCacher();
		$name = cache_name($name, $id, $isSuper);
		$this->cacher->removeCache($name);
	}
	
	/* ================= 2.0 新增：模板变量 / 渲染 / 跳转 / 快捷返回 ================= */
}
