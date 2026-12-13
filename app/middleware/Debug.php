<?php
/**
 * 调试中间件：给每个响应加 X-FastPHP-Time 头。
 *
 * 只是示例，正式项目可以删掉，或在全局配置里移除注册。
 */
namespace app\middleware;

class Debug
{
	public function handle($request, $next)
	{
		$start  = microtime(true);
		$result = $next();
		if(!headers_sent()){
			header('X-FastPHP-Time: '.round((microtime(true) - $start) * 1000, 2).'ms');
		}
		return $result;
	}
}
