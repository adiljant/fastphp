<?php
/**
 * 只允许 HEAD：#[Head]
 */
namespace fast\tools\attribute;

#[\Attribute(\Attribute::TARGET_METHOD)]
class Head extends Method {
	public function __construct(){parent::__construct('HEAD');}
}
