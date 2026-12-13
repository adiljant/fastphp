<?php
/**
 * 基础模型
 * ------------------------------------------------------------------
 * 命名空间 fast，应用模型推荐：
 *     namespace app\model;
 *     use fast\Model;
 *     class User extends Model {}
 *
 * 旧写法 class User extends Model 仍然可用（全局 Model 是别名）。
 */
namespace fast;

/* 模型基础类（统一继承 Model，命名遵循 ThinkPHP 规范） */
#[\AllowDynamicProperties]
class Model extends \fast\tools\Model {
	
	// 数据表名称
	public $tableName    = null;
	// 数据表主键
	public $tableKey     = null;
	// 模型对象
	public static $obj   = null;
	// 模型名称
	public static $mname = null;
	// 数据操作对象
	public $m            = null;
	// 数据操作错误信息
	public $error        = null;
	// 缓存对象
	protected $cacher    = null;
	
	// 构造函数：先建数据表操作对象，再触发 initialize()
	public function __construct(){
		if($this->tableName != null){$this->m = db($this->tableName);}
		parent::__construct();
	}
	
	// 利用 id 查询一条数据
	public function findById($id, $fields = '*'){
		$query = $this->m ? $this->m : $this->db();
		return $query->field($fields)->where($this->getPk(), $id)->find();
	}
	
	// 获取刚刚运行的 sql 语句
	public function getSql(){return $this->m ? $this->m->getSql() : null;}
	
	// 获取 数据操作过程中产生的错误信息
	public function error(){return $this->m ? $this->m->error() : null;}
	
	// 在模型内实现缓存 - 获取缓存对象
	protected function getCacher(){
		if(!empty($this->cacher)){return null;}
		$config         = sc('cache');
		if(empty($config)){throw new FastException('缓存设置错误');}
		if(!in_array($config['type'], sc('allowCacheType'))){throw new FastException('缓存类型错误');}
		$type           = strtolower($config['type']);
		$className      = 'fast\\tools\\caches\\'.ucfirst($type).'Cacher';
		$this->cacher   = $className::getInstance($config);
	}
	
	// 在模型内设置缓存
	// 设置并获取缓存数据
	public function cache($name, $parameter = null, $queryMethod = null, $timer = 3600, $isSuper = true){
		if(empty($queryMethod)){throw new FastException('cache() 缺少用于取数的方法名');}
		if(FP_CLOSE_CACHE){return $this->$queryMethod();}
		$this->getCacher();
		$name             = cache_name($name, $parameter, $isSuper);
		$cachedRes        = $this->cacher->get($name);
		if($cachedRes){return $cachedRes;}
		$queryRes         = $this->$queryMethod();
		if(empty($queryRes)){return $queryRes;}
		$this->cacher->set($name, $queryRes, $timer);
		return $queryRes;
	}
	
	// 模型内清除指定缓存
	public function removeCache($name, $parameter = null, $isSuper = true){
		$this->getCacher();
		$name = cache_name($name, $parameter, $isSuper);
		$this->cacher->removeCache($name);
	}
	
}
