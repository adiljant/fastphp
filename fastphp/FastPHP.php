<?php
/**
 * @link      https://fastphp.hawaskar.com
 * @copyright Copyright (c) 2010-2020 FastPHP.com
 * @license   https://fastphp.hawaskar.com/license
 * @package   FastPHP
 * @author    haijun liu mail:5213606@qq.com
 * @version   2.7.2
 */

// 内存及运行时间起始记录
define('FP_START_MEMORY'    ,  memory_get_usage());
define('FP_START_TIME'      ,  microtime(true));
// 站点首页配置
define('FP_INDEX_FILE_NAME' , 'index.php');
// 页面后缀
if(!defined('FP_SUFFIX')){define('FP_SUFFIX' , false);}
// 框架版本
define('FP_VERSION'         ,  '2.7.2');
// 系统分隔符
define('FP_DS'              ,  DIRECTORY_SEPARATOR);
// 框架核心目录所在位置
define('FP_IN'              ,  dirname(__FILE__).FP_DS);
// 站点根目录 = 框架目录的上级，与入口放在哪个子目录无关。
// 全局配置、日志、session、上传目录都以它为基准，多入口（public/admin、public/api）共用同一份站点级配置。
if(!defined('FP_ROOT')){
	define('FP_ROOT', dirname(FP_IN));
}
// 公共应用目录（common）：多个应用共用的控制器基类、模型、验证器、中间件、函数、语言包、配置
// 它放在 Web 根之外，任何 URL 都访问不到；路由层再把 common 列为保留名，访问 /common/... 直接 404
if(!defined('FP_COMMON')){
	define('FP_COMMON', FP_ROOT.FP_DS.'common');
}
// 视图文件路径形式
// file : 文件形式     例 : 视图文件夹/控制器.方法.php
// dir  : 文件夹形式 例 : 视图文件夹/控制器/方法.php
if(!defined('FP_VIEW_TYPE')) {define('FP_VIEW_TYPE' , 'file');}
// 运行环境：development / production，由入口文件定义；未定义按 production 处理
if(!defined('FP_ENV'))       {define('FP_ENV'      , 'production');}
// 是否打开调试模式（未显式定义时跟随运行环境）
if(!defined('FP_DEBUG')){
	define('FP_DEBUG', in_array(strtolower(FP_ENV), array('development', 'dev', 'local', 'testing', 'test'), true));
}
// 是否展示错误信息 [ 默认隐藏所有错误,运行报错服务器状态 500 ]
if(!defined('FP_SHOWERROR')) {define('FP_SHOWERROR' , FP_DEBUG);}

// 是否自动展示视图, 如果项目为api接口不需要视图可以设置为 false
if(!defined('FP_AUTO_DISPLAY')){define('FP_AUTO_DISPLAY' , true);}
// 是否开启自定义路由
if(!defined('FP_ROUTE')){define('FP_ROUTE' , false);}
// 是否对 $_POST / $_GET 做破坏性字符替换（1.x 默认开启；2.0 默认关闭，改用输出转义）
if(!defined('FP_POST_FILTER')){define('FP_POST_FILTER' , false);}
// 全局关闭缓存 [ 调试时可以开启此项来观察数据变化 ]
if(!defined('FP_CLOSE_CACHE')){define('FP_CLOSE_CACHE' , false);}
// 文件型 sessions 文件存放路径（放在站点根的 storage/ 下，不能落在 Web 根里）
if(!defined('FP_SESSION_DIR')){define('FP_SESSION_DIR' , FP_ROOT.FP_DS.'storage'.FP_DS.'sessions');}
// session 存储类型  [file, memcache, redis]
if(!defined('FP_SESSION_TYPE')){define('FP_SESSION_TYPE' , 'file');}
// 是否全应用启动 session
if(!defined('FP_SESSION_START')){define('FP_SESSION_START' , false);}
// session 类似为 memcache 或 redis 时，对应的主机地址 [memcache 11211 redis 6379]
if(!defined('FP_SESSION_HOST')){define('FP_SESSION_HOST' , 'tcp://127.0.0.1:11211');}
// 是否部署在可信代理后面（true 时 Request::ip() 才读取 X-Forwarded-For，防止伪造 IP）
if(!defined('FP_TRUST_PROXY')){define('FP_TRUST_PROXY' , false);}
// 强制 HTTPS：false 不强制；true 时 HTTP 请求 301 到 https（也可在 config/app.php 写 'forceHttps' => true）
if(!defined('FP_FORCE_HTTPS')){define('FP_FORCE_HTTPS' , false);}

// Web 根目录与应用目录
// 推荐布局：public 作为站点根，入口之外的文件都落在 Web 根之外，不会被直接访问。
//   public/index.php          主应用      -> 应用目录 <根>/app
//   public/admin/index.php    admin 应用  -> 应用目录 <根>/admin/app
//   public/api/index.php      api 应用    -> 应用目录 <根>/api/app
// 入口仍放在项目根（旧布局）时，应用目录取与入口同级的 app/，行为不变。
if(!defined('FP_WEB_ROOT') || !defined('FP_PATH') || !defined('FP_APP_NAME')){
	$entryFile = isset($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME'] : __FILE__;
	$entryDir  = dirname($entryFile);
	$appName   = 'app';
	if(basename($entryDir) === 'public'){
		$webRoot = $entryDir;
	}elseif(basename(dirname($entryDir)) === 'public'){
		$appName = basename($entryDir);
		$webRoot = dirname($entryDir);
	}else{
		$webRoot = FP_ROOT;
	}
	if(!defined('FP_APP_NAME')){define('FP_APP_NAME', $appName);}
	if(!defined('FP_WEB_ROOT')){define('FP_WEB_ROOT', $webRoot);}
	if(!defined('FP_PATH')){
		define('FP_PATH', $appName === 'app' ? FP_ROOT.FP_DS.'app' : FP_ROOT.FP_DS.$appName.FP_DS.'app');
	}
}
// 控制器目录（单数，与 ThinkPHP 一致）
define('FP_CONTROLLER'  , 'controller');
// 验证器目录（单数；验证器与控制器、模型一样，类名与文件名都不带后缀）
define('FP_VALIDATOR'   , 'validate');
// 视图文件所在目录
define('FP_VIEW'        , 'views');
// 模型目录（单数）
define('FP_MODEL'       , 'model');
// 工具类文件所在目录
define('FP_TOOLS'       , 'tools');
// 语言包文件所在目录
define('FP_LANG_PACKAGE', 'lang');
// 配置文件名称（兼容 2.0 的单文件写法）
define('FP_CONF'        , 'config.php');
// 配置目录名称（全局 config/、应用 app/config/ 都用它）
define('FP_CONF_DIR'    , 'config');

// 加载框架函数库
require(FP_IN.'functions.php');

// 检查并自动初始化配置
init_config();

// 基础控制器定义（2.0：统一继承 Controller，命名遵循 ThinkPHP 规范：类名驼峰且首字母大写）
/* 基础控制器已迁到 fastphp/Controller.php（命名空间 fast）；全局 Controller 保留别名，旧代码不受影响 */
class_exists('fast\\Controller');
class_alias('fast\\Controller', 'Controller');

/* 验证器基础类（2.0：全局别名，验证器文件里可直接 extends Validate） */
class Validate extends \fast\tools\Validate {}

/* 权限控制基础类（2.0：全局别名，控制器里可直接 new Access 或 Access::instance()） */
class Access extends \fast\tools\Access {}

/* 基础模型已迁到 fastphp/Model.php（命名空间 fast）；全局 Model 保留别名，旧代码不受影响 */
class_exists('fast\\Model');
class_alias('fast\\Model', 'Model');

/* 缓存基础类 */
class CacheBase{
	
	// 缓存对象
	protected $cacher     = null;
	// 缓存参数
	protected $parameters;
	
	// 构造函数
	public function __construct(){
		$config         = sc('cache');
		if(empty($config)){throw new FastException('缓存设置错误');}
		if(!in_array($config['type'], sc('allowCacheType'))){throw new FastException('缓存类型错误');}
		$type = strtolower($config['type']);
		$className      = 'fast\\tools\\caches\\'.ucfirst($type).'Cacher';
		$this->cacher   = $className::getInstance($config);
	}
	
	// 设置并获取缓存数据
	public function cache($name, $parameter = null, $queryMethod = null, $timer = 3600, $isSuper = true){
		if(empty($queryMethod)){throw new FastException('cache() 缺少用于取数的方法名');}
		$this->parameters = $parameter;
		if(FP_CLOSE_CACHE){return $this->$queryMethod();}
		$name             = cache_name($name, $parameter, $isSuper);
		$cachedRes        = $this->cacher->get($name);
		if($cachedRes){return $cachedRes;}
		$queryRes         = $this->$queryMethod();
		if(empty($queryRes)){return $queryRes;}
		$this->cacher->set($name, $queryRes, $timer);
		return $queryRes;
	}
	
	// 删除缓存
	public function removeCache($name, $parameter = null, $isSuper = true){
		$name = cache_name($name, $parameter, $isSuper);
		$this->cacher->removeCache($name);
	}
	
}// 命令行模式：由 cli.php 接管（常量、函数、别名都已就绪，直接返回给调用方）
if(defined('FP_CLI') && FP_CLI){return;}
// 用 php 直接跑 Web 入口时给出明确提示，不再输出 HTML 欢迎页
if(PHP_SAPI === 'cli'){
	fwrite(STDERR, 'FastPHP: 这是 Web 入口文件，命令行脚本请使用 php cli.php <命令>' . PHP_EOL);
	exit(1);
}

// 框架启动
try{
	$includedFiles = get_included_files();
	if(count($includedFiles) < 3){exit;}
	if(PHP_SAPI !== 'cli'){header('content-type:text/html; charset=utf-8');}
	// 强制 HTTPS（config/app.php 的 forceHttps，或入口 define('FP_FORCE_HTTPS', true)）
	$forceHttps = defined('FP_FORCE_HTTPS') ? FP_FORCE_HTTPS : (bool)sc('forceHttps');
	if($forceHttps && PHP_SAPI !== 'cli' && !headers_sent()){
		// X-Forwarded-Proto 仅当显式信任代理时才采信，否则任意客户端带上这个头就能绕过强制 HTTPS
		$proto = (defined('FP_TRUST_PROXY') && FP_TRUST_PROXY && isset($_SERVER['HTTP_X_FORWARDED_PROTO']))
			? strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) : '';
		$https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || $proto === 'https';
		if(!$https){
			// Host 头必须过白名单校验（防 Host 注入 / 缓存投毒），REQUEST_URI 去掉控制字符
			$host = class_exists('fast\\tools\\Url') ? \fast\tools\Url::host() : '';
			if($host === '' && !empty($_SERVER['HTTP_HOST'])){
				$candidate = strtolower(trim((string)$_SERVER['HTTP_HOST']));
				if(preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)*)(:\d{1,5})?$/', $candidate)){
					$host = $candidate;
				}
			}
			if($host !== ''){
				$uri = isset($_SERVER['REQUEST_URI']) ? preg_replace('/[\x00-\x1F\x7F]/', '', (string)$_SERVER['REQUEST_URI']) : '/';
				if($uri === '' || $uri[0] !== '/'){$uri = '/';}
				header('Location: https://'.$host.$uri, true, 301);
				exit;
			}
		}
	}
	if(FP_SESSION_START){start_session();}
	if(!is_dir(FP_PATH)){include FP_IN.'create.php'; create_app();}
	$router = router();
	$controllerName = $router[0];
	// 公共目录不是应用：Common 不是控制器，/common/... 一律 404
	// （不拦的话，开发环境的 routeFallback 会把它回退成首页，看起来像能访问）
	if(strtolower($controllerName) === 'common'){
		http_response_code(404);
		throw new FastException('common 是公共目录，不能作为控制器访问', 404);
	}
	$mode = '/^[A-Za-z0-9_]+$/';
	$res  = preg_match($mode, $controllerName);
	if(!$res){$controllerName = 'index';}
	$controllerFile = FP_PATH.'/'.FP_CONTROLLER.'/'.$controllerName.'.php';
	// 2.0：可关闭“找不到就回首页”的静默兜底；routeFallback = false 时按 404 处理
	// 默认关闭（安全默认）。配置里写 true 只在开发环境生效；生产环境一律 404，
	// 确需在生产打开时入口 define('FP_ROUTE_FALLBACK', true) 强制打开。
	$routeFallback  = sc('routeFallback');
	$routeFallback  = is_null($routeFallback) ? false : (bool)$routeFallback;
	if(!fp_env_is_dev()){$routeFallback = false;}
	if(defined('FP_ROUTE_FALLBACK')){$routeFallback = (bool)FP_ROUTE_FALLBACK;}
	if(!is_file($controllerFile)){
		if(!$routeFallback){
			http_response_code(404);
			throw new FastException('控制器不存在：'.$controllerName.'（routeFallback 已关闭）', 404);
		}
		$controllerName = 'index';
		$controllerFile = FP_PATH.'/'.FP_CONTROLLER.'/index.php';
	}
	if(!is_file($controllerFile)){
		http_response_code(404);
		throw new FastException('默认控制器 index 不存在，请检查目录 '.FP_PATH.'/'.FP_CONTROLLER, 404);
	}
	require_once $controllerFile;
	define('FP_C', $controllerName);
	/* 控制器类名就是 Index，不加 Controller 后缀（模型、验证器同理）。
	   用 class_exists(..., false) 只查已声明的类，避免触发自动加载去 model 目录里找同名文件。 */
	$className = 'app\\controller\\'.ucfirst($controllerName);
	if(!class_exists($className, false)){$className = $controllerName;}
	if(!class_exists($className, false)){
		throw new FastException('控制器类未声明：'.$className.'（在 '.$controllerFile.' 里写 namespace app\\controller; class '.ucfirst($controllerName).' extends Base）');
	}
	$controller = new $className;
	if(!$controller instanceof \fast\Controller && !$controller instanceof Controller){throw new FastException('[ '.$className.' ] 必须继承自 Controller');}
	$methodName = $router[1];
	$res  = preg_match($mode, $methodName);
	if(!$res){$methodName = 'index';}
	$baseMethods = array(
		'__init', 'display', 'json', 'dataList', 'getDataById', 'getDefaultVal',
		'skipToIndex', 'getCacher', 'cache', 'clearCache', 'removeCache', 'initVal', 'intVal',
		'assign', 'fetch', 'redirect', 'success', 'error', 'request', 'validate',
		'isPost', 'isGet', 'isAjax', 'access', 'checkAuth', 'initAuth'
	);
	if(in_array($methodName, $baseMethods)){$methodName  = 'index';}
	if(!method_exists($controller, $methodName)){
		if(!$routeFallback && $methodName !== 'index'){
			http_response_code(404);
			throw new FastException('方法不存在：'.$controllerName.'::'.$methodName.'（routeFallback 已关闭）', 404);
		}
		$methodName  = 'index';
	}
	define('FP_M', $methodName);
	// 用 SCRIPT_NAME（不含 PATH_INFO）而不是 PHP_SELF：后者在 /index.php/foo 这种
	// 路径信息模式下会把用户可控的路径原样带进来，再被 u()/分页链接反射成 XSS。
	$selfPath = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/index.php';
	$selfPath = parse_url((string)$selfPath, PHP_URL_PATH);
	$selfPath = is_string($selfPath) ? $selfPath : '/index.php';
	$selfPath = preg_replace('#[^A-Za-z0-9_./\-]#', '', $selfPath);
	define('FP_SROOT', str_replace(FP_INDEX_FILE_NAME, '', $selfPath));
	array_shift($router);
	array_shift($router);
	$controller->gets = $router;
	define('FP_URL', implode('/', $router));
	// 把路径参数接进 request()，让 request()->param('param0') / route() 能拿到
	// （原先 setRoute() 全仓库无调用点，request()->param() 永远取不到路径参数）
	request()->setRoute($router);
	$GLOBALS['sql_log'] = array();
	// 中间件：全局 → 分组 → 路由 → router.php 第三项，最后才是控制器本身
	$middlewares = middleware_resolve($controllerName, $methodName, $router);
	$core = function() use ($controller, $methodName){
		call_user_func(array($controller, '__init'));
		call_user_func(array($controller, $methodName));
	};
	$middlewareResult = middleware_pipeline($middlewares, request(), $core);
	$middlewareSent   = false;
	if($middlewareResult instanceof \fast\tools\Response){
		$middlewareResult->send();
		$middlewareSent = true;
	}elseif(is_string($middlewareResult) && $middlewareResult !== ''){
		echo $middlewareResult;
		$middlewareSent = true;
	}
	if(FP_AUTO_DISPLAY && !$middlewareSent){call_user_func(array($controller, 'display'));}
	// trace 面板会输出本次请求全部 SQL 与 include 文件绝对路径，仅开发环境 + 显式开启时才渲染
	$traceOn = $controller->trace || (defined('FP_TRACE') && FP_TRACE);
	if($traceOn && FP_AUTO_DISPLAY && !$middlewareSent){trace();}
}catch(FastException $e){$e->showBug();}
catch(\Throwable $e){fp_exception($e);}