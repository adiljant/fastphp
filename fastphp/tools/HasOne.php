<?php
namespace fast\tools;

/**
 * 一对一：主模型有一条关联数据
 * hasOne(Related::class, 'user_id', 'id')
 */
class HasOne extends Relation {

	public function __construct(Model $parent, Model $related, $foreignKey, $localKey){
		parent::__construct($parent, $related);
		$this->foreignKey = $foreignKey;
		$this->localKey   = $localKey;
	}

	public function getResults(Model $parent){
		$value = $this->valueOf($parent, $this->localKey);
		if(is_null($value)){return null;}
		return $this->related->newQuery()->where($this->foreignKey, $value)->find();
	}

	public function eagerLoad(array $models, ?\Closure $constraint = null){
		$keys = $this->keysOf($models, $this->localKey);
		$map  = array();
		if(!empty($keys)){
			$query = $this->related->newQuery()->whereIn($this->foreignKey, $keys);
			$this->applyConstraint($query, $constraint);
			foreach($query->select() as $row){
				$map[$this->valueOf($row, $this->foreignKey)] = $row;
			}
		}
		foreach($models as $model){
			$key = $this->valueOf($model, $this->localKey);
			$model->setRelation($this->name, isset($map[$key]) ? $map[$key] : null);
		}
	}

	public function loadCount(array $models){
		$keys   = $this->keysOf($models, $this->localKey);
		$counts = array();
		if(!empty($keys)){
			$query = $this->related->newQuery()->whereIn($this->foreignKey, $keys);
			foreach($query->select() as $row){
				$k = $this->valueOf($row, $this->foreignKey);
				$counts[$k] = isset($counts[$k]) ? $counts[$k] + 1 : 1;
			}
		}
		foreach($models as $model){
			$key = $this->valueOf($model, $this->localKey);
			$model->setAttr($this->countKey(), isset($counts[$key]) ? $counts[$key] : 0);
		}
	}

	/**
	 * whereHas 用的关联 EXISTS 子查询：
	 * SELECT 1 FROM 关联表 WHERE 关联表.外键 = 主表.主键 [AND 约束]
	 */
	public function getWhereHasQuery(?\Closure $constraint = null){
		$q = $this->related->newQuery();
		$parentTable = $q->prefixedTable($this->parent->getTableName());
		$q->whereRaw($q->quoteField($this->foreignKey).' = '.$q->quoteField($parentTable.'.'.$this->localKey));
		$this->applyConstraint($q, $constraint);
		return $q;
	}
}