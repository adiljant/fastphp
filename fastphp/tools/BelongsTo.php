<?php
namespace fast\tools;

/**
 * 从属：主模型属于某个关联数据
 * belongsTo(User::class, 'user_id', 'id')
 */
class BelongsTo extends Relation {

	protected $ownerKey;

	public function __construct(Model $parent, Model $related, $foreignKey, $ownerKey){
		parent::__construct($parent, $related);
		$this->foreignKey = $foreignKey;
		$this->ownerKey   = $ownerKey;
	}

	public function getResults(Model $parent){
		$value = $this->valueOf($parent, $this->foreignKey);
		if(is_null($value) || $value === ''){return null;}
		return $this->related->newQuery()->where($this->ownerKey, $value)->find();
	}

	public function eagerLoad(array $models, ?\Closure $constraint = null){
		$keys = $this->keysOf($models, $this->foreignKey);
		$map  = array();
		if(!empty($keys)){
			$query = $this->related->newQuery()->whereIn($this->ownerKey, $keys);
			$this->applyConstraint($query, $constraint);
			foreach($query->select() as $row){
				$map[$this->valueOf($row, $this->ownerKey)] = $row;
			}
		}
		foreach($models as $model){
			$key = $this->valueOf($model, $this->foreignKey);
			$model->setRelation($this->name, isset($map[$key]) ? $map[$key] : null);
		}
	}

	public function loadCount(array $models){
		$keys  = $this->keysOf($models, $this->foreignKey);
		$found = array();
		if(!empty($keys)){
			foreach($this->related->newQuery()->whereIn($this->ownerKey, $keys)->select() as $row){
				$found[$this->valueOf($row, $this->ownerKey)] = true;
			}
		}
		foreach($models as $model){
			$key = $this->valueOf($model, $this->foreignKey);
			$model->setAttr($this->countKey(), isset($found[$key]) ? 1 : 0);
		}
	}

	/**
	 * whereHas 用的关联 EXISTS 子查询：
	 * SELECT 1 FROM 关联表 WHERE 关联表.主键 = 主表.外键 [AND 约束]
	 */
	public function getWhereHasQuery(?\Closure $constraint = null){
		$q = $this->related->newQuery();
		$parentTable = $q->prefixedTable($this->parent->getTableName());
		$q->whereRaw($q->quoteField($this->ownerKey).' = '.$q->quoteField($parentTable.'.'.$this->foreignKey));
		$this->applyConstraint($q, $constraint);
		return $q;
	}
}