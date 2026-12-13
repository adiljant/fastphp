<?php
/**
 * 验证器（命名空间类写法）
 * 文件：app/validators/comment.php
 * 类名：app\validators\Comment
 * 用法：$this->validate($data, 'Comment');        // 全部规则
 *       $this->validate($data, 'Comment.edit');  // edit 场景
 *
 * 与模型 app/models/comment.php 的 class comment 同名，靠命名空间隔离。
 */
namespace app\validate;

use fast\Validate;

class Comment extends Validate{

	protected $rule = array(
		'article_id' => 'require|integer|gt:0',
		'user_id'    => 'require|integer|gt:0',
		'content'    => 'require|min:2|max:500',
	);

	protected $message = array(
		'article_id' => '文章 ID 不正确',
		'content'    => '评论内容 2 ~ 500 字',
	);

	protected $scene = array(
		'edit' => array('content'),
	);
}