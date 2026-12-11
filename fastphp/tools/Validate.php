<?php
/**
 * 验证器
 * FastPHP 2.0
 *
 * 用法：
 * $validate = Validate::make(array(
 *     'name'  => 'require|max:25',
 *     'email' => 'require|email',
 *     'age'   => 'integer|between:1,120',
 * ))->scene('edit', array('name', 'age'));
 * if(!$validate->check($data)){ echo $validate->getError(); }
 */
namespace FastPHP\tools;

class Validate {

	protected $rule    = array();
	protected $message = array();
	protected $scene   = array();
	protected $currentScene = null;
	protected $batch   = false;
	protected $data    = array();
	protected $error   = '';
	protected $errors  = array();
	/** 闭包规则返回的自定义错误信息 */
	protected $closureError = '';

	protected static $defaultMessages = array(
		'require'   => ':field 不能为空',
		'number'    => ':field 必须是数字',
		'integer'   => ':field 必须是整数',
		'float'     => ':field 必须是小数',
		'boolean'   => ':field 必须是布尔值',
		'email'     => ':field 邮箱格式不正确',
		'mobile'    => ':field 手机号格式不正确',
		'phone'     => ':field 电话号码格式不正确',
		'url'       => ':field 不是有效的链接',
		'ip'        => ':field 不是有效的 IP 地址',
		'date'      => ':field 不是有效的日期',
		'alpha'     => ':field 只能是字母',
		'alphaNum'  => ':field 只能是字母和数字',
		'alphaDash' => ':field 只能是字母、数字、下划线和破折号',
		'in'        => ':field 不在允许的范围内',
		'notIn'     => ':field 在禁止的范围内',
		'between'   => ':field 必须在 :rule 之间',
		'notBetween'=> ':field 不能在 :rule 之间',
		'max'       => ':field 不能超过 :rule',
		'min'       => ':field 不能小于 :rule',
		'length'    => ':field 长度不符合要求 :rule',
		'confirm'   => ':field 与 :rule 不一致',
		'same'      => ':field 与 :rule 不一致',
		'different' => ':field 不能与 :rule 相同',
		'eq'        => ':field 必须等于 :rule',
		'gt'        => ':field 必须大于 :rule',
		'egt'       => ':field 必须大于等于 :rule',
		'lt'        => ':field 必须小于 :rule',
		'elt'       => ':field 必须小于等于 :rule',
		'regex'     => ':field 格式不正确',
		'array'     => ':field 必须是数组',
		'json'      => ':field 不是合法的 JSON',
		'unique'    => ':field 已存在',
		'accepted'  => ':field 必须接受',
	);

	/**
	 * 注意：子类常用 protected $rule / $message / $scene 预定义规则（验证器文件）
	 * 构造不传参时不能覆盖这些属性，否则子类定义会被清空
	 */
	public function __construct(array $rules = array(), array $messages = array()){
		if(!empty($rules)){$this->rule = $rules;}
		if(!empty($messages)){$this->message = $messages;}
	}

	public static function make(array $rules = array(), array $messages = array()){
		return new static($rules, $messages);
	}

	public function rule(array $rules){$this->rule = $rules; return $this;}
	public function message(array $messages){$this->message = $messages; return $this;}
	public function batch($flag = true){$this->batch = (bool)$flag; return $this;}

	/**
	 * 定义场景：只验证指定字段
	 */
	public function scene($name, array $fields = null){
		if(!is_null($fields)){$this->scene[$name] = $fields;}
		$this->currentScene = $name;
		return $this;
	}

	public function check($data){
		if(!is_array($data)){return false;}
		$this->data   = $data;
		$this->error  = '';
		$this->errors = array();
		$this->closureError = '';
		foreach($this->fields() as $field => $rules){
			$value = array_key_exists($field, $data) ? $data[$field] : null;
			$rules = $this->parseRules($rules);
			if(!$this->hasRule($rules, 'require') && $this->isEmptyValue($value)){continue;}
			foreach($rules as $rule){
				if(!$this->checkItem($field, $rule, $value, $data)){
					$this->addError($field, $rule);
					if(!$this->batch){return false;}
					break;
				}
			}
		}
		return empty($this->errors);
	}

	public function getError(){return $this->error;}
	public function getErrors(){return $this->errors;}

	/* ---------------- 内部 ---------------- */

	protected function fields(){
		if(is_null($this->currentScene) || !isset($this->scene[$this->currentScene])){
			return $this->rule;
		}
		$allow  = $this->scene[$this->currentScene];
		$result = array();
		foreach($this->rule as $field => $rules){
			if(in_array($field, $allow, true)){$result[$field] = $rules;}
		}
		return $result;
	}

	protected function parseRules($rules){
		if(is_array($rules) && !isset($rules[0])){
			// array('require','max' => 25) 形式
			$result = array();
			foreach($rules as $k => $v){
				$result[] = is_int($k) ? array($v, '') : array($k, $v);
			}
			return $result;
		}
		if(is_array($rules)){
			$result = array();
			foreach($rules as $item){
				$result[] = $this->parseRule($item);
			}
			return $result;
		}
		$result = array();
		foreach(explode('|', (string)$rules) as $item){
			if(trim($item) === ''){continue;}
			$result[] = $this->parseRule($item);
		}
		return $result;
	}

	protected function parseRule($item){
		if($item instanceof \Closure){return array($item, '');}
		$item = trim((string)$item);
		if(strpos($item, ':') !== false){
			list($name, $param) = explode(':', $item, 2);
			return array(trim($name), trim($param));
		}
		return array($item, '');
	}

	protected function hasRule(array $rules, $name){
		foreach($rules as $rule){
			if(is_string($rule[0]) && strtolower($rule[0]) === $name){return true;}
		}
		return false;
	}

	protected function isEmptyValue($value){
		return is_null($value) || $value === '' || (is_array($value) && empty($value));
	}

	protected function checkItem($field, $rule, $value, $data){
		list($name, $param) = $rule;
		if($name instanceof \Closure){
			$result = call_user_func($name, $value, $data, $field);
			if($result === true){return true;}
			// 闭包返回字符串 = 校验失败，并把字符串作为错误提示
			if(is_string($result) && $result !== ''){
				$this->closureError = $result;
				return false;
			}
			return (bool)$result;
		}
		$name = strtolower($name);
		switch($name){
			case 'require':    return !$this->isEmptyValue($value);
			case 'number':     return is_numeric($value);
			case 'integer':    return (bool)preg_match('/^\-?\d+$/', (string)$value);
			case 'float':      return (bool)preg_match('/^\-?\d+(\.\d+)?$/', (string)$value);
			case 'boolean':    return in_array($value, array(true, false, 0, 1, '0', '1'), true);
			case 'email':      return (bool)filter_var($value, FILTER_VALIDATE_EMAIL);
			case 'mobile':     return (bool)preg_match('/^1[3-9]\d{9}$/', (string)$value);
			case 'phone':      return (bool)preg_match('/^(\d{3,4}-?)?\d{7,8}(-\d{1,6})?$/', (string)$value);
			case 'url':        return (bool)filter_var($value, FILTER_VALIDATE_URL);
			case 'ip':         return (bool)filter_var($value, FILTER_VALIDATE_IP);
			case 'date':       return strtotime((string)$value) !== false;
			case 'alpha':      return (bool)preg_match('/^[A-Za-z]+$/', (string)$value);
			case 'alphanum':   return (bool)preg_match('/^[A-Za-z0-9]+$/', (string)$value);
			case 'alphadash':  return (bool)preg_match('/^[A-Za-z0-9\-\_]+$/', (string)$value);
			case 'array':      return is_array($value);
			case 'json':       return is_string($value) && json_decode($value) !== null;
			case 'accepted':   return in_array($value, array('1', 1, true, 'yes', 'on'), true);
			case 'in':         return in_array((string)$value, explode(',', $param), true);
			case 'notin':      return !in_array((string)$value, explode(',', $param), true);
			case 'between':    return $this->checkBetween($value, $param);
			case 'notbetween': return !$this->checkBetween($value, $param);
			case 'length':     return $this->checkLength($value, $param);
			case 'max':        return $this->checkMax($value, $param);
			case 'min':        return $this->checkMin($value, $param);
			case 'confirm':    return isset($data[$param]) && $value === $data[$param];
			case 'same':       return isset($data[$param]) && $value == $data[$param];
			case 'different':  return !isset($data[$param]) || $value != $data[$param];
			case 'eq':         return $value == $param;
			case 'gt':         return $value > $param;
			case 'egt':        return $value >= $param;
			case 'lt':         return $value < $param;
			case 'elt':        return $value <= $param;
			case 'regex':      return (bool)preg_match($param, (string)$value);
			case 'unique':     return $this->checkUnique($field, $value, $param);
		}
		throw new \FastException('未定义的验证规则：'.$name);
	}

	protected function checkBetween($value, $param){
		$range = explode(',', $param);
		if(count($range) !== 2){return false;}
		return $value >= $range[0] && $value <= $range[1];
	}

	// 字符串长度：没有 mbstring 时按字符统计，避免中文被按字节计算
	protected function strLen($value){
		$value = (string)$value;
		if(function_exists('mb_strlen')){return mb_strlen($value, 'UTF-8');}
		$n = preg_match_all('/./us', $value);
		return $n === false ? strlen($value) : $n;
	}

	protected function checkLength($value, $param){
		$len = $this->strLen($value);
		$range = explode(',', $param);
		if(count($range) === 1){return $len == (int)$range[0];}
		return $len >= (int)$range[0] && $len <= (int)$range[1];
	}

	protected function checkMax($value, $param){
		if(is_numeric($value)){return $value <= $param;}
		return $this->strLen($value) <= (int)$param;
	}

	protected function checkMin($value, $param){
		if(is_numeric($value)){return $value >= $param;}
		return $this->strLen($value) >= (int)$param;
	}

	/**
	 * unique:table,field,exceptId,pk
	 */
	protected function checkUnique($field, $value, $param){
		if(!function_exists('db')){return true;}
		$parts  = explode(',', $param);
		$table  = $parts[0];
		$column = isset($parts[1]) && $parts[1] !== '' ? $parts[1] : $field;
		$query  = db($table)->where($column, $value);
		if(isset($parts[2]) && $parts[2] !== ''){
			$pk = isset($parts[3]) && $parts[3] !== '' ? $parts[3] : 'id';
			$query->where($pk, '<>', $parts[2]);
		}
		return $query->count() == 0;
	}

	protected function addError($field, $rule){
		$name = is_string($rule[0]) ? strtolower($rule[0]) : 'custom';
		$key  = $field.'.'.$name;
		if(!is_string($rule[0]) && $this->closureError !== ''){
			$message = $this->closureError;
			$this->closureError = '';
		}elseif(isset($this->message[$key])){
			$message = $this->message[$key];
		}elseif(isset($this->message[$field])){
			$message = $this->message[$field];
		}elseif(isset(self::$defaultMessages[$name])){
			$message = self::$defaultMessages[$name];
		}else{
			$message = ':field 验证失败';
		}
		$message = str_replace(array(':field', ':rule'), array($field, $rule[1]), $message);
		$this->errors[$field] = $message;
		if($this->error === ''){$this->error = $message;}
	}
}