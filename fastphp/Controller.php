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
 */
namespace fast;

#[\AllowDynamicProperties]
class Controller{
	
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
	// 是否运行追踪
	public    $trace      = true;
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
	
	/**
	 * 权限对象（单例）
	 */
	public function access(){
		if(is_null($this->access)){$this->access = \fast\tools\Access::instance();}
		return $this->access;
	}
	
	/**
	 * 权限检查快捷方式，失败直接终止
	 * checkAuth('post.add')  checkAuth(array('post.add', 'post.edit'))
	 */
	public function checkAuth($rule, $message = null){
		return $this->access()->check($rule, $message);
	}
	
	/**
	 * 自动鉴权
	 * $authRules = '*'                         所有方法都需登录
	 * $authRules = array('*' => 'post.add')    所有方法都要 post.add
	 * $authRules = array('edit' => 'post.edit') 只对 edit 方法校验，其余放行
	 * $authRules = array('index' => false)      指定方法跳过
	 */
	protected function initAuth(){
		if(is_null($this->authRules)){return null;}
		$method = defined('FP_M') ? FP_M : 'index';
		$rule   = null;
		if(is_array($this->authRules)){
			if(array_key_exists($method, $this->authRules)){
				$rule = $this->authRules[$method];
			}elseif(array_key_exists('*', $this->authRules)){
				$rule = $this->authRules['*'];
			}elseif(isset($this->authRules[0])){
				$rule = $this->authRules;
			}
		}else{
			$rule = $this->authRules;
		}
		if(is_null($rule) || $rule === false || $rule === ''){return null;}
		return $this->access()->check($rule);
	}
	
	// 默认 index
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
			// 控制器或模板里显式声明过布局，就记到属性上，优先级高于配置文件
			if($method === 'layout' && !empty($args)){$this->layout = $args[0];}
			return call_user_func_array(array($view, $map[$method]), $args);
		}
		throw new \BadMethodCallException('未定义的方法：'.get_class($this).'::'.$method.'()');
	}

	// 视图展示（布局与区块在此生效）
	public function display($tplName = null){
		if(is_null($tplName)){
			$tplName = (defined('FP_VIEW_TYPE') && FP_VIEW_TYPE == 'file')
				? FP_C.'_'.FP_M
				: FP_C.'/'.FP_M;
		}
		$view = $this->getView();
		$view->setLayout($this->resolveLayout());
		$html = $view->render($tplName);
		if($html !== false){echo $html;}
		return $this;
	}
	
	// 语言包设置
	protected function setLang($langType){
		set_cookie('fastphp_lang', $langType);
	}
	
	// 输出 json 形式的信息并终止程序运行
	protected function json($data = null, $type = 'ok', $code = 200){
		if(!headers_sent()){
			http_response_code($code);
			header('Content-Type: application/json; charset=utf-8');
		}
		halt(json_encode(array('status' => $type, 'data' => $data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	}
	
	// 获取数据列表 
	protected function dataList($everyPagerNum = 20, $fields = '*'){
		if($this->order == null){$this->order = $this->tableKey.' desc';}
		$arr = $this->db->page($everyPagerNum)->order($this->order)->select($fields);
		$this->pager = $arr[1];
		return $arr[0];
	}
	
	// 利用 id 获取一条数据
	protected function getDataById(){
		if(empty($this->gets[0])){return null;}
		return $this->db->where($this->tableKey .' = ?', array(intval($this->gets[0])))->find();
	}
	
	// 获取一条数据并以默认值形式复制给对应表单元素 
	protected function getDefaultVal($exception = array()){
		if(empty($this->gets[0])){return null;}
		$data = $this->db->where($this->tableKey .' = ?', array(intval($this->gets[0])))->find();
		if(empty($data)){return null;}
		$jsonPreData = array();
		if(!empty($exception) && !is_array($exception)){$exception = explode(',', $exception);}
		foreach($data as $k => $v){
			if(!in_array($k, $exception)){
				$jsonPreData[$k] = $v;
			}
		}
		$flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		echo '<script>$(function(){';
		echo 'var dataobject = '.json_encode($jsonPreData, $flags).';';
		foreach($data as $k => $v){
			if(in_array($k, $exception)){continue;}
			// 只允许合法字段名进入选择器，防止字段名闭合出脚本
			if(!preg_match('/^[A-Za-z0-9_\-]+$/', $k)){continue;}
			echo '$("input[name=\"'.$k.'\"]").val(dataobject['.json_encode($k).']);';
		}
		echo '});</script>';
		return $data;
	}
	
	// 跳转到应用首页
	public function skipToIndex(){header('location:'.FP_SROOT); exit;}
	
	// 获取缓存对象
	protected function getCacher(){
		if(!empty($this->cacher)){return null;}
		$config         = sc('cache');
		if(empty($config)){throw new FastException('缓存设置错误');}
		if(!in_array($config['type'], sc('allowCacheType'))){throw new FastException('缓存类型错误');}
		$type           = strtolower($config['type']);
		$className      = 'fast\\tools\\caches\\'.ucfirst($type).'Cacher';
		$this->cacher   = $className::getInstance($config);
	}
	
	// 进行缓存工作
	protected function cache($name, $id = null, $queryMethod = null, $timer = 3600, $isSuper = true){
		if(empty($queryMethod)){throw new FastException('cache() 缺少用于取数的方法名');}
		if(FP_CLOSE_CACHE){
			$queryRes    = $this->$queryMethod();
			$this->$name = $queryRes;
			return false;
		}
		$this->getCacher();
		$this->cacheName = cache_name($name, $id, $isSuper);
		$cachedRes = $this->cacher->get($this->cacheName);
		if($cachedRes){$this->$name = $cachedRes; return true;}
		$queryRes = $this->$queryMethod();
		$this->cacher->set($this->cacheName, $queryRes, $timer);
		$this->$name = $queryRes;
	}
	
	// 清除全部缓存
	public function clearCache(){
		$this->getCacher();
		$this->cacher->clearCache();
	}
	
	// 清除指定缓存
	public function removeCache($name, $id = null, $isSuper = true){
		$this->getCacher();
		$name = cache_name($name, $id, $isSuper);
		$this->cacher->removeCache($name);
	}
	
	/* ================= 2.0 新增：模板变量 / 渲染 / 跳转 / 快捷返回 ================= */
	
	/**
	 * 模板变量赋值
	 * assign('name', $value)  或  assign(array('a' => 1, 'b' => 2))
	 * 变量以属性形式存在，模板里用 $this->name 取（与 1.x 的用法一致）
	 */
	public function assign($name, $value = null){
		if(is_array($name)){
			foreach($name as $k => $v){$this->$k = $v;}
		}else{
			$this->$name = $value;
		}
		return $this;
	}
	
	/**
	 * 渲染模板并返回字符串（不直接输出）
	 */
	public function fetch($tplName = null, $withLayout = true){
		if(is_null($tplName)){
			$tplName = (defined('FP_VIEW_TYPE') && FP_VIEW_TYPE == 'file')
				? FP_C.'_'.FP_M
				: FP_C.'/'.FP_M;
		}
		$view = $this->getView();
		ob_start();
		if($withLayout){
			$view->setLayout($this->resolveLayout());
			$html = $view->render($tplName);
		}else{
			$saved = $view->getLayout();
			$view->setLayout(null);
			$html = $view->render($tplName);
			$view->setLayout($saved);
		}
		if($html !== false){echo $html;}
		return ob_get_clean();
	}
	
	/**
	 * 跳转
	 */
	public function redirect($url, $code = 302){
		if(!headers_sent()){
			http_response_code($code);
			header('Location: '.$url);
		}
		exit;
	}
	
	/**
	 * 成功返回：接口（FP_AUTO_DISPLAY = false / ajax / json）返回 JSON，页面返回提示页
	 */
	public function success($msg = '操作成功', $data = null, $url = null){
		return $this->renderResult(0, $msg, $data, $url, 200);
	}
	
	/**
	 * 失败返回
	 */
	public function error($msg = '操作失败', $url = null, $code = 500, $data = null){
		return $this->renderResult(1, $msg, $data, $url, $code);
	}
	
	// 统一结果输出
	protected function renderResult($status, $msg, $data, $url, $code){
		if(!headers_sent()){http_response_code($status === 0 ? 200 : (int)$code);}
		$payload = array('code' => $status, 'msg' => $msg, 'data' => $data);
		if(!is_null($url)){$payload['url'] = $url;}
		if($this->wantsJson()){
			if(!headers_sent()){header('Content-Type: application/json; charset=utf-8');}
			halt(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
		}
		$msgHtml = htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
		$urlHtml = is_null($url) ? '' : htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
		echo '<!DOCTYPE html><html><head><meta charset="utf-8">';
		if($urlHtml !== ''){echo '<meta http-equiv="refresh" content="2;url='.$urlHtml.'">';}
		echo '<title>'.$msgHtml.'</title></head>';
		echo '<body style="font-family:sans-serif;text-align:center;padding:80px 20px;color:#333;">';
		echo '<h2>'.$msgHtml.'</h2>';
		if($urlHtml !== ''){echo '<p><a href="'.$urlHtml.'">如果没有自动跳转，请点击这里</a></p>';}
		echo '</body></html>';
		exit;
	}
	
	// 当前请求是否期望 JSON
	protected function wantsJson(){
		if(defined('FP_AUTO_DISPLAY') && !FP_AUTO_DISPLAY){return true;}
		if(!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'){return true;}
		if(isset($_SERVER['HTTP_ACCEPT']) && stripos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false){return true;}
		if(isset($_SERVER['CONTENT_TYPE']) && stripos($_SERVER['CONTENT_TYPE'], 'application/json') !== false){return true;}
		return false;
	}
	
	/**
	 * 当前请求对象
	 */
	public function request(){
		return \fast\tools\Request::instance();
	}
	
	/**
	 * 验证（对齐 ThinkPHP）
	 * $this->validate($data, 'User.add')   验证器 + 场景，失败抛 ValidateException
	 * $this->validate($data, 'User')       验证器全部规则
	 * $this->validate(array('name' => 'require|max:25'))  快速规则，返回验证器实例
	 */
	public function validate($data = array(), $validator = '', array $message = array(), $batch = false){
		// 旧式：只给规则数组，返回验证器，由调用方自己 check()
		if($validator === '' || is_array($validator)){
			$messages = is_array($validator) ? $validator : $message;
			return new \fast\tools\Validate($data, $messages);
		}
		$spec = (string)$validator;
		$v    = resolve_validator_full($spec);
		if(is_null($v)){
			throw new FastException('验证器不存在：'.$spec.'（请创建 '.FP_PATH.'/'.FP_VALIDATOR.'/'.strtolower($spec).'.php）');
		}
		if(!empty($message)){$v->message(array_merge($v->getMessages(), $message));}
		$v->batch($batch);
		if(!$v->check($data)){
			throw new \fast\tools\ValidateException($v->getError(), $v->getErrors(), $data);
		}
		return $v;
	}
	
	public function isPost(){return $this->request()->isPost();}
	public function isGet(){return $this->request()->isGet();}
	public function isAjax(){return $this->request()->isAjax();}
	
	// 初始化 gets 数据
	// 如果某个指定的数据为空则进行定义及赋值
	protected function initVal($key, $val = ''){
		if(empty($this->gets[$key])){$this->gets[$key] = $val;}
	}
	
	// 将 gets 指定数据整数化
	protected function intVal($key, $val = 0){
		if(empty($this->gets[$key])){
			$this->gets[$key] = 0;
		}else{
			$this->gets[$key] = intval($this->gets[$key]);
		}
	}
}
