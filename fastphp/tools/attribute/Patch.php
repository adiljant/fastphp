<?php
/**
 * 只允许 PATCH：#[Patch]
 */
namespace fast\tools\attribute;

#[\Attribute(\Attribute::TARGET_METHOD)]
class Patch extends Method {
	public function __construct(){parent::__construct('PATCH');}
}
