<?php
/**
 * 文件日志
 * FastPHP 2.x
 *
 * 按日期分文件写入（storage/logs/2026-12-13.log），配置见 config/log.php。
 * 日志写入失败一律静默，不影响主流程；跨进程并发用 LOCK_EX 追加。
 *
 * 用法：
 *   \fast\Log::info('用户登录', array('uid' => 12));
 *   \fast\Log::error('支付回调失败', array('order' => 'A1001'));
 *   \fast\Log::exception($e);            // 记录异常：消息 + 文件行号 + 前 5 层调用栈
 *   \fast\Log::clean();                  // 清理超过 keepDays 的日志
 */
namespace fast;

class Log
{
	/** 级别权重，配置里的 level 是最低记录级别 */
	const LEVELS = array(
		'debug'     => 0,
		'info'      => 1,
		'notice'    => 2,
		'warning'   => 3,
		'error'     => 4,
		'critical'  => 5,
		'alert'     => 6,
		'emergency' => 7,
	);

	protected static $config    = null;
	protected static $requestId = null;
	protected static $writing   = false;

	/**
	 * 读取日志配置（config/log.php，缺省值兜底）
	 * @param string|null $key
	 * @return mixed
	 */
	public static function conf($key = null)
	{
		if (static::$config === null) {
			$cfg = function_exists('config') ? config('log') : null;
			if (!is_array($cfg)) {
				$cfg = array();
			}
			$defaults = array(
				'enabled'  => true,
				'level'    => 'debug',
				'path'     => 'storage/logs',
				'file'     => '',
				'keepDays' => 30,
			);
			static::$config = array_merge($defaults, $cfg);
		}
		if ($key === null) {
			return static::$config;
		}
		return isset(static::$config[$key]) ? static::$config[$key] : null;
	}

	/**
	 * 写入一条日志
	 * @param string $level   debug/info/notice/warning/error/critical/alert/emergency
	 * @param mixed  $message 文本或异常对象
	 * @param array  $context 附加上下文，会以 JSON 追加到行尾
	 * @return bool
	 */
	public static function write($level, $message, $context = array())
	{
		if (!static::shouldWrite($level) || static::$writing) {
			return false;
		}
		static::$writing = true;
		try {
			$dir = static::path();
			if (!is_dir($dir)) {
				@mkdir($dir, 0777, true);
			}
			$line = '[' . static::now() . '] [' . $level . '] ' . static::stringify($message);
			if (is_array($context) && !empty($context)) {
				$json = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
				if ($json !== false) {
					$line .= ' ' . $json;
				}
			}
			$ok = @file_put_contents(static::file($dir), $line . PHP_EOL, FILE_APPEND | LOCK_EX);
			static::$writing = false;
			static::maybeClean();
			return $ok !== false;
		} catch (\Throwable $e) {
			static::$writing = false;
			return false;
		}
	}

	public static function debug($message, $context = array())
	{
		return static::write('debug', $message, $context);
	}

	public static function info($message, $context = array())
	{
		return static::write('info', $message, $context);
	}

	public static function notice($message, $context = array())
	{
		return static::write('notice', $message, $context);
	}

	public static function warning($message, $context = array())
	{
		return static::write('warning', $message, $context);
	}

	public static function error($message, $context = array())
	{
		return static::write('error', $message, $context);
	}

	public static function critical($message, $context = array())
	{
		return static::write('critical', $message, $context);
	}

	/**
	 * 记录一个异常 / Throwable
	 * @param \Throwable $e
	 * @param array      $context
	 * @return bool
	 */
	public static function exception($e, $context = array())
	{
		$context = array_merge(array(
			'request_id' => static::requestId(),
			'exception'  => is_object($e) ? get_class($e) : 'Exception',
			'file'       => is_object($e) ? $e->getFile() : '',
			'line'       => is_object($e) ? $e->getLine() : 0,
			'trace'      => static::traceLines($e),
		), $context);
		$message = is_object($e) && method_exists($e, 'getMessage') ? $e->getMessage() : (string)$e;
		return static::write('error', $message, $context);
	}

	/**
	 * 当前请求编号：500 页面上展示，与日志里的 request_id 对应
	 * @return string
	 */
	public static function requestId()
	{
		if (static::$requestId === null) {
			static::$requestId = 'R' . date('YmdHis') . substr(md5(uniqid('', true)), 0, 8);
		}
		return static::$requestId;
	}

	/**
	 * 日志目录（相对路径按站点根目录解析）
	 * @return string
	 */
	public static function path()
	{
		$path = (string)static::conf('path');
		if ($path === '') {
			$path = 'storage/logs';
		}
		if (!preg_match('#^(/|[A-Za-z]:[\\\\/])#', $path)) {
			$root = defined('FP_ROOT') ? FP_ROOT : dirname(dirname(__FILE__));
			$path = $root . DIRECTORY_SEPARATOR . $path;
		}
		return rtrim($path, '/\\');
	}

	/**
	 * 清理超过 keepDays 天的日志文件
	 * @param int|null $keepDays
	 * @return int 删除的文件数
	 */
	public static function clean($keepDays = null)
	{
		$keepDays = $keepDays === null ? (int)static::conf('keepDays') : (int)$keepDays;
		if ($keepDays <= 0) {
			return 0;
		}
		$dir   = static::path();
		$files = glob($dir . DIRECTORY_SEPARATOR . '*.log');
		if (empty($files)) {
			return 0;
		}
		$deadline = time() - $keepDays * 86400;
		$deleted  = 0;
		foreach ($files as $file) {
			if (@filemtime($file) < $deadline && @unlink($file)) {
				$deleted++;
			}
		}
		return $deleted;
	}

	/* ---------------- 内部 ---------------- */

	protected static function shouldWrite($level)
	{
		$level = strtolower((string)$level);
		if (!isset(static::LEVELS[$level])) {
			$level = 'info';
		}
		if (!static::conf('enabled')) {
			return false;
		}
		$min = strtolower((string)static::conf('level'));
		if (!isset(static::LEVELS[$min])) {
			$min = 'debug';
		}
		return static::LEVELS[$level] >= static::LEVELS[$min];
	}

	protected static function file($dir)
	{
		$file = (string)static::conf('file');
		if ($file === '') {
			$file = date('Y-m-d') . '.log';
		}
		return $dir . DIRECTORY_SEPARATOR . $file;
	}

	protected static function now()
	{
		$time = microtime(true);
		$ms   = sprintf('%03d', (int)(($time - floor($time)) * 1000));
		return date('Y-m-d H:i:s', (int)$time) . '.' . $ms;
	}

	protected static function stringify($message)
	{
		if (is_scalar($message) || $message === null) {
			$text = (string)$message;
		} elseif (is_object($message) && method_exists($message, 'getMessage')) {
			$text = get_class($message) . ': ' . $message->getMessage();
		} else {
			$json = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			$text = $json === false ? '[' . gettype($message) . ']' : $json;
		}
		// 一条日志占一行：消息里的换行转成字面 \n，避免把堆栈拆散
		return str_replace(array("\r\n", "\r", "\n"), '\\n', $text);
	}

	protected static function traceLines($e)
	{
		$lines = array();
		if (!is_object($e) || !method_exists($e, 'getTrace')) {
			return $lines;
		}
		$i = 0;
		foreach ($e->getTrace() as $frame) {
			if ($i >= 5) {
				break;
			}
			$loc = isset($frame['file']) ? $frame['file'] : '[internal]';
			if (isset($frame['line'])) {
				$loc .= ':' . $frame['line'];
			}
			$fn = '';
			if (isset($frame['class'])) {
				$fn .= $frame['class'] . (isset($frame['type']) ? $frame['type'] : '::');
			}
			if (isset($frame['function'])) {
				$fn .= $frame['function'] . '()';
			}
			$lines[] = '#' . $i . ' ' . $loc . ' ' . $fn;
			$i++;
		}
		return $lines;
	}

	protected static function maybeClean()
	{
		if (mt_rand(1, 200) === 1) {
			static::clean();
		}
	}
}
