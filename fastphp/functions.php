<?php
/**
 * 框架常用函数文件
 * @link      http://www.FastPHP.com
 * @copyright Copyright (c) 2010-2020 FastPHP.com
 * @license   http://www.FastPHP.com/license
 * @package   FastPHP
 * @author    haijun liu mail:5213606@qq.com
 * @version   1.2.0
 */

/* 行错误及异常处理  */
error_reporting(E_ALL);
ini_set('display_errors', 'off');
function error_handler($code, $message, $file, $line){
	// 通知级错误只记录，不再整页中断
	$silent = array(E_DEPRECATED, E_USER_DEPRECATED, E_NOTICE, E_USER_NOTICE, E_WARNING, E_USER_WARNING);
	if(in_array($code, $silent, true)){
		if(FP_SHOWERROR){error_log('[FastPHP] '.$message.' in '.$file.' on line '.$line);}
		return true;
	}
	if(!FP_SHOWERROR){return FALSE;}
	if(!defined('systemErrors')){
		define('systemErrors', json_encode(array($code, $message, $file, $line)));
	}
	include(FP_IN.'templates'.FP_DS.'error.php');
	exit;
}
set_error_handler("error_handler");
register_shutdown_function(function(){
	if(!FP_SHOWERROR){return;}
	$error = error_get_last();
	if(empty($error)){return;}
	// 只接管致命错误，避免普通告警在页面末尾再渲染一次错误页
	$fatal = array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR);
	if(!in_array($error['type'], $fatal, true)){return;}
	if(defined('systemErrors')){return;}
	define('systemErrors', json_encode(array($error['type'], $error['message'], $error['file'], $error['line'])));
	include(FP_IN.'templates'.FP_DS.'error.php');
});
class FastException extends Exception{
	public function showBug(){
		if(FP_DEBUG){include FP_IN.'templates'.FP_DS.'debug.php'; return;}
		if(FP_SHOWERROR){
			echo '<pre style="padding:20px;color:#c00;">'.htmlspecialchars($this->getMessage(), ENT_QUOTES, 'UTF-8').'</pre>';
		}
	}
}

/* 配置文件检查：出厂默认缺失时恢复，全局 config 目录缺失时从模板生成 */
function init_config(){
	$configFile = FP_IN.'config.php';
	if(!is_file($configFile)){
		$tpl = FP_IN.'templates'.FP_DS.'config.php';
		if(is_file($tpl)){file_put_contents($configFile, file_get_contents($tpl));}
	}
	/* 全局配置目录（站点根 config/）：新项目首次运行时生成，
	   已有则不碰，避免覆盖用户改过的值 */
	$root = defined('FP_ROOT') ? FP_ROOT : dirname(FP_IN);
	$confDir = $root.FP_DS.'config';
	$tplDir  = FP_IN.'templates'.FP_DS.'config';
	if(!is_dir($confDir) && is_dir($tplDir)){
		mkdir($confDir, 0777, true);
		foreach(glob($tplDir.FP_DS.'*.php') as $file){
			$target = $confDir.FP_DS.basename($file);
			if(!is_file($target)){copy($file, $target);}
		}
	}
	return TRUE;
}

/* 框架类文件自动加载 */
// 说明：一律 require_once。模型文件常被 "app\models\X" 自动加载与 model() 各 require 一次，
// 用 require 会在重复触发时抛出 "Cannot declare class ... already in use"
/**
 * 按类名在目录里找文件，兼容大小写差异
 * 依次尝试：类名.php、首字母小写.php、全小写.php
 * 这样 class Index 能命中 index.php（Linux 下也成立），
 * class Db 能命中 db.php，class Article 能命中 article.php
 */
function find_file($dir, $name){
	$dir  = rtrim($dir, '/\\').FP_DS;
	$name = str_replace('\\', '/', $name);
	$cands = array($name, lcfirst($name), strtolower($name));
	foreach($cands as $c){
		$p = $dir.str_replace('/', FP_DS, $c).'.php';
		if(is_file($p)){return $p;}
	}
	return null;
}

/**
 * 在指定目录按类名加载文件，并返回真实可用的类名
 * ------------------------------------------------------------------
 * 2.0 的命名约定：控制器、模型、验证器都「只用类名本身」，不加后缀
 *   app/controllers/index.php   → class Index extends Controller
 *   app/models/article.php      → class Article extends Model
 *   app/validators/article.php  → class Article extends Validate
 *
 * @param string $dir    目录绝对路径
 * @param string $name   期望的类名，可带后缀也可不带
 * @param string $suffix 兼容后缀，如 'Controller'、'Model'；空字符串表示不处理后缀
 * @return string|null   真实存在的类名，找不到返回 null
 */
function resolve_class($dir, $name){
	$name = trim($name, '\\');
	$file = find_file($dir, $name);
	if($file){require_once $file;}
	if(class_exists($name, false)){return $name;}
	return null;
}

/**
 * 判断一个 php 文件是否在类声明之前写了 namespace
 * ---------------------------------------------------------------
 * 用途：验证器与模型同名时，若验证器文件没写 namespace，include 会触发
 *      「Cannot declare class Xxx」致命错误（PHP 不可捕获），必须提前拦截。
 *
 * @param string $file 文件绝对路径
 * @return bool
 */
function has_namespace($file){
	$src = @file_get_contents($file);
	if($src === false || $src === ''){return false;}
	$tokens = @token_get_all($src);
	foreach($tokens as $t){
		if(!is_array($t)){continue;}
		if($t[0] === T_NAMESPACE){return true;}
		if($t[0] === T_CLASS){return false;}
	}
	return false;
}

/**
 * 解析验证器：app/validators/<name>.php，类名一律不带 Validate 后缀
 * ------------------------------------------------------------------
 * 写法一（推荐）命名空间类：
 *   namespace app\validators;
 *   class User extends \fast\tools\Validate{ ... }
 *   —— 模型也叫 User 时用这种写法，两个同名类靠命名空间隔离
 * 写法二（类）全局类：
 *   class User extends Validate{ ... }
 *   —— 要求全局没有同名类（否则会撞车，框架会提前抛 FastException 提示）
 * 写法三（返回）不声明类：
 *   文件里 return 一个 Validate 实例或规则数组
 *
 * @param string $name 验证器名：user / User / app\validators\User 都可以
 * @return \fast\tools\Validate|null
 */
function resolve_validator($name){
	$short = trim((string)$name, '\\');
	if(strpos($short, '\\') !== false){
		$parts = explode('\\', $short);
		$short = end($parts);
	}
	$base = ucfirst($short);
	$dir  = FP_PATH.'/'.FP_VALIDATOR;
	$file = find_file($dir, $short);
	if(!$file && $base !== $short){$file = find_file($dir, $base);}
	if(!$file){return null;}

	static $mode = array();          // 文件 → 'class' | 'return'，避免重复 include 触发类重复声明
	$cands = array(
		'app\\validate\\'.$base,
		'app\\validate\\'.$short,
		$base,
		$short,
		$base.'Validate',
		$short.'Validate'
	);

	$newFromClass = function() use ($cands){
		foreach($cands as $c){
			// 必须确实是验证器子类：避免与同名模型撞车时误取模型对象
			if(class_exists($c, false) && is_subclass_of($c, 'fast\\tools\\Validate')){
				return new $c();
			}
		}
		return null;
	};

	// 已知是「类写法」
	if(isset($mode[$file]) && $mode[$file] === 'class'){return $newFromClass();}
	// 已知是「返回写法」：文件里没有类声明，可以安全地再次 include 取得新实例
	if(isset($mode[$file]) && $mode[$file] === 'return'){
		$ret = include $file;
		if($ret instanceof \fast\tools\Validate){return $ret;}
		if(is_array($ret)){return \fast\tools\Validate::make($ret);}
		return null;
	}
	// 首次：文件可能已被 autoload 加载过，先查类
	$obj = $newFromClass();
	if(!is_null($obj)){$mode[$file] = 'class'; return $obj;}

	// include 之前的同名冲突预检：文件没写 namespace、而项目里已有同名类或同名模型文件时，include 会致命
	if(!has_namespace($file)){
		$clash = find_file(FP_PATH.'/model', $base) ? true : false;
		foreach(array($base, $short) as $c){
			if(class_exists($c, false)){$clash = true; break;}
		}
		if($clash){
			throw new \FastException(
				'验证器 '.$short.' 与已有的类或模型同名：请在 '.$file.' 顶部加一行 '
				.'namespace app\\validators; 并把继承写成 extends \\fast\\tools\\Validate'
			);
		}
	}

	$ret = include $file;
	if($ret instanceof \fast\tools\Validate){$mode[$file] = 'return'; return $ret;}
	if(is_array($ret)){$mode[$file] = 'return'; return \fast\tools\Validate::make($ret);}

	$obj = $newFromClass();
	if(!is_null($obj)){$mode[$file] = 'class'; return $obj;}
	return null;
}

function autoload_class($className){
	// 应用命名空间：2.0 用单数目录（app\controller / app\model / app\validate），旧复数目录保留兼容
	// 目录常量按需读取：CLI 或精简测试里可能没有定义 FP_CONTROLLER 等常量
	if(stripos($className, 'app\\') === 0){
		$rest = substr($className, 4);
		$pos  = strpos($rest, '\\');
		if($pos !== false){
			$group = substr($rest, 0, $pos);
			$short = substr($rest, $pos + 1);
			$map   = array(
				'controller'  => (defined('FP_CONTROLLER') ? FP_PATH.'/'.FP_CONTROLLER : FP_PATH.'/controller'),
				'controllers' => FP_PATH.'/controllers',
				'model'       => (defined('FP_MODEL') ? FP_PATH.'/'.FP_MODEL : FP_PATH.'/model'),
				'models'      => FP_PATH.'/models',
				'validate'    => (defined('FP_VALIDATOR') ? FP_PATH.'/'.FP_VALIDATOR : FP_PATH.'/validate'),
				'middleware'  => FP_PATH.'/middleware',
				'validators'  => FP_PATH.'/validators'
			);
			if(isset($map[$group])){
				$fileUri = find_file($map[$group], $short);
				if($fileUri){require_once $fileUri;}
				return;
			}
		}
	}
	// 全局类名（无命名空间）：控制器 / 模型 / 验证器都支持「不带后缀」的写法
	//   class Index extends Controller  → controller/index.php
	//   class User extends Model        → model/user.php
	//   class User extends Validate     → validate/user.php
	if(strpos($className, '\\') === false){
		$dirs = array(
			FP_PATH.'/model', FP_PATH.'/models',
			FP_PATH.'/'.(defined('FP_CONTROLLER') ? FP_CONTROLLER : 'controller'), FP_PATH.'/controllers',
			FP_PATH.'/'.(defined('FP_VALIDATOR') ? FP_VALIDATOR : 'validate'), FP_PATH.'/validators'
		);
		foreach($dirs as $dir){
			$fileUri = find_file($dir, $className);
			if($fileUri){
				require_once $fileUri;
				if(class_exists($className, false)){return;}
			}
		}
		return;
	}
	// 应用内其它命名空间（app\...）
	if(strpos($className, 'app\\') === 0){
		$short   = substr($className, strlen('app\\'));
		$fileUri = find_file(FP_PATH, $short);
		if($fileUri){require_once $fileUri;}
		return;
	}
	// 框架命名空间 fast\...
	//   fast\tools\Xxx → fastphp/tools/Xxx.php
	//   fast\Xxx        → fastphp/Xxx.php（顶层门面）；没有门面文件时用 tools 下同名类做别名
	// 旧命名空间 FastPHP\... 自动重定向并注册别名，旧代码无需改动
	$legacy = stripos($className, 'FastPHP\\') === 0;
	if(stripos($className, 'fast\\') === 0 || $legacy){
		$short   = $legacy ? substr($className, strlen('FastPHP\\')) : substr($className, strlen('fast\\'));
		$fileUri = find_file(FP_IN, $short);
		$newName = 'fast\\'.$short;
		if(!$fileUri && strpos($short, 'tools') !== 0){
			$fileUri = find_file(FP_IN.'/tools', $short);
			$newName = 'fast\\tools\\'.$short;
		}
		if($fileUri){
			require_once $fileUri;
			if(class_exists($newName, false) && $newName !== $className && !class_exists($className, false)){
				class_alias($newName, $className);
			}
		}
	}
}
spl_autoload_register('autoload_class');

// 运行追踪
function trace(){
	if(!FP_DEBUG){return false;}
	include FP_IN.'templates'.FP_DS.'trace.php';
}

/**
 * 功能 : 终止程序运行并输出一段消息
 * @param $msg 文本类型的消息内容 
 */
function halt($msg = ''){exit($msg);}

/**
 * 功能 : 打印某个变量
 * @param $var  变量
 * @param $type 默认 false 使用 print_r(), 否则使用 var_dump()
 */
function p($var, $type = false){
	if($type){var_dump($var);}else{print_r($var);}
}

/**
 * 功能 : 获取一个数据表操作对象
 * @param $tableName  数据表名称
 * @param $configName 默认 db , 对应的数据库一级2配置名称
 * @return 数据库操作对象
 */
function db($tableName, $configName = 'db'){
	$conf = sc($configName);
	if(empty($conf)){throw new FastException("数据库配置 {$configName} 不存在");}
	return fast\tools\Db::getInstance($conf, $tableName, $configName);
}

/**
 * 功能 : 获取一个模型
 * 2.0 起优先加载应用目录 app/models，其次框架目录 fastphp/models
 * @param $modelName  模型名称（支持 app\models\Xxx 全名）
 * @return 模型对象
 */
function model($modelName){
	$class = trim($modelName, '\\');
	if(strpos($class, '\\') !== false){
		if(!class_exists($class)){throw new FastException("模型 {$class} 不存在");}
		return new $class();
	}
	$file = find_file(FP_PATH.'/model', $class);
	if($file){require_once $file;}
	$ns = 'app\\model\\'.$class;
	if(class_exists($ns, false)){return new $ns();}
	if(class_exists($class, false)){return new $class();}
	$file = find_file(FP_IN.'models', $class);
	if($file){require_once $file;}
	$ns = 'FastPHP\\models\\'.$class;
	if(class_exists($ns, false)){return new $ns();}
	if(class_exists($class, false)){return new $class();}
	throw new FastException("模型 {$class} 不存在，请放在 app/model 目录下");
}

/**
 * 功能 : 获取请求对象
 */
function request(){
	return \fast\tools\Request::instance();
}

/**
 * 功能 : 构造响应对象
 * @param mixed  $data
 * @param int    $code
 * @return \fast\tools\Response
 */
function response($data = '', $code = 200){
	if(is_array($data) || is_object($data)){
		return \fast\tools\Response::json($data, $code);
	}
	return \fast\tools\Response::make($data, $code);
}

/**
 * 功能 : 创建验证器
 * validate(array('name' => 'require'))  —— 直接给规则
 * validate('article')                  —— 加载 app/validators/article.php 的 class Article
 * validate('Article', 'edit')          —— 加载并进入 edit 场景
 * @return \fast\tools\Validate
 */
/**
 * 解析验证器描述，支持「验证器名.场景」
 * 'User.add' -> class User，并切到 add 场景
 * 'User'     -> class User，全部规则
 *
 * @param string $spec
 * @return \fast\tools\Validate|null
 */
function resolve_validator_full($spec){
	$spec  = trim((string)$spec, '\\ ');
	$scene = null;
	if(strpos($spec, '.') !== false){
		list($name, $scene) = explode('.', $spec, 2);
	}else{
		$name = $spec;
	}
	$validator = resolve_validator($name);
	if(!is_null($validator) && !is_null($scene) && $scene !== ''){
		$validator->scene($scene);
	}
	return $validator;
}

function validate($rules = array(), $messages = array()){
	if(is_string($rules) || !is_array($rules)){
		$name = (string)$rules;
		$validator = resolve_validator_full($name);
		if(is_null($validator)){
			throw new FastException('验证器不存在：'.$name.'（请创建 '.FP_PATH.'/'.FP_VALIDATOR.'/'.strtolower($name).'.php）');
		}
		if(is_string($messages) && $messages !== ''){$validator->scene($messages);}
		return $validator;
	}
	return \fast\tools\Validate::make($rules, is_array($messages) ? $messages : array());
}

/**
 * 表单令牌（对齐 ThinkPHP 的 token）
 * 模板里： <?php echo token_field(); ?>
 * 规则里： '__token__' => 'require|token'
 */
function token($name = '__token__'){
	$name = ($name === '' || is_null($name)) ? '__token__' : $name;
	// 启动会话，加载已有令牌
	if(session_status() !== PHP_SESSION_ACTIVE && !headers_sent()){
		if(function_exists('start_session')){@start_session();}
		else{@session_start();}
	}
	$value = isset($_SESSION[$name]) ? $_SESSION[$name] : '';
	if(empty($value)){
		$value = md5(uniqid((string)mt_rand(), true));
		if(function_exists('set_session')){@set_session($name, $value);}
		$_SESSION[$name] = $value;
	}
	return $value;
}

/**
 * 输出表单令牌隐藏域
 */
function token_field($name = '__token__'){
	$value = token($name);
	if($value === ''){return '';}
	return '<input type="hidden" name="'.e($name).'" value="'.e($value).'">';
}



/**
 * 功能 : 数据集
 */
function collect($items = array()){
	return new \fast\tools\Collection($items);
}

/**
 * 功能 : 权限对象（单例）
 * access()->check('post.add')
 * access()->login($user)
 * @return \fast\tools\Access
 */
function access(){
	return \fast\tools\Access::instance();
}

/**
 * 功能 : 权限判断，只返回布尔，不终止请求（适合模板里用）
 * auth('post.add')
 * @param string|array $rule
 * @return bool
 */
function auth($rule){
	return \fast\tools\Access::instance()->can($rule);
}

/**
 * 功能 : HTML 转义输出
 */
function e($value){
	return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * 功能 : 工具实例化函数( 适用于不能使用命名空间的工具类 )
 * @param $args 动态参数
 * @return 对应的工具对象
 */
function tool($args){
	static $staticTools = array();
	$arguments = func_get_args();
	$short     = ltrim(array_shift($arguments), '\\');
	if(empty($staticTools[$short])){
		$fileUri = find_file(FP_IN.FP_TOOLS, $short);
		if(!$fileUri){throw new FastException("类文件 {$short} 不存在");}
		require_once $fileUri;
		$staticTools[$short] = 1;
	}
	/* 2.0：工具类可能声明在 fast\tools 命名空间下（如 Page、Db），
	   这里把短名自动解析成真实类名：tool('Page') 与 new \fast\tools\Page 等价 */
	$realName = '\\'.$short;
	if(!class_exists($realName, false)){
		$nsName = 'fast\\tools\\'.$short;
		if(class_exists($nsName, false)){$realName = '\\'.$nsName;}
	}
	switch(count($arguments)){
		case 0 :
		return new $realName();
		break;
		case 1 :
		return new $realName($arguments[0]);
		break;
		case 2 :
		return new $realName($arguments[0], $arguments[1]);
		break;
		case 3 :
		return new $realName($arguments[0], $arguments[1], $arguments[2]);
		break;
		case 4 :
		return new $realName($arguments[0], $arguments[1], $arguments[2], $arguments[3]);
		break;
		case 5 :
		return new $realName($arguments[0], $arguments[1], $arguments[2], $arguments[3], $arguments[4]);
		break;
	}
}

/**
 * router 
 * 功能 : 路由解析
 * @return array
*/
function router(){
	if(isset($_GET['pathInfo'])){$path = $_GET['pathInfo']; unset($_GET['pathInfo']);}else{$path = 'index/index';}
	if(FP_SUFFIX){$path = str_replace(FP_SUFFIX, '', $path);}
	$router = explode('/', $path);
	if(empty($router[0])){array_shift($router);}
	if(FP_ROUTE){
		$routerArray = require(FP_PATH.'/router.php');
		if(array_key_exists($router[0], $routerArray)){
			$newRouter    = array(); 
			$newRouter[0] = $routerArray[$router[0]][0];
			$newRouter[1] = $routerArray[$router[0]][1];
			$extra = isset($routerArray[$router[0]][2]) && is_array($routerArray[$router[0]][2]) ? $routerArray[$router[0]][2] : array();
			// 路由验证：'login' => array('Auth', 'login', array('validate' => 'User.login'))
			if(!empty($extra['validate'])){
				$spec = $extra['validate'];
				$v    = resolve_validator_full($spec);
				if(is_null($v)){throw new \FastException('路由验证器不存在：'.$spec);}
				if(!$v->check(array_merge($_GET, $_POST))){
					http_response_code(422);
					throw new \FastException('路由验证失败：'.$v->getError());
				}
				unset($extra['validate']);
			}
			if(!empty($extra)){$newRouter = array_merge($newRouter, $extra);}
			define("FP_PAGE",  1);
			return $newRouter;
		};
	}
	$router[0] = isset($router[0]) ?  $router[0] : 'index';
	$router[1] = isset($router[1]) ?  $router[1] : 'index';
	for($i = 2; $i < count($router); $i++){
		if(preg_match('/^page_(.*)('.FP_SUFFIX.')*$/Ui', $router[$i], $matches)){
			define("FP_PAGE",  intval($matches[1]));
			array_splice($router, $i, 1);
		}
	}
	if(!defined("FP_PAGE")){define("FP_PAGE",  1);}
	return $router;
}


/**
 * 功能 : 修正 POST 参数
 * @param name  键名称
 * @param value 修正后的值
 * @return value
 */
function post($name, $value = ''){
	$_POST[$name] = empty($_POST[$name]) ? $value : $_POST[$name];
	return $_POST[$name];
}

/**
 * 当前分组内的自定义配置 [可按照格式进行自定义配置]
 * @param key1 配置名称1
 * @param key2 配置名称2
 * @return 对应配置值
 */
function c($key1 = null, $key2 = null){
	// 2.0：c() 是 sc() 的别名，两者都返回「框架默认 + 入口配置」合并后的结果。
	// 1.x 里 c() 只读 app/config.php，会导致框架默认值读不到，容易误判配置缺失。
	return sc($key1, $key2);
}

/**
 * 全局配置：出厂默认 + 项目 config 目录 + 应用 config 目录，逐层深合并
 * @param $key1 配置名称1（如 'db'），为空时返回全部配置
 * @param $key2 配置名称2（如 'host'）
 * @return 对应配置值
 */
function sc($key1 = null, $key2 = null){
	static $config = null;
	if($config == null){
		$sep  = defined('FP_DS') ? FP_DS : DIRECTORY_SEPARATOR;
		$root = defined('FP_ROOT') ? FP_ROOT : dirname(FP_IN);

		// 1. 出厂默认：fastphp/config.php（升级时整目录覆盖，不改）
		$config = is_file(FP_IN.'config.php') ? (array)require FP_IN.'config.php' : array();

		// 2. 全局配置：项目根目录 config/，对所有应用有效
		$config = array_replace_recursive($config, config_load($root.$sep.'config'));

		// 3. 应用配置：入口应用目录下的 config/（以及 2.0 单文件 config.php，兼容老项目）
		if(defined('FP_PATH')){
			if(is_file(FP_PATH.$sep.'config.php')){
				$appConf = require FP_PATH.$sep.'config.php';
				if(is_array($appConf)){
					$config = array_replace_recursive($config, $appConf);
				}
			}
			$config = array_replace_recursive($config, config_load(FP_PATH.$sep.'config'));
		}
	}
	if(is_null($key1)){return $config;}
	if(is_null($key2)){if(isset($config[$key1])){return $config[$key1];} return null;}
	if(isset($config[$key1][$key2])){return $config[$key1][$key2];}
	return null;
}

/**
 * 读取一个配置目录：文件名即配置项名，文件内容 return 数组
 * app.php 里的键平铺到顶层（routeFallback、allowCacheType 这类散键）
 * @param $dir 绝对目录
 * @return array
 */
function config_load($dir){
	$conf = array();
	if(!is_dir($dir)){return $conf;}
	$files = glob(rtrim($dir, '/\\').'/*.php');
	if(empty($files)){return $conf;}
	sort($files);
	foreach($files as $file){
		$key = basename($file, '.php');
		$val = include $file;
		if(!is_array($val)){continue;}
		if($key === 'app'){
			$conf = array_merge($conf, $val);
			continue;
		}
		$conf[$key] = (isset($conf[$key]) && is_array($conf[$key]))
			? array_replace_recursive($conf[$key], $val)
			: $val;
	}
	return $conf;
}

/**
 * 读取配置（ThinkPHP 风格入口，支持点语法）
 * @param $key 配置名，如 'db'、'db.host'；为空返回全部
 * @return mixed
 */
function config($key = null){
	if(is_null($key)){return sc();}
	if(strpos($key, '.') === false){return sc($key);}
	$value = sc();
	foreach(explode('.', $key) as $k){
		if(!is_array($value) || !isset($value[$k])){return null;}
		$value = $value[$k];
	}
	return $value;
}

/**
 * 时间、内存开销计算
 * @return array(耗时[毫秒], 消耗内存[K])
 */
function cost(){
	return array(
		round((microtime(true) - FP_START_TIME) * 1000, 2),
		round((memory_get_usage() - FP_START_MEMORY) / 1024, 2)
	);
}

/**
 * 开启 session
 */
function start_session(){
	switch(FP_SESSION_TYPE){
		case 'file' :
			if(!is_dir(FP_SESSION_DIR)){mkdir(FP_SESSION_DIR, 0777, true);}
			session_save_path(FP_SESSION_DIR);
		break;
		case 'memcache' :
			ini_set("session.save_handler", "memcache");
			ini_set("session.save_path", FP_SESSION_HOST);
		break;
		case 'redis':
			ini_set("session.save_handler", "redis");
			ini_set("session.save_path", FP_SESSION_HOST);
		break;
		default:
			if(!is_dir(FP_SESSION_DIR)){mkdir(FP_SESSION_DIR, 0777, true);}
			session_save_path(FP_SESSION_DIR);
	}
	session_start();
	session_write_close();
}

/**
 * 设置 session
 * @param $name session 名称
 * @param $val  对应的值
 */
function set_session($name, $val){
	if(session_status() !== PHP_SESSION_ACTIVE){session_start();}
	if(is_array($val)){
		foreach($val as $k => $v){$_SESSION[$k] = $v;}
	}else{
		$_SESSION[$name] = $val;
	}
	session_write_close();
}

/**
 * 获取 session
 * @param $name session 名称
 */
function get_session($name){
	if(isset($_SESSION[$name])){return $_SESSION[$name];} 
	return null;
}

/**
 * 销毁指定的 session
 * @param $name session 名称
 */
function remove_session($name){
	if(session_status() !== PHP_SESSION_ACTIVE){session_start();}
	if(is_array($name)){
		foreach($name as $k){
			if(isset($_SESSION[$k])){unset($_SESSION[$k]);}
		}
	}else{
		if(isset($_SESSION[$name])){unset($_SESSION[$name]);}
	}
	session_write_close();
}

/**
 * 设置 cookie
 * @param $name   cookie 名称
 * @param $val    对应的值
 * @param $expire 有效时间
 */
function set_cookie($name, $val, $expire = 31536000){
	$expire += time();
	@setcookie($name, $val, $expire, '/');
	$_COOKIE[$name] = $val;
}

/**
 * 获取 cookie
 * @param $name cookie 名称
 * @return 具体 cookie 值或 null
 */
function get_cookie($name){if(isset($_COOKIE[$name])){return $_COOKIE[$name];} return null;}

/**
 * 删除指定 cookie
 * @param $name cookie 名称
 */
function remove_cookie($name){
	setcookie($name, 'null', time() - 1000, '/');
}

/**
 * 获取语言
 * @param $key 语言包键名称
 * @return 具体的值或者null 
 */
function lang($key){
	static $Lang = null;
	if(is_null($Lang)){
		$langName = empty($_COOKIE['fastphp_lang']) ? 'zh' : $_COOKIE['fastphp_lang'];
		$langFile = FP_PATH.'/'.FP_LANG_PACKAGE.'/'.$langName.'.php';
		if(is_file($langFile)){
			$Lang = require $langFile;
		}else{
			throw new FastException('语言包文件不存在');
		}
	}
	if(isset($Lang[$key])){return $Lang[$key];}
	return null;
}

/**
 * 路径解析
 * @param $c      控制器名称
 * @param $m      方法名称
 * @param $params 参数 : 数组或字符串模式
 * @param $page   页码
 * @return 具体的值或者null 
 */
function u($c, $m, $params = '', $page = null){
	$suffix = FP_SUFFIX ? FP_SUFFIX : '/';
	$page = $page != null ? '/page_'.$page : '';
	if(is_array($params)){
		return FP_SROOT.$c.'/'.$m.'/'.implode('/', $params).$page.$suffix;
	}else{
		if($params != ''){
			return FP_SROOT.$c.'/'.$m.'/'.$params.$page.$suffix;
		}else{
			return FP_SROOT.$c.'/'.$m.$page.$suffix;
		}
	}
}

/**
 * 生成一个 token [ cookie 模式 ]
 * @return 具体的值或者null
 */
function set_token(){
	$token = uniqid();
	set_cookie('__csrf_token__', $token);
	return $token;
}

/**
 * 获取 token [ cookie 模式 ]，并销毁
 * @return 具体的值或者null
 */
function get_token(){
	$token = get_cookie('__csrf_token__');
	remove_cookie('__csrf_token__');
	return $token;
}

/**
 * 去除空白字符
 * @param $str 需要替换的字符串
 * @return     替换后的结果
 */
function trim_all($str){
    $qian=array(" ","　","\t","\n","\r");
    $hou=array("","","","","");
    return str_replace($qian,$hou,$str); 
}

/**
 * 输出 option 选中状态
 * @param $val1 比对值1
 * @param $val2 比对值2
 */
function is_selected($val1, $val2){if($val1 == $val2){echo ' selected="selected"';}}

/**
 * 将数值转换为 select 菜单的 option
 * @param $data      数据数组
 * @param $currentId 默认选项对应的键
 */
function data_to_option($data, $currentId = 0){
	foreach($data as $k => $v){
		if($currentId == $k){
			echo "<option value=\"{$k}\" selected=\"selected\">{$v}</option>".PHP_EOL;
		}else{
			echo "<option value=\"{$k}\">{$v}</option>".PHP_EOL;
		}
	}
}

/** 
 * 规划缓存命名 
 * @param $name      缓存名称
 * @param $parameter 缓存影响参数
 * @param $isSuper   是否为全局缓存
 * @return 缓存名称
 */
function cache_name($name, $parameter = '', $isSuper = true){
	$cacheConfig = sc('cache');
	if(empty($cacheConfig)){throw new FastException('缓存设置错误');}
	$parameter   = is_array($parameter) ? implode('_', $parameter) : $parameter;
	$scope       = (defined('FP_C') && defined('FP_M')) ? FP_C.'_'.FP_M.'_' : '';
	$cacheName   = $isSuper ? $cacheConfig['pre'].$name.$parameter : $cacheConfig['pre'].$scope.$name.$parameter;
	if(empty($cacheConfig['name2md5'])){ return $cacheName; }
	return md5($cacheName);
}

/**
 * 图形验证码
 * ------------------------------------------------------------------
 * 模板里一行出图：<?php captcha()->img(); ?>
 * 表单校验：captcha()->check($input)
 * 自定义：captcha(array('length' => 4, 'width' => 100, 'height' => 36))
 */
function captcha($config = array()){
	return new \fast\tools\Captcha($config);
}

/**
 * 文件上传
 * ------------------------------------------------------------------
 * $res = upload()->one('file');
 * $res = upload(array('maxSize' => 5242880, 'exts' => array('jpg', 'pdf')))->upload();
 */
function upload($config = array()){
	return new \fast\tools\Upload($config);
}

/**
 * 图片处理
 * ------------------------------------------------------------------
 * image('public/upload/a.jpg')->thumb(600, 600)->save('public/upload/b.jpg');
 */
function image($src, $font = null){
	return new \fast\tools\Image($src, $font);
}

/**
 * Markdown 解析
 * ------------------------------------------------------------------
 * 模板里：<?php echo markdown()->parse($content); ?>
 * 带容器：<?php echo markdown()->html($content); ?>
 * 目录：  $md = markdown(); echo $md->parse($content); echo $md->toc();
 * 摘要：  <?php echo markdown()->excerpt($content, 120); ?>
 * 改配置：markdown(array('allowHtml' => true))
 */
function markdown($config = array()){
	return new \fast\tools\Markdown($config);
}

/**
 * 中间件管道
 * ------------------------------------------------------------------
 * 中间件约定一个方法：handle($request, \Closure $next)，返回 null 继续，
 * 返回 Response 或字符串则直接作为最终输出（管道短路）。
 * $middlewares 支持三种元素：类名、对象、闭包（闭包签名同上）。
 */
function middleware_pipeline($middlewares, $request, \Closure $core){
	if(empty($middlewares)){return $core();}
	$next = $core;
	foreach(array_reverse($middlewares) as $mw){
		$prev = $next;
		$next = function() use ($mw, $request, $prev){
			if($mw instanceof \Closure){
				return $mw($request, $prev);
			}
			if(is_string($mw)){
				if(!class_exists($mw)){throw new \FastException('中间件不存在：'.$mw);}
				$mw = new $mw();
			}
			if(is_object($mw) && method_exists($mw, 'handle')){
				return $mw->handle($request, $prev);
			}
			throw new \FastException('中间件必须实现 handle($request, \Closure $next)');
		};
	}
	return $next();
}

/**
 * 收集本次请求要执行的中间件
 * 顺序：全局 → 分组（按控制器名）→ 路由（controller/method）→ router.php 第三项 middleware
 */
function middleware_resolve($controller, $method, $router = array()){
	$conf = function_exists('sc') ? sc('middleware') : null;
	if(!is_array($conf)){$conf = array();}
	$list = array();
	$isList = (count($conf) > 0 && array_keys($conf) === range(0, count($conf) - 1));
	if($isList){
		$list = array_merge($list, $conf);
	}elseif(!empty($conf['global'])){
		$list = array_merge($list, (array)$conf['global']);
	}
	if(!empty($conf['group'][$controller])){
		$list = array_merge($list, (array)$conf['group'][$controller]);
	}
	if(!empty($conf['route'][$controller.'/'.$method])){
		$list = array_merge($list, (array)$conf['route'][$controller.'/'.$method]);
	}
	if(is_array($router) && isset($router['middleware'])){
		$list = array_merge($list, (array)$router['middleware']);
	}
	return $list;
}
