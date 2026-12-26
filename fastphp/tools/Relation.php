<?php
/**
 * 关联关系
 * FastPHP 2.x
 *
 * hasOne / hasMany / belongsTo / belongsToMany
 * 支持懒加载（$model->author）与预加载（Model::with('author')->select()）。
 * 预加载固定为 1 + N 条 SQL，与主表条数无关。
 */
namespace fast\tools;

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
	abstract public function eagerLoad(array $models, ?\Closure $constraint = null);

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

	protected function applyConstraint($query, ?\Closure $constraint = null){
		if($constraint){call_user_func($constraint, $query);}
		return $query;
	}

	/**
	 * 批量预加载入口，支持点语法的嵌套预加载
	 *
	 *   Model::with('author')->select()                  一层
	 *   Model::with('author.profile')->select()          嵌套两层
	 *   Model::with(['author.profile' => function($q){}])  嵌套 + 约束
	 *
	 * 原先直接 relation('author.profile')，method_exists 失败抛异常，不支持点语法。
	 * 现在按「第一段加载 → 对加载出的关联模型递归加载剩余段」处理。
	 *
	 * @param array $models 主模型数组
	 * @param array $with   array('author', 'comments'=>Closure, 'author.profile')
	 */
	public static function eagerLoadAll(array $models, array $with){
		if(empty($models)){return;}
		foreach($with as $name => $constraint){
			if(is_int($name)){$name = $constraint; $constraint = null;}
			$name = (string)$name;
			if($name === ''){continue;}
			// 拆点语法：author.profile -> 第一段 author，其余 profile 作为子预加载
			$segments = explode('.', $name);
			$first    = array_shift($segments);
			// 用集合里第一个「真正实现了该关联方法」的模型取定义，
			// 不假设集合内所有模型同类（混合类型集合原先会直接报错）
			$relation = null;
			$lastErr  = '';
			foreach($models as $candidate){
				if(!is_object($candidate) || !method_exists($candidate, 'relation')){continue;}
				try{
					$relation = $candidate->relation($first);
					break;
				}catch(\Throwable $e){
					$lastErr = $e->getMessage();
				}
			}
			if($relation === null){
				throw new \FastException('预加载关联失败：'.$first.($lastErr !== '' ? '（'.$lastErr.'）' : ''));
			}
			$relation->eagerLoad($models, $constraint);
			if(empty($segments)){continue;}
			// 收集第一段加载出的关联模型（去重），对它们递归预加载剩余段
			$children = self::collectRelated($models, $first);
			if(empty($children)){continue;}
			$rest = implode('.', $segments);
			self::eagerLoadAll($children, array($rest => null));
		}
	}

	/**
	 * 从已加载的关联里收集子模型（单个 Model 或 Collection 里的 Model 都收）
	 * @param array  $models
	 * @param string $name
	 * @return array
	 */
	protected static function collectRelated(array $models, $name){
		$children = array();
		foreach($models as $model){
			if(!is_object($model) || !method_exists($model, 'getRelations')){continue;}
			$rels = $model->getRelations();
			if(!isset($rels[$name])){continue;}
			$value = $rels[$name];
			if($value instanceof Collection){
				foreach($value->all() as $item){
					if($item instanceof Model){$children[] = $item;}
				}
			}elseif($value instanceof Model){
				$children[] = $value;
			}
		}
		return $children;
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