<?php
/**
 * 全局助手函数：配置、路由、数据库、请求响应、会话 Cookie、视图/缓存等
 * FastPHP 2.x
 *
 * 由 functions.php 聚合引入；函数定义顺序不影响调用。
 */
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
 * @return \fast\tools\Table 单表查询对象
 */
function db($tableName, $configName = 'db'){
	$conf = sc($configName);
	if(empty($conf)){throw new FastException("数据库配置 {$configName} 不存在");}
	return fast\tools\Table::getInstance($conf, $tableName, $configName);
}

/**
 * 功能 : 获取一个模型
 * 从应用目录 app/model 加载（也支持 app\model\Xxx 全名）
 * @param $modelName  模型名称
 * @return 模型对象
 */
function model($modelName){
	$class = trim($modelName, '\\');
	if(strpos($class, '\\') !== false){
		if(!class_exists($class)){throw new FastException("模型 {$class} 不存在");}
		return new $class();
	}
	$dir = defined('FP_MODEL') ? FP_PATH.'/'.FP_MODEL : FP_PATH.'/model';
	$file = find_file($dir, $class);
	if($file){require_once $file;}
	$ns = 'app\\model\\'.$class;
	if(class_exists($ns, false)){return new $ns();}
	// 应用里没有时回落到公共模型 common/model（应用有同名文件时一律以应用为准）
	if(defined('FP_COMMON') && !$file){
		$cdir  = FP_COMMON.'/'.(defined('FP_MODEL') ? FP_MODEL : 'model');
		$cfile = find_file($cdir, $class);
		if($cfile){require_once $cfile;}
		$cns = 'common\\model\\'.$class;
		if(class_exists($cns, false)){return new $cns();}
	}
	if(class_exists($class, false)){return new $class();}
	throw new FastException("模型 {$class} 不存在，请放在 app/model 或 common/model 目录下");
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
 * validate('article')                  —— 加载 app/validate/article.php 的 class Article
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
 * 读取控制器方法上的请求方法属性
 * 支持 #[Get] / #[Post] / #[Put] / #[Delete] / #[Patch] / #[Options] / #[Head]
 * 以及 #[Method('GET', 'POST')]，返回大写方法数组；PHP 7 返回空数组
 * @param string $class  控制器类名
 * @param string $method 方法名
 * @return array
 */
function method_attribute_methods($class, $method){
	if(PHP_VERSION_ID < 80000){return array();}
	try{
		$ref = new \ReflectionMethod($class, $method);
	}catch(\ReflectionException $e){
		return array();
	}
	$prefix = 'fast\\tools\\attribute\\';
	$out    = array();
	foreach($ref->getAttributes() as $attr){
		$name = $attr->getName();
		// 只认框架自己的属性，避免和第三方同名属性（如路由库的 Get）冲突
		if(strpos($name, $prefix) !== 0){continue;}
		$short = strtolower(substr($name, strlen($prefix)));
		if($short === 'method'){
			foreach($attr->getArguments() as $arg){
				foreach((array)$arg as $m){
					if(!is_string($m) || $m === ''){continue;}
					$m = strtoupper($m);
					if(!in_array($m, $out, true)){$out[] = $m;}
				}
			}
		}elseif(in_array($short, array('get', 'post', 'put', 'delete', 'patch', 'options', 'head'), true)){
			$m = strtoupper($short);
			if(!in_array($m, $out, true)){$out[] = $m;}
		}
	}
	return $out;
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
			// 路由请求方法限制：'login' => array('Auth','login', array('method' => 'post'))
			// 支持单个 'post' 或多个 array('get','post')，支持 _method 覆盖
			if(!empty($extra['method'])){
				$methods = array_map('strtoupper', (array)$extra['method']);
				$current = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
				if(!empty($_POST['_method'])){$current = strtoupper($_POST['_method']);}
				if(!in_array($current, $methods, true)){
					http_response_code(405);
					throw new \FastException('请求方式不允许，需要 '.implode('/', $methods));
				}
				unset($extra['method']);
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
 * 文件层之上还有一层「运行时覆盖」，由 config_set() 写入、config_reset() 撤销
 * @param $key1 配置名称1（如 'db'），为空时返回全部配置
 * @param $key2 配置名称2（如 'host'）
 * @return 对应配置值
 */
function sc($key1 = null, $key2 = null){
	static $base = null;
	if($base === null){
		$sep  = defined('FP_DS') ? FP_DS : DIRECTORY_SEPARATOR;
		$root = defined('FP_ROOT') ? FP_ROOT : dirname(FP_IN);

		// 1. 出厂默认：fastphp/config.php（升级时整目录覆盖，不改）
		$base = is_file(FP_IN.'config.php') ? (array)config_file_value(FP_IN.'config.php') : array();

		// 2. 公共配置：<站点根>/common/config，对所有应用有效（优先级低于站点根 config/）
		if(defined('FP_COMMON')){
			$base = array_replace_recursive($base, config_load(FP_COMMON.$sep.'config'));
		}

		// 3. 全局配置：项目根目录 config/，对所有应用有效
		$base = array_replace_recursive($base, config_load($root.$sep.'config'));

		// 4. 应用配置：入口应用目录下的 config/（以及 2.0 单文件 config.php，兼容老项目）
		if(defined('FP_PATH')){
			if(is_file(FP_PATH.$sep.'config.php')){
				$appConf = config_file_value(FP_PATH.$sep.'config.php');
				if(is_array($appConf)){
					$base = array_replace_recursive($base, $appConf);
				}
			}
			$base = array_replace_recursive($base, config_load(FP_PATH.$sep.'config'));
		}
	}
	$runtime = &fp_config_runtime();
	// 只有显式写过运行时配置才做合并，平时这条路径零开销
	$config  = empty($runtime) ? $base : array_replace_recursive($base, $runtime);
	if(is_null($key1)){return $config;}
	if(is_null($key2)){if(isset($config[$key1])){return $config[$key1];} return null;}
	if(isset($config[$key1][$key2])){return $config[$key1][$key2];}
	return null;
}

/**
 * 运行时配置覆盖层（内部使用）
 * 返回引用，config_set() / config_reset() 才能直接写入
 * @return array
 */
function &fp_config_runtime()
{
	static $runtime = array();
	return $runtime;
}

/**
 * 运行时写配置（ThinkPHP Config::set 风格，支持点语法）
 * ------------------------------------------------------------------
 * 只改当前请求内存里的覆盖层，不写任何配置文件；请求结束即失效。
 * 生效范围：之后所有 sc() / config() 调用；已经 new 出来的对象
 * （Upload、Captcha 等在构造时合并过配置）不会回溯。
 * 数组值按「深度合并」处理，不会整体替换上一层配置。
 *
 *     config_set('view.jump', 'admin/app/views/jump.php');
 *     config_set(array('cache.type' => 'redis', 'log.level' => 'error'));
 *     config_set('view.jump', null, true);          // 撤销覆盖，回落到文件值
 *
 * @param string|array $key    配置名（点语法），传数组表示批量写入
 * @param mixed        $value  新的值
 * @param bool         $remove true 表示撤销这条覆盖（此时 $value 忽略）
 * @return mixed 写入前的有效值；批量写入时返回「键 => 旧值」的数组
 */
function config_set($key, $value = null, $remove = false)
{
	if(is_array($key)){
		$old = array();
		foreach($key as $k => $v){
			$old[$k] = config_set($k, $v, $remove);
		}
		return $old;
	}
	$key = (string)$key;
	if($key === ''){return null;}
	$old     = config($key);
	$runtime = &fp_config_runtime();
	$path    = explode('.', $key);
	$leaf    = array_pop($path);

	if($remove){
		$ref = &$runtime;
		foreach($path as $seg){
			if(!isset($ref[$seg]) || !is_array($ref[$seg])){return $old;}
			$ref = &$ref[$seg];
		}
		if(isset($ref[$leaf])){unset($ref[$leaf]);}
		return $old;
	}

	$ref = &$runtime;
	foreach($path as $seg){
		if(!isset($ref[$seg]) || !is_array($ref[$seg])){$ref[$seg] = array();}
		$ref = &$ref[$seg];
	}
	$ref[$leaf] = $value;
	return $old;
}

/**
 * 清空运行时配置覆盖
 * ------------------------------------------------------------------
 * 不传参数清空全部；传配置名（支持点语法、数组）只撤销指定项。
 * CLI 常驻进程、测试用例之间务必调用，避免上一条命令的覆盖残留。
 *
 * @param string|array|null $key
 * @return bool
 */
function config_reset($key = null)
{
	if(is_null($key)){
		$runtime = &fp_config_runtime();
		$runtime = array();
		return true;
	}
	foreach((array)$key as $k){
		config_set($k, null, true);
	}
	return true;
}

/**
 * 在独立作用域里 include 一个配置文件并返回其结果
 * ------------------------------------------------------------------
 * 配置文件是普通 PHP 代码，里面可能出现 $conf / $key / $val 这类变量；
 * 直接在同一作用域 include 会覆盖调用方的局部变量（配置加载就会丢项），
 * 所以统一走这个函数，让 include 只发生在函数作用域内。
 *
 * @param string $file
 * @return mixed
 */
function config_file_value($file){
	return include $file;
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
		$val = config_file_value($file);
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
 * 写一条日志（等价于 \fast\Log::write，配置见 config/log.php）
 * @param string $level   debug/info/notice/warning/error/critical
 * @param mixed  $message
 * @param array  $context
 * @return bool
 */
function log_write($level, $message, $context = array()){
	if(!class_exists('fast\\Log')){return false;}
	return \fast\Log::write($level, $message, $context);
}

/**
 * 写 info 日志
 */
function log_info($message, $context = array()){
	return log_write('info', $message, $context);
}

/**
 * 写 warning 日志
 */
function log_warning($message, $context = array()){
	return log_write('warning', $message, $context);
}

/**
 * 写 error 日志
 */
function log_error($message, $context = array()){
	return log_write('error', $message, $context);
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
 * 按 config/session.php 设置 session cookie 参数（HttpOnly / SameSite / Secure / path / domain / lifetime）
 * 与 fast\Session 门面共用同一份逻辑，保证无论走哪个入口启动 session，安全属性都一致生效。
 * 每个请求只执行一次；headers 已输出时跳过（此时 session 本身也无法正常启动）。
 */
function fp_session_cookie_params(){
	static $done = false;
	if($done){return;}
	$done = true;
	if(headers_sent()){return;}
	$conf = function_exists('sc') ? sc('session') : null;
	if(!is_array($conf)){$conf = array();}
	$defaults = array(
		'lifetime'  => 0,
		'path'      => '/',
		'domain'    => '',
		'secure'    => false,
		'httponly'  => true,
		'samesite'  => 'Lax'
	);
	$conf   = array_merge($defaults, $conf);
	$params = session_get_cookie_params();
	$life   = isset($conf['lifetime']) ? (int)$conf['lifetime'] : $params['lifetime'];
	$path   = (isset($conf['path']) && $conf['path'] !== '') ? $conf['path'] : $params['path'];
	$domain = isset($conf['domain']) ? $conf['domain'] : $params['domain'];
	// 显式 secure=true，或当前是 HTTPS 请求时自动置 true
	$secure = !empty($conf['secure']) || (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off');
	$http   = array_key_exists('httponly', $conf) ? (bool)$conf['httponly'] : true;
	$same   = (isset($conf['samesite']) && $conf['samesite'] !== '') ? $conf['samesite'] : 'Lax';
	if(PHP_VERSION_ID >= 70300){
		session_set_cookie_params(array(
			'lifetime' => $life,
			'path'     => $path,
			'domain'   => $domain,
			'secure'   => $secure,
			'httponly' => $http,
			'samesite' => $same
		));
	}else{
		session_set_cookie_params($life, $path, $domain, $secure, $http);
	}
}

/**
 * 开启 session
 */
function start_session(){
	fp_session_cookie_params();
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
	if(session_status() !== PHP_SESSION_ACTIVE){fp_session_cookie_params(); session_start();}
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
	if(session_status() !== PHP_SESSION_ACTIVE){fp_session_cookie_params(); session_start();}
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
 * @param $expire 有效时间（秒，加到当前时间上）
 * @param $path   作用路径
 * @param $domain 作用域
 * @param $secure 仅 HTTPS（null 取 config/cookie.php）
 * @param $httpOnly 禁止 JS 读取（null 取 config/cookie.php，默认 true）
 * @param $sameSite Lax / Strict / None（null 取 config/cookie.php，默认 Lax）
 */
function set_cookie($name, $val, $expire = 31536000, $path = null, $domain = null, $secure = null, $httpOnly = null, $sameSite = null){
	$conf = function_exists('sc') ? sc('cookie') : null;
	if(!is_array($conf)){$conf = array();}
	$path     = ($path === null)     ? (isset($conf['path']) ? $conf['path'] : '/') : $path;
	$domain   = ($domain === null)   ? (isset($conf['domain']) ? $conf['domain'] : '') : $domain;
	$secure   = ($secure === null)   ? !empty($conf['secure']) : (bool)$secure;
	$httpOnly = ($httpOnly === null) ? (array_key_exists('httponly', $conf) ? (bool)$conf['httponly'] : true) : (bool)$httpOnly;
	$sameSite = ($sameSite === null) ? (isset($conf['samesite']) ? $conf['samesite'] : 'Lax') : $sameSite;
	$expire   = (int)$expire + time();
	if(PHP_VERSION_ID >= 70300){
		@setcookie($name, $val, array(
			'expires'  => $expire,
			'path'     => $path,
			'domain'   => $domain,
			'secure'   => $secure,
			'httponly' => $httpOnly,
			'samesite' => $sameSite
		));
	}else{
		@setcookie($name, $val, $expire, $path, $domain, $secure, $httpOnly);
	}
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
	$conf = function_exists('sc') ? sc('cookie') : null;
	$path = (is_array($conf) && isset($conf['path'])) ? $conf['path'] : '/';
	setcookie($name, 'null', time() - 1000, $path);
}

/**
 * 获取语言
 * @param $key 语言包键名称
 * @return 具体的值或者null 
 */
function lang($key){
	static $Lang = null;
	if(is_null($Lang)){
		// 语言名只能由字母组成（安全修复：cookie 可控，直接拼路径存在任意文件包含漏洞）
		$langName = empty($_COOKIE['fastphp_lang']) ? 'zh' : $_COOKIE['fastphp_lang'];
		if(!is_string($langName) || !preg_match('/^[A-Za-z]{2,8}$/', $langName)){$langName = 'zh';}
		// 公共语言包先读，应用语言包后读：同键时应用覆盖公共
		$files = array();
		if(defined('FP_COMMON')){$files[] = FP_COMMON.'/'.FP_LANG_PACKAGE.'/'.$langName.'.php';}
		$files[] = FP_PATH.'/'.FP_LANG_PACKAGE.'/'.$langName.'.php';
		$Lang = array();
		$found = false;
		foreach($files as $langFile){
			if(!is_file($langFile)){continue;}
			$found = true;
			$pack = config_file_value($langFile);
			if(is_array($pack)){$Lang = array_merge($Lang, $pack);}
		}
		if(!$found){throw new FastException('语言包文件不存在');}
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

/**
 * 生成密码哈希（password_hash 封装，自动加盐、算法随 PHP 版本升级）
 * @param string $password 明文密码
 * @return string|false
 */
function hash_password($password){
	return password_hash((string)$password, PASSWORD_DEFAULT);
}

/**
 * 校验密码是否与哈希匹配（hash_equals 防时序攻击）
 * @param string $password 明文密码
 * @param string $hash     hash_password() 生成的哈希
 * @return bool
 */
function check_password($password, $hash){
	if(!is_string($hash) || $hash === ''){return false;}
	return password_verify((string)$password, $hash);
}

/**
 * 访问限流：同一 key 在 window 秒内最多 limit 次
 * 登录、验证码发送、接口防刷等场景用；命中返回 true（放行），超限返回 false
 * @param string $key    限流标识（如 'login:'.$ip）
 * @param int    $limit  窗口内最大次数
 * @param int    $window 窗口秒数
 * @return bool
 */
function throttle_hit($key, $limit = 5, $window = 60){
	return \fast\tools\Throttle::hit($key, $limit, $window);
}

/**
 * 清除某个 key 的限流计数
 */
function throttle_clear($key){
	return \fast\tools\Throttle::clear($key);
}

/**
 * 查询某个 key 当前窗口内的已用次数
 */
function throttle_attempts($key){
	return \fast\tools\Throttle::attempts($key);
}
