---
title: 目录结构与多入口
sidebar_position: 14
---

## 完整结构



```text
站点根目录/
├── index.php                 入口一：前台
├── admin/
│   ├── index.php             入口二：后台
│   └── app/                  入口二自己的应用目录
├── api/
│   ├── index.php             入口三：接口
│   └── app/
├── app/                      入口一的应用目录
│   ├── config.php            本入口的配置（会覆盖框架默认配置）
│   ├── router.php            自定义路由（FP_ROUTE = true 时生效）
│   ├── controllers/          控制器
│   ├── models/               模型（2.0 起优先从这里加载）
│   ├── views/                模板
│   └── lang/                 语言包
├── fastphp/                 框架核心（升级时整体替换即可）
│   ├── FastPHP.php          基类 + 常量 + 启动
│   ├── functions.php    自动加载 + 助手函数
│   ├── create.php       应用骨架生成器
│   ├── config.php            框架默认配置
│   ├── models/               框架自带模型目录
│   └── tools/                2.0 工具层
├── statics/                  静态资源
└── sessions/                 session 文件（开启后自动创建）
```

## 三个入口为什么能各用一套库

2.0 里 `FP_PATH` 不再写死 `./app`，而是按**当前入口文件所在目录**推导：



```php
define('FP_PATH', dirname($_SERVER['SCRIPT_FILENAME']).DIRECTORY_SEPARATOR.'app');
```

于是：



| 访问的入口              | 使用的应用目录      | 使用的配置                   |
| ------------------ | ------------ | ----------------------- |
| `/index.php`       | `/app`       | `/app/config.php`       |
| `/admin/index.php` | `/admin/app` | `/admin/app/config.php` |
| `/api/index.php`   | `/api/app`   | `/api/app/config.php`   |

`app/config.php` 会以 `array_replace_recursive` 的方式**覆盖**框架的 `fastphp/config.php`，所以三个入口可以分别连主库、日志库、只读库，互不干扰。

需要特殊路径时照样能手动指定：



```php
define('FP_PATH', __DIR__.'/app');   // 入口里先定义就优先生效
```

## api 入口的典型写法

`api/index.php`：



```php
<?php
define('FP_DEBUG',        false);
define('FP_AUTO_DISPLAY', false);   // 不找模板，方法里直接输出 JSON
include '../fastphp/FastPHP.php';
```

之后控制器里 `$this->json(...)`、`$this->success(...)` 都是纯 JSON，不会再多渲染一次模板。



***
