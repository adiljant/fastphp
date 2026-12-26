<?php
/**
 * 模型基类
 * FastPHP 2.x
 *
 * 基于 $this->m 查询对象，提供：
 * 获取器、修改器、搜索器、字段映射、自动时间戳、只读字段、查询范围、
 * 实体数据、JSON 字段、软删除、延迟写入、模型事件、关联查询。
 */
namespace fast\tools;

#[\AllowDynamicProperties]
abstract class Model implements \ArrayAccess, \JsonSerializable {

	// 表名（新写法）；旧写法用 $tableName
	protected $table       = null;
	// 主键；旧写法用 $tableKey
	protected $pk          = null;
	// 模型名（不写则按类名推导，如 Article -> article）
	protected $name        = null;
	// 连接配置名
	protected $connection  = 'db';

	// 自动时间戳
	protected $autoWriteTimestamp = false;
	protected $createTime  = 'create_time';
	protected $updateTime  = 'update_time';
	protected $timestampType = 'int';      // int | datetime

	// 软删除
	protected $softDelete  = false;
	protected $deleteTime  = 'delete_time';

	// 字段描述： array('title' => '标题')，用于验证错误信息里的 :field
	protected $field       = array();
	// 字段自动完成：新增与更新都处理
	protected $auto        = array();
	// 字段自动完成：仅新增
	protected $insert      = array();
	// 字段自动完成：仅更新
	protected $update      = array();
	// 输出追加字段： array('status_text')，需要有 getStatusTextAttr()
	protected $append      = array();
	// 写入白名单（字段严格模式，空表示不限制）
	protected $allowWrite  = array();
	// 保存时是否自动校验（模型定义了 $rule 才生效）
	protected $autoValidate = true;
	// 只读字段（更新时忽略）
	protected $readonly    = array();
	// 类型转换
	protected $casts       = array();
	// 类型转换别名（ThinkPHP 写法，优先于 $casts）
	protected $type        = array();
	// JSON 字段
	protected $json        = array();
	// 输出隐藏 / 只显示
	protected $hidden      = array();
	protected $visible     = array();
	// 字段映射： array('db_field' => 'alias')
	protected $map         = array();
	// 事件： array('before_insert' => 'methodName' | Closure)
	protected $event       = array();
	// 虚拟模型（无数据表）
	protected $virtual     = false;

	// 实体数据
	protected $data        = array();
	protected $origin      = array();
	protected $relations   = array();
	protected $exists      = false;

	// 延迟写入队列
	protected static $lazyQueue      = array();
	protected static $lazyRegistered = false;
	protected static $tableCache     = array();

	/* ======================= 初始化 ======================= */

	public function __construct(){
		$this->initialize();
	}

	/**
	 * 模型初始化：实例化时自动调用，子类覆盖它做一次性准备
	 * protected function initialize(){
	 *     $this->connection = 'db2';
	 * }
	 */
	protected function initialize(){}

	/* ======================= 基础信息 ======================= */

	public function getTableName(){
		if(!empty($this->table)){return $this->table;}
		if(!empty($this->name)){
			$name = $this->name;
			if(preg_match('/[A-Z]/', $name)){
				$name = strtolower(preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name));
			}
			return $name;
		}
		if(isset($this->tableName) && !empty($this->tableName)){return $this->tableName;}
		if($this->virtual){return null;}
		$class = get_class($this);
		if(isset(self::$tableCache[$class])){return self::$tableCache[$class];}
		$short = substr($class, strrpos($class, '\\') === false ? 0 : strrpos($class, '\\') + 1);
		$short = preg_replace('/Model$/', '', $short);
		$table = strtolower(preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $short));
		self::$tableCache[$class] = $table;
		return $table;
	}

	public function getPk(){
		if(!empty($this->pk)){return $this->pk;}
		if(isset($this->tableKey) && !empty($this->tableKey)){return $this->tableKey;}
		return 'id';
	}

	public function isVirtual(){return (bool)$this->virtual;}
	public function getConnectionName(){return $this->connection;}

	/**
	 * 获取查询对象
	 */
	public function db(){
		return $this->newQuery();
	}

	public function newQuery(){
		if($this->virtual){
			throw new \FastException('虚拟模型（'.$this->getTableName().'）不支持数据库操作');
		}
		$q = Database::table($this->getTableName(), null, $this->connection);
		$q->setModel(get_class($this));
		if($this->softDelete){
			$q->softDelete($this->deleteTime, $this->timestampType === 'datetime' ? 'datetime' : 'int');
		}
		return $q;
	}

	/* ======================= 数据读写 ======================= */

	public function setRawData(array $row){
		$this->data   = $row;
		$this->origin = $row;
		return $this;
	}

	public function setExists($exists = true){$this->exists = (bool)$exists; return $this;}
	public function exists(){return $this->exists;}

	public function getData(){return $this->data;}
	public function getOrigin($field = null){
		if(is_null($field)){return $this->origin;}
		return isset($this->origin[$field]) ? $this->origin[$field] : null;
	}

	/**
	 * 批量赋值
	 */
	public function fill(array $data){
		foreach($data as $k => $v){
			$this->setAttr($this->realField($k), $v);
		}
		return $this;
	}

	/**
	 * 字段映射：别名 -> 真实字段
	 */
	public function realField($name){
		if(!empty($this->map)){
			$flip = array_flip($this->map);
			if(isset($flip[$name])){return $flip[$name];}
		}
		return $name;
	}

	public function getAttr($name){
		$value = array_key_exists($name, $this->data) ? $this->data[$name] : null;

		// JSON 字段
		if($this->isJsonField($name)){
			if(is_string($value) && $value !== ''){
				$decoded = json_decode($value, true);
				if(json_last_error() === JSON_ERROR_NONE){$value = $decoded;}
			}
		}elseif(isset($this->castMap()[$name])){
			$value = $this->castRead($this->castMap()[$name], $value);
		}

		// 获取器
		$method = 'get'.self::camelize($name).'Attr';
		if(method_exists($this, $method)){
			$value = $this->$method($value, $this->data);
		}
		return $value;
	}

	public function setAttr($name, $value){
		// 修改器
		$method = 'set'.self::camelize($name).'Attr';
		if(method_exists($this, $method)){
			$value = $this->$method($value, $this->data);
		}
		if($this->isJsonField($name)){
			if(is_array($value) || is_object($value)){
				$value = json_encode($value, JSON_UNESCAPED_UNICODE);
			}
		}elseif(isset($this->castMap()[$name])){
			$value = $this->castWrite($this->castMap()[$name], $value);
		}
		$this->data[$name] = $value;
		return $this;
	}

	/**
	 * 合并后的类型转换表：$type 覆盖 $casts
	 */
	public function castMap(){
		if(empty($this->type)){return $this->casts;}
		return array_merge($this->casts, $this->type);
	}

	public function isJsonField($name){
		return in_array($name, $this->json, true) || (isset($this->castMap()[$name]) && $this->castMap()[$name] === 'json');
	}

	protected function castRead($type, $value){
		if(is_null($value)){return $value;}
		switch(strtolower($type)){
			case 'int': case 'integer': return (int)$value;
			case 'float': case 'double': case 'decimal': return (float)$value;
			case 'bool': case 'boolean': return (bool)$value;
			case 'string': return (string)$value;
			case 'array': return is_array($value) ? $value : (array)json_decode((string)$value, true);
			case 'json': return is_array($value) ? $value : json_decode((string)$value, true);
			case 'timestamp':
				if(is_numeric($value)){return (int)$value;}
				$t = strtotime((string)$value);
				return $t === false ? $value : $t;
			case 'datetime': return is_numeric($value) ? date('Y-m-d H:i:s', $value) : $value;
		}
		return $value;
	}

	protected function castWrite($type, $value){
		if(is_null($value)){return $value;}
		switch(strtolower($type)){
			case 'int': case 'integer': return (int)$value;
			case 'float': case 'double': case 'decimal': return (float)$value;
			case 'bool': case 'boolean': return $value ? 1 : 0;
			case 'string': return (string)$value;
			case 'array': case 'json':
				return is_array($value) || is_object($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
			case 'timestamp':
				return is_numeric($value) ? (int)$value : (strtotime((string)$value) ?: 0);
			case 'datetime':
				return is_numeric($value) ? date('Y-m-d H:i:s', $value) : $value;
		}
		return $value;
	}

	/* ======================= 魔术方法 ======================= */

	public function __get($name){
		if($name === 'm'){return $this->db();}
		if(array_key_exists($name, $this->data)){return $this->getAttr($name);}
		// 字段映射别名
		if(!empty($this->map)){
			$flip = array_flip($this->map);
			if(isset($flip[$name]) && array_key_exists($flip[$name], $this->data)){
				return $this->getAttr($flip[$name]);
			}
		}
		if(method_exists($this, $name)){return $this->getRelationValue($name);}
		// 获取器定义的虚拟字段，例如 getUrlAttr($value, $data)
		$getter = 'get'.self::camelize($name).'Attr';
		if(method_exists($this, $getter)){return $this->getAttr($name);}
		return null;
	}

	public function __set($name, $value){
		if($name === 'm'){
			$this->m = $value;
			return;
		}
		$this->setAttr($name, $value);
	}

	public function __isset($name){
		return array_key_exists($name, $this->data) || isset($this->relations[$name]);
	}

	public function __unset($name){
		unset($this->data[$name], $this->relations[$name]);
	}

	/**
	 * 与 __isset() 保持一致：按 array_key_exists 判存在，null 值也算「字段存在」。
	 * 原先用 isset()，null 值返回 false，与 $model->x 给出相反答案。
	 */
	#[\ReturnTypeWillChange]
	public function offsetExists($offset){
		return array_key_exists($offset, $this->data) || isset($this->relations[$offset]);
	}
	#[\ReturnTypeWillChange]
	public function offsetGet($offset){return $this->getAttr($offset);}
	#[\ReturnTypeWillChange]
	public function offsetSet($offset, $value){$this->setAttr($offset, $value);}
	#[\ReturnTypeWillChange]
	public function offsetUnset($offset){unset($this->data[$offset]);}

	public function toArray(){
		$result = array();
		foreach($this->data as $k => $v){
			if(in_array($k, $this->hidden, true)){continue;}
			if(!empty($this->visible) && !in_array($k, $this->visible, true)){continue;}
			$key = isset($this->map[$k]) ? $this->map[$k] : $k;
			$result[$key] = $this->getAttr($k);
		}
		// 追加访问器字段
		foreach($this->append as $name){
			if(array_key_exists($name, $result)){continue;}
			$result[$name] = $this->getAttr($name);
		}
		foreach($this->relations as $name => $value){
			if($value instanceof Collection){$result[$name] = $value->toArray();}
			elseif($value instanceof Model){$result[$name] = $value->toArray();}
			else{$result[$name] = $value;}
		}
		return $result;
	}

	public function toJson(){
		return json_encode($this->toArray(), JSON_UNESCAPED_UNICODE);
	}

	/**
	 * 让 json_encode($model) 走 toArray()。
	 * 原先所有属性都是 protected，json_encode($model) 得到 "{}"，
	 * 而套一层 Collection 反而能正常序列化 —— 同一个返回对象行为不一致。
	 */
	#[\ReturnTypeWillChange]
	public function jsonSerialize(){
		return $this->toArray();
	}

	public function __toString(){return $this->toJson();}

	/* ======================= 关联 ======================= */

	public function hasOne($class, $foreignKey, $localKey = null){
		return new HasOne($this, $this->newRelated($class), $foreignKey, $localKey ?: $this->getPk());
	}

	public function hasMany($class, $foreignKey, $localKey = null){
		return new HasMany($this, $this->newRelated($class), $foreignKey, $localKey ?: $this->getPk());
	}

	public function belongsTo($class, $foreignKey, $ownerKey = null){
		return new BelongsTo($this, $this->newRelated($class), $foreignKey, $ownerKey ?: 'id');
	}

	public function belongsToMany($class, $table, $foreignKey, $relatedKey = null){
		return new BelongsToMany($this, $this->newRelated($class), $table, $foreignKey, $relatedKey ?: 'id', $this->getPk());
	}

	protected function newRelated($class){
		if($class instanceof Model){return $class;}
		if(!is_string($class) || $class === ''){
			throw new \FastException('关联模型不存在：'.(is_string($class) ? $class : gettype($class)));
		}
		// 完整类名直接命中：belongsTo('common\model\Profile', ...)
		if(class_exists($class)){return new $class();}

		// 类名即文件名，不加 Model 后缀：User → app/model/user.php
		// 优先按“当前模型所在命名空间”解析：common\model\User::profile()
		// → common\model\profile，app\model\Article::user() → app\model\user
		$tried = array();
		$pos   = strrpos(static::class, '\\');
		if($pos !== false){
			$local = substr(static::class, 0, $pos).'\\'.$class;
			$tried[] = $local;
			if(class_exists($local)){return new $local();}
		}

		// 再按应用模型目录兜底
		foreach(array('app\\model\\'.$class, 'common\\model\\'.$class) as $ns){
			$tried[] = $ns;
			if(class_exists($ns)){return new $ns();}
		}

		throw new \FastException('关联模型不存在：'.$class.'（已尝试：'.implode('、', array_unique($tried)).'）');
	}

	public function relation($name){
		if(!method_exists($this, $name)){
			throw new \FastException('关联方法不存在：'.$name);
		}
		$relation = $this->$name();
		if(!$relation instanceof Relation){
			throw new \FastException($name.' 不是有效的关联方法（必须返回 Relation）');
		}
		return $relation->setName($name);
	}

	public function getRelationValue($name){
		if(array_key_exists($name, $this->relations)){return $this->relations[$name];}
		$relation = $this->relation($name);
		$value    = $relation->getResults($this);
		$this->relations[$name] = $value;
		return $value;
	}

	public function setRelation($name, $value){
		$this->relations[$name] = $value;
		return $this;
	}

	public function getRelations(){return $this->relations;}

	/* ======================= 查询静态入口 ======================= */

	public static function find($id = null){
		$model = new static();
		// 走 applyWhere：支持标量主键 / 数组条件 / 闭包三种形态。
		// 原实现只处理标量，Article::find(['id' => 1]) 会生成 WHERE `id` `id` 这样的畸形 SQL。
		$query = $model->applyWhere($model->newQuery(), $id);
		return $query->find();
	}

	/**
	 * 搜索器：Article::withSearch(['title','status'], $request->param())
	 */
	public static function withSearch(array $fields, array $data = array()){
		$model = new static();
		$query = $model->newQuery();
		foreach($fields as $field){
			$method = 'search'.self::camelize($field).'Attr';
			if(method_exists($model, $method)){
				$value = array_key_exists($field, $data) ? $data[$field] : null;
				$model->$method($query, $value, $data);
			}
		}
		return $query;
	}

	/**
	 * 查询范围： Article::scope('published')->select()
	 */
	public static function scope($name, ...$args){
		$model  = new static();
		$method = 'scope'.self::camelize($name);
		if(!method_exists($model, $method)){
			throw new \FastException('查询范围不存在：'.$name);
		}
		$query = $model->newQuery();
		$model->$method($query, ...$args);
		return $query;
	}

	/* ======================= 静态入口（对齐 ThinkPHP） ======================= */

	/**
	 * 创建并保存
	 * $article = Article::create(array('title' => 'x'));
	 */
	public static function create(array $data = array(), $validate = true){
		$model = new static();
		if($validate === false){$model->autoValidate = false;}
		$model->fill($data);
		$model->save();
		return $model;
	}

	/**
	 * 查询一条记录
	 * Article::get(1) / Article::get(array('status' => 1))
	 */
	public static function get($where = null, $field = '*'){
		$model = new static();
		$query = $model->applyWhere($model->newQuery(), $where);
		if($field !== '*'){$query->field($field);}
		return $query->find();
	}

	/**
	 * 查询多条记录
	 * Article::all() / Article::all(array('status' => 1))
	 */
	public static function all($where = null, $field = '*'){
		$model = new static();
		$query = $model->applyWhere($model->newQuery(), $where);
		if($field !== '*'){$query->field($field);}
		return $query->select();
	}

	/**
	 * 按主键批量删除（软删除模型自动走软删除，与实例 delete() 语义一致）
	 * Article::destroy(1) / Article::destroy(array(1, 2)) / Article::destroy('1,2')
	 *
	 * 逐条走实例 delete()，因此 before_delete / after_delete 事件会触发，
	 * 与 $article->delete() 行为一致。原实现直接拼 SQL，事件完全不触发。
	 */
	public static function destroy($ids){
		$model = new static();
		$pk    = $model->getPk();
		if(is_array($ids)){
			$list = $ids;
		}else{
			$list = array();
			foreach(explode(',', (string)$ids) as $id){
				if(trim($id) !== ''){$list[] = trim($id);}
			}
		}
		if(empty($list)){return 0;}
		$rows = $model->newQuery()->whereIn($pk, $list)->select();
		if($rows instanceof Collection){$rows = $rows->toArray();}
		if(empty($rows)){return 0;}
		$count = 0;
		foreach($rows as $row){
			$one = new static();
			$one->setRawData((array)$row);
			$one->setExists(true);
			try{
				$one->delete();
				$count++;
			}catch(\Throwable $e){
				// 单条失败不中断整批，但也不计入成功数
				continue;
			}
		}
		return $count;
	}

	/**
	 * 低层逃生舱：直接拼 SQL 批量删除，不触发模型事件
	 */
	public static function destroyRaw($ids){
		$model = new static();
		$pk    = $model->getPk();
		if(is_array($ids)){
			$list = $ids;
		}else{
			$list = array();
			foreach(explode(',', (string)$ids) as $id){
				if(trim($id) !== ''){$list[] = trim($id);}
			}
		}
		if(empty($list)){return 0;}
		$query = $model->newQuery();
		// 对软删除模型，destroyRaw 走软删除语义（只 update delete_time、不触发事件），
		// 但必须 withTrashed 绕过软删除过滤，否则已软删行被排除、更新不到（逃生舱静默失效）。
		if($model->softDelete){
			$query->withTrashed();
			$query->whereIn($pk, $list);
			$value = $model->timestampType === 'datetime' ? date('Y-m-d H:i:s') : time();
			return $query->update(array($model->deleteTime => $value));
		}
		return $query->where($pk, 'in', $list)->delete();
	}

	/**
	 * 批量保存（N 条独立 INSERT，包在事务里，中途失败整体回滚）
	 */
	public static function saveAll(array $list){
		$models = array();
		$run = function() use ($list, &$models){
			foreach($list as $item){
				$model = new static();
				$data  = $item instanceof Model ? $item->getData() : (array)$item;
				$model->fill($data);
				$model->save();
				$models[] = $model;
			}
		};
		$first = new static();
		if($first->isVirtual() || !class_exists('fast\\tools\\Database')){
			$run();
		}else{
			Database::transaction($run, $first->getConnectionName());
		}
		return new Collection($models);
	}

	/**
	 * 静态更新
	 * Article::update(array('title' => 'x'), 1);
	 * Article::update(array('title' => 'x'), array('id' => 1));
	 * Article::update(array('title' => 'x'));   // 数据里带主键
	 *
	 * 逐条走「查出模型 → fill() → save()」，因此修改器、只读字段、写入白名单、
	 * 自动时间戳、模型事件、保存前校验全部生效 —— 与 $article->save() 结果一致。
	 * 原实现直接 newQuery()->update($data)，绕过上述全部模型能力，
	 * 同一份「更新文章」逻辑用两种写法会得到不同结果（update_time 不刷新、readonly 被改写、事件不触发）。
	 *
	 * 条件命中多条时逐条处理并返回受影响行数；条件不是单主键时仍走模型路径。
	 */
	public static function update(array $data = array(), $where = null){
		$model = new static();
		if(is_null($where)){
			$pk = $model->getPk();
			if(!isset($data[$pk])){
				throw new \FastException('静态 update 需要条件，或在数据里带上主键 '.$pk);
			}
			$where = array($pk => $data[$pk]);
			unset($data[$pk]);
		}
		$query = $model->applyWhere($model->newQuery(), $where);
		// 取主键列表后逐条走模型保存路径
		$pk    = $model->getPk();
		$rows  = $query->field($pk)->select();
		if($rows instanceof Collection){$rows = $rows->toArray();}
		if(empty($rows)){return 0;}
		$affected = 0;
		foreach($rows as $row){
			$id = is_array($row) ? (isset($row[$pk]) ? $row[$pk] : null) : null;
			if(is_null($id)){continue;}
			$one = new static();
			$one->setRawData(array($pk => $id));
			$one->setExists(true);
			$one->fill($data);
			if($one->save() !== false){$affected++;}
		}
		return $affected;
	}

	/**
	 * 低层逃生舱：直接拼 SQL 更新，不走任何模型特性（修改器 / 只读 / 事件 / 时间戳 / 校验）
	 * 仅在明确需要批量 SQL 更新时使用；日常更新请用 update() 或 $model->save()
	 */
	public static function updateRaw(array $data = array(), $where = null){
		$model = new static();
		if(is_null($where)){
			$pk = $model->getPk();
			if(!isset($data[$pk])){
				throw new \FastException('updateRaw 需要条件，或在数据里带上主键 '.$pk);
			}
			$where = array($pk => $data[$pk]);
			unset($data[$pk]);
		}
		$query = $model->applyWhere($model->newQuery(), $where);
		return $query->update($data);
	}

	/**
	 * 分批处理
	 * Article::chunk(100, function($rows){ ... });
	 */
	public static function chunk($size, \Closure $callback){
		$model = new static();
		return $model->newQuery()->chunk($size, $callback);
	}

	/**
	 * 模型事务
	 * Article::transaction(function(){ ... });
	 */
	public static function transaction(\Closure $callback){
		$model = new static();
		return Database::transaction($callback, $model->getConnectionName());
	}

	/** 应用查询条件：主键 / 数组 / 闭包 / 空 */
	protected function applyWhere($query, $where){
		if(is_null($where) || $where === '' || $where === array()){return $query;}
		if(is_array($where)){
			$query->where($where);
		}elseif($where instanceof \Closure){
			$where($query);
		}else{
			$query->where($this->getPk(), '=', $where);
		}
		return $query;
	}

	/**
	 * 关联存在查询：只取「存在满足条件的关联数据」的主记录
	 *   Article::has('comments')                                 有评论的文章
	 *   Article::whereHas('comments', function($q){              有「已通过」评论的文章
	 *       $q->where('status', 1);
	 *   })->select();
	 * @param string   $relation 关联方法名
	 * @param \Closure|null $callback 对关联查询追加条件
	 * @return \fast\tools\Query
	 */
	public static function whereHas($relation, ?\Closure $callback = null){
		$model = new static();
		$query = $model->newQuery();
		return $model->buildHasQuery($query, $relation, $callback);
	}

	/**
	 * whereHas 的无条件版本：只要存在关联数据
	 */
	public static function has($relation){
		return static::whereHas($relation);
	}

	/**
	 * 构建关联存在查询（EXISTS 子查询，避免 JOIN 带来重复行）
	 */
	protected function buildHasQuery($query, $relation, ?\Closure $callback = null){
		$rel = $this->relation($relation);
		if(!method_exists($rel, 'getWhereHasQuery')){
			throw new \FastException('关联类型不支持 whereHas：'.$relation);
		}
		$sub = $rel->getWhereHasQuery($callback);
		if(!$sub instanceof Query){
			throw new \FastException('关联 '.$relation.' 无法构建 exists 子查询');
		}
		return $query->whereExists($sub);
	}

	/**
	 * 保存前验证：模型里定义 $rule / $message / $field 即可
	 */
	protected function checkData(array $data, $scene = ''){
		if(!property_exists($this, 'rule') || empty($this->rule)){return true;}
		$messages = property_exists($this, 'message') ? (array)$this->message : array();
		$validate = new Validate($this->rule, $messages);
		if($scene === '' && property_exists($this, 'scene') && !empty($this->scene)){
			// 模型定义了 $scene 时，按 insert / update 自动选择
			$scene = $this->exists ? (isset($this->scene['edit']) ? 'edit' : '') : (isset($this->scene['add']) ? 'add' : '');
		}
		if($scene !== ''){$validate->scene($scene);}
		if(property_exists($this, 'field') && !empty($this->field)){
			$validate->field($this->field);
		}
		if(!$validate->check($data)){
			$this->error = $validate->getError();
			throw new ValidateException($validate->getError(), $validate->getErrors(), $data);
		}
		return true;
	}

	/**
	 * 设置写入白名单
	 * $model->allowField('title,content')
	 */
	public function allowField($fields){
		if(is_array($fields)){
			$this->allowWrite = $fields;
		}else{
			$list = array();
			foreach(explode(',', (string)$fields) as $f){
				if(trim($f) !== ''){$list[] = trim($f);}
			}
			$this->allowWrite = $list;
		}
		return $this;
	}

	public static function __callStatic($method, $args){
		$model  = new static();
		$scope  = 'scope'.self::camelize($method);
		if(method_exists($model, $scope)){
			$query = $model->newQuery();
			$model->$scope($query, ...$args);
			return $query;
		}
		return $model->newQuery()->$method(...$args);
	}

	public function __call($method, $args){
		// 实例级关联存在查询：$article->whereHas('comments', $cb) 等价于 Article::whereHas(...)
		if($method === 'whereHas' || $method === 'has'){
			$relation = isset($args[0]) ? $args[0] : '';
			$callback = isset($args[1]) && $args[1] instanceof \Closure ? $args[1] : null;
			$query = $this->newQuery();
			return $this->buildHasQuery($query, $relation, $callback);
		}
		$scope = 'scope'.self::camelize($method);
		if(method_exists($this, $scope)){
			$query = $this->newQuery();
			$this->$scope($query, ...$args);
			return $query;
		}
		return $this->newQuery()->$method(...$args);
	}

	/* ======================= 写入 ======================= */

	public function save(?array $data = null){
		if(!is_null($data)){$this->fill($data);}
		// 模型定义了 $rule 时，保存前自动校验
		if($this->autoValidate){$this->checkData($this->data);}
		$this->fire('before_write');
		if($this->exists){
			$result = $this->performUpdate();
		}else{
			$result = $this->performInsert();
		}
		$this->fire('after_write');
		return $result;
	}

	protected function performInsert(){
		if($this->virtual){
			$this->exists = true;
			return true;
		}
		$this->fire('before_insert');
		$this->applyTimestamp('insert');
		$this->applyAuto('insert');
		$data = $this->writableData(false);
		$id   = $this->newQuery()->insert($data);
		$pk   = $this->getPk();
		if($id && !isset($this->data[$pk])){$this->data[$pk] = $id;}
		$this->origin = $this->data;
		$this->exists = true;
		$this->fire('after_insert');
		return $id;
	}

	protected function performUpdate(){
		$pk = $this->getPk();
		if(!isset($this->data[$pk])){
			throw new \FastException('更新需要主键值（'.$pk.'）');
		}
		if($this->virtual){return true;}
		// 软删除模型：newQuery() 带软删除条件，对已删除的记录更新会影响 0 行。
		// 原先无论影响几行都执行 $this->origin = $this->data 并返回成功 ——
		// 数据没改，调用方以为改了。这里改用 withTrashed() 并按 rowCount 判定。
		$query = $this->newQuery();
		if($this->softDelete){$query->withTrashed();}
		$this->fire('before_update');
		$this->applyTimestamp('update');
		$this->applyAuto('update');
		$data = $this->writableData(true);
		unset($data[$pk]);
		if(empty($data)){return true;}
		$rows = $query->where($pk, $this->data[$pk])->update($data);
		if((int)$rows === 0){
			// 记录已不存在（被软删除或被物理删除）：不刷新 origin，让调用方能看出未生效
			return 0;
		}
		$this->origin = $this->data;
		$this->fire('after_update');
		return $rows;
	}

	/**
	 * 取出可写字段；更新时剔除只读字段
	 */
	protected function writableData($isUpdate){
		$data = $this->data;
		// 字段白名单：非空时只允许这些字段写入
		if(!empty($this->allowWrite)){
			$data = array_intersect_key($data, array_flip($this->allowWrite));
		}
		if($isUpdate){
			foreach($this->readonly as $field){
				unset($data[$field]);
			}
		}
		return $data;
	}

	/**
	 * 字段自动完成
	 * protected $auto   = array('status' => 1, 'code' => array('strtoupper', 'abc'));
	 * protected $insert = array('create_ip' => array('get_client_ip'));
	 * protected $update = array('update_ip' => array('get_client_ip'));
	 */
	protected function applyAuto($type){
		$rules = array_merge($this->auto, $type === 'insert' ? $this->insert : $this->update);
		foreach($rules as $field => $rule){
			$value = is_array($rule) ? call_user_func_array($rule[0], isset($rule[1]) ? (array)$rule[1] : array()) : $rule;
			$this->data[$field] = $value;
		}
	}

	protected function applyTimestamp($type){
		if(!$this->autoWriteTimestamp){return;}
		if(is_string($this->autoWriteTimestamp) && in_array(strtolower($this->autoWriteTimestamp), array('int', 'datetime'), true)){
			$this->timestampType = strtolower($this->autoWriteTimestamp);
		}
		$now = $this->timestampType === 'datetime' ? date('Y-m-d H:i:s') : time();
		if($type === 'insert' && !isset($this->data[$this->createTime])){
			$this->data[$this->createTime] = $now;
		}
		$this->data[$this->updateTime] = $now;
	}

	public function delete(){
		$pk = $this->getPk();
		if(!$this->exists || !isset($this->data[$pk])){
			throw new \FastException('删除需要主键值（'.$pk.'）');
		}
		if($this->virtual){
			$this->exists = false;
			return true;
		}
		$this->fire('before_delete');
		// 软删除模型：newQuery() 带软删除条件，对已删除的记录再删一次会静默成功。
		// 改用 withTrashed() 并按 rowCount 判定，记录不存在时返回 false。
		$query = $this->newQuery();
		if($this->softDelete){$query->withTrashed();}
		if($this->softDelete){
			$value = $this->timestampType === 'datetime' ? date('Y-m-d H:i:s') : time();
			$rows  = $query->where($pk, $this->data[$pk])->update(array($this->deleteTime => $value));
		}else{
			$rows  = $query->where($pk, $this->data[$pk])->delete();
		}
		if((int)$rows === 0){return false;}
		if($this->softDelete){$this->data[$this->deleteTime] = $value;}
		$this->exists = false;
		$this->fire('after_delete');
		return true;
	}

	/**
	 * 强制删除（软删除模型）
	 */
	public function forceDelete(){
		$pk = $this->getPk();
		if(!isset($this->data[$pk])){return false;}
		$this->newQuery()->withTrashed()->where($pk, $this->data[$pk])->delete();
		$this->exists = false;
		return true;
	}

	/**
	 * 恢复软删除
	 */
	public function restore(){
		$pk = $this->getPk();
		if(!isset($this->data[$pk])){return false;}
		$this->newQuery()->withTrashed()->where($pk, $this->data[$pk])->update(array($this->deleteTime => null));
		$this->data[$this->deleteTime] = null;
		$this->exists = true;
		return true;
	}

	public function trashed(){
		if(!$this->softDelete){return false;}
		$value = isset($this->data[$this->deleteTime]) ? $this->data[$this->deleteTime] : null;
		return !empty($value);
	}

	/* ======================= 延迟写入 ======================= */

	public function lazySave(?array $data = null){
		if(!is_null($data)){$this->fill($data);}
		$pk = $this->getPk();
		if(!isset($this->data[$pk])){
			throw new \FastException('延迟写入需要主键值（'.$pk.'）');
		}
		self::$lazyQueue[get_class($this).':'.$this->data[$pk]] = $this;
		self::registerLazy();
		return $this;
	}

	protected static function registerLazy(){
		if(self::$lazyRegistered){return;}
		self::$lazyRegistered = true;
		register_shutdown_function(array('fast\\tools\\Model', 'flushLazy'));
	}

	public static function flushLazy(){
		if(empty(self::$lazyQueue)){return 0;}
		$count = 0;
		foreach(self::$lazyQueue as $model){
			try{
				$model->save();
				$count++;
			}catch(\Throwable $e){
				error_log('FastPHP lazySave error: '.$e->getMessage());
			}
		}
		self::$lazyQueue = array();
		return $count;
	}

	/* ======================= 校验 ======================= */

	/**
	 * 校验模型数据
	 * $model->validate(array('title' => 'require|max:50'))   直接给规则
	 * $model->validate('Article.add')                        验证器 + 场景
	 */
	public function validate($rules, array $messages = array()){
		if(is_string($rules)){
			$v = function_exists('resolve_validator_full') ? resolve_validator_full($rules) : null;
			if(is_null($v)){throw new \FastException('验证器不存在：'.$rules);}
			if(!empty($messages)){$v->message(array_merge($v->getMessages(), $messages));}
			if($v->check($this->data)){return true;}
			$this->error = $v->getError();
			return false;
		}
		$validate = new Validate($rules, $messages);
		if($validate->check($this->data)){return true;}
		$this->error = $validate->getError();
		return false;
	}

	/* ======================= 事件 ======================= */

	protected function fire($event){
		if(isset($this->event[$event])){
			$handler = $this->event[$event];
			if(is_callable($handler)){
				call_user_func($handler, $this);
			}elseif(method_exists($this, $handler)){
				$this->$handler($this);
			}
			return;
		}
		$method = 'on'.str_replace('_', '', ucwords($event, '_'));
		if(method_exists($this, $method)){
			$this->$method($this);
		}
	}

	/* ======================= 工具 ======================= */

	public static function camelize($name){
		return str_replace(' ', '', ucwords(str_replace('_', ' ', $name)));
	}

	public static function snakize($name){
		return strtolower(preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name));
	}
}