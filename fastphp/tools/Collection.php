<?php
/**
 * 数据集
 * FastPHP 2.x
 *
 * 模型查询返回的对象集合，可当数组用（foreach / count / $list[0]），也提供链式方法。
 */
namespace fast\tools;

class Collection implements \IteratorAggregate, \ArrayAccess, \Countable, \JsonSerializable {

	protected $items = array();

	public function __construct($items = array()){
		if($items instanceof self){$items = $items->all();}
		$this->items = is_array($items) ? array_values($items) : array();
	}

	public static function make($items = array()){return new static($items);}

	public function all(){return $this->items;}

	public function toArray(){
		$result = array();
		foreach($this->items as $k => $item){
			if(is_object($item) && method_exists($item, 'toArray')){
				$result[$k] = $item->toArray();
			}else{
				$result[$k] = $item;
			}
		}
		return $result;
	}

	#[\ReturnTypeWillChange]
	public function jsonSerialize(){return $this->toArray();}

	#[\ReturnTypeWillChange]
	public function getIterator(){return new \ArrayIterator($this->items);}

	#[\ReturnTypeWillChange]
	public function count(){return count($this->items);}

	#[\ReturnTypeWillChange]
	public function offsetExists($offset){return isset($this->items[$offset]);}

	#[\ReturnTypeWillChange]
	public function offsetGet($offset){return isset($this->items[$offset]) ? $this->items[$offset] : null;}

	#[\ReturnTypeWillChange]
	public function offsetSet($offset, $value){
		if(is_null($offset)){$this->items[] = $value;}
		else{$this->items[$offset] = $value;}
		// 与构造函数的 array_values() 保持一致，避免产生带洞的索引
		$this->items = array_values($this->items);
	}

	#[\ReturnTypeWillChange]
	public function offsetUnset($offset){unset($this->items[$offset]);}

	public function isEmpty(){return empty($this->items);}
	public function isNotEmpty(){return !empty($this->items);}

	public function first(){
		return empty($this->items) ? null : reset($this->items);
	}

	public function last(){
		return empty($this->items) ? null : end($this->items);
	}

	public function get($index, $default = null){
		return isset($this->items[$index]) ? $this->items[$index] : $default;
	}

	public function push($item){$this->items[] = $item; return $this;}

	public function merge($items){
		$items = $items instanceof self ? $items->all() : (array)$items;
		return new static(array_merge($this->items, $items));
	}

	public function map(\Closure $callback){
		return new static(array_map($callback, $this->items));
	}

	public function filter(?\Closure $callback = null){
		if(is_null($callback)){return new static(array_filter($this->items));}
		return new static(array_values(array_filter($this->items, $callback)));
	}

	public function each(\Closure $callback){
		foreach($this->items as $k => $v){call_user_func($callback, $v, $k);}
		return $this;
	}

	/**
	 * 取一列
	 * @param string      $field 字段名
	 * @param string|null $key   作为键的字段
	 */
	public function column($field, $key = null){
		$result = array();
		foreach($this->items as $item){
			$value = $this->valueOf($item, $field);
			if(is_null($key)){
				$result[] = $value;
			}else{
				$result[$this->valueOf($item, $key)] = $value;
			}
		}
		return $result;
	}

	public function pluck($field, $key = null){return $this->column($field, $key);}

	public function sum($field = null){return array_sum($this->numericColumn($field));}

	public function avg($field = null){
		$col = $this->numericColumn($field);
		return empty($col) ? 0 : array_sum($col) / count($col);
	}

	public function max($field = null){
		$col = $this->numericColumn($field);
		return empty($col) ? 0 : max($col);
	}

	public function min($field = null){
		$col = $this->numericColumn($field);
		return empty($col) ? 0 : min($col);
	}

	/**
	 * 取一列并统一转成数值。
	 *
	 * PDO（ATTR_EMULATE_PREPARES = false）下 MySQL 的数值列常以字符串返回，
	 * 直接 max(array('9','10')) 会按字典序得到 '9'。这里先转数值再比较。
	 */
	protected function numericColumn($field){
		$col = $this->columnOrSelf($field);
		$result = array();
		foreach($col as $v){
			if(is_numeric($v)){$result[] = $v + 0;}
		}
		return $result;
	}

	// 不传字段时按标量集合计算
	protected function columnOrSelf($field){
		if(!is_null($field)){return $this->column($field);}
		$result = array();
		foreach($this->items as $item){
			$result[] = is_numeric($item) ? $item + 0 : 0;
		}
		return $result;
	}

	public function chunk($size, \Closure $callback){
		foreach(array_chunk($this->items, $size) as $chunk){
			if(call_user_func($callback, new static($chunk)) === false){break;}
		}
		return $this;
	}

	/**
	 * 按字段过滤（严格等值）
	 *
	 * 用 === 而不是 ==：松散比较下 where('status', true) 会匹配任何非空非零字符串
	 * （"abc" == true），where('id', '1abc') 之类也会误配。
	 */
	public function where($field, $value = true){
		return $this->filter(function($item) use ($field, $value){
			return $this->valueOf($item, $field) === $value;
		});
	}

	/**
	 * 按字段过滤（松散等值，兼容老代码）
	 */
	public function whereLoose($field, $value = true){
		return $this->filter(function($item) use ($field, $value){
			return $this->valueOf($item, $field) == $value;
		});
	}

	public function keys(){return array_keys($this->items);}
	public function values(){return array_values($this->items);}

	protected function valueOf($item, $field){
		if(is_array($item)){return isset($item[$field]) ? $item[$field] : null;}
		if(is_object($item)){
			if(isset($item->$field)){return $item->$field;}
			if(method_exists($item, 'getAttr')){return $item->getAttr($field);}
		}
		return null;
	}
}