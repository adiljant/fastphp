<?php
/**
 * 请求与守卫：validate / request / 鉴权 / 类型转换
 * FastPHP 2.x · fast\Controller 的组成 trait
 *
 * 由 fast\Controller 通过 use 组合，不要在项目里直接 use 本 trait。
 */
namespace fast\tools\traits;

trait Guard {

	/**
	 * 权限对象（单例）
	 */
	public function access(){
		if(is_null($this->access)){$this->access = \fast\tools\Access::instance();}
		return $this->access;
	}

	/**
	 * 权限检查快捷方式，失败直接终止
	 * checkAuth('post.add')  checkAuth(array('post.add', 'post.edit'))
	 */
	public function checkAuth($rule, $message = null){
		return $this->access()->check($rule, $message);
	}

	/**
	 * 自动鉴权
	 * $authRules = '*'                         所有方法都需登录
	 * $authRules = array('*' => 'post.add')    所有方法都要 post.add
	 * $authRules = array('edit' => 'post.edit') 只对 edit 方法校验，其余放行
	 * $authRules = array('index' => false)      指定方法跳过
	 */
	protected function initAuth(){
		if(is_null($this->authRules)){return null;}
		$method = defined('FP_M') ? FP_M : 'index';
		$rule   = null;
		if(is_array($this->authRules)){
			$lowerMethod = strtolower($method);
			$lowerRules  = array();
			foreach($this->authRules as $rk => $rv){
				$lowerRules[is_string($rk) ? strtolower($rk) : $rk] = $rv;
			}
			if(array_key_exists($lowerMethod, $lowerRules)){
				$rule = $lowerRules[$lowerMethod];
			}elseif(array_key_exists('*', $lowerRules)){
				$rule = $lowerRules['*'];
			}elseif(isset($lowerRules[0])){
				$rule = $this->authRules;
			}
		}else{
			$rule = $this->authRules;
		}
		if(is_null($rule) || $rule === false || $rule === ''){return null;}
		return $this->access()->check($rule);
	}
	
	// 默认 index

	/**
	 * 当前请求对象
	 */
	public function request(){
		return \fast\tools\Request::instance();
	}

	/**
	 * 验证（对齐 ThinkPHP）
	 * $this->validate($data, 'User.add')   验证器 + 场景，失败抛 ValidateException
	 * $this->validate($data, 'User')       验证器全部规则
	 * $this->validate(array('name' => 'require|max:25'))  快速规则，返回验证器实例
	 */
	public function validate($data = array(), $validator = '', array $message = array(), $batch = false){
		// 旧式：只给规则数组，返回验证器，由调用方自己 check()
		if($validator === '' || is_array($validator)){
			$messages = is_array($validator) ? $validator : $message;
			return new \fast\tools\Validate($data, $messages);
		}
		$spec = (string)$validator;
		$v    = resolve_validator_full($spec);
		if(is_null($v)){
			throw new \FastException('验证器不存在：'.$spec.'（请创建 '.FP_PATH.'/'.FP_VALIDATOR.'/'.strtolower($spec).'.php）');
		}
		if(!empty($message)){$v->message(array_merge($v->getMessages(), $message));}
		$v->batch($batch);
		if(!$v->check($data)){
			throw new \fast\tools\ValidateException($v->getError(), $v->getErrors(), $data);
		}
		return $v;
	}

	public function isPost(){return $this->request()->isPost();}

	public function isGet(){return $this->request()->isGet();}

	public function isAjax(){return $this->request()->isAjax();}
	
	// 初始化 gets 数据
	// 如果某个指定的数据为空则进行定义及赋值

	protected function initVal($key, $val = ''){
		if(empty($this->gets[$key])){$this->gets[$key] = $val;}
	}
	
	// 将 gets 指定数据整数化
	// $val 是「为空时采用的默认值」，原先签名里有这个参数但从未使用（永远写 0）

	protected function intVal($key, $val = 0){
		if(!isset($this->gets[$key]) || $this->gets[$key] === '' || $this->gets[$key] === null){
			$this->gets[$key] = (int)$val;
		}else{
			$this->gets[$key] = intval($this->gets[$key]);
		}
	}
}
