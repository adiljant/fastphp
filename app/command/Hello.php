<?php
/**
 * 示例命令：php cli.php hello [名字]
 * 加 --fail 时返回退出码 2，用于验证脚本/定时任务能正确感知失败。
 */
namespace app\command;

class Hello
{
	public $description = '示例命令：打招呼并写一条日志';

	public function handle(array $args)
	{
		$name = isset($args[0]) ? $args[0] : 'FastPHP';
		\fast\Log::info('命令 hello 执行', array('name' => $name));
		echo 'Hello ' . $name . PHP_EOL;
		echo '当前环境：' . FP_ENV . '，框架版本：' . FP_VERSION . PHP_EOL;
		if (in_array('--fail', $args, true)) {
			fwrite(STDERR, '已按参数要求返回失败（退出码 2）' . PHP_EOL);
			return 2;
		}
		return 0;
	}

	public function help()
	{
		return '用法：php cli.php hello [名字] [--fail]';
	}
}
