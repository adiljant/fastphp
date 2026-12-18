<?php
/**
 * 自动加载：文件定位、验证器解析、类自动加载注册
 * FastPHP 2.x
 *
 * 由 functions.php 聚合引入，注册一次即可。
 */
/* 框架类文件自动加载 */
// 说明：一律 require_once。模型文件常被 "app\model\X" 自动加载与 model() 各 require 一次，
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
	$snake = strpos($name, '/') === false ? strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $name)) : $name;
	$cands = array($name, lcfirst($name), strtolower($name), $snake);
	$cands = array_unique($cands);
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
 *   app/controller/index.php    → class Index extends Base
 *   app/model/article.php       → class Article extends Model
 *   app/validate/article.php    → class Article extends Validate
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
 * 解析验证器：app/validate/<name>.php，类名一律不带 Validate 后缀
 * ------------------------------------------------------------------
 * 写法一（推荐）命名空间类：
 *   namespace app\validate;
 *   class User extends \fast\tools\Validate{ ... }
 *   —— 模型也叫 User 时用这种写法，两个同名类靠命名空间隔离
 * 写法二（类）全局类：
 *   class User extends Validate{ ... }
 *   —— 要求全局没有同名类（否则会撞车，框架会提前抛 FastException 提示）
 * 写法三（返回）不声明类：
 *   文件里 return 一个 Validate 实例或规则数组
 *
 * @param string $name 验证器名：user / User / app\validate\User 都可以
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
	// 应用目录里没有时回落到公共验证器 common/validate
	if(!$file && defined('FP_COMMON')){
		$cdir = FP_COMMON.'/'.FP_VALIDATOR;
		$file = find_file($cdir, $short);
		if(!$file && $base !== $short){$file = find_file($cdir, $base);}
	}
	if(!$file){return null;}

	static $mode = array();          // 文件 → 'class' | 'return'，避免重复 include 触发类重复声明
	// 只认「当前解析到的那个目录」命名空间，避免应用文件是返回写法时误取同名的公共类
	$isCommon = defined('FP_COMMON') && strpos($file, FP_COMMON) === 0;
	$prefix   = $isCommon ? 'common\\validate\\' : 'app\\validate\\';
	$cands = array(
		$prefix.$base,
		$prefix.$short,
		$base,
		$short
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
		if(defined('FP_COMMON') && find_file(FP_COMMON.'/model', $base)){$clash = true;}
		foreach(array($base, $short) as $c){
			if(class_exists($c, false)){$clash = true; break;}
		}
		if($clash){
			$nsHint = (defined('FP_COMMON') && strpos($file, FP_COMMON) === 0) ? 'common\\validate' : 'app\\validate';
			throw new \FastException(
				'验证器 '.$short.' 与已有的类或模型同名：请在 '.$file.' 顶部加一行 '
				.'namespace '.$nsHint.'; 并把继承写成 extends \\fast\\tools\\Validate'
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
	// 公共应用命名空间 common\...：与浏览器访问的是哪个应用无关，永远落在 FP_COMMON（默认 <站点根>/common）
	//   common\controller\Base  → common/controller/Base.php
	//   common\model\User       → common/model/User.php
	//   common\validate\User    → common/validate/User.php
	//   common\middleware\Auth  → common/middleware/Auth.php
	//   common\command\Backup   → common/command/Backup.php
	//   common\Service          → common/Service.php
	if(stripos($className, 'common\\') === 0){
		$base = defined('FP_COMMON') ? FP_COMMON : (defined('FP_IN') ? dirname(FP_IN).'/common' : 'common');
		$rest = substr($className, 7);
		$pos  = strpos($rest, '\\');
		if($pos !== false){
			$group = substr($rest, 0, $pos);
			$short = substr($rest, $pos + 1);
			$map   = array(
				'controller' => (defined('FP_CONTROLLER') ? FP_CONTROLLER : 'controller'),
				'model'      => (defined('FP_MODEL') ? FP_MODEL : 'model'),
				'validate'   => (defined('FP_VALIDATOR') ? FP_VALIDATOR : 'validate'),
				'middleware' => 'middleware',
				'command'    => 'command'
			);
			if(isset($map[$group])){
				$fileUri = find_file($base.'/'.$map[$group], $short);
				if($fileUri){require_once $fileUri;}
				return;
			}
		}
		$fileUri = find_file($base, $rest);
		if($fileUri){require_once $fileUri;}
		return;
	}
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
				'model'       => (defined('FP_MODEL') ? FP_PATH.'/'.FP_MODEL : FP_PATH.'/model'),
				'validate'    => (defined('FP_VALIDATOR') ? FP_PATH.'/'.FP_VALIDATOR : FP_PATH.'/validate'),
				'middleware'  => FP_PATH.'/middleware'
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
			FP_PATH.'/'.(defined('FP_MODEL') ? FP_MODEL : 'model'),
			FP_PATH.'/'.(defined('FP_CONTROLLER') ? FP_CONTROLLER : 'controller'),
			FP_PATH.'/'.(defined('FP_VALIDATOR') ? FP_VALIDATOR : 'validate')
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
	if(stripos($className, 'fast\\') === 0){
		$short   = substr($className, strlen('fast\\'));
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
