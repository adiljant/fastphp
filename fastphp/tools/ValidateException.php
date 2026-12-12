<?php
/**
 * 验证失败异常（对齐 ThinkPHP 的 ValidateException）
 * FastPHP 2.0
 */
namespace FastPHP\tools;

class ValidateException extends \FastException {

	protected $errors = array();
	protected $data   = null;

	public function __construct($message, array $errors = array(), $data = null){
		parent::__construct($message);
		$this->errors = $errors;
		$this->data   = $data;
	}

	/** 第一条错误信息 */
	public function getError(){return $this->getMessage();}

	/** 全部错误： array('字段' => '提示') */
	public function getErrors(){return $this->errors;}

	/** 本次被验证的数据 */
	public function getData(){return $this->data;}
}
