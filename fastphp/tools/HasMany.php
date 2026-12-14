<?php
namespace fast\tools;

/**
 * 一对多：主模型有多条关联数据
 * hasMany(Comment::class, 'article_id', 'id')
 */
class HasMany extends Relation {

	public function __construct(Model $parent, Model $related, $foreignKey, $localKey){
		parent::__construct($parent, $related);
		$this->foreignKey = $foreignKey;
		$this->localKey   = $localKey;
	}

	public function getResults(Model $parent){
		$value = $this->valueOf($parent, $this->localKey);
		if(is_null($value)){return new Collection();}
		return $this->related->newQuery()->where($this->foreignKey, $value)->select();
	}

	public function eagerLoad(array $models, ?\Closure $constraint = null){
		$keys  = $this->keysOf($models, $this->localKey);
		$group = array();
		if(!empty($keys)){
			$query = $this->related->newQuery()->whereIn($this->foreignKey, $keys);
			$this->applyConstraint($query, $constraint);
			foreach($query->select() as $row){
				$group[$this->valueOf($row, $this->foreignKey)][] = $row;
			}
		}
		foreach($models as $model){
			$key = $this->valueOf($model, $this->localKey);
			$model->setRelation($this->name, new Collection(isset($group[$key]) ? $group[$key] : array()));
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