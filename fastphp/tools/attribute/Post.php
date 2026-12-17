<?php
/**
 * 只允许 POST：#[Post]
 */
namespace fast\tools\attribute;

#[\Attribute(\Attribute::TARGET_METHOD)]
class Post extends Method {
	public function __construct(){parent::__construct('POST');}
}
