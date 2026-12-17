<?php
/**
 * 请求方法属性：#[Method('GET', 'POST')]
 * 只能标在控制器方法上；不匹配时由框架返回 405。
 */
namespace fast\tools\attribute;

#[\Attribute(\Attribute::TARGET_METHOD)]
class Method {

	/** @var array 允许的请求方法（大写） */
	public $methods = array();

	public function __construct(...$methods){
		foreach($methods as $method){
			foreach((array)$method as $m){
				$m = strtoupper(trim((string)$m));
				if($m !== '' && !in_array($m, $this->methods, true)){$this->methods[] = $m;}
			}
		}
	}
}
