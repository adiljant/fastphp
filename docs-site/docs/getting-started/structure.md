---
title: 目录结构与多入口
sidebar_position: 14
---

## 完整结构



```text
站点根目录/
├── index.php                 入口一：前台
├── cli.php                   命令行入口（php cli.php <命令>）
├── config/                   全局配置：所有应用共用（一个文件管一段）
│   ├── app.php               routeFallback、allowCacheType
│   ├── db.php                数据库
│   ├── cache.php             缓存
│   ├── view.php              布局
│   ├── session.php           session 前缀 / 自动开启
│   ├── cookie.php            cookie 前缀 / 有效期 / 作用域
│   ├── captcha.php           验证码
│   ├── upload.php            上传
│   ├── image.php             图片处理
│   ├── markdown.php          Markdown 解析
│   ├── access.php            权限
│   └── log.php               日志（级别 / 目录 / 保留天数）
├── admin/
│   ├── index.php             入口二：后台
│   ├── statics/              该入口自己的静态资源
│   └── app/                  入口二自己的应用目录
│       ├── controller/       Admin.php（后台基类）/ index.php
│       ├── views/            模板（入口里 FP_VIEW_TYPE = dir）
│       ├── lang/             语言包
│       └── config/           后台配置（覆盖全局 config/）
├── api/
│   ├── index.php             入口三：接口
│   └── app/                  入口三自己的应用目录
│       ├── controller/       index.php（返回 JSON）
│       ├── lang/
│       └── config/
├── app/                      入口一的应用目录（命名空间 app\*）
│   ├── config/               本入口配置（覆盖全局 config/）
│   │   ├── app.php
│   │   └── db.php
│   ├── router.php            自定义路由（FP_ROUTE = true 时生效）
│   ├── controller/           app\controller\*，入口控制器
│   │   └── Base.php          app\controller\Base extends fast\Controller
│   ├── model/                app\model\*，模型
│   ├── validate/             app\validate\*，验证器
│   ├── middleware/           app\middleware\*，中间件
│   ├── command/              app\command\*，命令行命令（cli 自动发现）
│   ├── views/                模板
│   ├── data/                 数据文件（博客示例文章）
│   └── lang/                 语言包
├── fastphp/                  框架核心（升级时整体替换即可，命名空间 fast\*）
│   ├── FastPHP.php           常量 + 启动 + 路由分发
│   ├── functions.php         聚合入口（require bootstrap / autoload / helpers）
│   ├── bootstrap.php         错误处理 + FastException
│   ├── autoload.php          文件定位 + 类自动加载 + 验证器解析
│   ├── helpers.php           全局助手函数（配置 / 路由 / DB / 会话 / 视图 …）
│   ├── Controller.php        fast\Controller   控制器基类（组合 4 个 trait）
│   ├── tools/traits/         Render / Respond / Cache / Guard 四组控制器能力
│   ├── Log.php               fast\Log            文件日志
│   ├── Cli.php               fast\Cli            命令行分发
│   ├── Model.php             fast\Model        模型基类（extends fast\tools\Model）
│   ├── Session.php           fast\Session      session 门面
│   ├── Cookie.php            fast\Cookie       cookie 门面
│   ├── Db.php                fast\Db           数据库门面
│   ├── Cache.php             fast\Cache        缓存门面
│   ├── create.php            应用骨架生成器
│   ├── config.php            框架出厂默认（别改）
│   ├── templates/            骨架模板（含 config/ 模板、500 页）
│   └── tools/                fast\tools\*      工具层（Validate、Request、Response、View、Image、Markdown、Table…）
├── statics/                  静态资源
└── sessions/                 session 文件（开启后自动创建）
```

## 命名空间一览

应用侧统一用 `app\*`，框架侧统一用 `fast\*`，和类文件所在目录一一对应：

| 写法 | 文件位置 | 说明 |
| --- | --- | --- |
| `app\controller\Index` | `app/controller/index.php` | 入口控制器，`extends Base` |
| `app\controller\Base` | `app/controller/Base.php` | 控制器父类，`extends fast\Controller` |
| `app\model\Article` | `app/model/article.php` | 模型，`extends fast\Model` |
| `app\validate\User` | `app/validate/user.php` | 验证器，`extends fast\Validate` |
| `app\middleware\Auth` | `app/middleware/auth.php` | 中间件，`handle($request, $next)` |
| `fast\Controller` | `fastphp/Controller.php` | 控制器基类 |
| `fast\Model` | `fastphp/Model.php` | 模型基类 |
| `fast\Log` | `fastphp/Log.php` | 文件日志，`Log::info()` / `Log::exception($e)` |
| `fast\Cli` | `fastphp/Cli.php` | 命令行分发，`app\command` 下命令自动发现 |
| `fast\Session` `fast\Cookie` `fast\Db` `fast\Cache` | `fastphp/*.php` | 门面类，读 `config/` 下同名配置 |
| `fast\tools\Validate` `fast\tools\Request` … | `fastphp/tools/*.php` | 全部工具类 |

常用别名同样是 `fast\Xxx`：`fast\Validate`、`fast\Request`、`fast\Response`、`fast\View`、`fast\Image`、`fast\Captcha`、`fast\Markdown` 等，自动加载遇到顶层文件缺失时会回退到 `fast\tools\Xxx` 并注册别名，所以两种写法都能用。旧的 `FastPHP\tools\Xxx` 前缀仍然兼容，但新代码不要再写。

## 三个入口为什么能各用一套库

2.0 里 `FP_PATH` 不再写死 `./app`，而是按**当前入口文件所在目录**推导：



```php
define('FP_PATH', dirname($_SERVER['SCRIPT_FILENAME']).DIRECTORY_SEPARATOR.'app');
```

于是：



| 访问的入口              | 使用的应用目录      | 使用的应用配置               | 共用            |
| ------------------ | ------------ | -------------------- | ------------- |
| `/index.php`       | `/app`       | `/app/config/`       | `config/`     |
| `/admin/index.php` | `/admin/app` | `/admin/app/config/` | 同上            |
| `/api/index.php`   | `/api/app`   | `/api/app/config/`   | 同上            |

应用配置以 `array_replace_recursive` 的方式**覆盖**全局 `config/`，所以三个入口可以分别连主库、日志库、只读库，互不干扰。

需要特殊路径时照样能手动指定：



```php
define('FP_PATH', __DIR__.'/app');   // 入口里先定义就优先生效
```

## api 入口的典型写法

`api/index.php`：



```php
<?php
define('FP_ENV',          'production');
define('FP_AUTO_DISPLAY', false);   // 不找模板，方法里直接输出 JSON
include '../fastphp/FastPHP.php';
```

之后控制器里 `$this->json(...)`、`$this->success(...)` 都是纯 JSON，不会再多渲染一次模板。



***
