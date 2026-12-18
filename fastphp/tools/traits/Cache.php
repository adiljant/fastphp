<?php
/**
 * 控制器级缓存：cache / getCacher / clearCache / removeCache
 * FastPHP 2.x · fast\Controller 的组成 trait
 *
 * 由 fast\Controller 通过 use 组合，不要在项目里直接 use 本 trait。
 */
namespace fast\tools\traits;

trait Cache {

	protected function getCacher(){
		if(!empty($this->cacher)){return null;}
		$config         = sc('cache');
		if(empty($config)){throw new \fast\FastException('缓存设置错误');}
		if(!in_array($config['type'], sc('allowCacheType'))){throw new \fast\FastException('缓存类型错误');}
		$type           = strtolower($config['type']);
		$className      = 'fast\\tools\\caches\\'.ucfirst($type).'Cacher';
		$this->cacher   = $className::getInstance($config);
	}
	
	// 进行缓存工作

	protected function cache($name, $id = null, $queryMethod = null, $timer = 3600, $isSuper = true){
		if(empty($queryMethod)){throw new \fast\FastException('cache() 缺少用于取数的方法名');}
		if(FP_CLOSE_CACHE){
			$queryRes    = $this->$queryMethod();
			$this->$name = $queryRes;
			return false;
		}
		$this->getCacher();
		$this->cacheName = cache_name($name, $id, $isSuper);
		$cachedRes = $this->cacher->get($this->cacheName);
		if($cachedRes){$this->$name = $cachedRes; return true;}
		$queryRes = $this->$queryMethod();
		$this->cacher->set($this->cacheName, $queryRes, $timer);
		$this->$name = $queryRes;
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
