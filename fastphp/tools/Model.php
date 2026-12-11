<?php
/**
 * 模型基类
 * FastPHP 2.0
 *
 * 基于 $this->m 查询对象，提供：
 * 获取器、修改器、搜索器、字段映射、自动时间戳、只读字段、查询范围、
 * 实体数据、JSON 字段、软删除、延迟写入、模型事件、关联查询。
 */
namespace FastPHP\tools;

#[\AllowDynamicProperties]
abstract class Model implements \ArrayAccess {

	// 表名（新写法）；旧写法用 $tableName
	protected $table       = null;
	// 主键；旧写法用 $tableKey
	protected $pk          = null;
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

	// 只读字段（更新时忽略）
	protected $readonly    = array();
	// 类型转换
	protected $casts       = array();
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

	/* ======================= 基础信息 ======================= */

	public function getTableName(){
		if(!empty($this->table)){return $this->table;}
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
		}elseif(isset($this->casts[$name])){
			$value = $this->castRead($this->casts[$name], $value);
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
		}elseif(isset($this->casts[$name])){
			$value = $this->castWrite($this->casts[$name], $value);
		}
		$this->data[$name] = $value;
		return $this;
	}

	public function isJsonField($name){
		return in_array($name, $this->json, true) || (isset($this->casts[$name]) && $this->casts[$name] === 'json');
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

	#[\ReturnTypeWillChange]
	public function offsetExists($offset){return isset($this->data[$offset]);}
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
		// 类名即文件名，不加 Model 后缀：User → app/models/user.php
		if(class_exists($class)){return new $class();}
		$ns = 'app\\models\\'.$class;
		if(class_exists($ns)){return new $ns();}
		throw new \FastException('关联模型不存在：'.$class.'（类名需与文件一致，如 class User 对应 app/models/user.php）');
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
		$query = $model->newQuery();
		if(!is_null($id)){$query->where($model->getPk(), $id);}
		return $query->find();
	}

	public static function create(array $data = array()){
		$model = new static();
		$model->fill($data);
		$model->save();
		return $model;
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
		$scope = 'scope'.self::camelize($method);
		if(method_exists($this, $scope)){
			$query = $this->newQuery();
			$this->$scope($query, ...$args);
			return $query;
		}
		return $this->newQuery()->$method(...$args);
	}

	/* ======================= 写入 ======================= */

	public function save(array $data = null){
		if(!is_null($data)){$this->fill($data);}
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
		$this->fire('before_update');
		$this->applyTimestamp('update');
		$data = $this->writableData(true);
		unset($data[$pk]);
		if(empty($data)){return true;}
		$rows = $this->newQuery()->where($pk, $this->data[$pk])->update($data);
		$this->origin = $this->data;
		$this->fire('after_update');
		return $rows;
	}

	/**
	 * 取出可写字段；更新时剔除只读字段
	 */
	protected function writableData($isUpdate){
		$data = $this->data;
		if($isUpdate){
			foreach($this->readonly as $field){
				unset($data[$field]);
			}
		}
		return $data;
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
		if($this->softDelete){
			$value = $this->timestampType === 'datetime' ? date('Y-m-d H:i:s') : time();
			$this->newQuery()->where($pk, $this->data[$pk])->update(array($this->deleteTime => $value));
			$this->data[$this->deleteTime] = $value;
		}else{
			$this->newQuery()->where($pk, $this->data[$pk])->delete();
		}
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

	public function lazySave(array $data = null){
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
		register_shutdown_function(array('FastPHP\\tools\\Model', 'flushLazy'));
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

	public function validate(array $rules, array $messages = array()){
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