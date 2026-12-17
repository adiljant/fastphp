<?php
/**
 * 只允许 GET：#[Get]
 */
namespace fast\tools\attribute;

#[\Attribute(\Attribute::TARGET_METHOD)]
class Get extends Method {
	public function __construct(){parent::__construct('GET');}
}
