<?php
/**
 * 查询构造器
 * FastPHP 2.x
 *
 * 设计要点：
 * 1. 每次查询都是独立对象，不再共享静态实例，链式状态不会串到下一条 SQL；
 * 2. where() 支持三种写法：数组条件、字段/运算符/值、原生 SQL + 绑定；
 * 3. 取数统一用 find() / select()，条件支持数组 DSL、三参与原生占位符。
 */
namespace fast\tools;

class Query {

	/** @var Connection */
	protected $conn;
	protected $name        = 'db';
	protected $table       = '';
	protected $alias       = null;
	protected $prefix      = '';

	protected $fields      = array();
	protected $distinct    = false;
	protected $joins       = array();
	protected $wheres      = array();
	protected $groups      = array();
	protected $havings     = array();
	protected $orders      = array();
	protected $limitN      = null;
	protected $offsetN     = null;
	protected $lock        = null;

	// 模型与关联
	protected $modelClass  = null;
	protected $with        = array();
	protected $withCount   = array();

	// 软删除
	protected $softField   = null;
	protected $softType    = 'int';
	protected $withTrashed = false;
	protected $onlyTrashed = false;

	// 旧版分页
	public    $eachPage    = null;
	public    $totalRows   = 0;

	// 执行痕迹
	public    $sql         = null;
	protected $lastBind    = array();
	protected $stmt        = null;
	protected $error       = null;

	public function __construct($table = '', $alias = null, $connection = null, $prefix = null){
		$this->conn = $connection;
		if(!is_null($prefix)){$this->prefix = $prefix;}
		elseif($connection instanceof Connection){$this->prefix = $connection->tablePrefix();}
		if(!is_null($alias)){$this->alias = $alias;}
		$this->table = $this->resolveTable($table);
	}

	/**
	 * 创建查询（带连接）
	 */
	public static function make($table, $conf, $name = 'db', $alias = null){
		$conn = Connection::getInstance($conf, $name);
		$q    = new static($table, $alias, $conn);
		$q->name = $name;
		return $q;
	}

	/* ======================= 表与字段 ======================= */

	protected function resolveTable($table){
		$table = trim((string)$table);
		if($table === ''){return '';}
		// 支持 "user u" 形式
		if(preg_match('/^(\S+)\s+(\S+)$/', $table, $m)){
			$table = $m[1];
			if(is_null($this->alias)){$this->alias = $m[2];}
		}
		return $this->applyPrefix($table);
	}

	protected function applyPrefix($table){
		$table = trim($table);
		if($table === '' || $this->prefix === ''){return $table;}
		if(strpos($table, '(') !== false){return $table;}       // 子查询/派生表：不加前缀，由 quoteTable() 校验是否允许
		if(strpos($table, '.') !== false){return $table;}       // 已带库名
		if(strpos($table, $this->prefix) === 0){return $table;} // 已带前缀
		return $this->prefix.$table;
	}

	/**
	 * 给表名应用前缀（供关联的 EXISTS 子查询等场景使用）
	 */
	public function prefixedTable($table){
		return $this->applyPrefix($table);
	}

	public function table($table, $alias = null){
		$this->table = $this->resolveTable($table);
		if(!is_null($alias)){$this->alias = $alias;}
		return $this;
	}

	public function getTableName(){return $this->table;}
	public function getAlias(){return $this->alias;}

	public function alias($alias){$this->alias = $alias; return $this;}

	/**
	 * 设置查询字段
	 * 兼容 1.x：field('views', 1) 表示 views = views + 1
	 */
	public function field($fields, $addVal = null){
		if(func_num_args() >= 2){return $this->increment($fields, $addVal);}
		if(is_array($fields)){$fields = implode(', ', $fields);}
		$this->fields = array();
		foreach(explode(',', $fields) as $f){
			$f = trim($f);
			if($f !== ''){$this->fields[] = $this->parseFieldItem($f);}
		}
		return $this;
	}

	// 单个字段项：支持函数、别名、a.b
	protected function parseFieldItem($f){
		if(strpos($f, '(') !== false){return $this->safeFuncExpr($f);}
		if(preg_match('/^(\S+)\s+as\s+([A-Za-z_][A-Za-z0-9_]*)$/i', $f, $m)){
			return $this->quoteField($m[1]).' AS `'.$m[2].'`';
		}
		if(preg_match('/^(\S+)\s+([A-Za-z_][A-Za-z0-9_]*)$/', $f, $m)){
			return $this->quoteField($m[1]).' AS `'.$m[2].'`';
		}
		return $this->quoteField($f);
	}

	public function selectField($fields, $alias = null){
		return is_null($alias) ? $this->field($fields) : $this->field($fields.' as '.$alias);
	}

	public function distinct($flag = true){$this->distinct = (bool)$flag; return $this;}

	/* ======================= 条件 ======================= */

	/**
	 * 条件设置（三种形态）
	 * where(array('id'=>1, 'age'=>array('>='=>18)))
	 * where('age', '>=', 18)
	 * where('id = ? and status = ?', array(1, 1))
	 */
	public function where($field, $op = null, $value = null){
		$num = func_num_args();
		if(is_array($field)){
			foreach($field as $k => $v){
				if(strtolower($k) === 'or' && is_array($v)){
					$this->whereOr($v);
				}else{
					$this->addCond('AND', $k, $v);
				}
			}
			return $this;
		}
		if($num === 2 && is_array($op)){
			return $this->addRaw('AND', $field, $op);   // 1.x 原生写法
		}
		if($num === 2){
			return $this->addCond('AND', $field, $op);
		}
		return $this->addCond('AND', $field, $value, $op);
	}

	public function orWhere($field, $op = null, $value = null){
		$num = func_num_args();
		if(is_array($field)){
			foreach($field as $k => $v){$this->addCond('OR', $k, $v);}
			return $this;
		}
		if($num === 2 && is_array($op)){return $this->addRaw('OR', $field, $op);}
		if($num === 2){return $this->addCond('OR', $field, $op);}
		return $this->addCond('OR', $field, $value, $op);
	}

	/**
	 * 数组形式的 OR 组： (a = 1 OR b = 2)
	 */
	public function whereOr($conditions){
		if(!is_array($conditions)){return $this->orWhere($conditions);}
		$sqls = array(); $bind = array();
		foreach($conditions as $k => $v){
			list($s, $b) = $this->compileCond($k, $v);
			$sqls[] = $s;
			$bind   = array_merge($bind, $b);
		}
		if(empty($sqls)){return $this;}
		return $this->addRaw('AND', '( '.implode(' OR ', $sqls).' )', $bind);
	}

	public function whereIn($field, $values){
		return $this->addCond('AND', $field, array('in' => $values));
	}

	public function whereNotIn($field, $values){
		return $this->addCond('AND', $field, array('not in' => $values));
	}

	public function whereNull($field){
		$this->wheres[] = array('bool' => 'AND', 'sql' => $this->quoteField($field).' IS NULL', 'bind' => array());
		return $this;
	}

	public function whereNotNull($field){
		$this->wheres[] = array('bool' => 'AND', 'sql' => $this->quoteField($field).' IS NOT NULL', 'bind' => array());
		return $this;
	}

	public function whereBetween($field, $range){
		return $this->addCond('AND', $field, array('between' => $range));
	}

	public function whereNotBetween($field, $range){
		return $this->addCond('AND', $field, array('not between' => $range));
	}

	public function whereLike($field, $value){
		return $this->addCond('AND', $field, array('like' => $value));
	}

	public function whereNotLike($field, $value){
		return $this->addCond('AND', $field, array('not like' => $value));
	}

	/**
	 * 原生条件（带绑定）
	 */
	public function whereRaw($sql, $bind = array()){
		return $this->addRaw('AND', $sql, $bind);
	}

	public function orWhereRaw($sql, $bind = array()){
		return $this->addRaw('OR', $sql, $bind);
	}

	/**
	 * 条件分组：whereGroup(function($q){ $q->where(...)->orWhere(...); })
	 */
	public function whereGroup(\Closure $callback, $bool = 'AND'){
		$sub = new self('', null, null, '');
		call_user_func($callback, $sub);
		if(empty($sub->wheres)){return $this;}
		return $this->addRaw($bool, '( '.$sub->buildWhereRaw().' )', $sub->whereBind());
	}

	public function orWhereGroup(\Closure $callback){
		return $this->whereGroup($callback, 'OR');
	}

	/**
	 * EXISTS 子查询条件：whereExists($query) 或 whereExists(function($q){ $q->...; })
	 * 绑定参数会按子查询的出现顺序合并到外层
	 */
	public function whereExists($query, $bool = 'AND', $not = false){
		if($query instanceof \Closure){
			// 子查询沿用外层的连接与表前缀，闭包里 table('xxx') 才能拿到正确的表名
			$sub = new self('', null, $this->conn, $this->prefix);
			call_user_func($query, $sub);
			$query = $sub;
		}
		if(!$query instanceof self){
			throw new \FastException('whereExists 需要一个 Query 对象或闭包');
		}
		$sql = ($not ? 'NOT EXISTS' : 'EXISTS').' (SELECT 1'
			.$query->buildFrom().$query->buildWhere().$query->buildGroup().$query->buildHaving().')';
		return $this->addRaw($bool, $sql, $query->allBindings());
	}

	public function whereNotExists($query, $bool = 'AND'){
		return $this->whereExists($query, $bool, true);
	}

	/**
	 * 条件成立时才追加
	 */
	public function when($condition, \Closure $callback, ?\Closure $otherwise = null){
		if($condition){
			call_user_func($callback, $this, $condition);
		}elseif($otherwise){
			call_user_func($otherwise, $this, $condition);
		}
		return $this;
	}

	protected function addCond($bool, $field, $value, $op = null){
		if(!is_null($op)){
			list($sql, $bind) = $this->compareCond($this->quoteField($field), $op, $value);
		}else{
			list($sql, $bind) = $this->compileCond($field, $value);
		}
		return $this->addRaw($bool, $sql, $bind);
	}

	protected function addRaw($bool, $sql, $bind = array()){
		$sql  = trim($sql);
		if($sql === ''){return $this;}
		$this->wheres[] = array(
			'bool' => $bool,
			'sql'  => $sql,
			'bind' => is_array($bind) ? array_values($bind) : array($bind),
		);
		return $this;
	}

	/**
	 * 单条件编译：数组 / 标量 / NULL
	 */
	protected function compileCond($field, $value){
		$f = $this->quoteField($field);
		if(is_array($value)){
			if($this->isList($value)){
				return $this->compareCond($f, 'in', $value);
			}
			if(count($value) === 1){
				$op = key($value);
				return $this->compareCond($f, $op, current($value));
			}
			// 同一字段多个运算符： array('>='=>1, '<='=>10)
			$sqls = array(); $bind = array();
			foreach($value as $op => $v){
				list($s, $b) = $this->compareCond($f, $op, $v);
				$sqls[] = $s;
				$bind   = array_merge($bind, $b);
			}
			return array('( '.implode(' AND ', $sqls).' )', $bind);
		}
		if(is_null($value)){return array($f.' IS NULL', array());}
		if(is_bool($value)){$value = $value ? 1 : 0;}
		return array($f.' = ?', array($value));
	}

	/**
	 * 运算符编译
	 */
	protected function compareCond($field, $op, $value){
		$op  = strtolower(trim((string)$op));
		$map = array(
			'=' => '=', 'eq' => '=', '==' => '=',
			'<>' => '<>', '!=' => '<>', 'neq' => '<>', 'ne' => '<>',
			'>' => '>', 'gt' => '>',
			'>=' => '>=', 'egt' => '>=',
			'<' => '<', 'lt' => '<',
			'<=' => '<=', 'elt' => '<=',
		);
		if(isset($map[$op])){
			if(is_null($value)){
				if($map[$op] === '='){return array($field.' IS NULL', array());}
				if($map[$op] === '<>'){return array($field.' IS NOT NULL', array());}
			}
			if(is_bool($value)){$value = $value ? 1 : 0;}
			return array($field.' '.$map[$op].' ?', array($value));
		}
		switch($op){
			case 'like':
				return array($field.' LIKE ?', array($value));
			case 'not like':
			case 'notlike':
				return array($field.' NOT LIKE ?', array($value));
			case 'in':
			case 'not in':
			case 'notin':
				$not = ($op !== 'in');
				$arr = is_array($value) ? array_values($value) : array($value);
				if(empty($arr)){return array($not ? '1 = 1' : '1 = 0', array());}
				return array($field.' '.($not ? 'NOT IN' : 'IN').' ('.$this->placeholders(count($arr)).')', $arr);
			case 'between':
			case 'not between':
			case 'notbetween':
				$not = ($op !== 'between');
				$arr = is_array($value) ? array_values($value) : array();
				if(count($arr) !== 2){throw new \FastException('between 条件需要两个值');}
				return array($field.($not ? ' NOT BETWEEN ? AND ?' : ' BETWEEN ? AND ?'), array($arr[0], $arr[1]));
			case 'null':
				return array($value ? $field.' IS NULL' : $field.' IS NOT NULL', array());
			case 'not null':
			case 'notnull':
				return array($field.' IS NOT NULL', array());
			case 'exp':
				return array($this->assertSafe($value), array());
		}
		throw new \FastException('不支持的查询运算符：'.$op);
	}

	/* ======================= 联表 / 分组 / 排序 / 分页 ======================= */

	public function join($table, $first = null, $op = null, $second = null, $type = 'INNER'){
		if(is_null($first)){
			// 1.x 原生 join 字符串
			$this->joins[] = array('sql' => $this->assertSafe($table), 'bind' => array());
			return $this;
		}
		$type  = strtoupper($type);
		$table = $this->joinTableSql($table);
		if(is_null($second) && is_null($op)){
			// 两参写法：leftJoin('user u', 'a.user_id = u.id')
			$on = $this->parseOn($first);
		}else{
			// 四参写法：leftJoin('user u', 'a.user_id', '=', 'u.id')
			$on = $this->quoteField($first).' '.$this->safeOperator($op).' '.$this->quoteField($second);
		}
		$this->joins[] = array('sql' => $type.' JOIN '.$table.' ON '.$on, 'bind' => array());
		return $this;
	}

	protected function joinTableSql($table){
		$table = trim((string)$table);
		if($table === ''){throw new \FastException('联表的表名不能为空');}
		if(strpos($table, '(') === false && preg_match('/^(\S+)\s+(\S+)$/', $table, $m)){
			return $this->quoteTable($this->applyPrefix($m[1])).' AS `'.$m[2].'`';
		}
		return $this->quoteTable($this->applyPrefix($table));
	}

	// 把 "a.user_id = u.id" 编译为带反引号的 ON 条件
	protected function parseOn($on){
		if(preg_match('/^\s*([A-Za-z_][A-Za-z0-9_.]*)\s*(=|<>|!=|>=|<=|>|<)\s*([A-Za-z_][A-Za-z0-9_.]*)\s*$/', (string)$on, $m)){
			return $this->quoteField($m[1]).' '.$m[2].' '.$this->quoteField($m[3]);
		}
		throw new \FastException('联表条件格式应为 "a.field = b.field"：'.$on);
	}

	public function leftJoin($table, $first = null, $op = null, $second = null){return $this->join($table, $first, $op, $second, 'LEFT');}
	public function rightJoin($table, $first = null, $op = null, $second = null){return $this->join($table, $first, $op, $second, 'RIGHT');}
	public function innerJoin($table, $first = null, $op = null, $second = null){return $this->join($table, $first, $op, $second, 'INNER');}

	public function joinRaw($sql, $bind = array()){
		$this->joins[] = array('sql' => $this->assertSafe($sql), 'bind' => is_array($bind) ? array_values($bind) : array($bind));
		return $this;
	}

	public function group($fields){
		if(is_array($fields)){$fields = implode(', ', $fields);}
		foreach(explode(',', $fields) as $f){
			$f = trim($f);
			if($f !== ''){$this->groups[] = $this->quoteField($f);}
		}
		return $this;
	}

	public function having($sql, $bind = array()){
		$this->havings[] = array('sql' => $this->assertSafe($sql), 'bind' => is_array($bind) ? array_values($bind) : array($bind));
		return $this;
	}

	public function order($field, $dir = null){
		foreach($this->splitTopLevel((string)$field) as $item){
			$item = trim($item);
			if($item === ''){continue;}
			if(strpos($item, '(') !== false || preg_match('/\b(rand|field|case|convert)\b/i', $item)){
				$this->orders[] = $this->safeOrderExpr($item);
				continue;
			}
			$d = $dir;
			if(preg_match('/^(\S+)\s+(asc|desc)$/i', $item, $m)){
				$item = $m[1];
				$d    = $m[2];
			}
			$d = $d ? strtoupper($d) : '';
			if($d !== '' && !in_array($d, array('ASC', 'DESC'), true)){
				throw new \FastException('排序方向只能是 asc 或 desc');
			}
			$this->orders[] = $this->quoteField($item).($d ? ' '.$d : '');
		}
		return $this;
	}

	public function orderRaw($sql){$this->orders[] = $this->assertSafe($sql); return $this;}

	/**
	 * limit($length) 或 limit($length, $offset)
	 */
	public function limit($length, $offset = 0){
		$this->limitN  = max(0, (int)$length);
		$this->offsetN = max(0, (int)$offset);
		return $this;
	}

	public function offset($n){$this->offsetN = max(0, (int)$n); return $this;}

	public function lock($mode = 'FOR UPDATE'){$this->lock = $this->assertSafe($mode); return $this;}

	/**
	 * 分页
	 * page(20)           -> 1.x 兼容：每页 20 条，取数时返回 array(数据, 分页对象)
	 * page(2, 20)        -> 第 2 页，每页 20 条
	 */
	public function page($eachPage = 10, $totalRows = 0){
		if(func_num_args() >= 2){
			$page = max(1, (int)$eachPage);
			$size = max(1, (int)$totalRows);
			return $this->limit($size, ($page - 1) * $size);
		}
		$this->eachPage = max(1, (int)$eachPage);
		return $this;
	}

	/**
	 * 标准分页返回
	 */
	public function paginate($size = 15, $page = null){
		$size  = max(1, (int)$size);
		$page  = is_null($page) ? (defined('FP_PAGE') ? (int)FP_PAGE : 1) : (int)$page;
		$page  = max(1, $page);
		$total = $this->count();
		$pager = new page($total, $size, $page);
		$q     = clone $this;
		$q->eachPage = null;
		$q->limit($size, ($pager->currentPage - 1) * $size);
		$data  = $q->runSelect();
		return array(
			'data'  => $data,
			'total' => $total,
			'page'  => $pager->currentPage,
			'size'  => $size,
			'pages' => $pager->maxPage,
			'pager' => $pager,
		);
	}

	/* ======================= 取数 ======================= */

	public function find(){return $this->first();}

	public function first(){
		$q = clone $this;
		$q->eachPage = null;
		$q->limit(1);
		$rows = $q->runSelect();
		if($rows instanceof Collection){return $rows->first();}
		return empty($rows) ? null : $rows[0];
	}

	public function select($fields = null){
		if(!is_null($this->eachPage)){
			$total = (int)$this->count();
			$pager = new page($total, $this->eachPage, defined('FP_PAGE') ? (int)FP_PAGE : 1);
			$q     = clone $this;
			$q->eachPage = null;
			$q->limit($this->eachPage, ($pager->currentPage - 1) * $this->eachPage);
			$rows  = $q->runSelect($fields);
			$this->eachPage = null;
			return array($rows, $pager);
		}
		return $this->runSelect($fields);
	}


	public function all(){return $this->select();}

	public function value($field){
		$q = clone $this;
		$q->eachPage = null;
		$q->fields = array($this->quoteField($field));
		$q->limit(1);
		$row = $q->runRow();
		if(empty($row)){return null;}
		$vals = array_values($row);
		return isset($vals[0]) ? $vals[0] : null;
	}

	public function column($field, $key = null){
		$q = clone $this;
		$q->eachPage = null;
		$q->fields = array($this->quoteField($field).($key ? ', '.$this->quoteField($key) : ''));
		$rows = $q->runSelect();
		if($rows instanceof Collection){$rows = $rows->toArray();}
		$result = array();
		foreach($rows as $row){
			$vals = array_values($row);
			if($key){
				$keys = array_keys($row);
				$result[$row[$key]] = $row[$field];
			}else{
				$result[] = isset($row[$field]) ? $row[$field] : $vals[0];
			}
		}
		return $result;
	}

	public function cursor($chunk = 500){
		$offset = 0;
		while(true){
			$q = clone $this;
			$q->eachPage = null;
			$q->limit($chunk, $offset);
			$rows = $q->runSelect();
			if($rows instanceof Collection){$rows = $rows->all();}
			if(empty($rows)){break;}
			foreach($rows as $row){yield $row;}
			if(count($rows) < $chunk){break;}
			$offset += $chunk;
		}
	}

	public function chunk($size, \Closure $callback){
		$offset = 0;
		while(true){
			$q = clone $this;
			$q->eachPage = null;
			$q->limit($size, $offset);
			$rows = $q->runSelect();
			if($rows instanceof Collection){$rows = $rows->all();}
			if(empty($rows)){break;}
			if(call_user_func($callback, $rows) === false){break;}
			if(count($rows) < $size){break;}
			$offset += $size;
		}
		return $this;
	}

	public function each(\Closure $callback){
		foreach($this->cursor() as $row){call_user_func($callback, $row);}
		return $this;
	}

	/* ======================= 统计 ======================= */

	public function count($field = '*'){
		$q = clone $this;
		$q->eachPage = null;
		$q->orders   = array();
		$q->limitN   = null;
		$q->offsetN  = null;
		if(!empty($q->groups) || !empty($q->havings) || $q->distinct){
			// 分组 / 去重场景：包一层子查询再统计，避免 1.x 用正则反推 SQL 算错总数
			// distinct 时子查询按调用方指定的字段去重（原先固定 SELECT DISTINCT 1，
			// 会把 count('id') 的语义丢掉，退化成「行数」）
			$innerField = ($q->distinct && $field !== '*') ? $this->quoteField($field) : '1';
			$inner = 'SELECT '.($q->distinct ? 'DISTINCT ' : '').$innerField
				.$q->buildFrom().$q->buildWhere().$q->buildGroup().$q->buildHaving();
			$sql   = 'SELECT COUNT(*) AS total FROM ( '.$inner.' ) AS _fp_count';
			$bind  = $q->allBindings();
			$row   = $this->conn->fetchOne($sql, $bind);
			return empty($row['total']) ? 0 : (int)$row['total'];
		}
		// $field 是 public API 参数，必须像 aggregate() 那样过 quoteField() 白名单，
		// 否则 count($_GET['f']) 就是注入点。
		$safeField = ($field === '*') ? '*' : $this->quoteField($field);
		$sql = 'SELECT COUNT('.$safeField.') AS total'.$q->buildFrom().$q->buildWhere();
		$row = $this->conn->fetchOne($sql, $q->allBindings(array('join', 'where')));
		return empty($row['total']) ? 0 : (int)$row['total'];
	}

	public function exists(){
		$q = clone $this;
		$q->eachPage = null;
		$q->fields = array('1');
		$q->limit(1);
		$row = $q->runRow();
		return !empty($row);
	}

	public function sum($field){return $this->aggregate('SUM', $field);}
	public function avg($field){return $this->aggregate('AVG', $field);}
	public function max($field){return $this->aggregate('MAX', $field);}
	public function min($field){return $this->aggregate('MIN', $field);}

	protected function aggregate($fn, $field){
		$q = clone $this;
		$q->eachPage = null;
		$q->orders   = array();
		$q->limitN   = null;
		$q->offsetN  = null;
		if(!empty($q->groups) || !empty($q->havings)){
			$q->fields = array($this->quoteField($field));
			// 分组后聚合在 PHP 端完成，避免依赖子查询的列名
			$rows = $q->runSelect();
			if($rows instanceof Collection){$rows = $rows->toArray();}
			$vals = array();
			foreach($rows as $row){$vals[] = reset($row);}
			if(empty($vals)){return 0;}
			switch($fn){
				case 'SUM': return array_sum($vals);
				case 'AVG': return array_sum($vals) / count($vals);
				case 'MAX': return max($vals);
				case 'MIN': return min($vals);
			}
		}
		$sql = 'SELECT '.$fn.'('.$this->quoteField($field).') AS aggr'.$q->buildFrom().$q->buildWhere();
		$row = $this->conn->fetchOne($sql, $q->allBindings(array('join', 'where')));
		if(!isset($row['aggr']) || is_null($row['aggr'])){return 0;}
		return $row['aggr'];
	}

	/* ======================= 写入 ======================= */

	public function insert($data){
		if(empty($data) || !is_array($data)){throw new \FastException('insert 需要一个非空数组');}
		$fields = array(); $holders = array(); $bind = array();
		foreach($data as $k => $v){
			$fields[]  = $this->quoteField($k);
			$holders[] = '?';
			$bind[]    = $this->normalizeValue($v);
		}
		$sql = 'INSERT INTO '.$this->quoteTable($this->table).' ('.implode(', ', $fields).') VALUES ('.implode(', ', $holders).')';
		$this->sql = $sql;
		$this->lastBind = $bind;
		$this->conn->execute($sql, $bind);
		return $this->conn->lastInsertId();
	}

	public function insertGetId($data){return $this->insert($data);}


	/**
	 * 批量插入
	 */
	public function insertAll($rows){
		if(empty($rows) || !is_array($rows)){return 0;}
		$first = reset($rows);
		$fields = array_keys($first);
		$columns = array();
		foreach($fields as $f){$columns[] = $this->quoteField($f);}
		$total = 0;
		foreach(array_chunk($rows, 200) as $chunk){
			$values = array(); $bind = array();
			foreach($chunk as $row){
				$holders = array();
				foreach($fields as $f){
					$holders[] = '?';
					$bind[]    = $this->normalizeValue(isset($row[$f]) ? $row[$f] : null);
				}
				$values[] = '('.implode(', ', $holders).')';
			}
			$sql = 'INSERT INTO '.$this->quoteTable($this->table).' ('.implode(', ', $columns).') VALUES '.implode(', ', $values);
			$this->sql = $sql;
			$total += $this->conn->execute($sql, $bind);
		}
		return $total;
	}

	public function update($data = null){
		if(is_null($data)){$data = $_POST;}
		if(empty($data) || !is_array($data)){throw new \FastException('update($data) 的参数应该为一个一维数组');}
		if(empty($this->wheres)){
			throw new \FastException('update 必须设置条件；如确需全表更新请显式调用 whereRaw("1 = 1")');
		}
		$set = array(); $bind = array();
		foreach($data as $k => $v){
			$set[]  = $this->quoteField($k).' = ?';
			$bind[] = $this->normalizeValue($v);
		}
		$sql = 'UPDATE '.$this->quoteTable($this->table).' SET '.implode(', ', $set).$this->buildWhere();
		$bind = array_merge($bind, $this->whereBind());
		$this->sql = $sql;
		$this->lastBind = $bind;
		return $this->conn->execute($sql, $bind);
	}

	public function delete(){
		if(empty($this->wheres)){
			throw new \FastException('delete 必须设置条件；如确需清空表请使用 truncate()');
		}
		$sql = 'DELETE FROM '.$this->quoteTable($this->table).$this->buildWhere();
		$this->sql = $sql;
		$this->lastBind = $this->whereBind();
		return $this->conn->execute($sql, $this->lastBind);
	}

	public function truncate(){
		return $this->conn->execute('TRUNCATE TABLE '.$this->quoteTable($this->table));
	}

	public function increment($field, $step = 1, $extra = array()){
		return $this->adjust($field, abs($step), $extra);
	}

	public function decrement($field, $step = 1, $extra = array()){
		return $this->adjust($field, -abs($step), $extra);
	}

	protected function adjust($field, $step, $extra = array()){
		$f   = $this->quoteField($field);
		$set = array($f.' = '.$f.' + ?');
		$bind = array($step);
		foreach((array)$extra as $k => $v){
			$set[]  = $this->quoteField($k).' = ?';
			$bind[] = $this->normalizeValue($v);
		}
		$sql = 'UPDATE '.$this->quoteTable($this->table).' SET '.implode(', ', $set).$this->buildWhere();
		$bind = array_merge($bind, $this->whereBind());
		$this->sql = $sql;
		$this->lastBind = $bind;
		return $this->conn->execute($sql, $bind);
	}

	/**
	 * 存在即更新，不存在则插入
	 */
	public function updateOrInsert($attributes, $values = array()){
		$q = clone $this;
		foreach($attributes as $k => $v){$q->where($k, $v);}
		if($q->count() > 0){
			return $q->update(array_merge($attributes, $values));
		}
		return $this->insert(array_merge($attributes, $values));
	}

	/* ======================= 原生执行 ======================= */

	public function query($sql, $execute = null){
		$bind = is_null($execute) ? array() : (is_array($execute) ? $execute : array($execute));
		$this->sql      = $sql;
		$this->lastBind = $bind;
		$this->stmt     = $this->conn->query($sql, $bind);
		return $this->stmt !== false;
	}

	public function queryFetch(){
		if(!$this->stmt){return null;}
		$row = $this->stmt->fetch(\PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	public function queryFetchAll(){
		if(!$this->stmt){return array();}
		return $this->stmt->fetchAll(\PDO::FETCH_ASSOC);
	}

	/* ======================= SQL 构建 ======================= */

	public function toSql($fields = null){return $this->buildSelectSql($fields);}

	protected function buildSelectSql($fields = null){
		$fieldSql = $this->buildFields($fields);
		$sql  = 'SELECT '.($this->distinct ? 'DISTINCT ' : '').$fieldSql;
		$sql .= $this->buildFrom();
		$sql .= $this->buildWhere();
		$sql .= $this->buildGroup();
		$sql .= $this->buildHaving();
		$sql .= $this->buildOrder();
		$sql .= $this->buildLimit();
		if($this->lock){$sql .= ' '.$this->lock;}
		return $sql;
	}

	protected function buildFields($fields = null){
		if(!is_null($fields)){
			if(is_array($fields)){$fields = implode(', ', $fields);}
			$out = array();
			foreach(explode(',', $fields) as $f){
				$f = trim($f);
				if($f !== ''){$out[] = $this->parseFieldItem($f);}
			}
			return empty($out) ? '*' : implode(', ', $out);
		}
		if(!empty($this->fields)){return implode(', ', $this->fields);}
		return $this->alias ? $this->quoteField($this->alias.'.*') : '*';
	}

	protected function buildFrom(){
		$sql = ' FROM '.$this->quoteTable($this->table);
		if($this->alias){$sql .= ' AS `'.$this->alias.'`';}
		foreach($this->joins as $j){$sql .= ' '.$j['sql'];}
		return $sql;
	}

	protected function buildWhereRaw(){
		if(empty($this->wheres)){return '';}
		$parts = array();
		foreach($this->wheres as $i => $w){
			$parts[] = ($i === 0 ? '' : $w['bool'].' ').$w['sql'];
		}
		return implode(' ', $parts);
	}

	protected function buildWhere(){
		$raw  = $this->buildWhereRaw();
		$soft = $this->softWhere();
		if($soft !== ''){
			$raw = $raw === '' ? '( '.$soft.' )' : '( '.$raw.' ) AND ( '.$soft.' )';
		}
		if($raw === ''){return '';}
		return ' WHERE '.$raw;
	}

	protected function buildGroup(){
		return empty($this->groups) ? '' : ' GROUP BY '.implode(', ', $this->groups);
	}

	protected function buildHaving(){
		if(empty($this->havings)){return '';}
		$parts = array();
		foreach($this->havings as $h){$parts[] = $h['sql'];}
		return ' HAVING '.implode(' AND ', $parts);
	}

	protected function buildOrder(){
		return empty($this->orders) ? '' : ' ORDER BY '.implode(', ', $this->orders);
	}

	protected function buildLimit(){
		if(is_null($this->limitN)){return '';}
		$offset = is_null($this->offsetN) ? 0 : (int)$this->offsetN;
		return ' LIMIT '.$offset.', '.(int)$this->limitN;
	}

	protected function whereBind(){
		$bind = array();
		foreach($this->wheres as $w){$bind = array_merge($bind, $w['bind']);}
		return $bind;
	}

	/**
	 * 按出现顺序汇总绑定参数
	 */
	public function allBindings($sections = null){
		$sections = is_null($sections) ? array('join', 'where', 'having') : $sections;
		$bind = array();
		if(in_array('join', $sections)){
			foreach($this->joins as $j){$bind = array_merge($bind, $j['bind']);}
		}
		if(in_array('where', $sections)){$bind = array_merge($bind, $this->whereBind());}
		if(in_array('having', $sections)){
			foreach($this->havings as $h){$bind = array_merge($bind, $h['bind']);}
		}
		return $bind;
	}

	public function getBindings(){return $this->allBindings();}

	/* ======================= 执行 ======================= */

	protected function runSelect($fields = null){
		$sql  = $this->buildSelectSql($fields);
		$bind = $this->allBindings();
		$this->sql      = $sql;
		$this->lastBind = $bind;
		$rows = $this->conn->fetchAll($sql, $bind);
		if(is_null($this->modelClass)){return $rows;}
		$models = array();
		foreach($rows as $row){$models[] = $this->hydrate($row);}
		if(!empty($this->with)){Relation::eagerLoadAll($models, $this->with);}
		if(!empty($this->withCount)){Relation::loadCounts($models, $this->withCount);}
		return new Collection($models);
	}

	protected function runRow(){
		$sql  = $this->buildSelectSql();
		$bind = $this->allBindings();
		$this->sql      = $sql;
		$this->lastBind = $bind;
		return $this->conn->fetchOne($sql, $bind);
	}

	protected function hydrate($row){
		$class = $this->modelClass;
		/** @var Model $model */
		$model = new $class();
		$model->setRawData($row);
		$model->setExists(true);
		return $model;
	}

	/* ======================= 模型 / 关联配置 ======================= */

	public function setModel($class){$this->modelClass = $class; return $this;}
	public function getModelClass(){return $this->modelClass;}

	public function with($relations){
		if(!is_array($relations)){$relations = array($relations);}
		foreach($relations as $k => $v){
			if(is_string($k) && is_callable($v)){$this->with[$k] = $v;}
			elseif(is_string($k)){$this->with[$k] = null;}
			else{$this->with[$v] = null;}
		}
		return $this;
	}

	public function withCount($relations){
		if(!is_array($relations)){$relations = array($relations);}
		foreach($relations as $r){$this->withCount[] = $r;}
		return $this;
	}

	/* ======================= 软删除 ======================= */

	public function softDelete($field, $type = 'int'){
		$this->softField = $field;
		$this->softType  = $type;
		return $this;
	}

	public function withTrashed(){
		$this->withTrashed = true;
		$this->onlyTrashed = false;
		return $this;
	}

	public function onlyTrashed(){
		$this->onlyTrashed = true;
		$this->withTrashed = false;
		return $this;
	}

	protected function softWhere(){
		if(is_null($this->softField)){return '';}
		$f = $this->quoteField($this->softField);
		if($this->onlyTrashed){
			return $this->softType === 'int' ? $f.' IS NOT NULL AND '.$f.' <> 0' : $f.' IS NOT NULL';
		}
		if($this->withTrashed){return '';}
		if($this->softType === 'int'){return $f.' IS NULL OR '.$f.' = 0';}
		return $f.' IS NULL';
	}

	/* ======================= 兼容 1.x 接口 ======================= */

	public function getSql(){return $this->sql;}
	public function getWhere(){return array(' where '.$this->buildWhereRaw().' ', $this->whereBind());}
	public function getJoin(){
		$sql = '';
		foreach($this->joins as $j){$sql .= ' '.$j['sql'];}
		return $sql;
	}
	public function getGroup(){return empty($this->groups) ? null : ' group by '.implode(', ', $this->groups).' ';}
	public function getOrder(){return empty($this->orders) ? null : ' order by '.implode(', ', $this->orders).' ';}
	public function getLimit(){return is_null($this->limitN) ? null : ' limit '.((int)$this->offsetN).','.((int)$this->limitN).' ';}

	public function error(){
		return $this->error;
	}

	public function rowCount(){
		return $this->stmt ? $this->stmt->rowCount() : null;
	}

	public function lastInsertId(){return $this->conn->lastInsertId();}

	public function getDb(){return $this->conn->pdo();}

	public function getConnection(){return $this->conn;}

	public function beginTransaction(){$this->conn->beginTransaction(); return $this;}
	public function commit(){$this->conn->commit(); return $this;}
	public function rollback(){$this->conn->rollback(); return $this;}
	public function transaction(\Closure $callback){return $this->conn->transaction($callback);}

	public function desc(){
		$sql = 'SELECT ORDINAL_POSITION, COLUMN_NAME, DATA_TYPE, COLUMN_COMMENT
				FROM information_schema.columns
				WHERE table_schema = ? AND table_name = ?
				ORDER BY ORDINAL_POSITION ASC';
		return $this->conn->fetchAll($sql, array($this->conn->getConfig('dbname'), $this->table));
	}

	public function mysqlV(){
		return $this->conn->fetchColumn('SELECT VERSION()');
	}

	public function debugSql(){
		$sql = is_null($this->sql) ? $this->toSql() : $this->sql;
		echo '<script>console.log('.json_encode('FastPHP sql : '.$sql, JSON_UNESCAPED_UNICODE).');</script>';
	}

	/* ======================= 工具 ======================= */

	protected function isList($array){
		if(function_exists('array_is_list')){return array_is_list($array);}
		$i = 0;
		foreach($array as $k => $v){
			if($k !== $i){return false;}
			$i++;
		}
		return true;
	}

	protected function placeholders($count){
		return implode(', ', array_fill(0, $count, '?'));
	}

	protected function safeOperator($op){
		$op = strtoupper(trim($op));
		if(!in_array($op, array('=', '<>', '!=', '>', '>=', '<', '<='), true)){
			throw new \FastException('联表条件不支持该运算符：'.$op);
		}
		return $op;
	}

	/**
	 * 字段名白名单：支持 a 或 a.b，以及函数表达式
	 */
	public function quoteField($field){
		$field = trim((string)$field);
		if($field === '' || $field === '*'){return '*';}
		if(preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\.\*$/', $field, $m)){
			return '`'.$m[1].'`.*';
		}
		if(preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $field)){
			if(strpos($field, '.') !== false){
				list($a, $b) = explode('.', $field, 2);
				return '`'.$a.'`.`'.$b.'`';
			}
			return '`'.$field.'`';
		}
		// 允许 count(*)、sum(price) 这类函数（必须满足函数表达式的正例规则，不能只查注释符）
		if(preg_match('/^[A-Za-z_][A-Za-z0-9_]*\s*\(.*\)$/s', $field)){
			return $this->safeFuncExpr($field);
		}
		throw new \FastException('非法的字段名：'.$field);
	}

	/**
	 * 表名加反引号（子查询原样返回）
	 *
	 * 非法表名一律抛异常，与 quoteField() 保持一致。
	 * 原实现兜底是「原样返回」，db('users; DROP TABLE x') 会被直接拼进 FROM ——
	 * 目前靠 ATTR_EMULATE_PREPARES = false（服务端预处理拒绝多语句）兜住，
	 * 但这层保护是隐式的、依赖驱动的，一旦有人改成 true 就直接裸奔。
	 */
	public function quoteTable($table){
		$table = trim((string)$table);
		if($table === ''){
			throw new \FastException('表名不能为空');
		}
		// 子查询 / 派生表：只允许 "(SELECT ...)" 或 "(SELECT ...) AS alias" 形态（2.7.2 H-4）。
		// 原先含括号就 assertSafe() 原样返回，`(SELECT 1) UNION SELECT pwd ...` 之类可注入。
		if(strpos($table, '(') !== false){
			$clean = $this->assertSafe($table);
			if(!preg_match('/^\(\s*SELECT\b.*\)(\s+(?:AS\s+)?[A-Za-z_][A-Za-z0-9_]*)?$/is', $clean)
				|| preg_match('/\bUNION\b|\bINTO\s+(OUTFILE|DUMPFILE)\b/i', $clean)){
				throw new \FastException('非法的表名（子查询只允许 SELECT 派生表）：'.$table);
			}
			return $clean;
		}
		if(preg_match('/^[A-Za-z0-9_]+$/', $table)){return '`'.$table.'`';}
		if(preg_match('/^([A-Za-z0-9_]+)\.([A-Za-z0-9_]+)$/', $table, $m)){
			return '`'.$m[1].'`.`'.$m[2].'`';
		}
		throw new \FastException('非法的表名：'.$table);
	}

	/**
	 * 拦截注释与多语句
	 */
	protected function assertSafe($sql){
		$sql = (string)$sql;
		if(preg_match('/(;|--|\/\*|#)/', $sql)){
			throw new \FastException('SQL 片段包含非法字符：'.$sql);
		}
		return $sql;
	}

	/**
	 * 函数表达式正例白名单（2.7.2 H-4）
	 *
	 * 只放行：`函数名( 参数列表 )` 或 `函数名( 参数列表 ) AS 别名`；
	 * 参数只允许标识符、数字、`*`、单/双引号字面量、点号、逗号、空白。
	 * 原先「含括号就交给 assertSafe()」只拦 `; -- /* #`，UNION / FROM / 子查询 /
	 * sleep() / 嵌套括号全部放行（实测 count(*) FROM user UNION SELECT ...）。
	 * 需要真正复杂的原生表达式请用 fieldRaw() 之类显式入口。
	 */
	protected function safeFuncExpr($expr){
		$expr = trim((string)$expr);
		$pattern = '/^[A-Za-z_][A-Za-z0-9_]*\s*\([A-Za-z0-9_*\s,.\'"]*\)(\s+(?:AS\s+)?[A-Za-z_][A-Za-z0-9_]*)?$/i';
		if(!preg_match($pattern, $expr)){
			throw new \FastException('非法的字段表达式：'.$expr);
		}
		// 双保险：字面量里不允许再夹带注释符，括号只允许出现在函数名之后的一对
		$stripped = preg_replace('/\'[^\']*\'|"[^"]*"/', '', $expr);
		if(substr_count($stripped, '(') !== 1 || substr_count($stripped, ')') !== 1){
			throw new \FastException('非法的字段表达式：'.$expr);
		}
		// 函数名与参数里禁止出现危险函数 / 关键字（耗时、读文件、子查询）
		if(preg_match('/\b(sleep|benchmark|load_file|extractvalue|updatexml|get_lock|release_lock|select|union|into|outfile|dumpfile|information_schema)\b/i', $expr)){
			throw new \FastException('字段表达式包含不允许的函数或关键字：'.$expr);
		}
		return $this->assertSafe($expr);
	}

	/**
	 * 按顶层逗号切分（忽略括号与引号内的逗号），供 order() 解析 field(id,1,2) 这类写法
	 */
	protected function splitTopLevel($str){
		$out = array(); $buf = ''; $depth = 0; $quote = '';
		$len = strlen($str);
		for($i = 0; $i < $len; $i++){
			$ch = $str[$i];
			if($quote !== ''){
				$buf .= $ch;
				if($ch === $quote && ($i === 0 || $str[$i - 1] !== '\\')){$quote = '';}
				continue;
			}
			if($ch === '\'' || $ch === '"'){$quote = $ch; $buf .= $ch; continue;}
			if($ch === '('){$depth++; $buf .= $ch; continue;}
			if($ch === ')'){$depth = max(0, $depth - 1); $buf .= $ch; continue;}
			if($ch === ',' && $depth === 0){$out[] = $buf; $buf = ''; continue;}
			$buf .= $ch;
		}
		if($buf !== ''){$out[] = $buf;}
		return $out;
	}

	/**
	 * ORDER BY 里的函数表达式正例白名单（2.7.2 H-4）
	 *
	 * 放行：`rand()`、`field(id,1,2)`、`case ... end`、`convert(...)`、`count(*) desc` 这类
	 * 「函数名(参数) [asc|desc]」；参数只允许标识符 / 数字 / * / 引号字面量 / 逗号 / 点 / 空白。
	 * 复杂原生排序请用 orderRaw()（由调用方承担注入责任）。
	 */
	protected function safeOrderExpr($item){
		$item = trim((string)$item);
		$order = '';
		if(preg_match('/^(.*?)\s+(asc|desc)$/i', $item, $m)){
			$item  = trim($m[1]);
			$order = ' '.strtoupper($m[2]);
		}
		$expr = $item;
		if(preg_match('/^[A-Za-z_][A-Za-z0-9_]*\s*\([A-Za-z0-9_*\s,.\'"]*\)$/i', $expr)){
			$this->assertSafe($expr);
			if(preg_match('/\b(sleep|benchmark|load_file|extractvalue|updatexml|get_lock|release_lock|select|union|into|outfile|dumpfile|information_schema)\b/i', $expr)){
				throw new \FastException('排序表达式包含不允许的函数或关键字：'.$expr);
			}
			return $expr.$order;
		}
		// CASE WHEN ... THEN ... ELSE ... END 形态：只允许关键字/标识符/数字/比较符/字面量
		if(preg_match('/^CASE\b[A-Za-z0-9_\s,.\'=<>!()*-]*\bEND$/i', $expr)){
			$this->assertSafe($expr);
			return $expr.$order;
		}
		throw new \FastException('非法的排序表达式：'.$item.'（复杂表达式请改用 orderRaw()）');
	}

	protected function normalizeValue($v){
		if(is_bool($v)){return $v ? 1 : 0;}
		if(is_array($v) || is_object($v)){return json_encode($v, JSON_UNESCAPED_UNICODE);}
		return $v;
	}
}