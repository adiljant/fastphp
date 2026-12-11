<?php
/**
 * 验证器（命名空间类写法，与模型 app/models/user.php 的 class user 同名共存）
 * 文件：app/validators/user.php
 * 类名：app\validators\User
 * 用法：$v = $this->validate('user');
 */
namespace app\validators;

class User extends \FastPHP\tools\Validate{

	protected $rule = array(
		'nickname' => 'require|length:2,20',
		'email'    => 'email',
	);

	protected $message = array(
		'nickname' => '昵称 2 ~ 20 字',
		'email'    => '邮箱格式不正确',
	);

	protected $scene = array(
		'edit' => array('nickname'),
	);
}