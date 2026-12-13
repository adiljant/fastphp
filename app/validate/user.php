<?php
/**
 * 用户验证器（ThinkPHP 风格）
 * 文件：app/validators/user.php
 * 类名：app\validators\User
 * 用法：$this->validate($data, 'User.edit');
 */
namespace app\validate;

use fast\Validate;

class User extends Validate{

	// 验证规则
	protected $rule = array(
		'nickname'  => 'require|length:2,20',
		'email'     => 'email',
		'mobile'    => 'mobile',
		'__token__' => 'token',
	);

	// 错误信息（字段.规则 优先级最高）
	protected $message = array(
		'nickname.require' => '昵称不能为空',
		'nickname.length'  => '昵称长度必须是 2 ~ 20 个字符',
		'email.email'      => '邮箱格式不正确',
		'mobile.mobile'    => '手机号格式不正确',
	);

	// 字段描述，用于 :field 占位
	protected $field = array(
		'nickname' => '昵称',
		'email'    => '邮箱',
		'mobile'   => '手机号',
	);

	// 验证场景
	protected $scene = array(
		'add'  => array('nickname', 'email', 'mobile'),
		'edit' => array('nickname'),
		'api'  => array('nickname' => 'require|max:4'),
	);
}
