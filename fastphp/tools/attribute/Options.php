<?php
/**
 * 只允许 OPTIONS：#[Options]
 */
namespace fast\tools\attribute;

#[\Attribute(\Attribute::TARGET_METHOD)]
class Options extends Method {
	public function __construct(){parent::__construct('OPTIONS');}
}
