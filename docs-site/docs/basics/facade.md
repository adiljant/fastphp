---
title: 门面类（Session / Cookie / Cache / Db）
sidebar_position: 15
---

## 为什么要有门面类

2.0 的工具层统一放在 `fast\tools\*`，但日常用得最频繁的四件事——会话、Cookie、缓存、数据库——如果每次都写 `fast\tools\Session` 这种路径，既长也和 ThinkPHP 的习惯不一致。

所以框架在 `fastphp/` 顶层提供了四个**门面类**，方法全部是静态调用，内部读 `config/session.php`、`config/cookie.php`、`config/cache.php`、`config/db.php`：

```php
use fast\Session;
use fast\Cookie;
use fast\Cache;
use fast\Db;

Session::set('uid', 7);
Cookie::forever('remember', 'yes');
Cache::set('hot_list', $rows, 600);
Db::name('article')->where('status', 1)->select();
```

门面类只做「读配置 + 转发」，没有额外状态，随时可以在控制器、模型、视图里直接调用。

## Session

配置文件 `config/session.php`：

```php
return array(
	'prefix'    => '',      // 键名前缀，多个入口共用一个 session 时可用来隔离
	'autostart' => false,   // true 时首次读写自动 session_start()
);
```

常用方法：

| 方法 | 说明 |
| --- | --- |
| `Session::set($name, $value)` | 写入，也支持 `set(array('uid' => 7, 'name' => 'a'))` |
| `Session::get($name, $default = null)` | 读取，`$name` 为空返回全部 |
| `Session::has($name)` | 是否存在（包含 flash 数据） |
| `Session::delete($name)` | 删除 |
| `Session::pull($name, $default)` | 取出并删除 |
| `Session::flash($name, $value)` | 写一次性数据；`Session::get()` 读到后自动清除 |
| `Session::all()` | 全部数据 |
| `Session::clear()` | 清空当前会话 |
| `Session::regenerate()` | 重新生成 session id（登录成功后调用） |
| `Session::destroy()` | 销毁整个会话 |
| `Session::start()` / `Session::started()` | 手动启动 / 判断是否已启动 |

`flash` 与 ThinkPHP 一致：写入后**下一次 `get()` 读到即删除**，适合跳转后提示语。

## Cookie

配置文件 `config/cookie.php`：

```php
return array(
	'prefix'   => '',
	'expire'   => 0,        // 0 = 会话级；小于 time() 的正数按「秒」处理
	'path'     => '/',
	'domain'   => '',
	'secure'   => false,
	'httponly' => true,
);
```

| 方法 | 说明 |
| --- | --- |
| `Cookie::set($name, $value, $expire = null)` | 写入，`$expire` 留空用配置 |
| `Cookie::forever($name, $value, $seconds = 31536000)` | 长期保存（默认一年） |
| `Cookie::get($name, $default = null)` | 读取 |
| `Cookie::has($name)` | 是否存在 |
| `Cookie::delete($name)` | 删除 |
| `Cookie::clear()` | 清掉当前前缀下的全部 cookie |

CLI、命令行或响应已经输出（`headers_sent()`）时，`set()` 不会发 `Set-Cookie` 头，但仍会同步 `$_COOKIE`，保证同一请求内读得到，不会静默丢值。

## Cache

配置文件 `config/cache.php`，`type` 支持 `file` / `redis` / `memcache`，`pre` 是键名前缀：

```php
return array(
	'type' => 'file',
	'pre'  => 'fp_',
	// file 驱动还有 path / expire
);
```

| 方法 | 说明 |
| --- | --- |
| `Cache::set($name, $value, $expire = null)` | 写入 |
| `Cache::get($name, $default = null)` | 读取 |
| `Cache::has($name)` | 是否存在 |
| `Cache::delete($name)` | 删除 |
| `Cache::clear()` | 清空当前前缀 |
| `Cache::inc($name, $step = 1)` | 自增（计数器） |
| `Cache::dec($name, $step = 1)` | 自减 |
| `Cache::remember($name, $callback, $expire = null)` | 有缓存直接返回，没有则执行回调并写入 |
| `Cache::store($type)` | 临时切换驱动，如 `Cache::store('redis')` |

原有 `cache()` 助手函数仍然可用，两者等价。

## Db

`fast\Db` 是对 `fast\tools\Connection` 的薄封装，常用方法：

| 方法 | 说明 |
| --- | --- |
| `Db::name($table)` | 取查询对象，等价于 `db($table)` |
| `Db::table($table)` | 同上（完整表名语义） |
| `Db::query($sql, $bind)` | 执行查询 SQL |
| `Db::execute($sql, $bind)` | 执行写 SQL |
| `Db::fetchAll()` / `Db::fetchOne()` | 取多行 / 单行 |
| `Db::transaction(function(){ ... })` | 事务，回调抛异常自动回滚 |
| `Db::startTrans()` / `Db::commit()` / `Db::rollback()` | 手动事务 |
| `Db::lastInsertId()` | 最近插入 id |
| `Db::getConfig($key)` | 读连接配置，如 `Db::getConfig('host')` |
| `Db::getTablePrefix()` | 读表前缀 |

其余方法通过 `__callStatic` 透传到连接对象，例如 `Db::pdo()`。

## 配置读取顺序

四个门面都走同一个 `sc()` 三层合并：

1. `fastphp/config.php` 出厂默认
2. 项目根 `config/*.php`（全局配置）
3. 当前入口 `app/config/*.php`（应用配置，同键覆盖）

所以同一个门面在不同入口可以连不同的库、用不同的缓存前缀，业务代码不用改。

## 顶层别名

除了四个有实体文件的顶层类，`fast\Validate`、`fast\Request`、`fast\Response`、`fast\View`、`fast\Image`、`fast\Captcha`、`fast\Markdown`、`fast\Upload` 等**也可以直接这样写**：自动加载在顶层找不到同名文件时会回退到 `fast\tools\Xxx` 并注册别名，效果与 `use fast\tools\Validate` 完全相同。

旧的 `FastPHP\tools\Xxx` 前缀已在 2.1 移除，请统一使用 `fast\`（核心门面）与 `fast\tools\`（工具类）。
