<?php
/**
 * 只允许 PUT：#[Put]
 */
namespace fast\tools\attribute;

#[\Attribute(\Attribute::TARGET_METHOD)]
class Put extends Method {
	public function __construct(){parent::__construct('PUT');}
}
