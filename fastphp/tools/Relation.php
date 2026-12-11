<?php
/**
 * 关联关系
 * FastPHP 2.0
 *
 * hasOne / hasMany / belongsTo / belongsToMany
 * 支持懒加载（$model->author）与预加载（Model::with('author')->select()）。
 * 预加载固定为 1 + N 条 SQL，与主表条数无关。
 */
namespace FastPHP\tools;

abstract class Relation {

	/** @var Model 主模型 */
	protected $parent;
	/** @var Model 关联模型 */
	protected $related;
	protected $localKey;
	protected $foreignKey;
	protected $name;

	public function __construct(Model $parent, Model $related){
		$this->parent  = $parent;
		$this->related = $related;
	}

	public function setName($name){$this->name = $name; return $this;}
	public function getName(){return $this->name;}

	/**
	 * 懒加载：取单个主模型对应的关联结果
	 */
	abstract public function getResults(Model $parent);

	/**
	 * 预加载
	 */
	abstract public function eagerLoad(array $models, \Closure $constraint = null);

	/**
	 * withCount 统计
	 */
	abstract public function loadCount(array $models);

	/* ---------------- 公共工具 ---------------- */

	protected function keysOf(array $models, $field){
		$keys = array();
		foreach($models as $model){
			$data = $model->getData();
			if(isset($data[$field]) && $data[$field] !== null && $data[$field] !== ''){
				$keys[$data[$field]] = true;
			}
		}
		return array_keys($keys);
	}

	protected function valueOf(Model $model, $field){
		$data = $model->getData();
		return isset($data[$field]) ? $data[$field] : null;
	}

	protected function applyConstraint($query, \Closure $constraint = null){
		if($constraint){call_user_func($constraint, $query);}
		return $query;
	}

	/**
	 * 批量预加载入口
	 * @param array $models 主模型数组
	 * @param array $with   array('author', 'comments'=>Closure)
	 */
	public static function eagerLoadAll(array $models, array $with){
		if(empty($models)){return;}
		foreach($with as $name => $constraint){
			if(is_int($name)){$name = $constraint; $constraint = null;}
			try{
				$relation = $models[0]->relation($name);
			}catch(\Throwable $e){
				throw new \FastException('预加载关联失败：'.$name.'（'.$e->getMessage().'）');
			}
			$relation->eagerLoad($models, $constraint);
		}
	}

	/**
	 * withCount 入口
	 */
	public static function loadCounts(array $models, array $relations){
		if(empty($models)){return;}
		foreach($relations as $name){
			try{
				$relation = $models[0]->relation($name);
			}catch(\Throwable $e){
				throw new \FastException('统计关联失败：'.$name.'（'.$e->getMessage().'）');
			}
			$relation->loadCount($models);
		}
	}

	protected function countKey(){
		return $this->name.'_count';
	}
}