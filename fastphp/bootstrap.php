<?php
/**
 * 框架引导：错误/异常处理 + FastException 基类
 * FastPHP 2.x
 *
 * 由 functions.php 聚合引入，不要单独 require。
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
