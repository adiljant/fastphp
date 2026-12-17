<?php
namespace app\controller;

use fast\tools\attribute\Post;

/*
 * FastPHP 2.x 示例控制器
 * 控制器统一继承 Controller，类名与文件名一致、不带 Controller 后缀
 *
 * 访问：
 *   /index.php/demo         页面
 *   /index.php/demo/api     接口（返回 JSON）
 *   /index.php/demo/check   验证器 + 请求对象
 */
class Demo extends Base{

	// __init 会在控制器实例化后、动作方法之前自动执行
	public function __init(){
		parent::__init();
		// 这里放公共初始化逻辑（登录校验、公共变量等）
	}

	public function index(){
		// 模板变量：模板里用 $this->title 取值
		$this->assign('title', 'FastPHP '.FP_VERSION);
		$this->assign(array(
			'version'    => FP_VERSION,
			'baseClass'  => get_parent_class($this),
			'controller' => get_class($this),
			'modelInfo'  => model('demo')->summary(),
		));
		// 不需要手动 display()：FP_AUTO_DISPLAY 开启时框架会自动渲染 views/demo/index.php
	}

	public function api(){
		// 1.x 已有能力：直接输出 JSON 并终止（{"status":"ok","data":{...}}）
		// 若在 api 入口（FP_API = true）或 ajax / Accept: application/json 请求下，
		// 用下面的 success() 也会自动走 JSON 分支，返回 {"code":0,"msg":"ok","data":{...}}
		$this->json(array(
			'version'    => FP_VERSION,
			'controller' => get_class($this),
			'base'       => get_parent_class($this),
			'method'     => $this->request()->method(),
		));
	}

	public function check(){
		$data = array('title' => 'a', 'mobile' => '1380013800');
		$v    = $this->validate(array(
			'title'  => 'require|length:2,50',
			'mobile' => 'require|mobile',
		));
		$pass = $v->check($data);
		$this->success('校验完成', array(
			'pass'   => $pass,
			'errors' => $v->getErrors(),
		));
	}

	// 方法级请求类型：PHP 8 下 #[Post] 生效，非 POST 返回 405；PHP 7 视为注释、不限制
	#[Post]
	public function attr(){
		$this->json(array('ok' => true, 'method' => $this->request()->method()));
	}
}