<?php
/**
 * 基础控制器
 * ------------------------------------------------------------------
 * 命名空间 fast，应用控制器推荐：
 *     namespace app\controller;
 *     use fast\Controller;
 *     class Base extends Controller {}
 *
 * 旧写法 class Index extends Controller 仍然可用（全局 Controller 是别名）。
 *
 * 2.1 起方法按职责拆成四个 trait（fast\tools\traits\{Render,Respond,Cache,Guard}），
 * 本类只保留状态、初始化、视图定位与魔术方法。
 */
namespace fast;

#[\AllowDynamicProperties]
class Controller{
	use \fast\tools\traits\Render;
	use \fast\tools\traits\Respond;
	use \fast\tools\traits\Cache;
	use \fast\tools\traits\Guard;

	
	// url 解析后获得的数据
	public    $gets;
	// 核心数据表名
	public    $tableName  = null;
	// 数据表主键
	public    $tableKey   = null;
	// 数据表操作对象
	public    $db;
	// 数据排序规则
	public    $order      = null;
	// 是否过滤 $_POST 数据内的 < > , 可防止跨站攻击
	public    $postFilter = true;
	// 网页信息 array(页面标题, 页面关键字, 页面描述)
	public    $pageInfo   = array('', '', '');
	// 缓存对象
	protected $cacher     = null;
	// 缓存名称
	protected $cacheName;
	// 模板目录
	public    $templateDir = null;
	// 分页对象
	public    $pager       = null;
	// 是否运行追踪（默认关闭：trace 面板会输出本次请求全部 SQL 与 include 文件的绝对路径，
	// 需要时在入口 define('FP_TRACE', true) 或控制器里 $this->trace = true 打开）
	public    $trace      = false;
	// 权限对象
	protected $access     = null;
	// 自动鉴权规则：null 关闭；'*' 只需登录；array('方法名' => 权限) 按方法匹配
	protected $authRules  = null;
	// 默认布局：app/views/layouts/<name>.php；null 表示不使用布局
	public    $layout     = null;
	// 视图对象（布局、区块、片段）
	protected $view       = null;
	
	// 构造函数
	public function __construct(){}
	
	// 初始化函数
	public function __init(){
		$this->templateDir = FP_PATH.'/'.FP_VIEW.'/';
		if($this->tableName != null){$this->db = db($this->tableName);}
		// 过滤 $_POST（默认关闭破坏性替换，改由输出转义；可用 FP_POST_FILTER 打开旧行为）
		if(!empty($_POST)){
			if(!defined('FP_POST')){define('FP_POST', true);}
			if($this->postFilter && defined('FP_POST_FILTER') && FP_POST_FILTER){
				$_POST = str_replace(array('<','>', '"', "'"), array('&lt;','&gt;', '&quot;', ''), $_POST);
			}
		}else{
			if(!defined('FP_POST')){define('FP_POST', false);}
		}
		// 过滤 $_GET
		if(!empty($_GET) && defined('FP_POST_FILTER') && FP_POST_FILTER){
			$_GET = str_replace(array('<','>', '"', "'"), array('&lt;','&gt;', '&quot;',''), $_GET);
		}
		if(!empty($this->gets) && defined('FP_POST_FILTER') && FP_POST_FILTER){
			$this->gets = str_replace(array('<','>', '"', "'"), array('&lt;','&gt;', '&quot;',''), $this->gets);
		}
		// 2.0：控制器声明了 $authRules 就自动鉴权
		$this->initAuth();
	}
	
	public function index(){}
	
	/**
	 * 视图对象（纯原生 PHP：布局、区块、片段）
	 * 内部使用，业务侧请直接用 $this->layout() / $this->section() 等魔术方法
	 */
	protected function getView(){
		if(is_null($this->view)){
			if(is_null($this->templateDir)){$this->templateDir = FP_PATH.'/'.FP_VIEW.'/';}
			$type = defined('FP_VIEW_TYPE') ? FP_VIEW_TYPE : 'dir';
			$this->view = new \fast\tools\View($this->templateDir, $type, $this);
		}
		return $this->view;
	}

	/**
	 * 布局从哪来：控制器 $layout > 入口（分组）app/config.php > 框架 fastphp/config.php
	 *   $layout = null        跟随配置
	 *   $layout = false / ''  显式关闭，即使配置里开了布局
	 *   $layout = 'main'      指定布局
	 */
	protected function resolveLayout(){
		$layout = $this->layout;
		if(is_null($layout)){$layout = sc('view', 'layout');}
		if($layout === false || $layout === '' || is_null($layout)){return null;}
		return $layout;
	}

	/**
	 * 模板方法转发：
	 *   $this->layout('main')        声明布局
	 *   $this->start('title')        开始捕获区块
	 *   $this->stop()                结束捕获
	 *   $this->section('title','x')  输出区块（可给默认值）
	 *   $this->hasSection('title')   区块是否已定义
	 *   $this->part('partials/nav')  引入片段
	 * 用 __call 转发而不是写死成方法，业务控制器里同名方法不会被覆盖。
	 */
	public function __call($method, $args){
		static $map = array(
			'layout'     => 'setLayout',
			'start'      => 'start',
			'stop'       => 'stop',
			'section'    => 'section',
			'block'      => 'section',
			'hasSection' => 'hasSection',
			'part'       => 'part',
		);
		if(isset($map[$method])){
			$view = $this->getView();
			// 无参调用 $this->layout() 查询当前布局（渲染过程中以视图上已生效的为准），避免 setLayout() 缺参报 ArgumentCountError
			if($method === 'layout' && empty($args)){
				$current = $view->getLayout();
				return is_null($current) ? $this->resolveLayout() : $current;
			}
			// 控制器或模板里显式声明过布局，就记到属性上，优先级高于配置文件
			if($method === 'layout' && !empty($args)){$this->layout = $args[0];}
			return call_user_func_array(array($view, $map[$method]), $args);
		}
		throw new \BadMethodCallException('未定义的方法：'.get_class($this).'::'.$method.'()');
	}

	// 视图展示（布局与区块在此生效）
	protected function setLang($langType){
		// 语言偏好需要跨会话保留，显式给一年有效期（set_cookie 默认读配置 expire，可能是会话级）
		set_cookie('fastphp_lang', $langType, 31536000);
	}
	
	// 输出 json 形式的信息并终止程序运行
}
