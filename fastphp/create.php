<?php
/**
 * 项目基础构建
 * @link      https://fastphp.hawaskar.com
 * @copyright Copyright (c) 2010-2018 FastPHP.
 * @license   https://fastphp.hawaskar.com/license
 * @author    haijun liu mail:5213606@qq.com
 * @version   2.3.0
 */
function create_app(){
	// 目录常量按需回退：CLI 或精简测试里没有定义也不会 Undefined constant
	$defaults = array(
		'FP_CONTROLLER'   => 'controller',
		'FP_MODEL'        => 'model',
		'FP_VALIDATOR'    => 'validate',
		'FP_VIEW'         => 'views',
		'FP_LANG_PACKAGE' => 'lang',
		'FP_CONF_DIR'     => 'config',
		'FP_VIEW_TYPE'    => 'dir'
	);
	foreach($defaults as $k => $v){
		if(!defined($k)){define($k, $v);}
	}
	//公共应用目录：与具体应用无关的公共代码，只在缺失时生成
	create_common();
	//创建外层目录
	mkdir(FP_PATH, 0777, true);
	create_app_index_html(FP_PATH);
	//创建控制器
	mkdir(FP_PATH.'/'.FP_CONTROLLER, 0777, true);
	create_app_index_html(FP_PATH.'/'.FP_CONTROLLER);
	create_app_index_controller();
	//创建视图
	mkdir(FP_PATH.'/'.FP_VIEW, 0777, true);
	create_app_index_html(FP_PATH.'/'.FP_VIEW);
	create_app_index_view();
	//创建模型目录（单数，与 ThinkPHP 一致）
	mkdir(FP_PATH.'/'.FP_MODEL, 0777, true);
	create_app_index_html(FP_PATH.'/'.FP_MODEL);
	//创建验证器目录（2.0：控制器 / 模型 / 验证器统一「只写类名、不带后缀」）
	mkdir(FP_PATH.'/'.FP_VALIDATOR, 0777, true);
	create_app_index_html(FP_PATH.'/'.FP_VALIDATOR);
	//创建语言包
	mkdir(FP_PATH.'/'.FP_LANG_PACKAGE, 0777, true);
	create_app_index_html(FP_PATH.'/'.FP_LANG_PACKAGE);
	create_app_lang();
	//创建应用配置目录（app/config/，同名键覆盖全局 config/）
	mkdir(FP_PATH.'/'.FP_CONF_DIR, 0777, true);
	create_app_index_html(FP_PATH.'/'.FP_CONF_DIR);
	create_app_config();
	//路由文件
	file_put_contents(FP_PATH.'/router.php', '<?php return array();?>');
	//伪静态文件（写到站点根目录；已存在则保留用户的版本）
	if(!is_file(FP_ROOT.FP_DS.'.htaccess')){
	file_put_contents(FP_ROOT.FP_DS.'.htaccess', '<IfModule mod_rewrite.c>
RewriteEngine on
RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^(.*)$ ./index.php?pathInfo=$1 [QSA,PT,L]
</IfModule>');
	}
}

function create_app_index_html($dir){
	file_put_contents($dir.'/index.html', '<html></html>');
}

/**
 * 创建公共应用目录 common/
 * ------------------------------------------------------------------
 * 供 app / admin / api 共用的控制器基类、模型、验证器、中间件、命令、
 * 语言包、配置与函数。只在目录缺失时生成，已有内容不覆盖。
 * 该目录位于 Web 根之外，不对应任何 URL。
 */
function create_common(){
	if(!defined('FP_COMMON')){return;}
	if(is_dir(FP_COMMON)){return;}
	mkdir(FP_COMMON, 0777, true);
	create_app_index_html(FP_COMMON);
	// 公共控制器基类
	mkdir(FP_COMMON.'/'.FP_CONTROLLER, 0777, true);
	create_app_index_html(FP_COMMON.'/'.FP_CONTROLLER);
	file_put_contents(FP_COMMON.'/'.FP_CONTROLLER.'/Base.php', '<?php
namespace common\controller;

use fast\Controller;

/**
 * 公共基础控制器
 * 多个应用共用的登录检查、公共方法写在这里
 *     namespace app\controller;
 *     class Index extends \common\controller\Base {}
 */
class Base extends Controller {
}');
	// 模型 / 验证器 / 中间件 / 命令 / 语言包 / 配置
	foreach(array(FP_MODEL, FP_VALIDATOR, 'middleware', 'command', FP_LANG_PACKAGE, FP_CONF_DIR) as $sub){
		mkdir(FP_COMMON.'/'.$sub, 0777, true);
		create_app_index_html(FP_COMMON.'/'.$sub);
	}
	// 公共函数（只有本文件存在时才会被载入）
	file_put_contents(FP_COMMON.'/functions.php', '<?php
/**
 * 公共函数：框架启动时自动载入，所有应用可直接调用
 */
// function price_format($value){ return number_format((float)$value, 2, \'.\', \',\'); }');
	file_put_contents(FP_COMMON.'/'.FP_LANG_PACKAGE.'/zh.php', "<?php\nreturn array();\n");
	file_put_contents(FP_COMMON.'/'.FP_CONF_DIR.'/app.php', '<?php
/**
 * 公共配置：对所有应用生效
 * 优先级：出厂默认 < common/config < 站点根 config/ < 应用 app/config/
 */
return array();');
}

function create_app_index_controller(){
	/* 2.0：控制器类名就是 Index，不加 Controller 后缀；
	   文件仍叫 index.php，自动加载会按大小写回退找到它。 */
	$str = '<?php
namespace app\controller;

/*
FastPHP 轻快的实力派！

控制器命名：文件 app/controller/index.php，类 class Index extends Base
*/
class Index extends Base{

	//__init 函数会在控制器被创建时自动运行用于初始化工作，如果您要使用它，请按照以下格式编写代码即可：
	/*
	public function __init(){
		parent::__init();
		//your code ......
	}
	*/
	public function index(){
		//系统会自动调用视图 index/index.php
	}

}';
	file_put_contents(FP_PATH.'/'.FP_CONTROLLER.'/index.php', $str);
	create_app_base_controller();
}

function create_app_base_controller(){
	$str = '<?php
namespace app\controller;

use fast\Controller;

/**
 * 应用基础控制器
 * 登录检查、公共方法写在这里，所有控制器继承它
 */
class Base extends Controller {
}';
	file_put_contents(FP_PATH.'/'.FP_CONTROLLER.'/Base.php', $str);
}

function create_app_index_view(){
	$str = '<?php if(!defined(\'FP_VERSION\')){exit;}?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>welcome to FastPHP</title>
</head>
<body>
	<div style="font-size:22px; line-height:1.8em; font-family:微软雅黑; padding:100px;">
		<span style="font-size:60px; font-family:微软雅黑;">(: </span><br />
		Welcome to FastPHP ! <a href="https://fastphp.hawaskar.com" target="_blank">访问官网</a>
	</div>
</body>
</html>';
	if(FP_VIEW_TYPE == 'file'){
		file_put_contents(FP_PATH.'/'.FP_VIEW.'/index_index.php', $str);
	}else{
		mkdir(FP_PATH.'/'.FP_VIEW.'/index', 0777, true);
		file_put_contents(FP_PATH.'/'.FP_VIEW.'/index/index.php', $str);
	}
}

function create_app_lang(){
	$str = "<?php
return array(
	'APP_NAME'     => 'FastPHP',
);";
	file_put_contents(FP_PATH.'/'.FP_LANG_PACKAGE.'/zh.php', $str);
}

function create_app_config(){
	$str = '<?php
/**
 * 应用配置：同名键覆盖全局 config/ 下的值
 *
 * 例：
 *   return array(
 *       \'view\' => array(\'layout\' => \'main\'),
 *       \'db\'   => array(\'port\' => 3307),
 *   );
 */
return array();';
	if(!is_file(FP_PATH.'/'.FP_CONF_DIR.'/app.php')){
		file_put_contents(FP_PATH.'/'.FP_CONF_DIR.'/app.php', $str);
	}
}
