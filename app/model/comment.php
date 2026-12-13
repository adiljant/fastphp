<?php
namespace app\model;

use fast\Model;
/**
 * 测试模型：评论
 */
class Comment extends Model {

	protected $table = 'comment';
	protected $pk    = 'id';

	public function article(){
		return $this->belongsTo('article', 'article_id', 'id');
	}
}