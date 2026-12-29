---
title: 目录结构与多入口
sidebar_position: 14
---

## 完整结构

站点根（Web 服务器指向的目录）是 **public/**，框架、配置、应用目录都在它的上一级，浏览器访问不到。

```text
项目根/
├── public/                    Web 根目录：站点只指到这里
│   ├── index.php              入口一：前台（应用目录 app/）
│   ├── .htaccess              Apache 重写（/admin、/api 分流到各自入口）
│   ├── favicon.ico
│   ├── admin/
│   │   ├── index.php          入口二：后台（应用目录 admin/app/）
│   │   └── .htaccess
│   ├── api/
│   │   ├── index.php          入口三：接口（应用目录 api/app/）
│   │   └── .htaccess
│   ├── static/                静态资源（CSS / JS / 图片）
│   │   └── imgs/trace.png
│   └── upload/                上传落盘目录（含禁执行 .htaccess）
├── cli.php                    命令行入口（php cli.php <命令>）
├── access.sql                 Access 权限表建表脚本（user / usergroup，导入即用）
├── common/                    公共应用：三个应用共用，不对外访问（无对应 URL）
│   ├── controller/            common\controller\*（Base 公共基类）
│   ├── model/                 common\model\*
│   ├── validate/              common\validate\*
│   ├── middleware/            common\middleware\*
│   ├── command/               common\command\*，命令行命令（与 app/command 合并）
│   ├── lang/                  公共语言包（应用同键覆盖）
│   ├── config/                公共配置（优先级低于全局 config/）
│   └── functions.php          公共函数（存在即自动载入）
├── config/                    全局配置：所有应用共用（一个文件管一段）
│   ├── app.php                routeFallback、allowCacheType
│   ├── db.php                 数据库
│   ├── cache.php              缓存
│   ├── view.php               布局
│   ├── session.php            session 前缀 / 自动开启
│   ├── cookie.php             cookie 前缀 / 有效期 / 作用域
│   ├── captcha.php            验证码
│   ├── upload.php             上传
│   ├── image.php              图片处理
│   ├── markdown.php           Markdown 解析
│   ├── access.php             权限
│   └── log.php                日志（级别 / 目录 / 保留天数）
├── admin/app/                 入口二的应用目录
│   ├── controller/            Admin.php（后台基类）/ index.php
│   ├── views/                 模板
│   ├── lang/                  语言包
│   └── config/                后台配置（覆盖全局 config/）
├── api/app/                   入口三的应用目录
│   ├── controller/            index.php（返回 JSON）
│   ├── lang/
│   └── config/
├── app/                       入口一的应用目录（命名空间 app\*）
│   ├── config/                本入口配置（覆盖全局 config/）
│   ├── router.php             自定义路由（FP_ROUTE = true 时生效）
│   ├── controller/            app\controller\*，入口控制器
│   │   └── Base.php           app\controller\Base extends fast\Controller
│   ├── model/                 app\model\*，模型
│   ├── validate/              app\validate\*，验证器
│   ├── middleware/            app\middleware\*，中间件
│   ├── command/               app\command\*，命令行命令（cli 自动发现）
│   ├── views/                 模板
│   ├── data/                  数据文件（博客示例文章）
│   └── lang/                  语言包
├── fastphp/                   框架核心（升级时整体替换即可，命名空间 fast\*）
│   ├── FastPHP.php            常量 + 启动 + 路由分发
│   ├── functions.php          聚合入口（require bootstrap / autoload / helpers）
│   ├── bootstrap.php          错误处理 + FastException
│   ├── autoload.php           文件定位 + 类自动加载 + 验证器解析
│   ├── helpers.php            全局助手函数（配置 / 路由 / DB / 会话 / 视图 …）
│   ├── Controller.php         fast\Controller   控制器基类（组合 4 个 trait）
│   ├── tools/traits/          Render / Respond / Cache / Guard 四组控制器能力
│   ├── Log.php                fast\Log            文件日志
│   ├── Cli.php                fast\Cli            命令行分发
│   ├── Model.php              fast\Model        模型基类（extends fast\tools\Model）
│   ├── Session.php            fast\Session      session 门面
│   ├── Cookie.php             fast\Cookie       cookie 门面
│   ├── Db.php                 fast\Db           数据库门面
│   ├── Cache.php              fast\Cache        缓存门面
│   ├── create.php             应用骨架生成器
│   ├── config.php             框架出厂默认（别改）
│   ├── templates/             骨架模板（含 config/ 模板、500 页）
│   └── tools/                 fast\tools\*      工具层（Validate、Request、Response、View、Image、Markdown、Table…）
└── storage/                   运行时目录（日志、session，首次运行自动创建）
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

## 三个入口怎么分应用

入口在 `public/` 下，框架按入口所在目录推导应用：

| 入口文件 | 访问地址 | 应用目录 | 常量 |
| --- | --- | --- | --- |
| `public/index.php` | `/` | `<根>/app` | `FP_APP_NAME = app` |
| `public/admin/index.php` | `/admin/` | `<根>/admin/app` | `FP_APP_NAME = admin` |
| `public/api/index.php` | `/api/` | `<根>/api/app` | `FP_APP_NAME = api` |

推导规则很简单：

- 入口目录叫 `public` → 主应用，应用目录取 `<根>/app`；
- 入口目录的上一级叫 `public` → 多应用，应用名就是入口目录名，应用目录取 `<根>/<应用名>/app`；
- 两种情况都不是（入口直接放在项目根，旧布局）→ 应用目录取入口同级的 `app/`，行为不变。

`FP_ROOT`（站点根）、`FP_WEB_ROOT`（Web 根，即 `public/`）、`FP_PATH`（应用目录）、`FP_APP_NAME`（应用名）都会按这条规则定好，日志、session、全局配置一律以 `FP_ROOT` 为基准，三个入口共用一份。

应用配置以 `array_replace_recursive` 的方式**覆盖**全局 `config/`，所以三个入口可以分别连主库、日志库、只读库，互不干扰。

需要固定路径时也可以在入口里先定义，优先采用：

```php
define('FP_PATH', __DIR__.'/../app');   // 入口里先定义就优先生效
```

## api 入口的典型写法

`public/api/index.php`：

```php
<?php
define('FP_ENV',          'production');
define('FP_API',          true);     // 接口模式：success() / error() 输出 JSON
define('FP_AUTO_DISPLAY', false);    // 不找模板，方法里直接输出
include __DIR__.'/../../fastphp/FastPHP.php';
```

之后控制器里 `$this->json(...)`、`$this->success(...)` 都是纯 JSON，不会再多渲染一次模板。页面应用（如后台）则写 `define('FP_API', false);`，即使为了手动 `display()` 关掉 `FP_AUTO_DISPLAY`，`error()` 出的也是提示页。

***

## 从旧布局迁移

入口原来放在项目根（`index.php`、`admin/index.php`、`api/index.php`、根 `statics/`）的项目，按下面三步换过来，业务代码不用改：

1. 新建 `public/`，把 `index.php`、`favicon.ico`、`.htaccess` 移进去；`admin/index.php`、`api/index.php` 移到 `public/admin/index.php`、`public/api/index.php`。
2. 根 `statics/` 改名为 `public/static/`，模板里 `/statics/...` 的引用改成 `/static/...`。
3. 把 Web 服务器的站点根指到 `public/`，重启 PHP。

代码里引用了 `statics` 路径、`./sessions` 目录的地方按新路径改一次即可。
