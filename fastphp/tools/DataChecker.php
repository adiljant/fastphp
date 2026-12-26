<?php
/**
 * 数据验证类（1.x 兼容）
 * FastPHP 2.x
 *
 * 保留了 1.x 的规则写法，同时修复了三个问题：
 * 1. 必填校验失败时读取不存在的错误消息下标；
 * 2. 只支持 isset，字段值为 null 时被误判为"规则不存在"；
 * 3. 手机号正则停留在 2011 年（缺失 166/198/199 等号段）。
 *
 * 新项目建议使用 \fast\tools\Validate（规则写法更接近 ThinkPHP）。
 */
namespace fast\tools;

class DataChecker {

	public $data;
	public $checkRules;
	public $error;
	public $checkToken;
	public $errors = array();

	public function __construct($data, $checkRules, $checkToken = false){
		$this->data       = is_array($data) ? $data : array();
		$this->checkRules = $checkRules;
		$this->checkToken = $checkToken;
	}

	public function check(){
		if($this->checkToken){
			// 用 session 里的令牌比对（random_bytes 生成，密码学安全）。
			// 原实现走 get_token()（cookie 双提交 + uniqid()）：token 随 cookie 自动发送，
			// 攻击者只要能设置 cookie 就能绕过，且 uniqid() 纯时间派生可预测 —— 这不是有效的 CSRF 防护。
			$posted = isset($this->data['__token__']) ? $this->data['__token__'] : (isset($_POST['__token__']) ? $_POST['__token__'] : null);
			$stored = function_exists('token') ? token('__token__') : null;
			if(empty($stored) || empty($posted) || !hash_equals((string)$stored, (string)$posted)){
				$this->error = 'token error';
				$this->errors['__token__'] = 'token error';
				return false;
			}
		}
		foreach((array)$this->checkRules as $field => $rule){
			$exists = array_key_exists($field, $this->data);
			$value  = $exists ? $this->data[$field] : null;

			$rules = $this->normalizeRules($rule);
			$nullable = false;
			foreach($rules as $item){
				if(strtolower($item[0]) === 'nullable'){$nullable = true;break;}
			}

			if(!$exists){
				if($nullable){continue;}
				$this->addError($field, $rule, '缺少参数：'.$field);
				return false;
			}
			if($nullable && ($value === '' || is_null($value))){continue;}

			foreach($rules as $item){
				list($name, $param, $message) = $item;
				$name = strtolower($name);
				if($name === 'nullable'){continue;}
				$method = 'check'.ucfirst($name);
				if(!method_exists($this, $method)){
					throw new \FastException('数据检查规则配置错误：'.$name);
				}
				if(!$this->$method($value, $param)){
					$this->addError($field, $item, $message);
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * 统一规则结构：array( array(规则名, 参数, 消息), ... )
	 */
	protected function normalizeRules($rule){
		$result = array();
		if(!is_array($rule)){$rule = array($rule);}
		if(empty($rule)){return $result;}
		// array('string', '2,10', '消息')
		if(isset($rule[0]) && is_string($rule[0])){
			$result[] = array($rule[0], isset($rule[1]) ? $rule[1] : null, isset($rule[2]) ? $rule[2] : null);
			return $result;
		}
		foreach($rule as $item){
			if(is_array($item)){
				// 空数组会产生 undefined offset，这里跳过
				if(!isset($item[0])){continue;}
				$result[] = array($item[0], isset($item[1]) ? $item[1] : null, isset($item[2]) ? $item[2] : null);
			}else{
				$result[] = array($item, null, null);
			}
		}
		return $result;
	}

	protected function addError($field, $rule, $message = null){
		if(empty($message)){
			$name    = is_array($rule) ? (isset($rule[0]) && is_string($rule[0]) ? $rule[0] : 'rule') : (string)$rule;
			$message = $field.' 未通过 '.$name.' 校验';
		}
		$this->errors[$field] = $message;
		if(empty($this->error)){$this->error = $message;}
	}

	/* ---------------- 基础规则 ---------------- */

	public function checkRequire($data, $param = null){return !($data === '' || is_null($data));}

	public function checkNullable($data, $param = null){return true;}

	public function checkString($data, $rule){
		if(!is_string($data)){return false;}
		return (bool)preg_match('/^.{'.$rule.'}$/Uis', trim($data));
	}

	public function checkIsInt($data, $param = null){return (bool)preg_match('/^\-?[0-9]+$/', (string)$data);}

	public function checkInt($data, $rule){return (bool)preg_match('/^\-?[0-9]{'.$rule.'}$/', (string)$data);}

	public function checkBetweend($data, $rule){
		if(!$this->checkIsInt($data)){return false;}
		$range = explode(',', $rule);
		if(count($range) < 2){return false;}
		return $data >= $range[0] && $data <= $range[1];
	}

	public function checkBetween($data, $rule){
		$range = explode(',', $rule);
		if(count($range) < 2){return false;}
		return $data >= $range[0] && $data <= $range[1];
	}

	public function checkIsFloat($data, $param = null){return (bool)preg_match('/^\-?(\d+)\.(\d+)$/', (string)$data);}

	public function checkBetweenf($data, $rule){
		if(!$this->checkIsFloat($data)){return false;}
		$range = explode(',', $rule);
		if(count($range) < 2){return false;}
		return $data >= $range[0] && $data <= $range[1];
	}

	public function checkFloatLenght($data, $rule){
		if(!$this->checkIsFloat($data)){return false;}
		return (bool)preg_match('/^\-?(\d+)\.(\d{'.$rule.'})$/', (string)$data);
	}

	public function checkGt($data, $rule){return $data > $rule;}
	public function checkGtAndSame($data, $rule){return $data >= $rule;}
	public function checkLt($data, $rule){return $data < $rule;}
	public function checkLtAndSame($data, $rule){return $data <= $rule;}
	public function checkSame($data, $rule){return $data == $rule;}
	public function checkNotSame($data, $rule){return $data != $rule;}
	public function checkEq($data, $rule){return $data == $rule;}
	public function checkNotEq($data, $rule){return $data != $rule;}

	public function checkEmail($data, $rule = null){return (bool)filter_var($data, FILTER_VALIDATE_EMAIL);}

	public function checkMobile($data, $rule = null){return (bool)preg_match('/^1[3-9]\d{9}$/', (string)$data);}

	public function checkPhone($data, $rule = null){
		if($this->checkMobile($data)){return true;}
		return (bool)preg_match('/^(\d{3,4}-?)?\d{7,8}(-\d{1,6})?$/', (string)$data);
	}

	public function checkUrl($data, $rule = null){return (bool)filter_var($data, FILTER_VALIDATE_URL);}

	public function checkIp($data, $rule = null){return (bool)filter_var($data, FILTER_VALIDATE_IP);}

	public function checkDate($data, $rule = null){return strtotime((string)$data) !== false;}

	public function checkZipcode($data, $rule = null){return (bool)preg_match('/^[0-9]{6}$/', (string)$data);}

	public function checkReg($data, $rule){return (bool)preg_match('/^'.$rule.'$/', (string)$data);}

	public function checkIn($data, $rule){return in_array((string)$data, explode(',', $rule), true);}

	public function checkNotIn($data, $rule){return !in_array((string)$data, explode(',', $rule), true);}

	public function checkLength($data, $rule){
		$len = function_exists('mb_strlen') ? mb_strlen((string)$data, 'utf-8') : strlen((string)$data);
		$range = explode(',', $rule);
		if(count($range) === 1){return $len == (int)$range[0];}
		return $len >= (int)$range[0] && $len <= (int)$range[1];
	}

	public function checkMax($data, $rule){
		if(is_numeric($data)){return $data <= $rule;}
		$len = function_exists('mb_strlen') ? mb_strlen((string)$data, 'utf-8') : strlen((string)$data);
		return $len <= (int)$rule;
	}

	public function checkMin($data, $rule){
		if(is_numeric($data)){return $data >= $rule;}
		$len = function_exists('mb_strlen') ? mb_strlen((string)$data, 'utf-8') : strlen((string)$data);
		return $len >= (int)$rule;
	}

	public function checkArray($data, $rule = null){return is_array($data);}

	public function checkJson($data, $rule = null){
		if(!is_string($data)){return false;}
		json_decode($data);
		return json_last_error() === JSON_ERROR_NONE;
	}
}