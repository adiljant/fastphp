<?php
/**
 * 框架引导：运行环境 + 错误/异常处理 + FastException 基类
 * FastPHP 2.x
 *
 * 由 functions.php 聚合引入，不要单独 require。
 *
 * 环境：入口文件写 define('FP_ENV', 'development') 或 'production'；
 *       未定义时按 production 处理（安全默认），FP_DEBUG / FP_SHOWERROR 由它推导。
 *       仍可显式 define FP_DEBUG / FP_SHOWERROR 覆盖（老入口文件继续有效）。
 */

// 运行环境
if (!defined('FP_ENV')) {
	define('FP_ENV', 'production');
}
if (!function_exists('fp_env_is_dev')) {
	function fp_env_is_dev()
	{
		return in_array(strtolower(FP_ENV), array('development', 'dev', 'local', 'testing', 'test'), true);
	}
}
if (!defined('FP_DEBUG')) {
	define('FP_DEBUG', fp_env_is_dev());
}
if (!defined('FP_SHOWERROR')) {
	define('FP_SHOWERROR', FP_DEBUG);
}

/* 错误及异常处理 */
error_reporting(E_ALL);
ini_set('display_errors', 'off');

/**
 * 输出统一 500 页面；应用可写 app/views/error/500.php 覆盖默认模板。
 * CLI 下只往 STDERR 写一行，不输出 HTML。
 */
function fp_error_page($title = '服务器开小差了')
{
	if (PHP_SAPI === 'cli') {
		fwrite(STDERR, 'FastPHP: ' . $title . PHP_EOL);
		return;
	}
	if (!headers_sent()) {
		$code = http_response_code();
		if ($code === false || $code < 400) {
			http_response_code(500);
		}
		if (!headers_sent()) {
			header('content-type: text/html; charset=utf-8');
		}
	}
	$view = '';
	if (defined('FP_PATH')) {
		$viewDir = defined('FP_VIEW') ? FP_VIEW : 'views';
		$view = FP_PATH . DIRECTORY_SEPARATOR . $viewDir . DIRECTORY_SEPARATOR . 'error' . DIRECTORY_SEPARATOR . '500.php';
	}
	if ($view !== '' && is_file($view)) {
		include $view;
		return;
	}
	include FP_IN . 'templates' . FP_DS . '500.php';
}

/**
 * 记录一条错误；同一位置同一消息只记一次，避免 handler 和 shutdown 重复落盘
 * @return bool
 */
function fp_log_error($type, $message, $file, $line)
{
	// @ 抑制的错误（error_reporting() === 0）不落盘，避免日志被噪音淹没
	if(error_reporting() === 0){
		return false;
	}
	$key = $type . '|' . $message . '|' . $file . '|' . $line;
	if (isset($GLOBALS['__fp_logged'][$key])) {
		return false;
	}
	$GLOBALS['__fp_logged'][$key] = true;
	// 正确分级：notice / warning / error（E_WARNING 不再被记成 error）
	if (in_array($type, array(E_DEPRECATED, E_USER_DEPRECATED, E_NOTICE, E_USER_NOTICE), true)) {
		$level = 'notice';
	} elseif (in_array($type, array(E_WARNING, E_USER_WARNING, E_CORE_WARNING, E_COMPILE_WARNING), true)) {
		$level = 'warning';
	} else {
		$level = 'error';
	}
	if (class_exists('fast\\Log')) {
		\fast\Log::write($level, $message, array(
			'request_id' => \fast\Log::requestId(),
			'code'       => $type,
			'file'       => $file,
			'line'       => $line,
		));
	}
	return true;
}

/**
 * 处理非 FastException 的 Throwable（Error / 其它 Exception）
 */
function fp_exception($e)
{
	if (class_exists('fast\\Log')) {
		\fast\Log::exception($e);
	}
	$message = $e->getMessage();
	$where   = $e->getFile() . ':' . $e->getLine();
	if (PHP_SAPI === 'cli') {
		fwrite(STDERR, '[' . get_class($e) . '] ' . $message . ' @ ' . $where . PHP_EOL);
		return;
	}
	if (!FP_SHOWERROR) {
		fp_error_page();
		exit;
	}
	if (FP_DEBUG) {
		echo '<pre style="padding:24px;color:#a12;font-size:14px;line-height:1.7;white-space:pre-wrap;">'
			. '[' . get_class($e) . '] ' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
			. "\n" . htmlspecialchars($where, ENT_QUOTES, 'UTF-8') . '</pre>';
		return;
	}
	echo '<pre style="padding:20px;color:#c00;">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</pre>';
}

function error_handler($code, $message, $file, $line)
{
	// 通知级错误只记录，不再整页中断
	$silent = array(E_DEPRECATED, E_USER_DEPRECATED, E_NOTICE, E_USER_NOTICE, E_WARNING, E_USER_WARNING);
	fp_log_error($code, $message, $file, $line);
	if (in_array($code, $silent, true)) {
		return true;
	}
	if (!FP_SHOWERROR) {
		return false;
	}
	if (!defined('systemErrors')) {
		define('systemErrors', json_encode(array($code, $message, $file, $line)));
	}
	if (!headers_sent()) {
		http_response_code(500);
	}
	include(FP_IN . 'templates' . FP_DS . 'error.php');
	exit;
}
set_error_handler('error_handler');

register_shutdown_function(function () {
	$error = error_get_last();
	if (empty($error)) {
		return;
	}
	// 只接管致命错误，避免普通告警在页面末尾再渲染一次错误页
	$fatal = array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR);
	if (!in_array($error['type'], $fatal, true)) {
		return;
	}
	fp_log_error($error['type'], $error['message'], $error['file'], $error['line']);
	if (defined('systemErrors')) {
		return;
	}
	if (PHP_SAPI === 'cli') {
		fwrite(STDERR, '[Fatal] ' . $error['message'] . ' @ ' . $error['file'] . ':' . $error['line'] . PHP_EOL);
		return;
	}
	if (!FP_SHOWERROR) {
		fp_error_page();
		return;
	}
	define('systemErrors', json_encode(array($error['type'], $error['message'], $error['file'], $error['line'])));
	if (!headers_sent()) {
		http_response_code(500);
	}
	include(FP_IN . 'templates' . FP_DS . 'error.php');
});

class FastException extends Exception
{
	public function showBug()
	{
		if (class_exists('fast\\Log')) {
			\fast\Log::exception($this);
		}
		if (FP_DEBUG) {
			include FP_IN . 'templates' . FP_DS . 'debug.php';
			return;
		}
		if (FP_SHOWERROR) {
			echo '<pre style="padding:20px;color:#c00;">' . htmlspecialchars($this->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>';
			return;
		}
		fp_error_page();
		exit;
	}
}
