<?php
/**
 * 命令行入口
 * FastPHP 2.x
 *
 * 由站点根目录的 cli.php 引入，不参与 Web 路由。
 *
 * 约定：在 app/command/ 下放一个类即可被自动发现，类名与文件名一致（大驼峰），
 *   namespace app\command;
 *   class Hello {
 *       public $description = '示例命令';
 *       public function handle(array $args){ return 0; }   // 返回退出码，0 表示成功
 *   }
 * 命令名是类名转小写连字符：HelloWorld → hello-world。
 */
namespace fast;

class Cli
{
	/**
	 * 执行一条命令
	 * @param array $argv 通常是 $GLOBALS['argv']
	 * @return int 退出码
	 */
	public static function run($argv = array())
	{
		$argv = is_array($argv) ? array_values($argv) : array();
		array_shift($argv);                       // 去掉脚本名
		$name = array_shift($argv);
		$args = $argv;

		if ($name === null || $name === '' || $name === 'list' || $name === '--list') {
			return self::showList();
		}
		if ($name === 'help' || $name === '--help' || $name === '-h') {
			return self::showHelp(isset($args[0]) ? $args[0] : null);
		}
		if ($name === 'version' || $name === '--version' || $name === '-v') {
			echo 'FastPHP ' . (defined('FP_VERSION') ? FP_VERSION : '') . PHP_EOL;
			return 0;
		}

		$command = self::resolve($name);
		if ($command === null) {
			fwrite(STDERR, '命令不存在：' . $name . PHP_EOL);
			fwrite(STDERR, '运行 php cli.php list 查看可用命令' . PHP_EOL);
			return 1;
		}
		try {
			$result = $command->handle($args);
			return is_int($result) ? $result : 0;
		} catch (\Throwable $e) {
			if (class_exists('fast\\Log')) {
				\fast\Log::exception($e, array('command' => $name));
			}
			fwrite(STDERR, '[' . get_class($e) . '] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL);
			return 1;
		}
	}

	/**
	 * 扫描 app/command 目录
	 * @return array 命令名 => array('class' => 类名, 'file' => 文件, 'description' => 描述)
	 */
	public static function discover()
	{
		$commands = array();
		// 应用命令优先、公共命令兜底：app/command 与 common/command 同名时以应用为准
		$dirs = array(
			'app'    => (defined('FP_PATH') ? FP_PATH : dirname(dirname(__FILE__)) . '/app') . '/command',
			'common' => defined('FP_COMMON') ? FP_COMMON . '/command' : ''
		);
		foreach ($dirs as $ns => $dir) {
			if ($dir === '' || !is_dir($dir)) {
				continue;
			}
			$prefix = $ns . '\\command\\';
			foreach (glob($dir . '/*.php') as $file) {
				$short = basename($file, '.php');
				if ($short === 'index' || $short === '') {
					continue;
				}
				$name = self::commandName($short);
				if (isset($commands[$name])) {
					continue;
				}
				$class = $prefix . $short;
				$description = '';
				try {
					if (!class_exists($class) && is_file($file)) {
						require_once $file;
					}
					if (class_exists($class, false)) {
						$obj = new $class();
						if (isset($obj->description)) {
							$description = (string)$obj->description;
						}
					}
				} catch (\Throwable $e) {
					$description = '（加载失败：' . $e->getMessage() . '）';
				}
				$commands[$name] = array('class' => $class, 'file' => $file, 'description' => $description);
			}
		}
		ksort($commands);
		return $commands;
	}

	/**
	 * 命令名规范化：hello / Hello / helloWorld / hello:world → hello-world
	 * @param string $name
	 * @return string
	 */
	public static function commandName($name)
	{
		$name = str_replace(array(':', '_'), '-', (string)$name);
		$name = preg_replace('/(?<!^)[A-Z]/', '-$0', $name);
		return strtolower($name);
	}

	/**
	 * 解析命令实例
	 * @param string $name
	 * @return object|null
	 */
	public static function resolve($name)
	{
		$key      = self::commandName($name);
		$commands = self::discover();
		if (!isset($commands[$key])) {
			return null;
		}
		$class = $commands[$key]['class'];
		if (!class_exists($class)) {
			require_once $commands[$key]['file'];
		}
		if (!class_exists($class, false)) {
			return null;
		}
		return new $class();
	}

	protected static function showList()
	{
		$commands = self::discover();
		echo 'FastPHP ' . (defined('FP_VERSION') ? FP_VERSION : '') . ' 命令列表' . PHP_EOL . PHP_EOL;
		if (empty($commands)) {
			echo '  （app/command 目录下还没有命令）' . PHP_EOL;
		} else {
			$width = 18;
			foreach ($commands as $name => $info) {
				echo '  ' . str_pad($name, $width) . $info['description'] . PHP_EOL;
			}
		}
		echo PHP_EOL . '用法：php cli.php <命令> [参数...]' . PHP_EOL;
		echo '说明：php cli.php help <命令> 查看单个命令' . PHP_EOL;
		return 0;
	}

	protected static function showHelp($name)
	{
		if ($name === null) {
			echo '用法：php cli.php <命令> [参数...]' . PHP_EOL;
			echo '运行 php cli.php list 查看全部命令' . PHP_EOL;
			return 0;
		}
		$command = self::resolve($name);
		if ($command === null) {
			fwrite(STDERR, '命令不存在：' . $name . PHP_EOL);
			return 1;
		}
		echo '命令：' . self::commandName($name) . PHP_EOL;
		if (isset($command->description)) {
			echo '说明：' . $command->description . PHP_EOL;
		}
		if (method_exists($command, 'help')) {
			echo $command->help() . PHP_EOL;
		} else {
			echo '用法：php cli.php ' . self::commandName($name) . ' [参数...]' . PHP_EOL;
		}
		return 0;
	}
}
