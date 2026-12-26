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
 *
 * 2.7 修复：
 *   - M-1：本文件在 namespace fast 里写了裸 FastException，PHP 会解析成不存在的
 *     fast\FastException，缓存配置错误时抛的是误导性的 Error。全部改为 \FastException。
 *   - M-2：删除 public $m 与构造函数里的 db() 调用。
 *     原来「构造即连库」（find()/scope()/whereHas() 等静态入口都会 new static()，
 *     等于每个查询先多开一次连接），且 $m 走固定的 'db' 配置，
 *     与 newQuery() 走的 $this->connection 可能不是同一个库。
 *     现在统一走父类 __get('m') → db() → newQuery()，尊重 $connection。
 *   - L-37：删除全仓库无引用的 static $obj / $mname。
 *   - L-38：getCacher() 已创建时返回缓存对象（原来返回 null，契约混乱）。
 *   - L-39：cache() 不再把 0 / '' / false / [] 当作未命中。
 */
namespace fast;

/* 模型基础类（统一继承 Model，命名遵循 ThinkPHP 规范） */
#[\AllowDynamicProperties]
class Model extends \fast\tools\Model {

	// 数据表名称（旧写法；新写法用父类的 $table）
	public $tableName    = null;
	// 数据表主键（旧写法；新写法用父类的 $pk）
	public $tableKey     = null;
	// 数据操作错误信息
	public $error        = null;
	// 缓存对象
	protected $cacher    = null;
	// 最近一次查询对象（供 getSql() / error() 读取，不在构造期连库）
	protected $lastQuery = null;

	// 构造函数：只触发 initialize()，不再构造即连库
	public function __construct(){
		parent::__construct();
	}

	/**
	 * 取查询对象并记下它（getSql() / error() 依赖最近一次查询）
	 */
	public function db(){
		$this->lastQuery = parent::db();
		return $this->lastQuery;
	}

	// 利用 id 查询一条数据
	public function findById($id, $fields = '*'){
		return $this->db()->field($fields)->where($this->getPk(), $id)->find();
	}

	// 获取刚刚运行的 sql 语句
	public function getSql(){return $this->lastQuery ? $this->lastQuery->getSql() : null;}

	// 获取 数据操作过程中产生的错误信息
	public function error(){
		if($this->error !== null){return $this->error;}
		return $this->lastQuery ? $this->lastQuery->error() : null;
	}

	// 在模型内实现缓存 - 获取缓存对象
	protected function getCacher(){
		if($this->cacher instanceof \fast\tools\caches\FileCacher
			|| $this->cacher instanceof \fast\tools\caches\RedisCacher
			|| $this->cacher instanceof \fast\tools\caches\MemcacheCacher){
			return $this->cacher;
		}
		if(!is_null($this->cacher)){return $this->cacher;}
		$config         = sc('cache');
		if(empty($config)){throw new \FastException('缓存设置错误');}
		if(!in_array($config['type'], sc('allowCacheType'))){throw new \FastException('缓存类型错误');}
		$type           = strtolower($config['type']);
		$className      = 'fast\\tools\\caches\\'.ucfirst($type).'Cacher';
		$this->cacher   = $className::getInstance($config);
		return $this->cacher;
	}

	// 在模型内设置缓存
	// 设置并获取缓存数据
	public function cache($name, $parameter = null, $queryMethod = null, $timer = 3600, $isSuper = true){
		if(empty($queryMethod)){throw new \FastException('cache() 缺少用于取数的方法名');}
		if(FP_CLOSE_CACHE){return $this->$queryMethod();}
		$cacher = $this->getCacher();
		$name   = cache_name($name, $parameter, $isSuper);
		// 用 has() 判存在性：缓存值本身是 0 / '' / false / [] 时也要能命中
		if($cacher->has($name)){return $cacher->get($name);}
		$queryRes = $this->$queryMethod();
		// null 视为「不缓存」；其余（含空数组、0、false）正常写入
		if(is_null($queryRes)){return $queryRes;}
		$cacher->set($name, $queryRes, $timer);
		return $queryRes;
	}

	// 模型内清除指定缓存
	public function removeCache($name, $parameter = null, $isSuper = true){
		$cacher = $this->getCacher();
		$name = cache_name($name, $parameter, $isSuper);
		$cacher->removeCache($name);
	}

}
