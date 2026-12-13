<?php
namespace app\controller;
/**
 * 权限控制验证控制器（临时，仅用于 2.0 端到端测试）
 */
class Acl extends Base {

	// 自动鉴权：login / logout / form 放行，其余需要登录，admin 需要 admin.enter
	protected $authRules = array(
		'login'  => false,
		'logout' => false,
		'form'   => false,
		'*'      => '*',
		'admin'  => 'admin.enter',
	);

	public function index(){
		$a = $this->access();
		$this->json(array('uid' => $a->uid(), 'group' => $a->group(), 'login' => $a->isLogin()));
	}

	public function login(){
		$group = isset($this->gets[0]) ? $this->gets[0] : 'user';
		$this->access()->login(array('uid' => $group === 'admin' ? 1 : 2, 'name' => 'tester', 'group' => $group));
		$this->json(array('group' => $group, 'token' => $this->access()->token('demo')));
	}

	public function logout(){
		$this->access()->logout();
		$this->json('bye');
	}

	public function whoami(){
		$a = $this->access();
		$this->json(array(
			'uid'    => $a->uid(),
			'group'  => $a->group(),
			'rights' => $a->rights(),
		));
	}

	public function admin(){
		$this->json('admin-ok');
	}

	public function form(){
		$this->access()->checkToken('demo');
		$this->json(array('posted' => true, 'title' => $this->request()->post('title')));
	}

	public function can(){
		$rule = isset($this->gets[0]) ? $this->gets[0] : 'post.add';
		$this->json(array('rule' => $rule, 'can' => $this->access()->can($rule)));
	}
}