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
 * 输出统一 500 页面；应用可写 <应用目录>/views/error/500.php 覆盖默认模板
 * （多应用布局下 admin/api 各自可写自己的 views/error/500.php）。
 * CLI 下只往 STDERR 写一行，不输出 HTML。
 *
 * 2.7.2：$title 统一转义后再交给模板，模板内直接输出 $title 即可（M-1）。
 */
function fp_error_page($title = '服务器开小差了')
{
	$title = trim((string)$title);
	if ($title === '') {
		$title = '服务器开小差了';
	}
	if (PHP_SAPI === 'cli') {
		fwrite(STDERR, 'FastPHP: ' . $title . PHP_EOL);
		return;
	}
	// 对调用方传入的标题统一做一次转义，模板里不再重复转义
	$title = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
	// 被 @ 抑制或 error_reporting 已关闭的级别不落盘，避免日志被噪音淹没。
	// PHP 8 起 @ 下 error_reporting() 返回的不是 0（而是 E_ERROR|E_CORE_ERROR|…），
	// 必须按位判断当前级别是否被启用，不能再写 === 0。
	if(!(error_reporting() & $type)){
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
 * 输出 JSON 错误体；结构与 FastException::showBug() / renderResult() 保持一致
 * （2.7.2 M-6：非 FastException 的错误在 JSON 请求下也返回 JSON 而不是 HTML 500 页）
 */
function fp_json_error($code, $message)
{
	if (!headers_sent()) {
		$current = http_response_code();
		if ($current === false || $current < 400) {
			http_response_code((int)$code >= 400 ? (int)$code : 500);
		}
		header('Content-Type: application/json; charset=utf-8');
	}
	echo json_encode(
		array(
			'code' => (int)$code >= 400 ? (int)$code : 500,
			'msg'  => $message,
			'data' => null,
		),
		JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
	);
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
	if (fp_wants_json()) {
		fp_json_error(500, FP_SHOWERROR ? $message : '服务器开小差了');
		exit;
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
	if (fp_wants_json()) {
		fp_json_error(500, FP_SHOWERROR ? $error['message'] : '服务器开小差了');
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

/**
 * 判断当前请求是否期望 JSON 响应（与 Access::wantsJson / Controller::wantsJson 保持一致）。
 * FP_API 开启、XHR、Accept 含 application/json、JSON Content-Type 均视为 JSON。
 */
function fp_wants_json()
{
	if (defined('FP_API') && FP_API) {
		return true;
	}
	if (defined('FP_AUTO_DISPLAY') && !FP_AUTO_DISPLAY) {
		return true;
	}
	if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])
		&& strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
		return true;
	}
	if (isset($_SERVER['HTTP_ACCEPT']) && stripos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
		return true;
	}
	if (isset($_SERVER['CONTENT_TYPE']) && stripos($_SERVER['CONTENT_TYPE'], 'application/json') !== false) {
		return true;
	}
	return false;
}

class FastException extends Exception
{
	/**
	 * 携带的 HTTP 状态码（由构造第 2 参传入，缺省 500）
	 */
	private $httpCode = 500;

	public function __construct($message = '', $code = 0, $previous = null)
	{
		// $code 是 HTTP 状态码语义（Access::deny / 路由方法限制都这样用），
		// Exception 原生的 $code 是错误码，这里取正值作为 HTTP 码，避免与原生 0 混淆。
		$this->httpCode = (int)$code > 0 ? (int)$code : 500;
		parent::__construct($message, $code, $previous);
	}

	public function getHttpCode()
	{
		return $this->httpCode;
	}

	public function showBug()
	{
		if (class_exists('fast\\Log')) {
			\fast\Log::exception($this);
		}
		// 1) 尊重异常携带的 HTTP 状态码：401 / 403 / 404 等不再被一律渲染成 500
		if (PHP_SAPI !== 'cli' && !headers_sent()) {
			http_response_code($this->httpCode);
		}
		// 2) 内容协商：期望 JSON 的请求（FP_API / ajax / Accept: application/json）
		//    返回 JSON 错误体，结构与 renderResult 一致，前端无需特殊处理。
		if (PHP_SAPI !== 'cli' && fp_wants_json()) {
			if (!headers_sent()) {
				header('Content-Type: application/json; charset=utf-8');
			}
			echo json_encode(
				array(
					'code' => $this->httpCode,
					'msg'  => $this->getMessage(),
					'data' => null,
				),
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			);
			exit;
		}
		if (FP_DEBUG) {
			include FP_IN . 'templates' . FP_DS . 'debug.php';
			return;
		}
		if (FP_SHOWERROR) {
			echo '<pre style="padding:20px;color:#c00;">' . htmlspecialchars($this->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>';
			return;
		}
		// fp_error_page() 内部会统一转义标题，这里传原始消息即可，避免二次转义
		fp_error_page($this->httpCode >= 500 ? '服务器开小差了' : $this->getMessage());
		exit;
	}
}
