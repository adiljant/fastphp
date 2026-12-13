<?php
/**
 * 验证器（2.0 推荐写法：命名空间类，类名与文件名一致、都不带 Validate 后缀）
 * 文件：app/validators/article.php
 * 类名：app\validators\Article
 * 用法：$this->validate($data, 'Article.edit');   // edit 场景，失败抛 ValidateException
 *       $this->validate($data, 'Article');        // 全部规则
 *
 * 为什么要 namespace：模型 app/models/article.php 里已经有一个（不区分大小写的）Article，
 * 两个同名类靠命名空间隔离，互不影响。这也是 ThinkPHP 的写法（app\validate\User）。
 */
namespace app\validate;

use fast\Validate;

class Article extends Validate{

	protected $rule = array(
		'title'   => 'require|max:100',
		'content' => 'require|min:5',
		'status'  => 'in:0,1',
		'cate_id' => 'integer|gt:0',
	);

	protected $message = array(
		'title'   => '标题不能为空，且不超过 100 字',
		'content' => '正文不能为空，且不少于 5 个字',
	);

	// 编辑时不用重新选栏目
	protected $scene = array(
		'edit' => array('title', 'content', 'status'),
	);
}