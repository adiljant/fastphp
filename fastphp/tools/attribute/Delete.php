<?php
/**
 * 只允许 DELETE：#[Delete]
 */
namespace fast\tools\attribute;

#[\Attribute(\Attribute::TARGET_METHOD)]
class Delete extends Method {
	public function __construct(){parent::__construct('DELETE');}
}
