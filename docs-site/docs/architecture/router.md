---
title: 路由规则
sidebar_position: 21
---

## 基本形态

FastPHP 用 `pathInfo` 参数做路由，格式固定为：



```text
控制器 / 方法 / 参数1 / 参数2 ...
```



| URL                             | 控制器     | 方法        | `$this->gets`  |
| ------------------------------- | ------- | --------- | -------------- |
| `/?pathInfo=index/index`        | index   | index     | `[]`           |
| `/?pathInfo=article`            | article | index（默认） | `[]`           |
| `/?pathInfo=article/detail/5`   | article | detail    | `['5']`        |
| `/?pathInfo=article/list/2/abc` | article | list      | `['2', 'abc']` |

控制器名和方法名只允许 `[A-Za-z0-9_]`，不合法直接回落到 `index`。

## 分页段 `page_N`

URL 里的 `page_N` 不会进 `$gets`，而是被解析成分页页码常量：



```text
/?pathInfo=article/list/page_3      →  FP_PAGE = 3
```

控制器里直接用：



```php
$page = defined('FP_PAGE') ? FP_PAGE : 1;
```

分页链接由 `page.php` 生成时会自动带上 `page_N`，不需要你手写。

## 自定义路由

入口里 `define('FP_ROUTE', true)`，然后建 `app/router.php`：



```php
<?php
return array(
	// URL 段 => array(控制器, 方法, 额外参数数组)
	'login'    => array('user', 'login'),
	'logout'   => array('user', 'logout'),
	'a'        => array('article', 'detail', array('1')),
	'about'    => array('page', 'show', array('about')),
);
```

访问 `/?pathInfo=login` 就是 `User::login()`。

额外参数里支持两个内置键：

```php
// 路由级验证：进入控制器前先过验证器（失败返回 422）
'register' => array('user', 'register', array('validate' => 'User.add')),

// 请求方法限制：单个 'post' 或 array('get', 'post')（支持 _method 覆盖，不匹配返回 405）
'register' => array('user', 'register', array('method' => 'post')),
```

只想限制请求方法、又不想改 URL 时，别用路由表，直接在控制器方法上标属性：`#[Post]` / `#[Get]` / `#[Method('POST','PUT')]`（PHP 8），详见「控制器 → 请求类型」。

## 路由兜底

默认行为：控制器或方法不存在时回落到 `index`，输出首页。生产环境建议关掉：



```php
// app/config/app.php
return array(
	'routeFallback' => false,   // 不存在就 404
);
```

关闭后 `?pathInfo=notexist` 返回 HTTP 404，而不是「200 + 首页内容」—— 对 SEO 和监控都更诚实。

## 生成 URL



```text
u('article', 'detail', 5);            // /index.php?pathInfo=article/detail/5
u('article', 'list', '', 3);          // 带分页段：.../page_3
e(u('article', 'detail', 5));         // 输出到 HTML 前记得转义
```



***
