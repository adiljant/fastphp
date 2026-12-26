<?php
/**
 * 验证器（对齐 ThinkPHP 的验证器实现）
 * FastPHP 2.x
 *
 * 四种用法：
 * 1. 独立验证器类（推荐）
 *      class User extends Validate {
 *          protected $rule = array('name' => 'require|max:25', 'email' => 'require|email');
 *          protected $message = array('name.require' => '名称必须', 'name.max' => '名称最多 25 个字符');
 *          protected $scene = array('add' => array('name', 'email'), 'edit' => array('name'));
 *      }
 *      $validate = new \app\validators\User();
 *      if(!$validate->scene('edit')->check($data)){ echo $validate->getError(); }
 *
 * 2. 控制器内：$this->validate($data, 'User.edit')
 * 3. 路由验证：router.php 里 'login' => array('Auth', 'login', array('validate' => 'User.login'))
 * 4. 快速规则：Validate::make(array('name' => 'require|max:25'))->check($data)
 *
 * 支持：验证规则（字符串/数组/闭包/自定义扩展）、错误信息（字段.规则 / 字段级）、
 *      验证场景、动态 only/remove/append、批量验证、表单令牌 token。
 */
namespace fast\tools;

class Validate {

	// 验证规则： array('name' => 'require|max:25') 或 array('name' => array('require', 'max' => 25))
	protected $rule    = array();
	// 错误信息： array('name.require' => '名称必须', 'email' => '邮箱格式错误')
	protected $message = array();
	// 验证场景： array('add' => array('name', 'email'), 'edit' => array('name' => 'require|max:10'))
	protected $scene   = array();
	// 字段描述： array('name' => '用户名')，用于 :field 占位
	protected $field   = array();

	protected $currentScene = null;
	protected $batch   = false;
	protected $data    = array();
	protected $error   = '';
	protected $errors  = array();

	// 动态规则：只验证 / 排除 / 追加（ThinkPHP 的 only / remove / append）
	protected $onlyFields   = array();
	protected $removeFields = array();
	protected $appendRules  = array();

	/** 闭包规则或自定义规则准备回填的错误信息 */
	protected $closureError = '';

	/** 自定义规则： name => callable($value, $rule, $data, $field) */
	protected static $extend = array();

	protected static $defaultMessages = array(
		'require'     => ':field 不能为空',
		'number'      => ':field 必须是数字',
		'integer'     => ':field 必须是整数',
		'float'       => ':field 必须是小数',
		'boolean'     => ':field 必须是布尔值',
		'email'       => ':field 邮箱格式不正确',
		'mobile'      => ':field 手机号格式不正确',
		'phone'       => ':field 电话号码格式不正确',
		'url'         => ':field 不是有效的链接',
		'activeurl'   => ':field 不是有效的域名',
		'ip'          => ':field 不是有效的 IP 地址',
		'ipv4'        => ':field 不是有效的 IPv4 地址',
		'ipv6'        => ':field 不是有效的 IPv6 地址',
		'macaddr'     => ':field 不是有效的 MAC 地址',
		'date'        => ':field 不是有效的日期',
		'dateformat'  => ':field 日期格式不正确',
		'alpha'       => ':field 只能是字母',
		'alphanum'    => ':field 只能是字母和数字',
		'alphadash'   => ':field 只能是字母、数字、下划线和破折号',
		'chs'         => ':field 只能是汉字',
		'chsalpha'    => ':field 只能是汉字、字母',
		'chsalphanum' => ':field 只能是汉字、字母和数字',
		'chsdash'     => ':field 只能是汉字、字母、数字和下划线破折号',
		'cntrl'       => ':field 不是有效的控制字符',
		'graph'       => ':field 只能由可打印字符组成（不含空格）',
		'lower'       => ':field 只能是纯小写字母',
		'upper'       => ':field 只能是纯大写字母',
		'space'       => ':field 只能由空白字符组成',
		'xdigit'      => ':field 只能是十六进制字符',
		'in'          => ':field 不在允许的范围内',
		'notin'       => ':field 在禁止的范围内',
		'between'     => ':field 必须在 :rule 之间',
		'notbetween'  => ':field 不能在 :rule 之间',
		'max'         => ':field 不能超过 :rule',
		'min'         => ':field 不能小于 :rule',
		'length'      => ':field 长度不符合要求 :rule',
		'confirm'     => ':field 与 :rule 不一致',
		'same'        => ':field 与 :rule 不一致',
		'different'   => ':field 不能与 :rule 相同',
		'eq'          => ':field 必须等于 :rule',
		'gt'          => ':field 必须大于 :rule',
		'egt'         => ':field 必须大于等于 :rule',
		'lt'          => ':field 必须小于 :rule',
		'elt'         => ':field 必须小于等于 :rule',
		'regex'       => ':field 格式不正确',
		'array'       => ':field 必须是数组',
		'json'        => ':field 不是合法的 JSON',
		'unique'      => ':field 已存在',
		'accept'      => ':field 类型不在允许范围内',
		'accepted'    => ':field 必须接受',
		'file'        => ':field 必须是文件',
		'image'       => ':field 必须是图片',
		'fileext'     => ':field 文件后缀不允许',
		'filesize'    => ':field 文件大小超出限制',
		'filemime'    => ':field 文件类型不允许',
		'requireif'   => ':field 不能为空',
		'requirewith' => ':field 不能为空',
		'token'       => '表单令牌验证失败，请刷新页面重试',
		'captcha'     => ':field 验证码错误或已失效',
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

	/**
	 * 注册自定义规则
	 * Validate::extend('zip', function($value, $rule, $data, $field){ return ...; });
	 */
	public static function extend($name, $callback){
		self::$extend[strtolower($name)] = $callback;
	}

	public function rule(array $rules){$this->rule = $rules; return $this;}
	public function message(array $messages){$this->message = $messages; return $this;}
	public function field(array $fields){$this->field = $fields; return $this;}
	public function batch($flag = true){$this->batch = (bool)$flag; return $this;}

	/**
	 * 只验证指定字段（ThinkPHP: only）
	 */
	public function only($fields){
		$this->onlyFields = is_array($fields) ? $fields : array($fields);
		return $this;
	}

	/**
	 * 排除指定字段（ThinkPHP: remove）
	 */
	public function remove($fields){
		$this->removeFields = is_array($fields) ? $fields : array($fields);
		return $this;
	}

	/**
	 * 追加规则（ThinkPHP: append）
	 */
	public function append($field, $rules){
		if(!isset($this->appendRules[$field])){$this->appendRules[$field] = array();}
		$this->appendRules[$field] = array_merge($this->appendRules[$field], is_array($rules) ? $rules : explode('|', (string)$rules));
		return $this;
	}

	/**
	 * 定义或切换验证场景
	 * scene('edit')                    —— 使用 $scene 里定义的场景
	 * scene('edit', array('name'))     —— 临时定义场景
	 */
	public function scene($name, ?array $fields = null){
		if(!is_null($fields)){$this->scene[$name] = $fields;}
		$this->currentScene = $name;
		return $this;
	}

	/**
	 * 执行验证
	 * @param array|object $data
	 */
	public function check($data){
		$data = $this->toArrayData($data);
		if(!is_array($data)){return false;}
		$this->data   = $data;
		$this->error  = '';
		$this->errors = array();
		$this->closureError = '';
		foreach($this->fields() as $field => $rules){
			$value = array_key_exists($field, $data) ? $data[$field] : null;
			$rules = $this->parseRules($rules);
			// 非必填字段留空时跳过其余规则（与 ThinkPHP 一致）
			if(!$this->hasRequiredRule($rules) && $this->isEmptyValue($value)){continue;}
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
	public function getMessages(){return $this->message;}
	public function getRule(){return $this->rule;}
	public function getData(){return $this->data;}

	/* ---------------- 规则与字段解析 ---------------- */

	protected function toArrayData($data){
		if($data instanceof \fast\tools\Model){return $data->getData();}
		if($data instanceof \ArrayAccess){return $data->toArray();}
		return $data;
	}

	/**
	 * 计算本次要验证的字段
	 * 优先级：场景 > only > $rule，并剔除 remove，合并 append
	 */
	protected function fields(){
		$rule = $this->rule;

		// 场景：字段列表，或 '字段' => '规则' 覆盖
		if(!is_null($this->currentScene) && isset($this->scene[$this->currentScene])){
			$scene  = $this->scene[$this->currentScene];
			$result = array();
			$isList = array_keys($scene) === range(0, count($scene) - 1);
			if($isList){
				foreach($scene as $field){
					if(array_key_exists($field, $rule)){$result[$field] = $rule[$field];}
				}
			}else{
				foreach($scene as $field => $rules){
					// 场景里给了规则就用场景规则，否则沿用原规则
					$result[$field] = ($rules === null || $rules === '') ? (isset($rule[$field]) ? $rule[$field] : '') : $rules;
				}
			}
			$rule = $result;
		}

		// only：只保留这些字段
		if(!empty($this->onlyFields)){
			$result = array();
			foreach($this->onlyFields as $field){
				if(array_key_exists($field, $rule)){$result[$field] = $rule[$field];}
			}
			$rule = $result;
		}

		// remove：剔除这些字段
		if(!empty($this->removeFields)){
			foreach($this->removeFields as $field){
				unset($rule[$field]);
			}
		}

		// append：追加规则（与已有规则合并）
		foreach($this->appendRules as $field => $extra){
			$add = implode('|', $extra);
			if(isset($rule[$field]) && $rule[$field] !== '' && $rule[$field] !== array()){
				$rule[$field] = $this->rulesToString($rule[$field]).'|'.$add;
			}else{
				$rule[$field] = $add;
			}
		}
		return $rule;
	}

	/**
	 * 规则数组转字符串： array('require', 'max' => 25) -> require|max:25
	 */
	protected function rulesToString($rules){
		if(!is_array($rules)){return (string)$rules;}
		$out = array();
		foreach($rules as $k => $v){
			if(is_int($k)){
				$out[] = $v instanceof \Closure ? $v : (string)$v;
			}else{
				$out[] = $k.':'.(is_array($v) ? implode(',', $v) : $v);
			}
		}
		return implode('|', array_filter($out, function($v){return $v !== '' && $v !== null;}));
	}

	protected function parseRules($rules){
		if(is_array($rules)){
			// array('require', 'max' => 25) 混写形式
			$result = array();
			foreach($rules as $k => $v){
				if(is_int($k)){
					$result[] = $this->parseRule($v);
				}else{
					$result[] = array($k, is_array($v) ? implode(',', $v) : (string)$v);
				}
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

	/**
	 * 是否包含「必填类」规则：这类规则在字段为空时仍需执行
	 */
	protected function hasRequiredRule(array $rules){
		$need = array('require', 'requireif', 'requirewith', 'requirecallback', 'accepted', 'token', 'captcha');
		foreach($rules as $rule){
			if(is_string($rule[0]) && in_array(strtolower($rule[0]), $need, true)){return true;}
		}
		return false;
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

	/* ---------------- 单条规则校验 ---------------- */

	protected function checkItem($field, $rule, $value, $data){
		list($name, $param) = $rule;

		// 闭包规则：返回 true 通过；返回字符串表示失败并作为错误信息
		if($name instanceof \Closure){
			$result = call_user_func($name, $value, $data, $field);
			if($result === true){return true;}
			if(is_string($result) && $result !== ''){
				$this->closureError = $result;
				return false;
			}
			return (bool)$result;
		}

		$name = strtolower($name);

		// 自定义扩展规则
		if(isset(self::$extend[$name])){
			$result = call_user_func(self::$extend[$name], $value, $param, $data, $field);
			if($result === true){return true;}
			if(is_string($result) && $result !== ''){
				$this->closureError = $result;
				return false;
			}
			return (bool)$result;
		}

		switch($name){
			// 必填
			case 'require':    return !$this->isEmptyValue($value);
			// ThinkPHP 用 require，Laravel 习惯写成 required，做个别名避免踩坑
			case 'required':   return !$this->isEmptyValue($value);
			// 类型
			case 'number':     return is_numeric($value);
			case 'integer':    return (bool)preg_match('/^\-?\d+$/', (string)$value);
			case 'float':      return (bool)preg_match('/^\-?\d+(\.\d+)?$/', (string)$value);
			case 'boolean':    return in_array($value, array(true, false, 0, 1, '0', '1'), true);
			case 'array':      return is_array($value);
			case 'json':       return is_string($value) && json_decode($value) !== null;
			case 'accepted':   return in_array($value, array('1', 1, true, 'yes', 'on'), true);
			// 格式
			case 'email':      return (bool)filter_var($value, FILTER_VALIDATE_EMAIL);
			case 'mobile':     return (bool)preg_match('/^1[3-9]\d{9}$/', (string)$value);
			case 'phone':      return (bool)preg_match('/^(\d{3,4}-?)?\d{7,8}(-\d{1,6})?$/', (string)$value);
			case 'url':        return (bool)filter_var($value, FILTER_VALIDATE_URL);
			case 'activeurl':  return (bool)checkdnsrr((string)$value, 'A') || (bool)checkdnsrr((string)$value, 'MX');
			case 'ip':         return (bool)filter_var($value, FILTER_VALIDATE_IP);
			case 'ipv4':       return (bool)filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
			case 'ipv6':       return (bool)filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
			case 'macaddr':    return (bool)preg_match('/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$/', (string)$value);
			case 'date':       return strtotime((string)$value) !== false;
			case 'dateformat': return $this->checkDateFormat($value, $param);
			// 字符集
			case 'alpha':      return (bool)preg_match('/^[A-Za-z]+$/', (string)$value);
			case 'alphanum':   return (bool)preg_match('/^[A-Za-z0-9]+$/', (string)$value);
			case 'alphadash':  return (bool)preg_match('/^[A-Za-z0-9\-\_]+$/', (string)$value);
			case 'chs':        return (bool)preg_match('/^[\x{4e00}-\x{9fa5}]+$/u', (string)$value);
			case 'chsalpha':   return (bool)preg_match('/^[\x{4e00}-\x{9fa5}a-zA-Z]+$/u', (string)$value);
			case 'chsalphanum':return (bool)preg_match('/^[\x{4e00}-\x{9fa5}a-zA-Z0-9]+$/u', (string)$value);
			case 'chsdash':    return (bool)preg_match('/^[\x{4e00}-\x{9fa5}a-zA-Z0-9\-\_]+$/u', (string)$value);
			case 'cntrl':      return (bool)preg_match('/^[[:cntrl:]]+$/', (string)$value);
			case 'graph':      return (bool)preg_match('/^[\x21-\x7E]+$/', (string)$value);
			case 'lower':      return (bool)preg_match('/^[a-z]+$/', (string)$value);
			case 'upper':      return (bool)preg_match('/^[A-Z]+$/', (string)$value);
			case 'space':      return (bool)preg_match('/^[[:space:]]+$/', (string)$value);
			case 'xdigit':     return (bool)preg_match('/^[0-9a-fA-F]+$/', (string)$value);
			// 枚举与区间
			case 'in':         return in_array((string)$value, explode(',', $param), true);
			case 'notin':      return !in_array((string)$value, explode(',', $param), true);
			case 'between':    return $this->checkBetween($value, $param);
			case 'notbetween': return !$this->checkBetween($value, $param);
			case 'length':     return $this->checkLength($value, $param);
			case 'max':        return $this->checkMax($value, $param);
			case 'min':        return $this->checkMin($value, $param);
			// 比较
			case 'confirm':    return isset($data[$param]) && $value === $data[$param];
			case 'same':       return isset($data[$param]) && $value == $data[$param];
			case 'different':  return !isset($data[$param]) || $value != $data[$param];
			case 'eq':         return $value == $param;
			case 'gt':         return $value > $param;
			case 'egt':        return $value >= $param;
			case 'lt':         return $value < $param;
			case 'elt':        return $value <= $param;
			case 'regex':      return (bool)preg_match($param, (string)$value);
			// 数据库
			case 'unique':     return $this->checkUnique($field, $value, $param);
			// 文件（$value 为 $_FILES 中的一项）
			case 'file':       return $this->checkFile($value);
			case 'image':      return $this->checkImage($value);
			case 'fileext':    return $this->checkFileExt($value, $param);
			case 'filesize':   return $this->checkFileSize($value, $param);
			case 'filemime':   return $this->checkFileMime($value, $param);
			case 'accept':     return $this->checkFileMime($value, $param);
			// 条件必填
			case 'requireif':    return $this->checkRequireIf($value, $param, $data);
			case 'requirewith':  return $this->checkRequireWith($value, $param, $data);
			case 'requirecallback': return $this->checkRequireCallback($value, $param, $data);
			// 表单令牌
			case 'token':      return $this->checkToken($value, $param);
			// 图形验证码（Captcha 写进 session 的答案，校验通过即销毁）
			case 'captcha':    return $this->checkCaptcha($value, $param);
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

	protected function checkDateFormat($value, $param){
		$param = $param === '' ? 'Y-m-d' : $param;
		$d = \DateTime::createFromFormat($param, (string)$value);
		return $d !== false && $d->format($param) === (string)$value;
	}

	/**
	 * unique:table,field,exceptId,pk
	 */
	protected function checkUnique($field, $value, $param){
		if(!function_exists('db')){return true;}
		$parts  = explode(',', $param);
		$table  = isset($parts[0]) ? trim($parts[0]) : '';
		// 规则写成 'unique' 或 'unique:' 时表名为空，原先会生成 SELECT COUNT(*) FROM  这种非法 SQL
		// 并抛 FastException（500）而不是返回校验失败。
		if($table === ''){return true;}
		$column = isset($parts[1]) && $parts[1] !== '' ? $parts[1] : $field;
		$query  = db($table)->where($column, $value);
		if(isset($parts[2]) && $parts[2] !== ''){
			$pk = isset($parts[3]) && $parts[3] !== '' ? $parts[3] : 'id';
			$query->where($pk, '<>', $parts[2]);
		}
		return $query->count() == 0;
	}

	protected function checkFile($value){
		return is_array($value) && isset($value['tmp_name']) && $value['tmp_name'] !== ''
			&& (!isset($value['error']) || (int)$value['error'] === UPLOAD_ERR_OK);
	}

	/**
	 * image：校验真实图片类型（不再只看扩展名）
	 * 原先只比对扩展名，image 规则名会给人「已校验图片」的错觉；
	 * 与同文件的 checkFileMime()（用 finfo）保持一致。
	 */
	protected function checkImage($value){
		if(!$this->checkFile($value)){return false;}
		$ext = strtolower($this->fileExt($value));
		if(!in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'), true)){return false;}
		// 扩展名通过后再验真实内容：getimagesize 会解析文件头，伪装成 .jpg 的 PHP 过不了
		$info = @getimagesize($value['tmp_name']);
		if($info === false || $info[0] < 1 || $info[1] < 1){return false;}
		$allow = array('image/jpeg', 'image/png', 'image/gif', 'image/bmp', 'image/webp');
		return in_array(strtolower((string)$info['mime']), $allow, true);
	}

	protected function checkFileExt($value, $param){
		if(!is_array($value) || !isset($value['name'])){return false;}
		$allow = array_map('strtolower', array_map('trim', explode(',', $param)));
		return in_array(strtolower($this->fileExt($value)), $allow, true);
	}

	/**
	 * filesize:KB —— 以磁盘上的真实大小为准
	 * $_FILES['x']['size'] 来自请求头，客户端可以随意伪造，原实现信任它导致限制可被绕过。
	 */
	protected function checkFileSize($value, $param){
		if(!is_array($value)){return false;}
		$limit = (int)$param * 1024;
		// 优先用真实文件大小；拿不到 tmp_name（比如不是真实上传）时按「超限」处理，fail-closed
		if(isset($value['tmp_name']) && is_file($value['tmp_name'])){
			$real = (int)filesize($value['tmp_name']);
		}else{
			return false;
		}
		if($real > $limit){return false;}
		// 客户端上报值若比真实值还大，说明被伪造，同样拒绝
		if(isset($value['size']) && (int)$value['size'] > $limit){return false;}
		return true;
	}

	protected function checkFileMime($value, $param){
		if(!is_array($value)){return false;}
		$allow = array_map('strtolower', array_map('trim', explode(',', $param)));
		// 安全修复：以文件真实类型为准，客户端上报的 Content-Type 只在没有检测手段时兜底，
		// 防止「PHP 文件 + 伪造 image/jpeg 请求头」绕过 filemime / accept 校验
		$real = '';
		if(isset($value['tmp_name']) && is_file($value['tmp_name'])){
			if(function_exists('finfo_open')){
				$fi = finfo_open(FILEINFO_MIME_TYPE);
				$real = strtolower((string)finfo_file($fi, $value['tmp_name']));
				finfo_close($fi);
			}elseif(function_exists('mime_content_type')){
				$real = strtolower((string)mime_content_type($value['tmp_name']));
			}
		}
		if($real !== ''){
			return in_array($real, $allow, true);
		}
		// 无 finfo 环境才退化为客户端上报类型
		$mime  = isset($value['type']) ? strtolower($value['type']) : '';
		return $mime !== '' && in_array($mime, $allow, true);
	}

	protected function fileExt($file){
		return pathinfo(isset($file['name']) ? $file['name'] : '', PATHINFO_EXTENSION);
	}

	/**
	 * requireIf:status,1  —— status 等于 1 时本字段必填
	 */
	protected function checkRequireIf($value, $param, $data){
		$parts = explode(',', $param);
		if(count($parts) < 2){return true;}
		$other = isset($data[$parts[0]]) ? $data[$parts[0]] : null;
		if((string)$other !== (string)$parts[1]){return true;}
		return !$this->isEmptyValue($value);
	}

	/**
	 * requireWith:title —— title 有值时本字段必填
	 */
	protected function checkRequireWith($value, $param, $data){
		$other = isset($data[$param]) ? $data[$param] : null;
		if($this->isEmptyValue($other)){return true;}
		return !$this->isEmptyValue($value);
	}

	/**
	 * requireCallback:methodName —— 回调返回 true 时本字段必填
	 *
	 * 规则名在 $need 白名单里，但原先 checkItem() 的 switch 没有对应 case，
	 * 用到就抛「未定义的验证规则」。这里补上实现。
	 *
	 *   'field' => 'requireCallback:shouldRequire'
	 *   public function shouldRequire($data){ return $data['type'] === 'vip'; }
	 *
	 * 回调可以是当前验证器的 protected/public 方法名，也可以是任意 callable 字符串
	 * （如 'app\service\Order::needInvoice'）。回调不存在时按「不必填」处理。
	 */
	protected function checkRequireCallback($value, $param, $data){
		$param = trim((string)$param);
		if($param === ''){return true;}
		$callback = null;
		if(method_exists($this, $param)){
			$callback = array($this, $param);
		}elseif(function_exists($param)){
			$callback = $param;
		}elseif(strpos($param, '::') !== false){
			list($cls, $mth) = explode('::', $param, 2);
			if(class_exists($cls) && method_exists($cls, $mth)){$callback = array($cls, $mth);}
		}
		if($callback === null || !is_callable($callback)){return true;}
		try{
			$need = call_user_func($callback, $data);
		}catch(\Throwable $e){
			// 回调本身出错：按不必填处理，避免一个业务回调的 bug 让整页 500
			return true;
		}
		if(!$need){return true;}
		return !$this->isEmptyValue($value);
	}

	/**
	 * 图形验证码：比对 Captcha 写进 session 的答案
	 *   'captcha'                 用 config/captcha.php 的 session 键（默认 fp_captcha）
	 *   'captcha:login_captcha'   指定键名，一页多个验证码时用
	 * 校验通过即销毁，同一验证码不能重复提交；大小写不敏感，过期或不存在按失败处理
	 */
	protected function checkCaptcha($value, $param){
		$input = strtolower(trim((string)$value));
		if($input === ''){return false;}

		$key = ($param !== '' && $param !== null) ? (string)$param : '';
		if($key === '' && function_exists('config')){
			$conf = config('captcha');
			if(is_array($conf) && !empty($conf['session'])){$key = (string)$conf['session'];}
		}
		if($key === ''){$key = 'fp_captcha';}

		// 优先走 Captcha 类（它负责 TTL、大小写与一次性销毁，CLI 还有静态缓存兜底）
		$cls = class_exists('fast\\tools\\Captcha') ? 'fast\\tools\\Captcha' : (class_exists('fast\\Captcha') ? 'fast\\Captcha' : '');
		if($cls !== ''){
			try{
				$captcha = new $cls(array('session' => $key));
				return (bool)$captcha->check($input, true);
			}catch(\Throwable $e){
				// 字体缺失、无 GD 等环境问题，退回直接读 session
			}
		}

		if(session_status() !== PHP_SESSION_ACTIVE && !headers_sent() && function_exists('start_session')){
			try{@start_session();}catch(\Throwable $e){}
		}
		if(!isset($_SESSION) || !is_array($_SESSION) || !isset($_SESSION[$key]) || !is_array($_SESSION[$key])){return false;}

		$stored = $_SESSION[$key];
		if(!isset($stored['code'])){return false;}

		if(!empty($stored['time']) && function_exists('config')){
			$conf = config('captcha');
			$ttl  = (is_array($conf) && isset($conf['ttl'])) ? (int)$conf['ttl'] : 300;
			if($ttl > 0 && time() - (int)$stored['time'] > $ttl){
				unset($_SESSION[$key]);
				return false;
			}
		}

		$ok = function_exists('hash_equals')
			? hash_equals((string)$stored['code'], $input)
			: ((string)$stored['code'] === $input);
		if($ok){unset($_SESSION[$key]);}
		return $ok;
	}

	/**
	 * 表单令牌：比较提交的 __token__ 与 session 中的令牌
	 */
	protected function checkToken($value, $param){
		$key = $param !== '' ? $param : '__token__';
		if(session_status() !== PHP_SESSION_ACTIVE && !headers_sent()){
			if(function_exists('start_session')){
				@start_session();
			}else{
				@session_start();
			}
		}
		if(isset($_SESSION) && is_array($_SESSION) && isset($_SESSION[$key])){
			$stored = $_SESSION[$key];
		}elseif(function_exists('get_session')){
			$stored = get_session($key);
		}elseif(function_exists('getSession')){
			$stored = getSession($key);
		}else{
			// 拿不到会话就无法校验令牌：fail-closed。
			// 原来这里 return true 放行，Web 场景下若 session 因 header 已输出而无法启动，
			// CSRF 校验会被静默绕过。
			return false;
		}
		if(empty($stored) || empty($value)){return false;}
		return hash_equals((string)$stored, (string)$value);
	}

	/* ---------------- 错误信息 ---------------- */

	protected function addError($field, $rule){
		$name = is_string($rule[0]) ? strtolower($rule[0]) : 'custom';
		$key  = $field.'.'.$name;
		if($this->closureError !== ''){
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
		// 字段描述优先，其次是字段名本身
		$label = isset($this->field[$field]) ? $this->field[$field] : $field;
		$message = str_replace(
			array(':field', ':attribute', ':rule'),
			array($label, $label, $rule[1]),
			$message
		);
		$this->errors[$field] = $message;
		if($this->error === ''){$this->error = $message;}
	}
}