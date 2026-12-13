<?php
namespace app\model;

use fast\Model;
/**
 * 测试模型：标签
 */
class Tag extends Model {

	protected $table = 'tag';
	protected $pk    = 'id';

	public function articles(){
		return $this->belongsToMany('article', 'article_tag', 'tag_id', 'article_id');
	}
}