<?php
namespace fast\tools;

/**
 * 多对多：通过中间表关联
 * belongsToMany(Tag::class, 'article_tag', 'article_id', 'tag_id')
 */
class BelongsToMany extends Relation {

	protected $table;
	protected $relatedKey;
	protected $localKey;

	public function __construct(Model $parent, Model $related, $table, $foreignKey, $relatedKey, $localKey){
		parent::__construct($parent, $related);
		$this->table      = $table;
		$this->foreignKey = $foreignKey;
		$this->relatedKey = $relatedKey;
		$this->localKey   = $localKey;
	}

	protected function pivot(){
		return Database::table($this->table, null, $this->related->getConnectionName());
	}

	public function getResults(Model $parent){
		$value = $this->valueOf($parent, $this->localKey);
		if(is_null($value)){return new Collection();}
		$rows = $this->pivot()->where($this->foreignKey, $value)->select();
		$ids  = array();
		foreach($rows as $row){
			if(isset($row[$this->relatedKey])){$ids[] = $row[$this->relatedKey];}
		}
		if(empty($ids)){return new Collection();}
		return $this->related->newQuery()->whereIn($this->related->getPk(), $ids)->select();
	}

	public function eagerLoad(array $models, ?\Closure $constraint = null){
		$keys = $this->keysOf($models, $this->localKey);
		if(empty($keys)){
			foreach($models as $model){$model->setRelation($this->name, new Collection());}
			return;
		}
		$pivotRows = $this->pivot()->whereIn($this->foreignKey, $keys)->select();
		$ids = array();
		foreach($pivotRows as $row){
			if(isset($row[$this->relatedKey])){$ids[$row[$this->relatedKey]] = true;}
		}
		$relatedMap = array();
		if(!empty($ids)){
			$query = $this->related->newQuery()->whereIn($this->related->getPk(), array_keys($ids));
			$this->applyConstraint($query, $constraint);
			foreach($query->select() as $row){
				$relatedMap[$this->valueOf($row, $this->related->getPk())] = $row;
			}
		}
		$pivotMap = array();
		foreach($pivotRows as $row){
			$pivotMap[$row[$this->foreignKey]][] = $row[$this->relatedKey];
		}
		foreach($models as $model){
			$key  = $this->valueOf($model, $this->localKey);
			$list = array();
			if(isset($pivotMap[$key])){
				foreach($pivotMap[$key] as $rid){
					if(isset($relatedMap[$rid])){$list[] = $relatedMap[$rid];}
				}
			}
			$model->setRelation($this->name, new Collection($list));
		}
	}

	/**
	 * withCount 统计：SELECT 外键, COUNT(*) FROM 中间表 GROUP BY 外键
	 * （原先把中间表全部行拉进 PHP 再数）
	 */
	public function loadCount(array $models){
		$keys = $this->keysOf($models, $this->localKey);
		$counts = array();
		if(!empty($keys)){
			$fk = $this->foreignKey;
			// 注意：这里查的是中间表（pivot），select() 返回的是数组行而非 Model，
			// 不能走 valueOf()（它只接受 Model）。直接从数组取值。
			$query = $this->pivot()
				->whereIn($fk, $keys)
				->field($fk.', COUNT(*) as fp_cnt')
				->group($fk);
			foreach($query->select() as $row){
				$k = isset($row[$fk]) ? $row[$fk] : null;
				if(is_null($k)){continue;}
				$counts[$k] = (int)(isset($row['fp_cnt']) ? $row['fp_cnt'] : 0);
			}
		}
		foreach($models as $model){
			$key = $this->valueOf($model, $this->localKey);
			$model->setAttr($this->countKey(), isset($counts[$key]) ? $counts[$key] : 0);
		}
	}

	/* ---------------- 中间表写入 ---------------- */

	public function attach($id, array $extra = array()){
		// 用 valueOf() 取主键：主键未加载时原先会产生 undefined index 警告并写入 null
		$local = $this->valueOf($this->parent, $this->localKey);
		if(is_null($local)){
			throw new \FastException('attach 需要主模型已加载主键（'.$this->localKey.'）');
		}
		$data = array_merge(array(
			$this->foreignKey => $local,
			$this->relatedKey => $id,
		), $extra);
		return $this->pivot()->insert($data);
	}

	public function detach($id = null){
		$local = $this->valueOf($this->parent, $this->localKey);
		if(is_null($local)){
			throw new \FastException('detach 需要主模型已加载主键（'.$this->localKey.'）');
		}
		$query = $this->pivot()->where($this->foreignKey, $local);
		if(!is_null($id)){$query->where($this->relatedKey, $id);}
		return $query->delete();
	}

	/**
	 * 覆盖式同步中间表
	 *
	 * 包在事务里：原先先 detach() 全删再逐条 attach()，中间任何一次失败都留下半清空的中间表。
	 */
	public function sync(array $ids){
		$conn = $this->related->getConnectionName();
		return Database::transaction(function() use ($ids){
			$this->detach();
			foreach($ids as $id){$this->attach($id);}
			return true;
		}, $conn);
	}

	/**
	 * whereHas 用的关联 EXISTS 子查询（多对多走中间表 JOIN）：
	 * SELECT 1 FROM 关联表 INNER JOIN 中间表 ON 中间表.relatedKey = 关联表.主键
	 *   WHERE 中间表.foreignKey = 主表.主键 [AND 约束]
	 */
	public function getWhereHasQuery(?\Closure $constraint = null){
		$q = $this->related->newQuery();
		$pivotTable = $q->prefixedTable($this->table);
		$relatedPk  = $this->related->getPk();
		$relatedTable = $q->prefixedTable($this->related->getTableName());
		// 联表：中间表.relatedKey = 关联表.主键
		$q->join($this->table, $pivotTable.'.'.$this->relatedKey, '=', $relatedTable.'.'.$relatedPk, 'INNER');
		// 关联回主表：中间表.foreignKey = 主表.主键
		$parentTable = $q->prefixedTable($this->parent->getTableName());
		$q->whereRaw($q->quoteField($pivotTable.'.'.$this->foreignKey).' = '.$q->quoteField($parentTable.'.'.$this->localKey));
		$this->applyConstraint($q, $constraint);
		return $q;
	}
}