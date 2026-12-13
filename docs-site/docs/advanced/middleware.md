---
title: 中间件
sidebar_position: 42
---

中间件是「在控制器之前 / 之后插入的一段统一逻辑」：登录校验、权限判断、访问日志、跨域头、请求限流都适合放在这里，而不是每个控制器方法里复制一遍。

FastPHP 的中间件没有任何依赖，就是一个实现了 `handle($request, \Closure $next)` 的类，或一个同签名的闭包。

## 写一个中间件

```php
<?php
namespace app\middleware;

use fast\Response;

class Auth
{
	public function handle($request, $next)
	{
		if(!\fast\Session::get('user_id')){
			// 返回 Response 即短路：控制器不会再执行，框架直接输出这个响应
			return Response::json(array('code' => 401, 'msg' => '请先登录'), 401);
		}
		// 调用 $next() 继续往下走（下一个中间件，或控制器本身）
		return $next();
	}
}
```

约定只有一条：

- 返回 `null`：继续执行后面的中间件和控制器；
- 返回 `fast\tools\Response` 或字符串：管道立即结束，该对象 / 字符串就是本次响应，控制器不执行、视图不渲染。

## 注册：三个层级

`config/app.php`（应用级写在 `<应用目录>/config/app.php`，同名键覆盖）：

```php
'middleware' => array(
	// 全局：所有请求都跑
	'global' => array(
		'app\middleware\Debug'
	),
	// 分组：按控制器名，只对 index 控制器生效
	'group' => array(
		'index' => array('app\middleware\Auth')
	),
	// 路由：按「控制器/方法」精确到方法
	'route' => array(
		'article/edit' => array('app\middleware\Auth', 'app\middleware\Authz')
	)
),
```

也支持最简写法——直接给一个列表，等价于全部是全局中间件：

```php
'middleware' => array('app\middleware\Auth'),
```

还可以写在 `app/router.php` 的第三项里，只对这条路由生效：

```php
return array(
	'login' => array('index', 'login', array(
		'middleware' => array('app\middleware\RateLimit')
	)),
);
```

## 执行顺序

一次请求的中间件顺序是固定的，从外到内：

1. 全局（`global`）
2. 分组（`group[控制器名]`）
3. 路由（`route[控制器/方法]`）
4. `router.php` 第三项里的 `middleware`
5. 控制器 `__init()`
6. 控制器方法
7. 视图渲染（`FP_AUTO_DISPLAY` 为真时）

`$next()` 调用之后的代码，会在控制器执行完之后逆序执行，可以用来统计耗时、改写响应头。

## 用闭包

临时逻辑不必建类：

```php
'middleware' => array(
	function($request, $next){
		if($request->isPost() && !$request->token('__token__')){
			return '非法请求';
		}
		return $next();
	}
),
```

## 常见问题

**中间件里能不能用 `exit`？** 不要。用返回 `Response` 或抛 `FastException` 的方式结束，框架才能统一处理 trace、日志和输出。

**中间件抛异常会怎样？** 和控制器里抛一样，冒泡到框架的 `catch(FastException)`，按 `FP_SHOWERROR` 决定是否显示错误页。

**会影响性能吗？** 每个中间件只是一次方法调用，类在首次使用时自动加载，之后复用。全局中间件建议只放真正每个请求都要做的事。

**中间件里拿得到路由信息吗？** 拿得到。控制器名和方法名在进入管道前已经确定为 `FP_C` / `FP_M` 常量，`request()` 返回同一个请求对象。

**找不到类会怎样？** 抛 `FastException('中间件不存在：类名')`；类存在但没有 `handle()` 方法，抛 `FastException('中间件必须实现 handle($request, \Closure $next)')`。

## 一个可直接用的例子

```php
<?php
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
```

框架自带的示例就在 `app/middleware/Debug.php`，并已在 `config/app.php` 的 `global` 里注册。不需要时删掉注册项或删掉文件即可。
