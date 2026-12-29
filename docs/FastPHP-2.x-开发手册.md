# FastPHP 2.x 完整开发手册

> 版本：2.7.3
> 适用：PHP 7.3 ~ 8.2（已在 7.3.4 / 8.0.2 / 8.2.9 实测）
> 定位：
> **轻量、零强制依赖（只要求 PDO）、多入口、一个入口文件就能跑**
> 本文是「怎么用」的手册；接口逐条清单见《FastPHP-2.x-API文档.md》，逐版本改动见 [CHANGELOG.md](./CHANGELOG.md)（线上「更新日志」页），设计细节与验证记录见《FastPHP-2.x-变更记录.md》。



***

## 目录

1. [2.0 是什么，不是什么](#1-20-是什么不是什么)

2. [安装与第一个页面](#2-安装与第一个页面)

3. [目录结构与多入口](#3-目录结构与多入口)

4. [配置](#4-配置)

5. [路由规则](#5-路由规则)

6. [控制器 Controller](#6-控制器-controller)

7. [请求与响应](#7-请求与响应)

8. [数据库与查询构造器](#8-数据库与查询构造器)

9. [模型 Model](#9-模型-model)

10. [关联查询](#10-关联查询)

11. [视图与模板](#11-视图与模板)

12. [验证器 Validate](#12-验证器-validate)

13. [缓存](#13-缓存)

14. [分页](#14-分页)

15. [验证码 / 上传 / 图片 / Markdown](#15-验证码--上传--图片--markdown)

16. [权限控制 Access](#16-权限控制-access)

17. [安全实践](#17-安全实践)

18. [性能实践](#18-性能实践)

19. [部署上线](#19-部署上线)

20. [从 1.2.2 迁移](#20-从-122-迁移)

21. [排错手册](#21-排错手册)

22. [附录：助手函数与常量速查](#22-附录助手函数与常量速查)

23. [更新日志](#23-更新日志)



***

## 1. 2.0 是什么，不是什么

**是**：1.2.2 的向后兼容升级。老项目的目录、视图、URL、`db()` 调用方式不变，控制器与模型把基类改成 `Controller` / `Model`、类名去掉后缀即可，只是多了「数据库分层 + 模型特性 + 请求响应验证」。

**不是**：不是 ThinkPHP 的复刻。没有容器、没有中间件管道、没有 Composer 依赖、没有注解路由。你要的是「一个入口文件 + 一个 app 目录」就能上线，这一点没变。

能力对照：



| 能力    | 1.2.2                   | 2.0                                                               |
| ----- | ----------------------- | ----------------------------------------------------------------- |
| 查询条件  | 只有字符串 / 单层数组            | 数组运算符 DSL、闭包分组、`when`、联表别名                                        |
| 数据库错误 | 静默 / 拼字符串               | PDO 真预处理 + 异常 + 字段白名单                                             |
| 模型    | 只有 `$this->m` 查询对象      | 获取器 / 修改器 / 搜索器 / 字段映射 / 时间戳 / 软删除 / 事件 / 关联                      |
| 关联    | 无                       | `hasOne / hasMany / belongsTo / belongsToMany` + 预载 + `withCount` |
| 验证    | `dataChecker`（表单场景）     | 新增 `Validate`，规则 30+，支持场景 / 批量 / 闭包 / 唯一性                         |
| 请求响应  | 直接用 `$_GET` / `$_POST`  | `Request` / `Response` 对象                                         |
| 缓存    | file / redis / memcache | 同上，修了原子写等缺陷                                                       |
| 基类命名  | 旧版控制器 / 模型基类  | `Controller` / `Model`，类名驼峰首字母大写                                       |

**核心宗旨没有变**：不引入任何第三方库，不用 Composer 也能跑，删掉 `vendor` 不影响任何功能。

### 1.1 命名规范（2.0 起统一，参照 ThinkPHP）

2.0 把全框架的命名统一到 ThinkPHP 的规范上，方便从 TP 迁过来的同学一眼看懂。



| 类型       | 规则        | 正例                                                     | 反例                            |
| -------- | --------- | ------------------------------------------------------ | ----------------------------- |
| 类        | 驼峰，首字母大写  | `Controller`、`Model`、`Article`、`UserType`、`FileCacher` | `controller`、`article_model`  |
| 函数       | 全小写 + 下划线 | `get_client_ip`、`find_file`、`set_session`      | `getClientIp`、`GetClientIp`   |
| 方法       | 驼峰，首字母小写  | `getUserName`、`paginate`、`withCount`                   | `GetUserName`、`get_user_name` |
| 属性       | 驼峰，首字母小写  | `tableName`、`instance`、`cacher`                        | `TableName`、`table_name`      |
| 常量       | 全大写 + 下划线 | `FP_PATH`、`FP_DS`、`FP_ENV`                           | `myPath`                      |
| 魔术方法     | 双下划线开头    | `__construct`、`__call`、`__get`、`__autoload`            | `_construct`                  |
| 数据表 / 字段 | 小写 + 下划线  | `fp_article`、`create_time`                             | `MyArticle`、`createTime`      |

**文件名与类名的对应关系**

框架自动加载不是「文件名必须等于类名」，而是三级回退查找（`find_file()`）：



```text
类 Index          →  controller/index.php   （首字母小写）
类 Article          →  model/article.php     （全小写）
类 Db               →  tools/db.php           （全小写）
```

也就是说：**文件名用小写，类名用大写驼峰**，这是 2.0 的统一写法，Linux 服务器上也不会因为大小写失配而 404。



**函数命名**

函数统一用小写 + 下划线，与 ThinkPHP 的助手函数风格一致：

| 函数 | 说明 |
| --- | --- |
| `set_session()` / `get_session()` / `remove_session()` | 读写删 session |
| `set_cookie()` / `get_cookie()` / `remove_cookie()` | 读写删 cookie |
| `set_token()` / `get_token()` | 生成 token、取出并销毁 token |
| `trim_all()` | 递归去空白 |
| `router()` | 路由解析 |
| `post()` | 修正 POST |
| `cache_name()` | 缓存命名 |
| `find_file()` | 类名转文件路径（三级回退） |
| `cost()` | 耗时 / 内存 |
| `data_to_option()` / `is_selected()` | 模板辅助 |

`db()`、`model()`、`u()`、`e()`、`p()`、`c()`、`sc()`、`tool()`、`request()`、`response()`、`validate()`、`collect()` 这类短名与 TP 一致，直接使用。

**控制器、模型、验证器：只写类名，不加后缀**

2.0 起与 ThinkPHP 6 / 8 一致，类名就是文件名去掉 `.php` 的那部分，不再带 `Controller`、`Model` 后缀：



| 类型  | 文件                            | 类名                                                   | 取用方式                                    |
| --- | ----------------------------- | ---------------------------------------------------- | --------------------------------------- |
| 控制器 | `app/controller/article.php` | `class Article extends Controller`                   | URL `?pathInfo=article/index`           |
| 模型  | `app/model/article.php`      | `class Article extends Model`                        | `model('article')` / `model('Article')` |
| 验证器 | `app/validate/article.php`  | `class Article extends Validate`（同名模型时加 `namespace`） | `$this->validate($data, 'Article')` |

路由按「文件名 → 类名驼峰」解析，取模型只写 `model('article')`，类名上不带后缀。

**验证器：`class User extends Validate`，与模型同名时加 `namespace`**

验证器的类名同样等于文件名（`app/validate/user.php` → `class User`），有三种组织方式，按项目情况选一种。

**写法一（推荐；项目里有同名模型时必须用）**：文件顶部写 `namespace app\validate;`



```php
<?php
// app/validate/user.php
namespace app\validate;
class User extends \fast\tools\Validate{
    protected $rule = array(
        'nickname' => 'require|length:2,20',
        'email'    => 'email',
    );
    protected $message = array('nickname' => '昵称 2 ~ 20 字');
    protected $scene   = array('edit' => array('nickname'));
}
```

`namespace` 让 `app\validate\User` 和模型 `User` 变成两个不同的类，互不干扰 —— ThinkPHP 的 `app\validate\User` 就是这么做的。

**写法二（项目里没有同名模型时）**：直接用全局类名，继承框架提供的全局别名 `Validate`



```php
<?php
// app/validate/goods.php
class Goods extends Validate{
    protected $rule = array('name' => 'require|length:2,30');
}
```

**写法三（不想写类）**：文件里 `return` 一个实例或规则数组



```php
<?php
// app/validate/article.php
$v = new \fast\tools\Validate(array(
    'title' => 'require|max:100',
));
$v->scene('edit', array('title'));
return $v;
```

调用三种写法完全一样：



```php
$v = $this->validate($data, 'User');       // 全部规则，失败抛 ValidateException
$v = $this->validate($data, 'User.edit');  // 使用 edit 场景
$v = validate('User');                     // 全局函数直接取验证器实例
if(!$v->check($data)){ echo $v->getError(); }
```

**同名保护**：如果验证器文件写了全局类名（没 `namespace`）而项目里已有同名模型，框架会在 `include` 之前抛 `FastException`，提示加 `namespace app\validate;`，不会出现白屏的「Cannot declare class」。

**新写代码的建议**



**命名空间规范（2.0 起固定）**

| 位置 | 文件 | 命名空间与类 |
| --- | --- | --- |
| 入口控制器 | `app/controller/article.php` | `namespace app\controller; class Article extends Base` |
| 控制器基类 | `app/controller/base.php` | `namespace app\controller; class Base extends \fast\Controller` |
| 模型 | `app/model/article.php` | `namespace app\model; class Article extends \fast\Model` |
| 验证器 | `app/validate/user.php` | `namespace app\validate; class User extends \fast\Validate` |
| 工具类 | `fastphp/tools/foo.php` | `namespace fast\tools; class Foo` |

写法示例：

```php
<?php
namespace app\controller;

class Article extends Base{
	public function index(){
		$list = model('article')->where('status', 1)->select();
		return $this->fetch('article/index');
	}
}
```

控制器、模型、验证器都可以直接 `use fast\Xxx`，例如：

```php
use fast\Validate;
use fast\Model;
use fast\Controller;
use fast\Request;
use fast\Response;
use fast\Session;
use fast\Cookie;
use fast\Db;
use fast\Cache;
use fast\tools\Image;
use app\controller\Base;
use app\model\User;
```

`fast\Validate` / `fast\Request` / `fast\Response` / `fast\View` 这类顶层别名，自动加载在顶层找不到文件时会回退 `fast\tools\Xxx` 并注册别名，不需要自己写门面文件。

旧的 `FastPHP\tools\Xxx` 前缀已在 2.1 移除；`class article_model` 这种下划线类名同样不建议。



***

## 2. 安装与第一个页面

### 2.1 获取框架

三种方式任选一种。官网 <https://fastphp.hawaskar.com>，作者 adiljan。

**本地包**（解压即用）：`FastPHP-2.0.0-framework.zip`，81.9 KB / 49 个文件，含框架核心、最小 `app` 骨架和入口文件。

**Git / Gitee**：

```bash
git clone https://github.com/adiljant/fastphp.git
git clone https://gitee.com/adiljant/fastphp.git
```

**Composer**（可选集成，框架零依赖，不用也行）：

仓库根的 `composer.json` 声明包名 `adiljant/fastphp`、`type: project`，运行依赖只有 `php >= 7.3`、`ext-json`、`ext-pdo`；`mbstring`、`fileinfo`、`gd`、`pdo_mysql`、`redis`、`memcache` 列为建议扩展。仓库尚未登记 Packagist，推荐「框架放项目根 + 只用 Composer 管命名空间」：

```json
{
    "autoload": {
        "psr-4": { "fast\\": "fastphp/" }
    }
}
```

```bash
composer dump-autoload -o
```

要整包引入时用 VCS 仓库（已发布 `v2.6.0` 标签，可直接写 `^2.6`）：

```bash
composer config repositories.fastphp vcs https://github.com/adiljant/fastphp
composer require adiljant/fastphp:^2.6
```

这几种方式拿到的 `fastphp/` 完全一致，区别只在于本地包不含示例模型、文档与测试。

### 2.2 环境要求



* PHP >= 7.3，开启 `pdo_mysql`（MySQL）或 `pdo_sqlsrv`（SQL Server）、`mbstring`

* Composer 声明的必需扩展：`ext-json`、`ext-pdo`（PHP 8 默认开启）；`gd` 用于验证码与水印/缩略图，`fileinfo` 用于上传真实 MIME 校验

* Web 服务器：Nginx / Apache / IIS 均可；本地可用 `php -S`

* 数据库：MySQL 5.5+ / MariaDB 10+

### 2.3 三步跑起来

**第一步**，把框架包解压到**项目根**（Web 站点根是它里面的 `public/`），结构如下：



```text
项目根/
├── public/         ← Web 站点根指到这里
│   ├── index.php   入口
│   ├── admin/      后台入口
│   ├── api/        接口入口
│   ├── static/     静态资源
│   └── upload/     上传落盘
├── fastphp/
├── config/
├── composer.json   ← 可选：PSR-4 映射与第三方包
├── cli.php
└── app/            ← 第一次访问会自动创建
```

**第二步**，改 `public/index.php`（一般不用改，只确认路径）：



```php
<?php
define('FP_ENV',       'development');  // 开发期；上线改 'production'
define('FP_VIEW_TYPE', 'dir');  // 模板用目录形式：views/控制器/方法.php
include __DIR__.'/../fastphp/FastPHP.php';
```

**第三步**，把站点根指到 `public/`，浏览器访问站点地址。框架检测到没有 `app/` 会自动生成骨架，然后看到 FastPHP 欢迎页。

接着填数据库。全局默认在 `config/db.php`，只改本站就写 `app/config/db.php`：



```php
<?php
return array(
	'db' => array(
		'host'         => '127.0.0.1',
		'port'         => 3306,
		'dbname'       => 'myapp',
		'user'         => 'root',
		'pwd'          => '你的密码',
		'charset'      => 'utf8mb4',
		'pre'          => 'fp_',        // 表前缀，没有就留空
		'databaseType' => 'mysql',
	),
);
```

### 2.4 写第一个控制器

`app/controller/index.php`：



```php
<?php
class Index extends Controller {
	public function index(){
		$list = db('article')->where('status', 1)->order('id', 'desc')->limit(10)->select();
		$this->assign('list', $list);
		$this->assign('title', '最新文章');
		// 不需要手动 display()，FP_AUTO_DISPLAY 为 true 时框架自动渲染
	}
}
```

`app/views/index/index.php`：



```php
<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="utf-8"><title><?php echo e($this->title); ?></title></head>
<body>
	<h1><?php echo e($this->title); ?></h1>
	<ul>
	<?php foreach($this->list as $row){ ?>
		<li><a href="<?php echo u('article', 'detail', $row['id']); ?>"><?php echo e($row['title']); ?></a></li>
	<?php } ?>
	</ul>
</body>
</html>
```

访问 `http://你的域名/`，列表就出来了。

> 模板里所有变量都挂在
> `$this->`
> 上，这是 FastPHP 一贯的约定，2.0 没有改。

### 2.5 用内置服务器快速验证（不装 Nginx 也能测）



```bash
cd /path/to/site
php -S 127.0.0.1:8899
# 访问 http://127.0.0.1:8899/index.php?pathInfo=index/index
```

内置服务器不读 `.htaccess`，所以要带上 `?pathInfo=`。想用「干净 URL」，见第 19 章「部署上线」的伪静态一节。



***

## 3. 目录结构与多入口

### 3.1 完整结构



```text
项目根/
├── public/                   Web 根目录：站点只指到这里
│   ├── index.php             入口一：前台（应用目录 app/）
│   ├── .htaccess             Apache 伪静态（/admin、/api 分流）
│   ├── admin/index.php       入口二：后台（应用目录 admin/app/）
│   ├── api/index.php         入口三：接口（应用目录 api/app/）
│   ├── static/               静态资源
│   └── upload/               上传落盘
├── cli.php                   命令行入口
├── access.sql                Access 权限表建表脚本（fp_user / fp_usergroup）
├── common/                   公共应用：三个应用共用，不对外访问（无对应 URL）
│   ├── controller/           common\controller\*（Base 公共基类）
│   ├── model/                common\model\*
│   ├── validate/             common\validate\*
│   ├── middleware/           common\middleware\*
│   ├── command/              common\command\*（与 app/command 一起被 cli 发现）
│   ├── lang/                 公共语言包（应用同键覆盖）
│   ├── config/               公共配置（优先级低于全局 config/）
│   └── functions.php         公共函数（存在即自动载入）
├── config/                   全局配置：所有应用共用（一个文件管一段）
│   ├── app.php               routeFallback、allowCacheType
│   ├── db.php                数据库
│   ├── cache.php             缓存
│   ├── view.php              布局
│   ├── captcha.php           验证码
│   ├── upload.php            上传
│   ├── image.php             图片处理
│   ├── markdown.php          Markdown 解析
│   └── access.php            权限
├── admin/app/                入口二的应用目录
│   ├── controller/           控制器（Admin.php 后台基类 / index.php 入口）
│   ├── views/                模板
│   ├── lang/                 语言包
│   └── config/               后台配置（覆盖 config/）
├── api/app/                  入口三的应用目录
│   ├── controller/           控制器（返回 JSON）
│   ├── lang/
│   └── config/
├── app/                      入口一的应用目录
│   ├── config/               本入口配置（覆盖全局 config/）
│   │   ├── app.php
│   │   └── db.php
│   ├── router.php            自定义路由（FP_ROUTE = true 时生效）
│   ├── controller/          控制器
│   ├── model/               模型（2.0 起优先从这里加载）
│   ├── views/                模板
│   ├── data/                 数据文件（博客示例文章）
│   └── lang/                 语言包
├── fastphp/                  框架核心（升级时整体替换即可）
│   ├── FastPHP.php           基类 + 常量 + 启动
│   ├── functions.php         自动加载 + 助手函数
│   ├── create.php            应用骨架生成器
│   ├── config.php            框架出厂默认（别改）
│   ├── templates/            骨架模板（含 config/ 模板）
│   ├── model/               框架自带模型目录
│   └── tools/                2.0 工具层
└── storage/                  运行时目录（日志、session，首次运行自动创建）
```

### 3.2 三个入口为什么能各用一套库

入口都在 `public/` 下，`FP_PATH` 按**入口所在目录**推导：入口目录是 `public` 就是主应用（`<根>/app`），入口目录的上一级是 `public` 就是多应用（`<根>/<应用名>/app`）。

于是：



| 入口文件                 | 访问地址    | 使用的应用目录      | 使用的配置                   |
| -------------------- | ------- | ------------ | ----------------------- |
| `public/index.php`   | `/`     | `<根>/app`   | `app/config/`     |
| `public/admin/index.php` | `/admin/` | `<根>/admin/app` | `admin/app/config/` |
| `public/api/index.php`   | `/api/`   | `<根>/api/app`   | `api/app/config/`   |

应用配置以 `array_replace_recursive` 的方式**覆盖**全局 `config/`，所以三个入口可以分别连主库、日志库、只读库，互不干扰。日志、session、全局配置一律以 `FP_ROOT`（项目根）为基准，三个入口共用。

需要特殊路径时照样能手动指定：



```php
define('FP_PATH', __DIR__.'/../app');   // 入口里先定义就优先生效
```

### 3.3 api 入口的典型写法

`public/api/index.php`：



```php
<?php
define('FP_ENV',          'production');
define('FP_API',          true);    // 接口模式：success() / error() 输出 JSON
define('FP_AUTO_DISPLAY', false);   // 不找模板，方法里直接输出
include __DIR__.'/../../fastphp/FastPHP.php';
```

之后控制器里 `$this->json(...)`、`$this->success(...)` 都是纯 JSON，不会再多渲染一次模板；页面应用写 `define('FP_API', false);`，即使关掉自动渲染，`error()` 出的仍是提示页。

### 3.4 公共应用 common/

三个应用都要用的代码不要各写一份，放 `common/`：

```text
common/
├── controller/    common\controller\Base      公共控制器基类
├── model/         common\model\User           公共模型
├── validate/      common\validate\User        公共验证器
├── middleware/    common\middleware\Auth      公共中间件
├── command/       common\command\Backup       公共命令
├── lang/          公共语言包
├── config/        公共配置
└── functions.php  公共函数（存在即自动载入）
```

```php
<?php
// common/controller/Base.php
namespace common\controller;

use fast\Controller;

class Base extends Controller {
	protected function requireLogin(){ /* 三个应用共用的登录检查 */ }
}
```

```php
<?php
// app/controller/index.php —— 前台控制器继承公共基类
namespace app\controller;

class Index extends \common\controller\Base {
	public function index(){ $this->requireLogin(); }
}
```

加载与合并规则：

| 对象 | 规则 |
|---|---|
| 类 | `common\controller\Base` / `common\model\User` / `common\validate\User` / `common\middleware\Auth` / `common\command\Backup` / `common\Service` |
| 模型 | `model('User')`：先 `app/model`，没有再 `common/model`（应用同名优先） |
| 验证器 | `validate('User')`：先 `app/validate`，没有再 `common/validate` |
| 配置 | 出厂默认 < `common/config` < 站点根 `config/` < 应用 `app/config/` |
| 语言包 | 先 `common/lang`，再应用 `lang/`，同键应用覆盖 |
| 命令 | `common/command` 与 `app/command` 一起扫描，同名应用优先；公共命令的命名空间是 `common\command` |

**为什么访问不到**：`common/` 在 Web 根 `public/` 的上一级，Web 服务器不会映射它；路由层又把 `common` 列为保留名，`/common/index`、`/common/controller/base` 一律 404（开发环境也不回退首页）。站点根务必指向 `public/`。



***

## 4. 配置

配置按 ThinkPHP 的目录约定组织：一个文件管一段，改哪段开哪个文件。

```text
config/                    全局配置：对所有应用有效
├── app.php                routeFallback、allowCacheType（散键，平铺到顶层）
├── db.php                 数据库
├── cache.php              缓存
├── view.php               视图布局
├── captcha.php            验证码
├── upload.php             文件上传
├── image.php              图片处理
└── access.php             权限

app/config/                应用配置：只写要覆盖的键（admin、api 各自一份）
├── app.php
├── db.php
└── ...
```

### 4.1 文件层与合并顺序

| 层 | 位置 | 作用 | 升级时 |
| --- | --- | --- | --- |
| 出厂默认 | `fastphp/config.php` | 框架自带兜底 | 整目录覆盖，**不要改** |
| 公共配置 | `common/config/` | 多应用共用（低于全局 `config/`） | 保留你的值 |
| 全局配置 | `config/` | 所有应用共用 | 保留你的值 |
| 应用配置 | `<应用目录>/config/` | 只对本应用生效 | 保留你的值 |

```text
fastphp/config.php     出厂默认
        │  array_replace_recursive
        ▼
common/config/         公共（多应用共享）
        │
        ▼
config/                全局
        │
        ▼
app/config/            应用（同名键覆盖）
        │
        ▼
sc('db', 'host')       文件层最终值（运行时覆盖见 4.8）
```

后一层只覆盖它写了的键，其余自动继承。所以应用配置不用抄整份：

```php
<?php
// app/config/db.php —— 只写本站要改的
return array(
	'port'   => 3307,
	'dbname' => 'mysite',
	'pwd'    => '',
);
```

### 4.2 文件与配置项

文件名就是配置项名，文件内容 `return` 该段数组：

| 文件 | 配置项 | 内容 |
| --- | --- | --- |
| `app.php` | （平铺顶层） | `routeFallback`、`forceHttps`、`allowCacheType`、`middleware` |
| `db.php` | `db` | 数据库（本地凭据可放同目录 `db.local.php`，已在 .gitignore） |
| `cache.php` | `cache` | 缓存 |
| `view.php` | `view` | 布局与提示页模板 |
| `captcha.php` | `captcha` | 验证码默认值 |
| `upload.php` | `upload` | 上传默认值 |
| `image.php` | `image` | 图片处理默认值 |
| `markdown.php` | `markdown` | Markdown 解析默认值 |
| `access.php` | `access` | 权限 |
| `session.php` | `session` | session 与 cookie 安全属性 |
| `cookie.php` | `cookie` | cookie 默认属性 |
| `log.php` | `log` | 日志 |

`app.php` 是例外：键直接落到顶层，不套 `app` 一层，所以 `sc('routeFallback')` 的老写法不用改。

### 4.3 多入口各用一套

应用配置跟着**入口**走，谁在跑就读谁的 `config/`：

| 入口 | 应用目录 | 应用配置 |
| --- | --- | --- |
| `public/index.php` | `<根>/app` | `app/config/` |
| `public/admin/index.php` | `<根>/admin/app` | `admin/app/config/` |
| `public/api/index.php` | `<根>/api/app` | `api/app/config/` |

全局 `config/` 三个入口共用。分不清当前读哪份，打印 `p(FP_PATH)`。

### 4.4 读取配置

```php
<?php
sc();                  // 整个配置数组
sc('db');              // db 整段
sc('db', 'host');      // 单项
c('db', 'port');       // 与 sc() 等价

config();              // 同 sc()，ThinkPHP 风格入口
config('db.host');     // 点语法，等价 sc('db', 'host')
config('routeFallback'); // 顶层散键也能取
```

文件层有静态缓存，同一请求只加载一次；改完文件刷新即生效，不用重启 PHP。要在不碰文件的前提下临时改值，用 `config_set()`（见 4.8）。

> 1.x 的 `c()` 只读 `app/config.php`，读不到框架默认值。2.0 起 `c()`、`sc()`、`config()` 读同一份合并结果，旧代码不用改。

### 4.5 常用配置项

**数据库 `config/db.php`**

```php
<?php
return array(
	'databaseType' => 'mysql',
	'host'         => '127.0.0.1',
	'port'         => '3306',
	'user'         => 'root',
	'pwd'          => '',
	'dbname'       => 'test',
	'charset'      => 'utf8',
	'pre'          => '',        // 表前缀，fp_ 则 db('article') 查 fp_article
);
```

**缓存 `config/cache.php`**

```php
<?php
return array(
	'type'     => 'file',        // file / memcache / redis
	'host'     => '127.0.0.1',
	'password' => '',
	'port'     => '6379',
	'pre'      => 'fastphp_',    // 多站点共用一个 redis 时必须区分
);
```

可选类型由 `config/app.php` 的 `allowCacheType` 约束。

**视图 `config/view.php`**

```php
<?php
return array(
	'layout' => null,            // null/''/false 不套布局；'main' 套 layouts/main.php
);
```

优先级（高 → 低）：模板 `$this->layout()` → 控制器 `$layout` → 应用 `config/view.php` → 全局 `config/view.php` → 出厂默认。详见第 11 章。

**权限 `config/access.php`**

```php
<?php
return array(
	'session'   => 'user',
	'uid'       => 'uid',
	'group'     => 'group',
	'guest'     => 'guest',
	'super'     => 'admin',
	'groups'    => array(
		'guest'  => array(),
		'user'   => array('post.add', 'post.edit.own'),
		'editor' => array('post.*'),
		'admin'  => array('*'),
	),
	'db'        => null,
	'loginUrl'  => null,
	'denyUrl'   => null,
	'token'     => false,
	'tokenKey'  => '_token',
	'tokenTtl'  => 7200,
	'tokenOnce' => true,
	'ipAllow'   => array(),
	'ipDeny'    => array(),
);
```

详见第 16 章。

**验证码 / 上传 / 图片 / Markdown `config/captcha.php` / `upload.php` / `image.php` / `markdown.php`**

```php
<?php
// captcha
return array(
	'length' => 4, 'width' => 110, 'height' => 36,
	'fontsize' => 16, 'font' => null, 'line' => 6, 'dot' => 80, 'angle' => 30,
	'session' => 'fp_captcha', 'ttl' => 300,
);

// upload
return array(
	'maxSize' => 2097152, 'exts' => array('jpg', 'jpeg', 'png', 'gif', 'webp'),
	'savePath' => 'public/upload', 'urlPath' => '/public/upload',
	'autoSub' => true, 'autoName' => true, 'replace' => true, 'checkMime' => true,
);

// image
return array('quality' => 90, 'font' => null);
```

构造时传数组只覆盖本次，详见 15.5。

### 4.6 常量与配置的分工

必须早于框架加载就确定的开关用常量，写在入口 `index.php`：

```php
<?php
define('FP_ENV',          'development');
define('FP_VIEW_TYPE',    'dir');
define('FP_ROUTE',        FALSE);
define('FP_AUTO_DISPLAY', TRUE);
define('FP_API',          FALSE);   // true 接口（JSON 响应），false 页面（提示页）
define('FP_SESSION_START', FALSE);

require './fastphp/FastPHP.php';
```

记忆法：**常量管「框架怎么跑」，配置管「你的数据怎么连」**。

| 想改什么 | 改哪里 |
| --- | --- |
| 数据库、缓存、权限、布局、上传 | `config/`（全局）或 `<应用目录>/config/`（单应用） |
| 只在本请求内临时改值，不动文件 | `config_set()` / `config_reset()`（见 4.8） |
| 调试、错误显示、视图形态、路由开关 | 入口 `index.php` 的 `define` |
| 框架出厂默认 | `fastphp/config.php`（不要动） |

### 4.7 自定义配置

加个文件就有新的一段：

```php
<?php
// config/site.php
return array(
	'name'    => '我的站点',
	'perPage' => 15,
);
```

```php
<?php
sc('site', 'name');       // 我的站点
config('site.perPage');   // 15
```

### 4.8 运行时覆盖配置

不改文件、只在当前请求的内存里临时改配置：

```php
<?php
config_set('view.jump', 'admin/app/views/jump.php');   // 点语法写入
config('view.jump');                                    // 立刻读到新值

config_set(array(                                      // 批量写入
	'site.name' => '演示站',
	'markdown.hardwrap' => true,
));

config_set('view.jump', null, true);   // 第三参 true = 撤销覆盖，回落文件值
config_reset();                        // 清空全部运行时覆盖
config_reset('site.name');             // 只撤销一项
```

- 返回值是写入前的有效值（批量写入返回「键 => 旧值」），可用来还原。
- 优先级：**运行时 > 应用 `config/` > 全局 `config/` > `common/config/` > 出厂默认**。
- 数组值深度合并，只改写了的那几个键，不会整体替换整段。
- 典型用途：后台换一套跳转提示页、多站点按域名切站点名、测试与 CLI 临时指向另一个库。

两个边界：

1. **已实例化的对象不回溯**。`Upload`、`Captcha` 在构造时已经把配置合并进属性，之后再 `config_set` 不会影响它；这类对象仍用构造参数。
2. **CLI 下会跨命令残留**。web 每请求一个进程，覆盖自然重置；`cli.php` 同一进程连跑多条命令时，命令末尾要 `config_reset()`，测试用例之间也要重置。

### 4.9 三个常见坑

1. **改了没反应**：先确认改的是当前入口读的那份。`admin` 跑的是 `admin/app/config/`，改根目录 `app/config/` 的没用。
2. **`app.php` 别套段名**：`config/app.php` 里直接 `return array('routeFallback' => false)`；套一层 `'app' => array(...)` 会读不到。
3. **不要把密码放进 `fastphp/config.php`**：升级整目录覆盖。项目值写 `config/db.php` 或应用 `app/config/db.php`，后者进 `.gitignore`。

## 5. 路由规则

### 5.1 基本形态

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

### 5.2 分页段 `page_N`

URL 里的 `page_N` 不会进 `$gets`，而是被解析成分页页码常量：



```text
/?pathInfo=article/list/page_3      →  FP_PAGE = 3
```

控制器里直接用：



```php
$page = defined('FP_PAGE') ? FP_PAGE : 1;
```

分页链接由 `page.php` 生成时会自动带上 `page_N`，不需要你手写。

### 5.3 自定义路由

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

// 请求方法限制：单个 'post' 或 array('get','post')（支持 _method 覆盖，不匹配返回 405）
'register' => array('user', 'register', array('method' => 'post')),
```

### 5.4 路由兜底

默认行为：控制器或方法不存在时回落到 `index`，输出首页。生产环境建议关掉：



```php
// app/config/ 下的文件，如 app/config/app.php
return array(
	'routeFallback' => false,   // 不存在就 404
);
```

关闭后 `?pathInfo=notexist` 返回 HTTP 404，而不是「200 + 首页内容」—— 对 SEO 和监控都更诚实。

### 5.5 生成 URL



```text
u('article', 'detail', 5);            // /index.php?pathInfo=article/detail/5
u('article', 'list', '', 3);          // 带分页段：.../page_3
e(u('article', 'detail', 5));         // 输出到 HTML 前记得转义
```



***

## 6. 控制器 Controller

### 6.1 最小控制器



```php
<?php
class Article extends Controller {
	public function index(){}
	public function detail(){}
}
```

文件名 = 控制器名 + `.php`，类名 = 控制器名 + `Controller`，两者大小写都要对上（Linux 区分大小写）。

### 6.2 生命周期



```text
入口 index.php
  → router() 解析 pathInfo
  → require app/controller/xxx.php
  → new Index()
  → __init()              公共初始化（登录校验、公共变量）
  → 目标方法()
  → display()             仅 FP_AUTO_DISPLAY = true
```

`__init()` 里必须调用 `parent::__init()`，否则 `$this->db`、`$this->templateDir` 不会初始化：



```php
public function __init(){
	parent::__init();
	if(empty($_SESSION['admin_id'])){$this->redirect(u('user', 'login'));}
}
```

### 6.3 输出与跳转



```php
$this->assign('list', $list);              // 模板变量
$html = $this->fetch();                    // 渲染成字符串（不输出）
$this->display();                          // 直接输出
$this->redirect('/login');                 // 302 跳转并 exit
$this->json($data);                        // {"status":"ok","data":...}
$this->json($data, 'error', 400);          // 2.0：自定义 type 和状态码
$this->success('保存成功', array('id' => 3), '/article');
$this->error('标题不能为空');               // 接口出 JSON，页面出提示页
```

`success()` / `error()` 会自动判断响应格式：`FP_API = true`、AJAX、`Accept: application/json`、JSON 请求体四种情况出 JSON，其余出带跳转的提示页。提示页不是硬编码字符串，而是渲染 `fastphp/templates/jump.php`，用 `config/view.php` 的 `jump` 键可以换成自己的模板（详见 11.12）。

`FP_API`（响应格式）与 `FP_AUTO_DISPLAY`（是否自动渲染视图）是两件事，入口里分开写：

```php
// 接口应用 public/api/index.php
define('FP_API', true);
define('FP_AUTO_DISPLAY', false);

// 页面应用 public/admin/index.php（控制器里手动 display()）
define('FP_API', false);
define('FP_AUTO_DISPLAY', false);
```

老入口没写 `FP_API` 时，框架继续按「`FP_AUTO_DISPLAY = false` 即接口」判断，升级不改变既有行为。

### 6.4 常用属性



```php
class Article extends Controller {
	public $tableName = 'article';   // __init 后 $this->db 自动就绪
	public $tableKey  = 'id';
	public $order     = 'id desc';
	public function index(){
		$list = $this->dataList(15);        // 分页列表，分页对象在 $this->pager
		$this->pager;                       // 分页对象
		$row  = $this->getDataById();       // 用 $gets[0] 取一条
	}
}
```

### 6.5 基类方法不能被当成接口

下面这些是基类方法，URL 里写它们会被拦回 `index`，防止把内部方法暴露出去：



```text
__init display json dataList getDataById getDefaultVal skipToIndex
getCacher cache clearCache removeCache initVal intVal
assign fetch redirect success error request validate isPost isGet isAjax
```

所以你**不能**写 `?pathInfo=admin/success`。需要同名动作时换个方法名（如 `doSuccess`）。



***

## 7. 请求与响应

### 7.1 Request



```php
$request = request();      // 单例
// 判断
$request->method();        // GET / POST / PUT ...
$request->isGet(); $request->isPost(); $request->isAjax(); $request->isJson();
$request->isMobile();
// 取值（param 的优先级：路由 > JSON > POST > GET）
$request->param('id', 0);
$request->get('page', 1);
$request->post('title');
$request->json('data.items.0.id');   // 支持点语法
$request->cookie('token');
$request->server('HTTP_HOST');
$request->header('X-Token');
$request->file('avatar');
// 过滤
$data = $request->only(array('title', 'content'));   // 只要这几个
$data = $request->except(array('csrf_token'));       // 排除这几个
$request->has('id');
// 环境
$request->ip();
$request->url();
$request->pathinfo();
```

统一过滤器（去掉所有首尾空格）：



```php
$request->setFilter(function($value){
	return is_string($value) ? trim($value) : $value;
});
```

### 7.2 Response



```php
Response::json(array('code' => 0, 'data' => $list));   // 中文不转义
Response::html('<h1>hi</h1>');
Response::text('plain');
Response::redirect('/login', 302);
Response::download('/path/file.zip', '导出.zip');
// 链式
$r = Response::make('x', 201, array('X-Trace' => 'abc'))->header('X-Foo', 'bar');
$r->getCode(); $r->getHeaders(); $r->getContent();
$r->send();        // 输出并 exit
$r->send(false);   // 输出但不 exit
```

### 7.3 接口返回的统一格式

建议全站统一成：



```json
{"code":0,"msg":"ok","data":{...}}
```



```php
$this->success('ok', $data);          // {"code":0,"msg":"ok","data":...}
$this->error('参数错误');              // {"code":1,"msg":"参数错误","data":null}
```

前端只需要判断 `code === 0`。`error()` 默认返回 HTTP 200（业务失败不是服务器故障），需要真正的状态码时显式写第三个参数，例如 `$this->error('页面不存在', null, 404)`。



***

## 8. 数据库与查询构造器

### 8.1 连接是懒加载的



```php
db('article');               // 什么都没执行，不会连库
db('article')->count();      // 这时才 new PDO
```

连接参数固定：`ERRMODE_EXCEPTION`、`FETCH_ASSOC`、`EMULATE_PREPARES = false`（真预处理）。

### 8.2 取查询对象



```php
db('article');                // 默认连接 db
db('article', 'db_log');      // 指定连接（配置里的键名）
db('article')->alias('a');    // 表别名用 alias()
```

> 第二个参数是
> **连接名**
> ，不是别名。想要别名请用
> `alias()`
> 。

### 8.3 条件：三种写法



```php
// ① 关联数组 + 运算符 DSL
db('article')->where(array(
	'status'      => 1,
	'views'       => array('>=' => 100, '<=' => 500),   // 同字段多运算符自动加括号
	'title'       => array('like' => '%php%'),
	'cate_id'     => array('in' => array(1, 2, 3)),
	'deleted_at'  => array('null' => true),
	'create_time' => array('between' => array(1600000000, 1700000000)),
	'level'       => array(1, 2, 3),                    // 列表 = IN
))->select();
// ② 字段 / 运算符 / 值
db('article')->where('status', 1)->where('views', '>=', 100)->select();
db('article')->where('id', 'in', array(1, 2, 3))->select();
// ③ 原生 + 绑定
db('article')->where('id = ? and status = ?', array(1, 1))->find();
```

支持的运算符：`= != <> > >= < <= like not like in not in between not between is null is not null`，别名 `eq neq ne gt egt lt elt`。

### 8.4 条件分组与动态筛选



```php
// 括号分组：WHERE status = 1 AND ( user_id = 5 OR is_top = 1 )
db('article')
	->where('status', 1)
	->whereGroup(function($q){
		$q->where('user_id', 5)->orWhere('is_top', 1);
	})
	->select();
// 动态追加：条件成立才加
db('article')
	->when($keyword !== '', function($q) use ($keyword){
		$q->where('title', 'like', '%'.$keyword.'%');
	})
	->when($cateId > 0, function($q) use ($cateId){
		$q->where('cate_id', $cateId);
	})
	->select();
```

#### 8.4.1 常用 where 方法

```php
db('article')->where('status', 1)->orWhere('is_top', 1)->select();

// 整组 OR 自动加括号
db('article')->whereOr(array('is_top' => 1, 'is_hot' => 1))->select();

db('article')->whereIn('id', array(1, 2, 3))->select();
db('article')->whereNotIn('cate_id', array(5, 6))->select();
db('article')->whereNull('deleted_at')->select();
db('article')->whereNotNull('cover')->select();
db('article')->whereBetween('views', array(100, 500))->select();
db('article')->whereLike('title', '%ThinkPHP%')->select();

// 原生片段：值一律走绑定
db('article')->whereRaw('views > ? AND status = ?', array(100, 1))->select();

// EXISTS：有评论的文章
db('article')->whereExists(function($q){
	$q->table('comment')->whereRaw('comment.article_id = article.id');
})->select();
```

注意：`IN` 传空数组不会报错：`IN` 编译成 `1 = 0`，`NOT IN` 编译成 `1 = 1`。`LIKE` 的 `%` 需要自己加。

### 8.5 联表



```php
db('article')->alias('a')
	->leftJoin('user u', 'a.user_id = u.id')
	->field('a.id, a.title, u.nickname')
	->where('a.status', 1)
	->order('a.id', 'desc')
	->select();
// 四参写法
db('article')->alias('a')->leftJoin('user u', 'a.user_id', '=', 'u.id')->select();
```

表名会自动补前缀，别名会自动加反引号。`join / leftJoin / rightJoin / innerJoin / joinRaw` 都在。

### 8.6 字段 / 分组 / 排序 / 分页



```php
db('article')
	->field('cate_id, count(*) as total, max(views) as max_views')
	->group('cate_id')
	->having('count(*) > 2')
	->order('total', 'desc')
	->limit(10, 0)     // 长度在前，偏移在后
	->select();
```

`order('views desc, id asc')` 和 `order('views', 'desc')` 都支持；`orderRaw()` 用于特殊写法。

### 8.7 取数



```php
$one   = db('article')->where('id', 1)->find();      // 一行 | null
$list  = db('article')->where('status', 1)->select();// 二维数组
$ids   = db('article')->column('id');                // [1,2,3]
$map   = db('article')->column('title', 'id');       // [1 => '标题1']
$title = db('article')->where('id', 1)->value('title');
$n     = db('article')->count();
$sum   = db('article')->sum('views');
```

大数据量场景，别用 `select()` 全量拉：



```php
// 游标：一批一批取，内存平稳
foreach(db('article')->cursor(1000) as $row){ /* ... */ }
// 分块：返回 false 可提前结束
db('article')->chunk(500, function($rows){
	foreach($rows as $row){ /* ... */ }
});
// 逐行
db('article')->each(function($row){ /* ... */ });
```

### 8.8 写入



```php
$id = db('article')->insert(array('title' => '标题', 'status' => 1)); // 返回自增 ID
db('article')->insertAll($rows);                                     // 批量（自动 200 条一批）
db('article')->where('id', 1)->update(array('title' => '新标题'));
db('article')->where('id', 1)->increment('views', 1);
db('article')->where('id', 1)->decrement('stock', 2);
db('article')->updateOrInsert(array('id' => 1), array('title' => 'x')); // 有则更新无则插入
db('article')->where('id', 1)->delete();
db('article')->truncate();                                           // 危险操作
```

**保护**：`update()` / `delete()` 不带条件直接抛异常。确实要全表就显式写 `whereRaw('1 = 1')`。

### 8.9 事务



```php
// 闭包式：异常自动回滚，正常自动提交
\fast\tools\Database::transaction(function($conn){
	db('account')->where('id', 1)->decrement('money', 100);
	db('account')->where('id', 2)->increment('money', 100);
});
// 手动式
$q = db('account');
$q->beginTransaction();
try{
	$q->where('id', 1)->decrement('money', 100);
	$q->commit();
}catch(\Throwable $e){
	$q->rollback();
	throw $e;
}
```

嵌套事务自动用 `SAVEPOINT`，内层回滚不影响外层。

### 8.10 调试 SQL



```php
echo db('article')->where('status', 1)->toSql();   // 带反引号的 SQL（值用 ? 占位）
$q = db('article')->where('status', 1);
$q->select();
echo $q->getSql();        // 刚执行的 SQL
print_r($q->getBindings()); // 绑定值
// 本次请求所有 SQL（配合底部 trace 面板）
print_r($GLOBALS['sql_log']);
```

开发期把 `FP_ENV` 设为 `development`，页面底部会出现 trace 面板，列出 SQL、耗时、内存。



### 8.11 数据库迁移

迁移 = 「可执行、可回滚」的建表 / 改表脚本，按版本号排序执行，已执行版本记录在 `fp_migration` 表。文件放 `app/migrations/` 或 `common/migrations/`，文件名即版本号：

```php
// common/migrations/20261214000001_create_article.php
return array(
	'name' => '创建文章表',
	'up'   => function ($conn) {
		$pre = $conn->tablePrefix();   // 自动带 config/db.php 的表前缀
		$conn->execute('CREATE TABLE `'.$pre.'article` (...) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		return true;
	},
	'down' => function ($conn) {
		$conn->execute('DROP TABLE `'.$conn->tablePrefix().'article`');
		return true;
	},
);
```

命令：

```bash
php cli.php migrate               # 执行全部待执行迁移
php cli.php migrate rollback      # 回滚最近一次
php cli.php migrate status        # 已执行 / 待执行列表
php cli.php migrate refresh       # 全部回滚后重新执行
```

> MySQL 的 DDL 会隐式提交事务，框架已做容错；数据迁移需要原子性时，在闭包里用 `$conn->transaction()` 包住 DML。

仓库自带 `common/migrations/20261214000001_demo_tables.php`（cate / user / article / comment / tag / article_tag），新环境执行 `php cli.php migrate` 即可跑通博客示例与 `?pathInfo=selftest` 自检。

### 8.12 断线重连

连接被 MySQL 断开（2006 server has gone away / 2013 lost connection）时，框架自动重建连接并重试当前 SQL 一次；事务进行中不重连（避免半提交状态），直接抛异常。长驻 CLI 任务（守护进程、常驻队列）不用再手动处理空闲超时。

***

## 9. 模型 Model

### 9.1 定义

`app/model/article.php`：



```php
<?php
class Article extends Model {
	protected $table = 'article';   // 不写则按类名推断：Article -> article
	protected $pk    = 'id';
}
```

用起来：



```php
$m = model('article');               // 单例式取用
$row = model('article')->find(1);    // 模型对象 | null
$row = Article::find(1);             // 静态调用
```

`model()` 的加载顺序：`app/model/article.php` → `fastphp/model/article.php`。2.0 改成 app 优先，这样升级框架不会覆盖你的模型。

模型类名就是文件名（驼峰首字母大写）：

```php
class Article extends Model {}      // app/model/article.php
```

取模型写短名：`model('article')` 与 `model('Article')` 等价。

关联同理：`belongsTo('user')` 直接命中 `app/model/user.php` 里的 `class User`。

定义项一览（按需覆盖，不用全写）：

| 属性 | 作用 | 默认 |
| --- | --- | --- |
| `$name` | 模型名，表名按它推导 | 类名转下划线 |
| `$table` | 直接指定表名（不含前缀） | 由 `$name` / 类名推导 |
| `$pk` | 主键字段 | `id` |
| `$connection` | 使用的数据库配置名 | `db` |
| `$field` | 字段中文名，供验证时 `:field` 用 | 空 |
| `$auto` | 字段自动完成，新增与更新都处理 | 空 |
| `$insert` | 字段自动完成，仅新增 | 空 |
| `$update` | 字段自动完成，仅更新 | 空 |
| `$type` | 类型转换（ThinkPHP 写法） | 空 |
| `$casts` | 类型转换（框架原生写法） | 空 |
| `$json` | JSON 字段，读写自动编解码 | 空 |
| `$append` | 输出追加的访问器字段 | 空 |
| `$hidden` / `$visible` | 输出隐藏 / 只输出 | 空 |
| `$map` | 字段映射 `db_field => alias` | 空 |
| `$readonly` | 更新时忽略的字段 | 空 |
| `$allowWrite` | 写入白名单，空表示不限制 | 空 |
| `$autoWriteTimestamp` | 自动写入时间戳 | `false` |
| `$createTime` / `$updateTime` | 时间戳字段名 | `create_time` / `update_time` |
| `$timestampType` | 时间戳类型 `int` / `datetime` | `int` |
| `$softDelete` / `$deleteTime` | 软删除开关与字段 | `false` / `delete_time` |
| `$event` | 模型事件绑定 | 空 |
| `$virtual` | 虚拟模型（无表） | `false` |
| `$rule` / `$message` / `$scene` | 模型内验证规则、提示、场景 | 空 |
| `$autoValidate` | 保存时是否自动验证 | `true` |

表名推导顺序：`$table` → `$name` → 类名去 `Model` 后缀转下划线。

```php
class UserLog extends Model {
	protected $name = 'UserLog';   // 表名 user_log
}
```

### 9.2 模型初始化

模型实例化时自动调用 `initialize()`，放「不依赖请求数据的一次性准备」：

```php
class Article extends Model {
	protected function initialize(){
		$this->connection = 'db2';       // 换库
		$this->readonly   = array('user_id');
	}
}
```

`new Article()`、`Article::get(1)`、`model('article')` 都会触发。不要在 `initialize()` 里查数据库——那时还没有具体业务条件，容易变成隐式查询。

### 9.3 获取器：读的时候加工



```php
class Article extends Model {
	// 命名：get + 驼峰字段名 + Attr
	public function getStatusAttr($value, $data){
		$map = array(0 => '草稿', 1 => '已发布', 2 => '已下线');
		return isset($map[$value]) ? $map[$value] : $value;
	}
	// 跨字段虚拟属性：数据库里没有 url 这一列
	public function getUrlAttr($value, $data){
		return '/article/'.$data['id'].'.html';
	}
}
```



```php
$row = model('article')->find(1);
echo $row->status;             // 已发布
echo $row->url;                // /article/1.html
echo $row->toArray()['status'];// 也走获取器
```

> 虚拟属性（库里没这一列）在 2.0 可用，1.x 不行。这是 2.0 修的一个坑。

### 9.4 修改器：写的时候加工



```php
public function setTitleAttr($value, $data){
	return trim($value);
}
public function setPasswordAttr($value, $data){
	return password_hash($value, PASSWORD_DEFAULT);
}
```



```php
$m = model('article');
$m->title = '  带空格的标题  ';   // 落库自动 trim
$m->save();
```

### 9.5 字段映射

应对「数据库叫 `cate_id`，前端想叫 `category_id`」：



```php
protected $map = array(
	'cate_id'     => 'category_id',
	'create_time' => 'created_at',
);
```



```php
$m->fill(array('category_id' => 3));  // 自动还原成 cate_id 落库
echo $m->category_id;                 // 读时自动映射
print_r($m->toArray());               // 输出用别名键
```

### 9.6 类型转换与 JSON 字段



```php
protected $casts = array(
	'views'       => 'int',
	'price'       => 'float',
	'is_top'      => 'bool',
	'create_time' => 'datetime',   // 时间戳 -> Y-m-d H:i:s
	'config'      => 'json',
);
// 或者只标 JSON 列（等价于 casts = json）
protected $json = array('extra', 'images');
```



```php
$m->extra = array('a' => 1, 'b' => array(2, 3));  // 自动 json_encode 落库
$m->save();
echo $m->extra['b'][0];   // 2，读出时自动 json_decode
```

### 9.7 自动时间戳



```php
protected $autoWriteTimestamp = true;      // 开启
protected $createTime = 'create_time';     // 新增时写
protected $updateTime = 'update_time';     // 新增 + 更新都写
protected $timestampType = 'int';          // int（默认）| datetime
```

也可以一行搞定类型：`protected $autoWriteTimestamp = 'datetime';`

新增时不会覆盖已有的 `create_time`，只补空的。

### 9.8 只读字段



```php
protected $readonly = array('create_time', 'user_id');
```

更新时这些字段会被剔除，防住「表单偷偷带 `user_id` 改文章归属」这类越权。

### 9.9 字段自动完成

写库前按规则填字段，省掉控制器里的重复赋值：

```php
class Article extends Model {
	// 新增与更新都处理
	protected $auto = array(
		'status' => 1,
	);

	// 仅新增
	protected $insert = array(
		'create_ip' => array('get_client_ip'),
		'is_top'    => 0,
	);

	// 仅更新
	protected $update = array(
		'update_ip' => array('get_client_ip'),
	);
}
```

两种写法：

- `'字段' => 值`：直接赋值。
- `'字段' => array('函数名', 参数数组)`：调用函数，返回值写进去。

执行顺序：`before_insert` 事件 → 自动时间戳 → 字段自动完成 → 写库。所以自动完成能覆盖时间戳，反过来不行。

> 只做「写前加工」的字段推荐用修改器 `setXxxAttr()`；`$auto` / `$insert` / `$update` 留给固定值注入和函数处理。

### 9.10 搜索器

把「关键词 / 状态 / 时间区间」这类筛选条件写进模型，控制器只负责传参：



```php
class Article extends Model {
	public function searchTitleAttr($query, $value, $data){
		if($value !== '' && !is_null($value)){
			$query->where('title', 'like', '%'.$value.'%');
		}
	}
	public function searchStatusAttr($query, $value, $data){
		if($value !== '' && !is_null($value)){$query->where('status', $value);}
	}
	public function searchCreateTimeAttr($query, $value, $data){
		if(!empty($value[0]) && !empty($value[1])){
			$query->whereBetween('create_time', array(strtotime($value[0]), strtotime($value[1])));
		}
	}
}
```



```php
// 控制器
$query = Article::withSearch(array('title', 'status'), $this->request()->param());
$list  = $query->order('id', 'desc')->paginate(15);
```

空值不会生效，所以「用户没填就不筛选」是自动的。

### 9.11 查询范围



```php
protected function scopePublished($query){
	$query->where('status', 1);
}
protected function scopeCate($query, $cateId){
	$query->where('cate_id', $cateId);
}
```

三种调用方式：



```php
Article::scope('published')->select();      // 显式
Article::published()->select();             // 静态魔法
model('article')->published()->cate(2)->select();// 实例链式
```

### 9.12 模型事件



```php
class Article extends Model {
	protected $event = array(
		'before_insert' => 'fillSlug',
		'after_insert'  => 'clearCache',
	);
	protected function fillSlug($model){
		if(empty($model->slug)){$model->slug = md5($model->title);}
	}
	protected function clearCache($model){ /* ... */ }
	// 也可以直接用方法名约定，不写 $event
	protected function onBeforeUpdate($model){ /* ... */ }
}
```

可用事件：`before_write`、`after_write`、`before_insert`、`after_insert`、`before_update`、`after_update`、`before_delete`、`after_delete`。

### 9.13 软删除



```php
protected $softDelete = true;
protected $deleteTime = 'delete_time';
```

> 表结构建议
> `delete_time INT UNSIGNED NULL DEFAULT NULL`
> （与 ThinkPHP 一致）。如果你的列是
> `NOT NULL DEFAULT 0`
> ，2.0 也兼容查询，但
> `restore()`
> 会失败 —— 迁移时把列改成可空。



```php
$m = model('article')->find(1);
$m->delete();          // UPDATE ... SET delete_time = now()
$m->trashed();         // true
$m->restore();         // 恢复
$m->forceDelete();     // 真删
// 查询侧自动过滤
model('article')->select();                  // delete_time IS NULL
model('article')->withTrashed()->select();    // 含已删
model('article')->onlyTrashed()->select();    // 只看已删
```

软删除条件拼在 `Query::buildWhere()` 里，`count()`、`paginate()`、关联查询都会自动带上，不用每处手写。

### 9.14 延迟写入

一次请求里要改很多行（浏览量、最后活跃时间），不想每次都发 SQL：



```php
$m = model('article')->find(1);
$m->views = $m->views + 1;
$m->lazySave();     // 进队列
// 请求结束时自动 flush；也可以手动
\fast\tools\Model::flushLazy();
```

同一主键多次入队只保留最后一次，最终只写一条 SQL。失败会 `error_log`，不影响主流程。

### 9.15 虚拟模型

把「计算结果 / 外部接口 / 多表聚合」包装成模型的样子，享受获取器和 `toArray()`：



```php
class Stat extends Model {
	protected $virtual = true;   // 没有数据表
	public function dashboard(){
		$m = new self();
		$m->setRawData(array(
			'user_total'    => 1024,
			'article_total' => 5600,
			'today_total'   => 38,
		));
		return $m;
	}
	public function getUserTotalAttr($value, $data){
		return number_format($value);
	}
}
```



```php
$stat = (new Stat())->dashboard();
echo $stat->user_total;   // 1,024
print_r($stat->toArray());
```

虚拟模型调用 `newQuery()` 会抛异常，从设计上就不允许它误操作数据库。

### 9.16 实体模型与 save 的判定

`find()` 出来的对象 `exists() === true`，`new` 出来的是 `false`。同一个 `save()` 靠这个状态决定 INSERT 还是 UPDATE：



```php
$m = new Article();
$m->title = '新文章';
$m->save();          // INSERT
$m = Article::find(1);
$m->title = '改标题';
$m->save();          // UPDATE
```

### 9.17 使用：增删改查

**新增**

```php
// 创建并返回模型对象
$article = Article::create(array(
	'title'   => '标题',
	'content' => '正文',
	'cate_id' => 1,
));
echo $article->id;

Article::create($data, false);   // 第二参传 false 跳过模型内验证
```

**查询**

```php
$row  = Article::get(1);                        // 主键取一条，无记录 null
$row  = Article::get(array('title' => '标题'));  // 条件取一条
$list = Article::all();                         // 全部
$list = Article::all(array('status' => 1));      // 带条件
$row  = Article::find(1);                       // 同 get(1)
```

条件复杂时用静态链式，写法和查询构造器一致：

```php
$list = Article::where('status', 1)
	->order('id desc')
	->limit(10)
	->select();
```

`db()` 的条件方法模型全部可用，常用写法：

```php
Article::where('views', '>=', 100)->select();
Article::whereIn('cate_id', array(1, 2, 3))->select();
Article::whereNotNull('cover')->select();
Article::whereBetween('id', array(1, 100))->select();
Article::whereLike('title', '%教程%')->select();

// OR 分组：status = 1 AND ( is_top = 1 OR is_hot = 1 )
Article::where('status', 1)
	->whereGroup(function($q){
		$q->where('is_top', 1)->orWhere('is_hot', 1);
	})
	->select();

// 动态筛选
$list = Article::when($keyword !== '', function($q) use ($keyword){
		$q->whereLike('title', '%'.$keyword.'%');
	})
	->order('id desc')
	->paginate(15);

// 关联存在
Article::whereHas('comments', function($q){
	$q->where('status', 1);
})->select();
```

**更新**

```php
$m = Article::get(1);
$m->title = '新标题';
$m->save();                       // UPDATE，返回影响行数

// 只允许部分字段写入
$m->allowField('title,content');
$m->save($this->request()->post());
```

**删除**

```php
Article::destroy(1);
Article::destroy(array(1, 2));
Article::destroy('1,2,3');

$m = Article::get(1);
$m->delete();        // 软删除模型走软删除
$m->forceDelete();   // 真删
```

**批量保存**

```php
$list = Article::saveAll(array(
	array('title' => '第一篇'),
	array('title' => '第二篇'),
));
```

**输出**

```php
$m->toArray();   // 应用 $hidden / $visible / $map / $append
$m->toJson();
json($m);
```

`$append` 把访问器字段带到输出里：

```php
class Article extends Model {
	protected $append = array('url');

	public function getUrlAttr($value, $data){
		return '/article/'.$data['id'].'.html';
	}
}
```

**静态调用与实例调用**

| 写法 | 走哪里 |
| --- | --- |
| `Article::create/get/all/destroy/saveAll/find` | 模型静态方法 |
| `Article::where(...)` | 转发到查询对象 |
| `Article::published()`（有 `scopePublished`） | 查询范围 |
| `$m->save()/delete()/fill()/toArray()` | 模型实例方法 |
| `$m->where(...)->select()` | 转发到查询对象 |

### 9.18 在模型里校验

模型里定义 `$rule`，保存时自动校验：

```php
class Article extends Model {
	protected $rule = array(
		'title'   => 'require|length:2,80',
		'content' => 'require|min:10',
		'status'  => 'in:0,1,2',
	);

	protected $message = array(
		'title.require' => '标题不能为空',
	);

	protected $field = array(
		'title'   => '标题',
		'content' => '正文',
	);

	// 可选：按 insert / update 自动选场景
	protected $scene = array(
		'add'  => array('title', 'content'),
		'edit' => array('title', 'content', 'status'),
	);
}
```

```php
try{
	Article::create(array('title' => '', 'content' => '正文'));
}catch(\fast\tools\ValidateException $e){
	$e->getErrors();   // array('title' => '标题不能为空')
}
```

要临时关掉自动验证：

```php
$m = new Article();
$m->autoValidate = false;
$m->save($data);
```

也可以手动验证：

```php
$m = model('article');
if(!$m->validate('Article.add')){   // 复用 app/validate/article.php
	echo $m->error;
}

if(!$m->validate(array('title' => 'require|length:2,50'))){   // 临时规则
	echo $m->error;
}
```



***

### 9.19 模型事务

```php
Article::transaction(function(){
	Article::create(array('title' => 'A'));
	Article::create(array('title' => 'B'));
});
```

闭包里抛异常即整体回滚，不抛即提交。用的是模型自己的连接（`$connection`），跨库模型互不干扰。

需要手动控制时用查询层：

```php
$conn = db('article')->getConnection();
$conn->startTrans();
try{
	// ...
	$conn->commit();
}catch(\Exception $e){
	$conn->rollback();
	throw $e;
}
```

### 9.20 数据集 Collection

模型查询返回的不是裸数组，而是 `Collection`（数据集）：既能当数组用，也能链式加工。

```php
$list = Article::where('status', 1)->select();

foreach($list as $item){          // 可迭代
	echo $item->title;
}
count($list);                     // 可计数
$list[0]->title;                  // 可按下标取
$list->first();                   // 第一条
$list->last();                    // 最后一条
$list->isEmpty();                 // 是否为空
```

常用方法（除 `each` / `push` 外都返回新集合，不破坏原数据）：

| 方法 | 说明 | 示例 |
| --- | --- | --- |
| `all()` / `toArray()` | 转成数组（模型会逐个 `toArray()`） | `$list->toArray()` |
| `column('title')` | 取一列 | `$list->column('title')` |
| `column('title', 'id')` | 取一列并以 id 为键 | `$list->column('title', 'id')` |
| `map(闭包)` | 逐条转换 | `$list->map(function($m){ return $m->id; })` |
| `filter(闭包)` | 过滤 | `$list->filter(function($m){ return $m->status == 1; })` |
| `each(闭包)` | 逐条执行（就地） | `$list->each(function($m){ $m->hit(); })` |
| `sum('view')` | 求和 | `$total = $list->sum('view')` |
| `avg/max/min('view')` | 平均 / 最大 / 最小 | `$list->max('view')` |
| `chunk(100, 闭包)` | 分批处理，导出大表时用 | `$list->chunk(100, function($part){ ... })` |
| `merge(集合或数组)` | 合并 | `$list->merge($other)` |
| `push($item)` | 追加一条 | `$list->push($m)` |
| `where('status', 1)` | 在已取回的数据里筛 | `$list->where('status', 1)` |

返回类型一览：

| 调用 | 返回 |
| --- | --- |
| `Article::select()` / `Article::where(...)->select()` | `Collection` |
| `Article::find(1)` | 模型对象，找不到为 `null` |
| `db('article')->select()` | 数组（查询构造器层不做包装） |
| `db('article')->find()` | 数组 |

接口里直接输出：

```php
return json($list->toArray());        // 或者 json_encode($list)，集合实现了 JsonSerializable
```

## 10. 关联查询

### 10.1 四种关联



```php
class Article extends Model {
	// 文章 -> 作者：本表 user_id 指向 user.id
	public function user(){
		return $this->belongsTo('User', 'user_id', 'id');
	}
	// 文章 -> 评论：评论表 article_id 指向本表 id
	public function comments(){
		return $this->hasMany('Comment', 'article_id', 'id');
	}
	// 文章 -> 封面：一对一
	public function cover(){
		return $this->hasOne('Attach', 'article_id', 'id');
	}
	// 文章 <-> 标签：中间表 article_tag
	public function tags(){
		return $this->belongsToMany('Tag', 'article_tag', 'article_id', 'tag_id');
	}
}
```

`belongsTo('User', ...)` 里的 `User` 就是 `app/model/user.php` 中 `class User` 的类名；类名与文件名一致，不带 `Model` 后缀。

框架只认这一种写法：写 `belongsTo('userModel')` 会直接抛「关联模型不存在」，不会有后缀回退。

### 10.2 读取



```php
$row = model('article')->find(1);
echo $row->user->nickname;      // 懒加载，第一次访问才发 SQL
foreach($row->comments as $c){  // 返回 Collection
	echo $c->content;
}
```

### 10.3 预载：解决 N+1



```php
$list = model('article')->with(array('user', 'comments'))->select();
foreach($list as $row){
	echo $row->user->nickname;   // 已预载，零额外 SQL
}
```

预载先收集所有父级主键，再用**一条** `IN` 查询把子数据捞回来。10 条文章从 1+20 条 SQL 降到 3 条。

支持嵌套：`with(array('comments.user'))`。

### 10.4 统计关联数量



```php
$list = model('article')->withCount(array('comments'))->select();
foreach($list as $row){
	echo $row->comments_count;
}
```

### 10.5 关联写入（多对多）



```php
$article = model('article')->find(1);
$article->tags()->attach(3);                        // 加一个
$article->tags()->attach(4, array('sort' => 10));   // 带中间表附加字段
$article->tags()->detach(3);                        // 去掉一个
$article->tags()->detach();                         // 全清
$article->tags()->sync(array(5, 6, 7));             // 对齐成这三条
```

### 10.6 什么时候用关联，什么时候用 join



| 场景                          | 选择                             |
| --------------------------- | ------------------------------ |
| 列表页只要子表的一个字段（如作者昵称）         | `leftJoin` + `field`，一条 SQL 更省 |
| 列表页要完整子对象、还要 `toArray()` 输出 | `with()` 预载                    |
| 详情页只取一条                     | 懒加载就行                          |
| 要按子表条件筛选主表                  | `join` 或 `whereExists`         |

关联的优势是「代码语义清晰 + 自动转模型对象」，join 的优势是「一次网络往返」。别为了统一而统一。



### 10.x 按关联筛选主表（has / whereHas）

只取「存在满足条件的关联数据」的主记录，底层是 `EXISTS` 子查询（不会像 JOIN 那样产生重复行），四种关联都支持：

```php
// 有评论的文章
Article::has('comments')->select();

// 有「已通过」评论的文章
Article::whereHas('comments', function($q){
	$q->where('status', 1);
})->select();

// 有指定标签的文章（多对多，自动走中间表）
Article::whereHas('tags', function($q){
	$q->where('name', 'php');
})->select();
```

注意：当前预载与懒加载只支持单层关联（`with('a.b')` 这类嵌套预载暂未提供），多层需要时在约束闭包里自行处理或分次 `with()`。

***

## 11. 视图与模板

### 11.1 模板路径：约定与两种模式

```php
define('FP_VIEW_TYPE', 'file');  // views/article_detail.php
define('FP_VIEW_TYPE', 'dir');   // views/article/detail.php   ← 推荐
```

`display()` 找模板的规则是「`views/` + `FP_C`（控制器）+ `FP_M`（方法）」，所以 URL 里换了方法名，模板文件名也要跟着换。

显式指定模板可绕过约定：

```php
$this->display('common/header.php');
$this->display('article/detail');       // 相对 views/ 的路径
```

**三步跑通第一个页面**，只要三个文件：

① 控制器 `app/controller/about.php`

```php
<?php
namespace app\controller;

class About extends Base {
	public function index(){
		$this->assign('title', '关于我们');
		$this->assign('team', array(
			array('name' => '阿迪力', 'role' => '开发'),
			array('name' => '小艾',   'role' => '设计'),
		));
	}
}
```

② 模板 `app/views/about/index.php`

```php
<?php if(!defined('FP_VERSION')){exit;}?>
<h1><?php echo e($this->title); ?></h1>
<ul>
<?php foreach($this->team as $member){ ?>
	<li><?php echo e($member['name']); ?> · <?php echo e($member['role']); ?></li>
<?php } ?>
</ul>
```

③ 访问 `/about`（或 `/?pathInfo=about`），得到：

```text
app/
├── controller/about.php      类名 About，文件名小写
└── views/about/index.php     模板 = views/控制器名/方法名.php
```

模板根目录默认是 `应用目录/views/`，个别控制器可用 `public $templateDir = FP_PATH.'/tpl/';` 换掉。

### 11.2 模板里怎么取值

所有 `assign()` 的变量都是控制器的属性，模板中通过 `$this->` 访问：



```php
<title><?php echo e($this->pageInfo[0]); ?></title>
<?php if(!empty($this->list)){ foreach($this->list as $row){ ?>
	<div class="item"><?php echo e($row['title']); ?></div>
<?php } } ?>
```

### 11.3 转义

**所有用户输入输出到 HTML 前都要过 `e()`**（内部是 `htmlspecialchars($v, ENT_QUOTES, 'UTF-8')`）：



```php
<?php echo e($row['title']); ?>
```

2.0 默认关掉了 1.x 的 `FP_POST_FILTER`（提交时删引号），改成「输出时转义」—— 这是更正确的做法。若老项目依赖旧行为，在入口里：



```php
define('FP_POST_FILTER', true);
```

### 11.4 布局：一处配置，整站生效

布局文件放在 `views/layouts/` 下。开启有四种层级，优先级从低到高：**全局配置 → 分组配置 → 控制器属性 → 模板声明**。

**① 全局配置**：`config/view.php`（项目根的 `config/` 目录，文件名就是配置名）

```php
<?php
return array(
	'layout' => 'main',          // 对应 views/layouts/main.php
	'jump'   => null,            // 提示页模板，null 用内置
);
```

设好之后所有入口、所有控制器默认都套 `main`，控制器里一行都不用写。

**② 分组配置**：各入口自己的 `config/view.php`

app / admin / api 是多入口，每个入口有独立的应用目录，它下面的 `config/view.php` 会覆盖全局配置：

```php
// admin/app/config/view.php
<?php
return array(
	'layout' => 'admin',     // 后台换一套骨架
);
```

结果就是：主站套 `main`，后台套 `admin`，互不干扰。

> **注意两种配置文件写法不同**：`config/view.php` 这类"一文件一配置"的文件，文件名已经是 `view`，直接返回 `layout`；而老的**单文件** `app/config.php` 需要自己把配置名写出来 —— `return array('view' => array('layout' => 'main'));`。混用是"布局配了却不生效"最常见的原因。

**③ 控制器属性**

```php
class Article extends Controller {

	public $layout = 'article';   // 只覆盖这一个控制器
}
```

**④ 模板里最后覆盖**

```php
<?php $this->layout('blank'); ?>
```

**怎么关掉**：`public $layout = false;`（或 `''`）显式关闭，即使配置里开了布局也不套。属性保持 `null` 表示"跟随配置"，这是默认状态。

四种写法正好对应"整站一套 → 某个入口一套 → 某个控制器一套 → 某一页一套"。

推荐的目录形态：

```text
views/
├── layouts/
│   ├── base.php       最外层：html / head / body 骨架
│   └── main.php       中间层：导航 + 内容容器
├── partials/
│   └── nav.php        片段
└── article/
    └── detail.php     页面正文
```

`views/layouts/base.php`

```php
<!DOCTYPE html>
<html lang="zh-CN">
<head>
	<meta charset="utf-8">
	<title><?php $this->section('title', 'FastPHP'); ?></title>
</head>
<body>
	<?php $this->part('partials/nav'); ?>
	<div class="container">
		<?php echo $content; ?>
	</div>
	<?php $this->section('scripts'); ?>
</body>
</html>
```

**布局里取下一层的内容，一律用 `<?php echo $content; ?>`。** 这是整套机制唯一的约定，其余全是原生 PHP。

`views/layouts/main.php`（在 base 之上再套一层）

```php
<?php $this->layout('base'); ?>
<?php $this->start('title'); ?><?php echo $this->title; ?> - FastPHP<?php $this->stop(); ?>
<div class="wrap">
	<?php echo $content; ?>
</div>
```

`views/article/detail.php`（正文只管自己那一段）

```php
<?php $this->start('scripts'); ?><script src="/js/detail.js"></script><?php $this->stop(); ?>

<h1><?php echo e($this->title); ?></h1>
<p><?php echo e($this->intro); ?></p>
```

渲染链是 `detail → main → base`，一次 `display()` 全部完成，不需要在控制器里手动拼。

多层继承最多 10 层，够用且能防住布局互相引用造成的死循环。

### 11.5 区块：往布局的任意位置塞东西

`start()` 与 `stop()` 之间的一切内容都会被捕获成区块，布局里用 `section()` 输出。

```php
<?php $this->start('title'); ?>文章列表 - <?php echo $this->siteName; ?><?php $this->stop(); ?>
```

```php
<title><?php $this->section('title', 'FastPHP'); ?></title>
```

- 第二个参数是默认值，区块没定义时输出它。
- 同名区块可以 `start/stop` 多次，内容按顺序追加，适合收集零散脚本。
- `section('content')` 是特殊别名：没有显式定义 `content` 区块时输出上一层内容，等价于 `echo $content`。

判断区块有没有：

```php
<?php if($this->hasSection('sidebar')){ ?>
	<aside><?php $this->section('sidebar'); ?></aside>
<?php } ?>
```

### 11.6 片段：可复用的模板块

```php
<?php $this->part('partials/nav'); ?>
<?php $this->part('widget/user', array('uid' => $this->uid)); ?>
```

片段里同样能访问控制器变量（`$this->xxx`），也能用 `start/section`。
名字可以不写 `partials/` 前缀，框架找不到时会自动去 `views/partials/` 下再找一次：

```php
<?php $this->part('nav'); ?>
```

### 11.7 换布局：整站一套，个别页面另一套

```php
class Article extends Controller {

	public $layout = 'main';

	// 这个方法改用 blank 骨架（打印页、弹窗页、纯内容页）
	public function preview(){
		$this->layout('blank');
		$this->assign('title', '打印预览');
	}
}
```

`$this->layout('name')` 用于**设置**布局；不传参数调用会**返回当前布局名**（渲染过程中以视图上已生效的为准，`null` 表示不套布局）。

模板里也能声明，写在文件第一行即可覆盖控制器的设置：

```php
<?php $this->layout('main'); ?>
```

### 11.8 不套布局：取一段 HTML 字符串

接口里要返回一小段 HTML，不希望带整站骨架：

```php
$html = $this->fetch('article/item', false);   // 第二个参数 false = 不套布局
$this->json(array('html' => $html));
```

`fetch()` 第二个参数默认 `true`，行为与 `display()` 一致，区别只是返回字符串不直接输出。

### 11.9 布局里能用哪些变量

- 控制器 `assign()` 过的变量，都能用 `$this->变量名` 取；
- 同时会被展开成裸变量，`$title`、`$intro` 也能直接用；
- `$content` 是保留名，指向下一层的渲染结果，不要拿它存业务数据。

### 11.10 为什么不引入模板引擎

- 零解析开销：`include` + 输出缓冲，编译结果还能被 opcache 缓存；
- 零学习成本：`<?php ?>`、`foreach`、`if` 都是原生 PHP；
- 零依赖：不需要 Composer、不需要独立的编译目录、不需要清缓存。

代价只有一个：模板里别写业务逻辑，查询和计算留在控制器。

### 11.11 和业务方法重名会不会冲突

不会。`layout / start / stop / section / part / hasSection` 都是通过 `__call` 转发的，控制器里如果自己定义了同名方法，PHP 会优先用你自己的那个，框架既不覆盖也不报错。

### 11.12 提示 / 跳转页模板

`$this->success()` / `$this->error()` 在页面模式下渲染 `fastphp/templates/jump.php`，可以整体换掉：

```php
// config/view.php
return array(
	'jump' => 'app/views/error/jump.php',   // 相对站点根；也可以写绝对路径
);                                        // null 用内置模板
```

模板里能用到的变量：

| 变量 | 含义 |
| --- | --- |
| `$status` | `0` 成功 / `1` 失败 |
| `$msg` | 提示文字（原始值，输出前请 `htmlspecialchars`） |
| `$url` | 跳转地址，`null` 表示不跳转 |
| `$code` | HTTP 状态码 |
| `$data` | 附加数据（提示页不展示，接口模式才有用） |

模板文件不存在时自动回落到内置极简页，不会白屏。

`templates/` 下其它页面模板（`500.php` 生产错误页、`error.php` PHP 错误页、`debug.php` 调试异常页、`trace.php` 调试面板）与 `jump.php` 共用 `templates/_base.php` 的设计令牌：浅灰底、白卡片、14px 圆角、细边线、统一字体栈，并且都支持深色模式。

生产 500 页同样可覆盖：在**每个应用各自的目录**下写 `views/error/500.php`（前台 `app/views/error/500.php`、后台 `admin/app/views/error/500.php`、接口 `api/app/views/error/500.php`）。模板里可直接用 `$title` 输出页面标题（框架已在 `fp_error_page()` 里做过 HTML 转义，模板中无需再转义），不写则用内置的「服务器开小差了」。2.7.2 起 `$title` 会真正渲染到 `<title>` 与 `<h1>`。

### 11.13 视图相关写法速查

| 写法 | 写在哪 | 作用 |
| --- | --- | --- |
| `'view' => array('layout' => 'main')` | `config/view.php` | 全局默认布局 |
| `'view' => array('layout' => 'admin')` | 各入口 `app/config/view.php` | 分组覆盖全局 |
| `public $layout = 'main';` | 控制器 | 声明默认布局 |
| `public $layout = false;` | 控制器 | 显式关闭布局（即使配置开了） |
| `$this->layout('main');` | 控制器 / 模板 | 切换布局 |
| `$this->start('name');` | 模板 | 开始捕获区块 |
| `$this->stop();` | 模板 | 结束捕获 |
| `$this->section('name', '默认值');` | 布局 | 输出区块 |
| `$this->hasSection('name');` | 布局 | 判断区块是否已定义 |
| `$this->part('nav', $data);` | 任意模板 | 引入片段 |
| `$content` | 布局 | 上一层渲染结果 |
| `$this->fetch('name', false);` | 控制器 | 取渲染字符串，不套布局 |

### 11.14 常见坑速查

| 现象 | 原因 | 解决 |
| --- | --- | --- |
| 白页 / 提示模板不存在 | 模板路径不匹配 | `dir` 模式是 `views/控制器/方法.php`；不确定时 `display('article/detail')` 显式指定 |
| 页面出来了但没有页头页脚 | 布局没生效 | 查配置写法（`config/view.php` vs 单文件 `app/config.php`）、布局名与文件名、控制器是否 `$layout = false` |
| 布局里正文是空的 | 忘了 `echo` | `<?php echo $content; ?>` |
| 区块位置空白 | `start()` 没配 `stop()`，或名字写错 | 区块名区分大小写，逐个核对 |
| `$this->layout()` 返回 `null` | 当前没有套布局 | 配置或控制器里给了布局名才会有值 |
| 模板里 `$layout` 是字符串 | 那是控制器属性（布局名） | 正文用 `$content`，区块用 `section()` |
| 模板变量取到框架对象 | 裸变量把控制器属性全展开了 | 统一写 `$this->变量名` |
| `part()` 之后少一块内容 | 片段路径写错，`part()` 返回 `false` | 路径相对 `views/`，或省略 `partials/` 前缀让它自动兜底 |
| 第 11 层布局没了 | 布局嵌套上限 10 层 | 合并中间层，别真的套十层 |
| 同一请求第二次渲染布局变了 | 模板里 `$this->layout('base')` 会改写控制器 `$layout` 属性 | 需要固定布局时在方法开头显式 `$this->layout('main')` |

---

## 12. 验证器 Validate

验证器负责在数据进入业务逻辑前做一次检查：字段是否必填、格式对不对、两次密码是否一致、表单令牌是否有效。FastPHP 的验证器按 ThinkPHP 的组织方式实现，写法、命名、报错口径都能直接对上。

### 12.1 验证器

验证器有两种用法：写在验证器类里，或者在控制器里临时给一组规则。

### 定义验证器

一个文件一个类，文件名与类名一致（小写文件名、首字母大写类名），放在 `app/validate/`：

```php
<?php
// 文件：app/validate/user.php
namespace app\validate;

class User extends \fast\tools\Validate
{
    // 验证规则
    protected $rule = array(
        'nickname'  => 'require|length:2,20',
        'email'     => 'email',
        'mobile'    => 'mobile',
        '__token__' => 'token',
    );

    // 错误信息
    protected $message = array(
        'nickname.require' => '昵称不能为空',
        'nickname.length'  => '昵称长度必须是 2 ~ 20 个字符',
        'email.email'      => '邮箱格式不正确',
    );

    // 字段描述，供 :field 占位使用
    protected $field = array(
        'nickname' => '昵称',
        'email'    => '邮箱',
    );

    // 验证场景
    protected $scene = array(
        'add'  => array('nickname', 'email', 'mobile'),
        'edit' => array('nickname'),
        'api'  => array('nickname' => 'require|max:4'),
    );
}
```

四个属性各管一件事：`$rule` 是规则，`$message` 是提示语，`$field` 是字段中文名，`$scene` 是"哪一组场景只验哪些字段"。

### 在控制器里使用

```php
class User extends Controller
{
    public function add()
    {
        // 验证器 + 场景，失败直接抛 ValidateException
        $data = $this->validate($this->request()->post(), 'User.add');
        model('user')->create($data);
        $this->success('添加成功');
    }

    public function edit()
    {
        $data = $this->validate($this->request()->post(), 'User.edit');
        model('user')->save($data);
        $this->success('保存成功');
    }
}
```

`'User.add'` 的点号前半段是验证器名，后半段是场景名。不写场景时用全部规则：

```php
$this->validate($data, 'User');
```

不写验证器、只给规则数组时，返回的是验证器实例，由调用方自己决定怎么处理失败：

```php
$validate = $this->validate(array(
    'title'   => 'require|length:2,80',
    'content' => 'require|min:10',
));
if (!$validate->check($data)) {
    $this->error($validate->getError());
}
```

全局函数 `validate()` 用法一致：

```php
$validate = validate($data, 'User.edit');       // 直接验证，失败抛异常
$validate = validate(array('title' => 'require')); // 返回实例
```

### 捕获验证异常

```php
use fast\tools\ValidateException;

try {
    $data = $this->validate($post, 'User.add');
} catch (ValidateException $e) {
    $e->getMessage();   // 第一条错误
    $e->getError();     // 同上
    $e->getErrors();    // array('字段' => '提示')
    $e->getData();      // 被验证的数据
}
```

需要一次性返回全部错误时，第四个参数传 `true`（批量模式）：

```php
$this->validate($post, 'User.add', array(), true);
```

### 12.2 验证规则

### 三种写法

```php
// 字符串：用 | 分隔，用 : 传参
'title' => 'require|length:2,80'

// 数组：列表式
'title' => array('require', 'length:2,80')

// 数组：关联式（ThinkPHP 老写法）
'title' => array('require', 'length' => '2,80')
```

### 规则传参

冒号后面是参数，逗号分隔：

```php
'status' => 'in:0,1,2'          // 只能取 0 / 1 / 2
'price'  => 'between:0,99999'   // 数值区间
'name'   => 'length:2,20'       // 字符数区间
'tags'   => 'max:5'             // 数组元素个数或字符串长度
```

### 规则顺序

从左到右执行。字段为空且没有「必填类」规则时，后面的规则整组跳过 —— 这样可选字段留空不会被格式规则误伤。

### 动态调整规则

```php
$validate = validate(array(
    'title' => 'require|length:2,80',
    'email' => 'require|email',
));

$validate->only(array('title'));      // 只验 title
$validate->remove(array('email'));    // 排除 email
$validate->append('title', 'unique:article,title'); // 追加规则
```

### 自定义规则

```php
\fast\tools\Validate::extend('evennum', function ($value, $param, $data, $field) {
    return ((int)$value % 2 === 0) ? true : $field.' 必须是偶数';
});
```

注册后就能像内置规则一样写 `'n' => 'evennum'`。回调返回 `true` 通过，返回字符串作为错误信息。

闭包规则更直接，不必注册：

```php
'code' => array(function ($value, $data, $field) {
    return $value === 'ABC' ? true : '邀请码不正确';
})
```

### 12.3 错误信息

### 三个优先级

从高到低：`字段.规则` → 字段 → 内置默认文案。

```php
protected $message = array(
    'title.require' => '标题必须填写',   // 精确到规则
    'title'         => '标题不合法',     // 整个字段
);
```

### 三个占位符

```php
protected $message = array(
    'title.length' => ':field 长度必须在 2 ~ 80 个字符',
);
```

| 占位符 | 替换成 |
| --- | --- |
| `:field` | `$field` 里定义的中文名，没定义则用字段名 |
| `:attribute` | 同上 |
| `:rule` | 当前规则的参数部分 |

### 批量收集

```php
$validate->batch(true);
$validate->check($data);
print_r($validate->getErrors());   // array('name' => '...', 'email' => '...')
```

不开启批量时，遇到第一个错误就返回，`getError()` 拿第一条。

### 12.4 验证场景

场景的意思是"同一套规则，在不同动作下只验其中一部分"。

### 场景定义

```php
protected $scene = array(
    'add'  => array('nickname', 'email', 'mobile'),      // 列出字段
    'edit' => array('nickname'),
    'api'  => array('nickname' => 'require|max:4'),      // 顺便覆盖规则
);
```

列表写法只挑字段；`字段 => 规则` 写法在挑字段的同时替换规则。

### 场景切换

```php
$this->validate($data, 'User.add');       // 控制器里，点号语法

$validate = validate('User');              // 全局函数
$validate->scene('add');                   // 手动切场景
$validate->check($data);
```

也可以临时定义：

```php
$validate->scene('temp', array('title'));
```

### 没写场景时

用 `$rule` 里的全部规则。

### 12.5 验证分组

规则一多，一个验证器会变长。分组有两条路。

### 一个验证器，多组场景

同一个字段在不同入口下规则不同，用场景就够了：

```php
protected $scene = array(
    'add'    => array('title', 'content', 'cate_id'),
    'edit'   => array('title', 'content'),
    'status' => array('status' => 'require|in:0,1,2'),
);
```

### 多个验证器，按职责拆分

字段完全不同的两块业务，拆成两个验证器更清楚：

```text
app/validate/user.php        用户资料
app/validate/user_auth.php   登录、改密码、绑定手机
```

调用时按名字区分：

```php
$this->validate($data, 'UserAuth.login');
$this->validate($data, 'User.add');
```

### 分组内的公共规则

把公共部分放 `$rule`，场景里只列字段即可复用：

```php
protected $rule = array(
    'title'   => 'require|length:2,80',
    'content' => 'require',
    'status'  => 'in:0,1,2',
);

protected $scene = array(
    'add'  => array('title', 'content'),   // status 用默认值
    'edit' => array('title', 'content', 'status'),
);
```

### 12.6 路由验证

路由文件里可以直接挂验证器，请求进入控制器之前就把不合法数据挡掉。

```php
<?php
// 文件：app/router.php
return array(
    'login'  => array('User', 'login', array('validate' => 'UserAuth.login')),
    'signup' => array('User', 'signup', array('validate' => 'User.add')),
);
```

规则：

- 第三项是参数数组，`validate` 键是验证器描述（`验证器名.场景`）。
- 验证的数据是 `$_GET` 与 `$_POST` 合并结果。
- 失败时返回 HTTP 422 并抛出 `FastException`。
- `validate` 键会被剔除，不会混进控制器参数。

### 12.7 内置规则

### 必填与条件

| 规则 | 说明 |
| --- | --- |
| `require` | 必填，`''` / `null` / 空数组都算空 |
| `requireIf:field,value` | 当 `field` 等于 `value` 时必填 |
| `requireWith:field` | 当 `field` 有值时必填 |
| `accepted` | 同意条款，`1` / `true` / `on` / `yes` |
| `token` | 表单令牌校验 |
| `captcha` | 图形验证码，比对 Captcha 写进 session 的答案 |

### 类型

| 规则 | 说明 |
| --- | --- |
| `number` / `integer` / `float` | 数字 / 整数 / 浮点 |
| `boolean` | `0` / `1` / `true` / `false` |
| `array` / `json` | 数组 / 合法 JSON 字符串 |

### 格式

| 规则 | 说明 |
| --- | --- |
| `email` / `url` / `ip` | 邮箱 / 网址 / IP |
| `ipv4` / `ipv6` / `macaddr` | IPv4 / IPv6 / MAC 地址 |
| `mobile` / `phone` | 手机号 / 座机 |
| `date` / `dateFormat:Y-m-d` | 可解析日期 / 指定格式 |
| `activeurl` | 域名可解析（DNS 查询） |

### 字符集

| 规则 | 说明 |
| --- | --- |
| `alpha` / `alphaNum` / `alphaDash` | 字母 / 字母数字 / 字母数字下划线横线 |
| `chs` / `chsAlpha` / `chsAlphaNum` / `chsDash` | 中文 / 中文加字母 / 中文加字母数字 / 中文加下划线横线 |
| `lower` / `upper` | 全小写 / 全大写 |
| `xdigit` | 十六进制 |
| `cntrl` / `graph` / `space` | 控制字符 / 可打印字符 / 空白字符 |

> 字符集类规则判断的是「整个字符串是否由该类字符组成」，`abc1` 过 `alpha` 会失败。

### 数值与长度

| 规则 | 说明 |
| --- | --- |
| `in:a,b` / `notIn:a,b` | 枚举包含 / 不包含 |
| `between:a,b` / `notBetween:a,b` | 数值区间（含端点） |
| `length:a,b` | 字符长度区间，中文按字符算 |
| `max:n` / `min:n` | 长度上限 / 下限 |
| `eq/gt/egt/lt/elt:n` | 与固定值比较 |

### 字段关联

| 规则 | 说明 |
| --- | --- |
| `confirm:field` | 与另一字段完全相等（两次密码） |
| `same:field` / `different:field` | 相等 / 不等 |
| `unique:table,field,exceptId,pk` | 数据库唯一性，第四个参数用于编辑时排除自己 |

`unique` 的表名写逻辑名，不写前缀。

### 文件

`$value` 传 `$_FILES` 里的那一项。

| 规则 | 说明 |
| --- | --- |
| `file` | 上传成功 |
| `image` | 图片后缀 |
| `fileExt:jpg,png` | 后缀白名单 |
| `fileSize:2048` | 体积上限（KB） |
| `fileMime:image/png` / `accept:...` | MIME 白名单 |

```php
$validate = validate(array(
    'avatar' => 'file|image|fileExt:jpg,png|fileSize:2048',
));
$validate->check(array('avatar' => $_FILES['avatar']));
```

### 12.8 表单令牌

防止表单重复提交和跨站伪造。

### 页面里输出

```php
<form method="post" action="/user/add">
    <?php echo token_field(); ?>
    <input type="text" name="nickname">
    <button type="submit">提交</button>
</form>
```

`token_field()` 输出 `<input type="hidden" name="__token__" value="...">`。要自己拼隐藏域时用 `token()` 取值：

```php
<input type="hidden" name="__token__" value="<?php echo token(); ?>">
```

### 验证器里校验

```php
protected $rule = array(
    '__token__' => 'require|token',
);
```

令牌存在 session 里，键名默认 `__token__`。要换名字就带参数：

```php
<?php echo token_field('_csrf'); ?>
'__token__' => 'require|token:_csrf',
```

### 与 CSRF 的区别

`token()` / `token_field()` 管表单提交，`Access` 里的 `__fp_token` 管接口鉴权，两者独立，互不干扰。

### 12.9 图形验证码

`captcha` 规则比对 `Captcha` 写进 session 的答案，控制器里不用再调 `check()`。

```php
protected $rule = array(
    'captcha' => 'require|captcha',
);
```

- 默认读 `config/captcha.php` 的 `session` 键（`fp_captcha`）；一页多个验证码用参数区分：`'captcha' => 'captcha:login_captcha'`。
- 大小写不敏感；超过 `ttl`（默认 300 秒）或从未生成都算失败。
- 通过即销毁，不能重复提交；失败不清除，可重填。
- `captcha` 是「空值也执行」的规则，留空直接报错，不必再叠 `require`。

```php
<?php
public function doLogin(){
    $data = $this->request()->post();
    $v = validate(array(
        'username' => 'require|length:3,20',
        'password' => 'require|min:6',
        'captcha'  => 'require|captcha',
    ), array('captcha.captcha' => '验证码不正确'));
    if(!$v->check($data)){
        return $this->error($v->getError());
    }
    // 通过后 session 里的验证码已销毁
}
```

```php
<form method="post" action="<?= u('login', 'doLogin') ?>">
    <input type="password" name="password">
    <input type="text" name="captcha" autocomplete="off">
    <img src="<?= u('login', 'captcha') ?>" alt="验证码"
         onclick="this.src='<?= u('login','captcha') ?>?t='+Date.now()">
    <button type="submit">登录</button>
</form>
```

改了 `config/captcha.php` 的 `session` 键名，规则参数要同步：`captcha:新键名`。

### 12.10 完整示例

```php
<?php
// 文件：app/controller/article.php
class Article extends Controller
{
    public function add()
    {
        if (!$this->request()->isPost()) {
            return $this->fetch();
        }

        try {
            $data = $this->validate($this->request()->post(), 'Article.add', array(), true);
        } catch (\fast\tools\ValidateException $e) {
            return $this->error(implode('；', $e->getErrors()));
        }

        $id = model('article')->create($data);
        $this->success('发布成功', url('article/index'));
    }
}
```

```php
<?php
// 文件：app/validate/article.php
namespace app\validate;

class Article extends \fast\tools\Validate
{
    protected $rule = array(
        'title'     => 'require|length:2,80',
        'content'   => 'require|min:10',
        'cate_id'   => 'require|integer|gt:0',
        'tags'      => 'array|max:5',
        '__token__' => 'require|token',
    );

    protected $message = array(
        'title.require'  => '标题不能为空',
        'title.length'   => '标题长度必须是 2 ~ 80 个字符',
        'content.min'    => '正文至少 10 个字',
        'cate_id.gt'     => '请选择分类',
    );

    protected $field = array(
        'title'   => '标题',
        'content' => '正文',
        'cate_id' => '分类',
    );

    protected $scene = array(
        'add'  => array('title', 'content', 'cate_id', 'tags', '__token__'),
        'edit' => array('title', 'content', 'cate_id', 'tags'),
    );
}
```

***

## 13. 缓存

### 13.1 配置



```php
<?php
// config/cache.php
return array(
	'type'     => 'file',      // file | redis | memcache
	'host'     => '127.0.0.1',
	'port'     => '6379',
	'password' => '',
	'pre'      => 'fastphp_',    // 键前缀
);

// config/app.php —— 允许使用的驱动
return array('allowCacheType' => array('file', 'memcache', 'redis'));
```

### 13.2 控制器里用



```php
public function index(){
	$this->cache('article_list', null, 'queryList', 3600);
	// 取数结果写入 $this->article_list，模板里直接用
}
private function queryList(){
	return db('article')->where('status', 1)->order('id', 'desc')->limit(10)->select();
}
```

参数：`cache($name, $id = null, $queryMethod, $timer = 3600, $isSuper = true)`



* `$name`：缓存名

* `$id`：区分同一缓存的不同维度（如栏目 id），会拼进最终键名

* `$queryMethod`：缓存未命中时调用的方法名（必须是本类的方法）

* `$timer`：有效期秒数

* `$isSuper`：是否把当前控制器 / 方法名拼进键名（默认拼，避免不同页面互相覆盖）

### 13.3 清理



```php
$this->removeCache('article_list');   // 删一个
$this->clearCache();                  // 清全部（慎用，会清掉整个前缀下的键）
```

模型里也有同名 `cache()` / `removeCache()`，语义一致，区别是模型版直接返回数据而不是赋属性。

### 13.4 模型里用



```php
class Article extends Model {
	public function hotList($limit = 10){
		return $this->cache('hot', $limit, 'queryHot', 600);
	}
	private function queryHot(){
		return $this->where('status', 1)->order('views', 'desc')->limit(10)->select();
	}
}
```

### 13.5 调试时关掉缓存

入口里：



```php
define('FP_CLOSE_CACHE', true);
```

所有 `cache()` 调用退化成直接执行取数方法，方便观察数据变化。

### 13.6 门面类：fast\Session / fast\Cookie / fast\Cache / fast\Db

工具层统一在 `fast\tools\*`，日常高频的四件事另外提供了顶层门面，静态调用、自动读配置：

```php
use fast\Session;
use fast\Cookie;
use fast\Cache;
use fast\Db;

Session::set('uid', 7);
Cookie::forever('remember', 'yes');
Cache::remember('hot', function(){ return db('article')->limit(10)->select(); }, 600);
Db::name('article')->where('status', 1)->select();
```

| 门面 | 配置文件 | 常用方法 |
| --- | --- | --- |
| `fast\Session` | `config/session.php`（`prefix` / `autostart`） | `set` / `get` / `has` / `delete` / `pull` / `flash` / `all` / `clear` / `regenerate` / `destroy` / `start` / `started` |
| `fast\Cookie` | `config/cookie.php`（`prefix` / `expire` / `path` / `domain` / `secure` / `httponly`） | `set` / `forever` / `get` / `has` / `delete` / `clear` |
| `fast\Cache` | `config/cache.php`（`type` / `pre`） | `store` / `get` / `set` / `has` / `delete` / `clear` / `inc` / `dec` / `remember` |
| `fast\Db` | `config/db.php` | `name` / `table` / `query` / `execute` / `fetchAll` / `fetchOne` / `transaction` / `startTrans` / `commit` / `rollback` / `lastInsertId` / `getConfig` / `getTablePrefix` |

几个行为细节：

- `Session::flash('msg', '保存成功')` 写入的一次性数据，`Session::get('msg')` **读到即删除**；`has()` 也能看到它。
- `Cookie::set()` 的 `expire` 支持三种写法：`0` 会话级、大于 `time()` 视为时间戳、其余按秒数（`time() + 秒`）；`headers_sent()` 时跳过 `Set-Cookie` 但仍同步 `$_COOKIE`。
- `Cache` 所有键名自动加 `cache.pre` 前缀；`Cache::store('redis')` 可临时切换驱动。
- `Db` 其余方法由 `__callStatic` 透传到连接对象，如 `Db::pdo()`。

原有助手函数 `set_session()` / `set_cookie()` / `cache()` / `db()` 都保留，门面只是更短的写法。



***

## 14. 分页

分页由三块组成：取数（`paginate()` / `page()->select()`）、分页对象（`\fast\tools\Page`）、模板拼 HTML。页码计算和偏移量框架已经处理，模板只负责渲染 URL。

### 14.1 取数：`paginate()`

```php
<?php
$r = db('article')->where('status', 1)->order('id', 'desc')->paginate(12);

$r['data'];    // 当前页数据
$r['total'];   // 总条数
$r['page'];    // 当前页（已修正边界，最小 1）
$r['size'];    // 每页条数
$r['pages'];   // 总页数（空数据为 0）
$r['pager'];   // 分页对象
```

模型场景一样：`Article::where('status', 1)->paginate(12)`，`data` 是 `Collection`；纯 `db()` 是二维数组。

页码默认取 URL 的 `page_N`（路由解析成 `FP_PAGE`），也可显式指定：

```php
<?php
$q = db('article')->where('status', 1);
$q->paginate(12, 3);                            // 强制第 3 页
$q->paginate(12, (int)request()->get('p', 1));  // 自定义 ?p=3
```

### 14.2 取数：`page()->select()`

```php
<?php
list($data, $pager) = db('article')->where('status', 1)->page(12)->select();
```

单参 `page(12)` 是「每页 12 条」，`select()` 返回 `array(数据, 分页对象)`。双参 `page(2, 12)` 页码由你指定，只返回行数组，没有分页对象。

### 14.3 取数：`dataList()` 老写法

```php
<?php
$this->db = db('article');
$list = $this->dataList(12);   // 分页对象自动放进 $this->pager
```

### 14.4 分页对象属性

| 属性 | 类型 | 含义 | 边界 |
| --- | --- | --- | --- |
| `totalRows` | int | 总记录数 | 空表 `0` |
| `eachPage` | int | 每页条数 | 传入值 |
| `maxPage` | int | 总页数 | 空表 `0` |
| `currentPage` | int | 当前页 | 从 1 开始，越界会被修正 |
| `firstPage` | string | 第 1 页 URL | 始终有效 |
| `prePage` | string | 上一页 URL | 第 1 页仍指向 `page_1` |
| `nextPage` | string | 下一页 URL | 末页仍指向末页 |
| `lastPage` | string | 末页 URL | 始终有效 |
| `listPage` | array | 页码窗口 `页码 => URL` | 最多 6 项 |
| `skipPage` | string | 跳转下拉 HTML | 用 `skipPager()` |
| `currentUrl` | string | 分页基地址 | `FP_SROOT` + 控制器/方法 + 额外段 |

方法：`pager()` 返回 `array(firstPage, prePage, listPage, nextPage, lastPage)`（**是数组**）；`skipPager()` 返回下拉框 HTML。

### 14.5 模板：上一页 / 下一页

```php
<?php if($pager->maxPage > 1): ?>
<nav class="tc-pager" aria-label="分页">
  <?php if($pager->currentPage > 1): ?>
    <a href="<?= e($pager->prePage) ?>" rel="prev">‹ 上一页</a>
  <?php else: ?>
    <span class="is-disabled">‹ 上一页</span>
  <?php endif; ?>

  <span><?= $pager->currentPage ?> / <?= $pager->maxPage ?></span>

  <?php if($pager->currentPage < $pager->maxPage): ?>
    <a href="<?= e($pager->nextPage) ?>" rel="next">下一页 ›</a>
  <?php else: ?>
    <span class="is-disabled">下一页 ›</span>
  <?php endif; ?>
</nav>
<?php endif; ?>
```

### 14.6 模板：数字页码 + 首尾省略

```php
<?php if($pager->maxPage > 1): ?>
<nav class="tc-pager">
  <?php if($pager->currentPage > 3): ?>
    <a href="<?= e($pager->firstPage) ?>">1</a><span>…</span>
  <?php endif; ?>

  <?php foreach($pager->listPage as $page => $url): ?>
    <a href="<?= e($url) ?>" class="<?= $page === $pager->currentPage ? 'is-active' : '' ?>"><?= $page ?></a>
  <?php endforeach; ?>

  <?php if($pager->currentPage < $pager->maxPage - 2): ?>
    <span>…</span><a href="<?= e($pager->lastPage) ?>"><?= $pager->maxPage ?></a>
  <?php endif; ?>
</nav>
<?php endif; ?>
```

### 14.7 Bootstrap 5 / RTL

```php
<?php $hasPrev = $pager->currentPage > 1; ?>
<?php $hasNext = $pager->currentPage < $pager->maxPage; ?>
<ul class="pagination pagination-sm justify-content-center mb-0">
  <li class="page-item <?= $hasPrev ? '' : 'disabled' ?>">
    <a class="page-link" href="<?= $hasPrev ? e($pager->prePage) : '#' ?>" rel="prev">›</a>
  </li>
  <?php foreach($pager->listPage as $page => $url): ?>
    <li class="page-item <?= $page === $pager->currentPage ? 'active' : '' ?>">
      <a class="page-link" href="<?= e($url) ?>"><?= $page ?></a>
    </li>
  <?php endforeach; ?>
  <li class="page-item <?= $hasNext ? '' : 'disabled' ?>">
    <a class="page-link" href="<?= $hasNext ? e($pager->nextPage) : '#' ?>" rel="next">‹</a>
  </li>
</ul>
```

RTL 下 `.pagination` 自动从右往左排列，箭头方向按语言习惯反过来即可。

### 14.8 链接规则

```text
/article/list/page_3              # 默认
/article/list/page_3.html         # define('FP_SUFFIX', '.html')
/article/list/page_3?cate=2       # 当前 GET 参数自动保留
```

- 链接由 `currentUrl` + `page_N` + 后缀 + 查询串拼成，子目录部署与 `/admin/` 入口都不用改。
- `page_N` 解析成 `FP_PAGE` 常量，不进 `$this->gets`；`pathInfo` 在路由阶段已移除，不会污染 URL。
- 手写某页链接用 `u('article', 'list', '', 3)`，同样带后缀。
- 需要 SEO 信号时在 `<head>` 输出 `<link rel="prev">` / `<link rel="next">`，值取 `prePage` / `nextPage`。

### 14.9 GROUP BY 的总数

```php
<?php
$r = db('article')->field('cate_id, count(*) as c')->group('cate_id')->paginate(10);
$r['total'];   // 分类数，正确（内部包一层子查询再 count）
```

### 14.10 常见坑

- `echo $pager->pager()` 是错的：`pager()` 返回数组，`echo` 会输出 `Array`。要取属性或用 `list()` 拆。
- 第 1 页的 `prePage`、末页的 `nextPage` 不会自动为空，禁用态要按 `currentPage` 判断。
- 空数据时 `maxPage = 0`，先 `if($pager->maxPage > 1)` 再输出。
- `page(2, 15)` 没有分页对象，要对象就用单参 `page(15)` 或 `paginate()`。
- 页大小只写一处，模板里显示用 `$pager->eachPage`。
- 筛选表单用 `method="get"`，POST 提交翻页会丢条件。

***

## 15. 验证码 / 上传 / 图片 / Markdown

三个类都在 `fastphp/tools/` 下，用 `fast\tools\` 命名空间，随框架发行，只依赖 GD（PHP 默认编译进来）。

| 类 | 文件 | 一句话 |
| --- | --- | --- |
| `Captcha` | `fastphp/tools/Captcha.php` | 生成 PNG 验证码，答案写 session，`check()` 校验 |
| `Upload` | `fastphp/tools/Upload.php` | 接管 `$_FILES`，校验后落盘，返回可直接入库的数组 |
| `Image` | `fastphp/tools/Image.php` | 缩放、裁剪、旋转、圆角、文字水印、图片水印 |

字体随框架提供：`fastphp/tools/fonts/auxin.otf`（验证码与水印共用）。换字体把 `font` 指向自己的 `.ttf/.otf` 即可。

### 15.1 验证码 Captcha

最省事的写法，模板里一行出图：

```php
<?php captcha()->img(); ?>
```

`img()` 会做三件事：生成图片、把答案以小写写进 session、以 `image/png` 输出。它不返回内容，调用后应当结束请求。

在控制器里：

```php
class Login extends Controller{

	// 验证码图片
	public function captcha(){
		captcha(array(
			'length'  => 4,
			'width'   => 110,
			'height'  => 36,
			'session' => 'login_captcha',
			'ttl'     => 180
		))->img();
		exit;
	}

	// 校验
	public function check(){
		$code = $this->request->get('code');
		$ok   = captcha(array('session' => 'login_captcha'))->check($code);
		$this->json(array('code' => $ok ? 1 : 0, 'msg' => $ok ? '通过' : '验证码错误'));
	}
}
```

`check()` 默认「校验通过即销毁」，同一张验证码不能提交第二次。需要允许多次尝试时传 `false`：

```php
captcha(array('session' => 'login_captcha'))->check($code, false);
```

#### 配置项

| 键 | 默认 | 说明 |
| --- | --- | --- |
| `length` | `4` | 字符个数，最少 2 |
| `width` / `height` | `110` / `36` | 图片尺寸，最小 60x20 |
| `charset` | 去掉了 o/l/i/0/1 | 随机因子，可按需替换 |
| `fontsize` | `16` | 字号 |
| `font` | `null` → 框架自带 `auxin.otf` | 写了路径但文件不存在直接抛 `FastException` |
| `line` | `6` | 干扰线条数 |
| `dot` | `80` | 干扰点数 |
| `angle` | `30` | 单个字符最大倾斜角度 |
| `session` | `fp_captcha` | session 键名，一个页面有多个验证码时用它区分 |
| `ttl` | `300` | 有效期（秒），超时视为失效 |

上表是 `config/captcha.php` 的值（出厂版本在 `fastphp/config.php`）。整站改就改 `config/captcha.php`，只改本站写 `app/config/captcha.php`；构造时传数组只覆盖本次（详见 15.5）。

也兼容旧写法：`new Captcha(4, 100, 36)`，三个参数依次是长度、宽、高，其余键照旧读配置。

#### 方法

| 方法 | 说明 |
| --- | --- |
| `img()` | 生成 + 写 session + 输出 PNG，然后结束 |
| `make()` | 只生成，返回 `GdImage`，不输出（自己 `header()` + `imagepng()`） |
| `code()` | 当前验证码原文（小写） |
| `check($input, $clear = true)` | 校验，大小写不敏感，`$clear` 为 true 时通过即销毁 |
| `store()` | 手动把当前 code 写入 session |
| `clear()` | 删除当前 session 里的验证码 |
| `stored()` | 读已保存的答案，过期返回空串 |
| `destroy()` | 释放图片资源 |

#### 注意

- 验证器有 `captcha` 规则，`'captcha' => 'require|captcha'` 即可完成校验与销毁，不用再手动 `check()`（见 12.9）。
- 验证码必须有 session。`start_session()` 在 CLI 下不可用，`Captcha` 已做降级：CLI 只用进程内静态缓存，不会报错。
- `ttl` 判断发生在 `check()` 里，过期即视为错误并自动清除。
- 字符集里去掉了 `o/l/i/0/1`，因为小字号下它们和数字、字母容易混。
- 输出前会发 `Cache-Control: no-store`，避免浏览器缓存导致换了码还显示旧图。

### 15.2 文件上传 Upload

```php
class UploadDemo extends Controller{

	public function index(){
		$res = upload()->one('file');          // 处理字段 file
		if(!$res['result']){
			return $this->json(array('code' => 0, 'msg' => $res['error']));
		}
		$this->json(array('code' => 1, 'url' => $res['url'], 'name' => $res['name']));
	}
}
```

`one()` 返回单条结果；`upload()` 返回结果列表，会把 `$_FILES` 里所有字段（包括 `name[]` 这种多文件结构）展开成一条条处理。

#### 配置项

```php
$up = upload(array(
	'maxSize'  => 5 * 1024 * 1024,           // 5M，0 表示不限制
	'exts'     => array('jpg', 'png', 'pdf'),// 扩展名白名单，小写，可带点
	'savePath' => 'public/upload/attach',    // 相对站点根；写绝对路径也认
	'urlPath'  => '/upload/attach',          // 对外访问前缀
	'autoSub'  => true,                      // 按 年/月/日 分目录
	'autoName' => true,                      // 随机文件名；false 用原名（会清洗）
	'replace'  => true,                      // 同名是否覆盖
	'checkMime'=> true,                      // 校验真实 MIME 与扩展名是否一致
	'field'    => null                       // 固定字段名，省得每次传
));
```

| 键 | 默认 |
| --- | --- |
| `maxSize` | `2097152`（2M） |
| `exts` | `jpg, jpeg, png, gif, webp` |
| `savePath` | `public/upload` |
| `urlPath` | `/public/upload` |
| `autoSub` | `true` |
| `autoName` | `true` |
| `replace` | `true` |
| `checkMime` | `true` |

默认值来自 `config/upload.php`（出厂版本在 `fastphp/config.php`）。整站改就改 `config/upload.php`，只改本站写 `app/config/upload.php`（详见 15.5）；
`upload()->config('savePath')` 可读当前生效值。

#### 返回结构

```php
array(
	'result'    => true,
	'error'     => '',
	'path'      => 'public/upload/2026/12/13/20261213000754aac75f.png',  // 相对站点根
	'absolute'  => '/www/wwwroot/site/public/upload/...png',              // 绝对路径
	'url'       => '/public/upload/2026/12/13/20261213000754aac75f.png',  // 存这个
	'file_path' => '/public/upload/...png',                                // 与 url 相同，兼容旧字段
	'name'      => '20261213000754aac75f.png',
	'ext'       => 'png',
	'size'      => 2774,
	'mime'      => 'image/png',
	'md5'       => '0f5e233cade53f7755e10f882bdfd800'
);
```

失败时只有 `result` 与 `error` 两个键，`error` 是给人看的中文原因：

| 情况 | error |
| --- | --- |
| `$_FILES` 自带错误码 | 超过 php.ini 允许的大小 / 文件上传不完整 / 没有选择文件 / 找不到临时目录 / 写文件到硬盘出错 等 |
| 超过 `maxSize` | 上传文件大小超过限制 |
| 扩展名不在白名单 | 不允许上传 .php 文件 |
| MIME 与扩展名不符 | 文件类型与扩展名不一致 |
| 伪造成图片的脚本 | 不是有效的图片文件 |
| 目录不可写 | 上传目录没有写权限 |
| 非 HTTP 上传的临时文件 | 上传文件错误 |

#### 校验顺序

`错误码 → 大小 → 扩展名 → 真实 MIME（图片再 getimagesize 一次）→ 建目录 → 同名判断 → is_uploaded_file → move_uploaded_file`

`is_uploaded_file()` 放在最后，是为了让「扩展名不对」「太大」这类问题先给出明确提示；伪造 `$_FILES` 的调用最终仍会被它挡下，安全性不受影响。

#### 文件名处理

`autoName = false` 时用原文件名，但会先清洗：

- `basename()` 去掉路径，`../../shell.php.jpg` 不会带出目录
- 去掉 `<>:"|?*` 与控制字符，替换成 `_`
- 保留中文与 `-_.`，长度截到 80 字符
- 扩展名一律用白名单里识别出来的那个，原名的后缀不参与落盘

所以原文件名是 `photo.PHP` 时，扩展名识别为 `php`，直接拒绝，不会写成 `.php` 文件。

#### 前端表单

```html
<form action="<?php echo u('upload', 'index'); ?>" method="post" enctype="multipart/form-data">
	<input type="file" name="file">
	<button type="submit">上传</button>
</form>
```

多文件：

```html
<input type="file" name="files[]" multiple>
```

```php
$list = upload(array('field' => 'files'))->upload();
foreach($list as $one){
	if($one['result']){ $urls[] = $one['url']; }
}
```

### 15.3 图片处理 Image

```php
// 打开 → 缩放 → 圆角 → 保存，一条链
$out = image('public/upload/a.jpg')->thumb(200, 200)->round()->saveTo('public/upload/avatar.png');

// 只做缩略图，保持比例，不裁不拉伸
image('public/upload/a.jpg')->thumb(600, 600)->save('public/upload/thumb.jpg', 85);

// 强制尺寸（可能变形）
image('public/upload/a.jpg')->thumb(600, 400, false)->save('public/upload/thumb.jpg');

// 按比例缩
image('public/upload/a.jpg')->thumb(null, null, true, 0.5)->save('public/upload/half.jpg');

// 裁剪
image('public/upload/a.jpg')->crop(100, 100, 300, 300)->save('public/upload/face.jpg');

// 旋转（逆时针为正），透明背景
image('public/upload/a.png')->rotate(45, 'transparent')->save('public/upload/rot.png');

// 文字水印
image('public/upload/a.jpg')->textmark('FastPHP')->save('public/upload/wm.jpg');

// 图片水印，右下角，40% 不透明度
image('public/upload/a.jpg')->picmark('public/upload/logo.png', 5, 40)->save('public/upload/wm.jpg');
```

#### 方法

| 方法 | 说明 |
| --- | --- |
| `__construct($src, $font = null)` | 打开图片；不存在或格式不支持直接抛 `FastException` |
| `width()` / `height()` / `mime()` / `format()` / `info()` / `resource()` | 当前图片信息与 GD 资源 |
| `Image::read($src)` | 静态，不打开图片只读宽高与 MIME，失败返回 `false` |
| `thumb($w, $h, $flag = true, $scale = 0)` | 缩放。`$scale` 优先；`$flag = false` 强制尺寸；默认等比装进 `$w x $h`；只给一个维度按该维度等比 |
| `crop($x, $y, $w, $h)` | 裁剪，越界自动截断 |
| `rotate($angle, $bg = array(255,255,255))` | 旋转，`$bg = 'transparent'` 输出透明 PNG |
| `round($radius = null)` | 圆角/正圆裁剪，取短边成正方形，输出 PNG。默认半径是短边的一半 |
| `textmark($text, $fontsize = 20, $color = array(255,255,255,50), $angle = 0, $point = 9)` | 文字水印。`$text` 传数组即多行；`$angle = 0` 按图片对角倾斜；图片装不下返回 `false` 不硬加 |
| `picmark($markimg, $point = 1, $opacity = 100)` | 图片水印 |
| `markLocation($outerbox, $innerbox, $point, $angle = 0, $padding = 20)` | 九宫格坐标计算，返回 `array('x', 'y')` |
| `output($quality = null)` | 直接输出到浏览器 |
| `save($path = null, $quality = null)` | 保存；`$path` 为空时存到 `public/upload/` |
| `saveTo($path = null, $quality = null)` | 保存并返回路径 |
| `toString($quality = null)` | 返回图片二进制字符串 |
| `destroy()` | 释放资源，析构时自动调用 |

`$quality` 留空即用 `config/image.php` 里 `quality` 的值（默认 90），传 0-100 则本次生效；图片字体 `font` 留空即用框架自带 `auxin.otf`。

#### 九宫格位置

`textmark()` 与 `picmark()` 的 `$point`：

```
1 左上   2 上中   3 右上
4 左中   9 居中   5 右中
7 左下   6 下中   8 右下
```

默认边距 20px。旋转水印会按角度做垂直补偿，避免倾斜后被裁掉。

#### 注意

- **先缩后圆**：`round()` 逐像素处理，400px 以内很快，原图直接圆要几百毫秒。常规写法是 `thumb(200)->round()`。
- `round()` 输出 PNG，因为只有 PNG 有 alpha 通道；之后再 `save('x.jpg')` 会丢透明，圆角变白底。
- 缩放采用 `imagecopyresampled()`，缩小质量正常；需要更锐利的缩略图请先 `thumb` 到 2 倍再缩一半。
- 构造函数会校验格式白名单（jpg/jpeg/png/gif/webp/bmp），不认识的格式抛异常，不会静默返回空图。
- 处理完记得让对象自然析构，或显式 `destroy()`；批量处理大量图时，循环里每张都 `unset($img)` 更稳。
- 引擎要求 GD 带 FreeType（`imagettftext`）。检查：

```php
var_dump(function_exists('imagettftext'));
```

### 15.4 三个助手函数

| 函数 | 等价写法 |
| --- | --- |
| `captcha($config = array())` | `new \fast\tools\Captcha($config)` |
| `upload($config = array())` | `new \fast\tools\Upload($config)` |
| `markdown($config = array())` | Markdown 实例：`parse` / `html` / `toc` / `excerpt` |
| `image($src, $font = null)` | `new \fast\tools\Image($src, $font)` |

不带任何参数时全部走 `config/captcha.php` 等配置文件里的默认值，所以「生成一张默认验证码」就是 `captcha()->img()`。

### 15.5 配置从哪来

三个类的默认值都在 `config/captcha.php` / `config/upload.php` / `config/image.php`（见 4.5），
应用 `app/config/` 写同名键即可覆盖，构造时传入的数组只覆盖本次。

```text
调用时传入  >  应用 config/  >  全局 config/  >  出厂默认  >  类内兜底
```

```php
<?php
// config/captcha.php —— 一次配好，页面上就不用再传
return array(
	'captcha' => array('length' => 4, 'width' => 110, 'height' => 36),
	'upload'  => array('savePath' => 'uploads', 'urlPath' => '/uploads', 'maxSize' => 5242880),
	'image'   => array('quality' => 85),
);
```

```php
<?php
// 只临时改一项，其余沿用配置
captcha(array('width' => 160))->img();
upload(array('maxSize' => 10485760))->one('file');
image('a.jpg')->thumb(600)->save('a600.jpg', 95);

// 读当前生效值
captcha()->option('width');        // 110
upload()->config('savePath');      // public/upload
image('a.jpg')->option('quality'); // 90
```

注意：

- 配置只在**构造对象时读取一次**，之后实例保持自己的值；改 `sc()` 不会影响已经创建的实例。
- `Image` 的 `save()/saveTo()/output()/toString()` 第二个参数留空（`null`）才用配置的 `quality`；传数字则本次生效。
- 字体 `font` 写 `null` 表示用 `fastphp/tools/fonts/auxin.otf`；写了路径但文件不存在会直接抛 `FastException`，不会再退回 GD 内置字体（内置字体中文全是方框）。
- 上传的 `exts` 会统一转小写，写 `'JPG'`、`.jpg` 都能识别。

### 15.6 完整示例：带验证码的登录 + 头像上传

控制器：

```php
class User extends Controller{

	// 登录页
	public function login(){
		$this->display('login');
	}

	// 验证码
	public function captcha(){
		captcha(array('length' => 4, 'session' => 'login_captcha', 'ttl' => 180))->img();
		exit;
	}

	// 提交登录
	public function doLogin(){
		$data = $this->request->post();
		// code 是表单字段名，captcha:login_captcha 与上面 captcha() 的 session 键一致
		$v = validate(array(
			'username' => 'require|length:3,20',
			'password' => 'require|min:6',
			'code'     => 'require|captcha:login_captcha',
		), array('code.captcha' => '验证码错误或已过期'));
		if(!$v->check($data)){
			return $this->error($v->getError());
		}
		$user = User::where('username', $data['username'])->find();
		if(!$user || $user['password'] !== md5($data['password'])){
			return $this->error('账号或密码错误');
		}
		set_session('user', $user);
		$this->success('登录成功', u('index', 'index'));
	}

	// 上传头像：落盘 + 缩到 200 + 圆角
	public function avatar(){
		$res = upload(array('exts' => array('jpg', 'jpeg', 'png'), 'maxSize' => 2097152))->one('avatar');
		if(!$res['result']){
			return $this->json(array('code' => 0, 'msg' => $res['error']));
		}
		$out = image($res['absolute'])->thumb(200, 200)->round()->saveTo(
			FP_ROOT.FP_DS.'public'.FP_DS.'upload'.FP_DS.'avatar'.FP_DS.md5($res['name']).'.png'
		);
		$this->json(array('code' => 1, 'url' => '/public/upload/avatar/'.basename($out)));
	}
}
```

模板（`app/views/user/login.php`）：

```html
<form method="post" action="<?php echo u('user', 'doLogin'); ?>">
	<p><input name="username" placeholder="用户名"></p>
	<p><input name="password" type="password" placeholder="密码"></p>
	<p>
		<input name="code" maxlength="4" placeholder="验证码">
		<img src="<?php echo u('user', 'captcha'); ?>" onclick="this.src='<?php echo u('user','captcha'); ?>?_='+Math.random()" width="110" height="36">
	</p>
	<button type="submit">登录</button>
</form>
```

`onclick` 里加随机数是为了绕开浏览器缓存，点一下就换一张。

### 15.7 Markdown 解析

`fast\tools\Markdown` 把 Markdown 转成 HTML。纯原生 PHP，只依赖 `preg_*`、`mb_*`、`htmlspecialchars`，不引 Composer 包，博客正文、文档页、公告都能直接用。

**一行接入**

```php
$this->assign('content', markdown()->html($post['content']));
```

`html()` 等于 `parse()` 外套 `<div class="md-body">`；要自己控制容器就只调 `parse()`。

**支持的语法**

| 语法 | 写法 | 说明 |
| --- | --- | --- |
| 标题 | `#` ～ `######`，或 `===` / `---` 下划线式 | 自动生成锚点 id |
| 强调 | `**粗**` `*斜*` `_斜_` `~~删除~~` | `user_name` 不会被误判为斜体 |
| 行内代码 | `` `code` `` | 内部不再解析其它语法 |
| 代码块 | 三个反引号 / 三个波浪线，可带语言 | 输出 `language-xxx` |
| 缩进代码 | 行首 4 空格或 Tab | 无语言名 |
| 引用 | `>`，可嵌套 | 内部可放列表、代码 |
| 列表 | `-` `+` `*` 与 `1.` `1)` | 可嵌套；`- [x]` 任务列表 |
| 表格 | 竖线分隔，第二行 `:---` | 左 / 中 / 右对齐 |
| 链接 / 图片 | `[文字](url "标题")`、`![alt](url)` | 协议会过滤 |
| 自动链接 | `<https://a.com>`、裸 URL | `autoLink` 可关 |
| 分割线 | `---` `***` `___` | |
| 转义 | `\*`、`\_`、`\[` | 输出原字符 |
| HTML | 默认全部转义 | `allowHtml` 才原样输出 |

**目录**

`toc()` 读的是上一次 `parse()` 收集到的标题，顺序不能反：

```php
$md   = markdown();
$html = $md->parse($src);   // 先解析
$toc  = $md->toc();         // 再取目录
```

输出嵌套的 `<ul class="md-toc">`。`headingId` 三选一：

| 值 | 效果 |
| --- | --- |
| `slug`（默认） | 按标题文字生成，中文保留，重复加 `-2` |
| `number` | `h-1`、`h-2`，按出现顺序 |
| `none` | 不输出 id，`toc()` 同时为空 |

`headingPrefix` 可再加前缀（如 `md-`）避开页面已有锚点。

**摘要**

```php
markdown()->excerpt($src, 120);   // 去标记后的纯文本截断，列表页用
markdown()->plain($src);          // 全文纯文本
```

**配置**

默认值在 `config/markdown.php`，应用可用 `app/config/markdown.php` 覆盖；构造时传数组只影响这一次：

| 配置项 | 默认 | 作用 |
| --- | --- | --- |
| `allowHtml` | `false` | 正文 HTML 是否原样输出 |
| `breaks` | `true` | 单个换行转 `<br>`；标准 Markdown 用 `false` |
| `headingId` | `slug` | 标题 id 策略 |
| `headingPrefix` | `''` | 标题 id 前缀 |
| `toc` | `true` | 是否收集标题 |
| `autoLink` | `true` | 裸 URL 自动成链接 |
| `highlight` | `false` | 代码块轻量着色 |
| `xhtml` | `false` | 自闭合标签输出 `<br />` |

**代码高亮**

`highlight => true` 时：PHP 走 `token_get_all()`，注释 / 字符串 / 数字 / 变量 / 关键字分类准确；JS、TS、SQL、Python 走关键字表，只区分注释、字符串、关键字、数字。不引入前端库。

配色用默认主题：

```php
<style><?php echo \fast\tools\Markdown::css(); ?></style>
```

`css()` 返回纯 CSS 文本，不含 `<style>` 标签。

**安全**

默认把正文 HTML 全部转义；链接过滤 `javascript:`、`vbscript:`、`data:`（图片例外，允许 `data:image/...;base64`），数字实体伪装的协议同样拦下。`allowHtml => true` 会关掉这层保护，只对「作者自己写的内容」开启。

**博客示例**

仓库里带 `Blog` 示例控制器（发行包为最小骨架，示例在 Git 仓库中）：文章放在 `app/data/posts/*.md`，第一行 `#` 即标题。`?pathInfo=blog` 是列表，`?pathInfo=blog/show/welcome` 是详情，右侧目录由 `toc()` 生成。控制器只做读文件、解析、赋值三件事；换成读库时解析部分不用动。

**四个注意点**

1. `toc()` 必须在 `parse()` 之后调用。
2. 表格第二行必须是 `| --- |`，否则整段按普通段落输出。
3. `breaks` 默认 `true`：单换行就换行，与标准 Markdown 不同。
4. 标题 id 保留中文，URL 里会是百分号编码；要纯 ASCII 用 `headingId => 'number'`。

## 16. 权限控制 Access

`fast\tools\Access`，全局别名 `Access`。

它管四件事：谁登录了、这个用户能不能做这件事、表单是不是本站发的、这个 IP 让不让进。设计上参考了 Typecho 的 `Typecho_Access`，但实现是独立的，没有引入任何依赖。

### 16.1 配置

`config/access.php`（全局，所有应用共用）；只改某个应用就写 `<应用目录>/config/access.php`：

```php
'access' => array(
	'session'   => 'user',      // 登录用户放在 session 的哪个键
	'uid'       => 'uid',       // 用户数组里的主键字段
	'group'     => 'group',     // 用户数组里的用户组字段
	'guest'     => 'guest',     // 未登录时算哪个组
	'super'     => 'admin',     // 超级组，默认拥有全部权限
	'groups'    => array(       // 组名 => 权限列表
		'guest'  => array(),
		'user'   => array('post.add', 'post.edit.own', 'comment.add'),
		'editor' => array('post.*', 'comment.*'),
		'admin'  => array('*'),
	),
	'db'        => null,        // 可选：用户组表名，权限改从库里读
	'loginUrl'  => '/login',    // 页面请求未登录时跳这里
	'denyUrl'   => null,        // 页面请求无权限时跳这里
	'token'     => false,       // 是否开启 CSRF
	'tokenKey'  => '_token',    // 表单 / 参数里的 token 字段名
	'tokenTtl'  => 7200,        // token 有效期（秒）
	'tokenOnce' => true,        // token 是否一次性
	'ipAllow'   => array(),     // IP 白名单，非空时只有名单内可进
	'ipDeny'    => array(),     // IP 黑名单
),
```

完整默认值在 `config/access.php` 里（出厂版本在 `fastphp/config.php` 的 `access` 段）。应用 `app/config/access.php` 只写要改的部分即可（会递归合并）。

### 16.2 登录与退出

```php
$access = access();          // 函数形式
$access = $this->access();   // 控制器里的写法，同一个单例
```

登录：

```php
$access->login(array(
	'uid'   => $user['id'],
	'name'  => $user['nickname'],
	'group' => $user['group'],      // user / editor / admin
));
```

退出：

```php
$access->logout();
```

`login()` 会重建 session id（防会话固定攻击），`logout()` 会清掉用户信息和全部 token。

读取状态：

```php
$access->isLogin();   // bool
$access->uid();       // 未登录返回 0
$access->group();     // 未登录返回 guest
$access->user();      // 整个用户数组
$access->rights();    // 当前组的权限数组
$access->isSuper();   // 是否超级组
```

### 16.3 权限判断

规则语法：

| 写法 | 含义 |
| --- | --- |
| `post.add` | 精确匹配 |
| `post.*` | 前缀通配，命中 `post.add`、`post.edit.own` |
| `*` | 只要登录就行 |
| `a\|b` | 任意一个 |
| `a&b` | 必须都有 |
| `array('a', 'b')` | 任意一个，等价于 `a\|b` |

```php
// 不通过就终止请求
$this->checkAuth('post.add');
$this->access()->check('post.add', '你没有发帖权限');

// 只返回布尔，不终止（模板、菜单里用）
if(auth('post.add')){ ... }
if($this->access()->can('post.add')){ ... }
```

拒绝时的行为：

| 场景 | 结果 |
| --- | --- |
| 接口（`FP_API = true`）/ Ajax / JSON 请求 | JSON `{"code":403,"msg":"..."}`，HTTP 403 |
| 未登录，且规则是 `*` | HTTP 401 |
| 普通页面请求 | 跳 `loginUrl` / `denyUrl`；都没配就抛 FastException 走错误页 |

### 16.4 控制器自动鉴权

不想在每个方法里写 check，就在控制器顶部声明 `$authRules`：

```php
class Article extends Controller {

	protected $authRules = array(
		'*'      => '*',              // 默认：所有方法都要登录
		'index'  => false,            // 首页放行
		'add'    => 'post.add',       // 发帖要权限
		'edit'   => 'post.edit',
		'delete' => 'post.delete',
	);
}
```

匹配顺序：方法名 → `'*'` → 都不匹配就放行。`false` 表示这个方法跳过鉴权。`$authRules = '*'` 是简写，等价于 `array('*' => '*')`。

鉴权在 `__init()` 里执行。覆写 `__init()` 时要先写自己的逻辑再 `parent::__init()`，否则自己的代码会跑在鉴权之前。

#### 16.4.1 用了 Access 还要在 AdminBase 手写 isLogin 吗

不用。`$authRules` 和手写 `isLogin()` 是同一时机，二选一即可。后台可以这样组织：

```php
class AdminBase extends Base {
	protected $authRules = array('*' => '*');   // 后台默认必须登录
}

class Login extends AdminBase {
	protected $authRules = array('*' => false); // 登录相关全部放行
	public function index(){ $this->display(); }
	public function captcha(){ captcha()->img(); exit; }
	public function dologin(){ /* ... */ }
}
```

配合 `config/access.php`：

```php
'loginUrl' => '/admin/login/index.html',
'denyUrl'  => '/admin/index/index.html',
```

未登录的页面请求会跳 `loginUrl`，接口/AJAX 返回 401 JSON；已登录但没权限时页面跳 `denyUrl`、接口 403 JSON。

仍建议保留手写判断的情况：白名单是跨控制器的「控制器/方法」、登录前后要加载站点配置、未登录需要带 `redirect` 参数跳回原页面。

### 16.5 CSRF token

开启 `'token' => true` 后，POST 请求都要带 token。

表单里：

```php
<form method="post">
	<?php echo $this->access()->tokenField('article_add'); ?>
	...
</form>
```

或者自己取：

```php
$token = $this->access()->token('article_add');
```

校验：

```php
public function save(){
	$this->access()->checkToken('article_add');   // 不通过直接 403 终止
	...
}
```

token 存在 session 里，**按 action 隔离**（不同表单互不干扰），默认一次性，有效期 `tokenTtl`。Ajax 不方便放表单字段时，改用请求头：

```text
X-CSRF-Token: <token>
X-Token:      <token>
```

### 16.6 资源归属

改别人的文章、删别人的评论，这类判断用 `checkOwner()`：

```php
$row = model('article')->find($id);
$this->access()->checkOwner($row['user_id'], '不能编辑他人的文章');
```

超级组直接放行；普通用户的 uid 与 `$row['user_id']` 不一致就拒绝。

想让某些用户能操作全部，给它加一个 `.all` 权限，第三个参数传权限前缀：

```php
// 用户拥有 post.edit.all 时，checkOwner(..., 'post.edit') 直接放行
$this->access()->checkOwner($row['user_id'], null, 'post.edit');
```

### 16.7 IP 限制

```php
'ipDeny'  => array('1.2.3.4', '9.9.*'),
'ipAllow' => array(),        // 非空时，只有名单内的 IP 能进
```

支持三种写法：精确 IP `1.2.3.4`、通配 `192.168.*`、CIDR `10.0.0.0/8`。

```php
$this->access()->checkIp();   // 不通过直接 403
```

注意 `ipAllow` 非空就等于「只允许这些网段」，适合后台、内网接口；它和 `ipDeny` 是先后两道关，先查黑名单，再查白名单。

### 16.8 权限存数据库

权限多了以后写在配置里不好维护，可以建两张表：`usergroup`（用户组，存权限）和 `user`（用户，存登录名 / 密码 / 所属组）。

框架包根目录自带 `access.sql`，直接导入即可（表前缀按 `fp_` 写，`config/db.php` 的 `pre` 不是 `fp_` 时整体替换或去掉前缀）：

```bash
mysql -u root -p 你的库名 < access.sql
```

也可以把下面整段复制到 phpMyAdmin / Navicat 执行，内容与 `access.sql` 完全一致：

```sql
-- ============================================================
-- FastPHP Access 权限表建表脚本
-- 适用：MySQL 5.5+ / MariaDB 10+（InnoDB + utf8mb4）
-- 用法：在目标库中直接执行本文件；phpMyAdmin / Navicat 粘贴执行同样可以
--
-- 表前缀：以下按 config/db.php 的 pre = 'fp_' 书写；
--         若 pre 为其他值，请整体替换 fp_；若 pre 为空，去掉 fp_ 前缀。
-- 对应配置（config/access.php）：
--         'db' => 'usergroup',   // Access 读取 name / rights / allow_ip 三列
--
-- 注意：仓库自带的演示迁移（common/migrations/20261214000001_demo_tables.php）
--       也会建一张 fp_user 表（博客示例用，只有 id / nickname / avatar / status /
--       create_time）。如果你执行过 php cli.php migrate，fp_user 已存在，本脚本的
--       CREATE TABLE 会被跳过、缺少登录字段；请先 DROP TABLE `fp_user`; 再执行本
--       脚本，或自行 ALTER 补齐 username / password / group 等列。
-- ============================================================

-- ----------------------------
-- 用户组表：Access 的权限来源
-- ----------------------------
CREATE TABLE IF NOT EXISTS `fp_usergroup` (
  `id`          int unsigned NOT NULL AUTO_INCREMENT COMMENT '组 ID',
  `name`        varchar(32)  NOT NULL DEFAULT '' COMMENT '组名：guest / user / editor / admin',
  `rights`      text         COMMENT '权限列表，逗号或竖线分隔：post.add,post.edit,comment.* ；* 表示全部',
  `allow_ip`    varchar(255) NOT NULL DEFAULT '' COMMENT '该组允许的 IP，逗号分隔，支持 192.168.* 与 10.0.0.0/8',
  `sort`        int          NOT NULL DEFAULT 0  COMMENT '排序，越小越靠前（后台展示用）',
  `remark`      varchar(255) NOT NULL DEFAULT '' COMMENT '备注',
  `create_time` int unsigned NOT NULL DEFAULT 0  COMMENT '创建时间（时间戳）',
  `update_time` int unsigned NOT NULL DEFAULT 0  COMMENT '更新时间（时间戳）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='FastPHP 用户组（Access 权限来源）';

-- 默认四个组，与 config/access.php 出厂 groups 一致
INSERT IGNORE INTO `fp_usergroup`
  (`id`, `name`, `rights`, `allow_ip`, `sort`, `remark`) VALUES
  (1, 'guest',  '',                                   '',  0, '游客（未登录）'),
  (2, 'user',   'post.add,post.edit.own,comment.add', '', 10, '普通用户'),
  (3, 'editor', 'post.*,comment.*',                   '', 20, '编辑'),
  (4, 'admin',  '*',                                  '', 99, '超级管理员（拥有全部权限）');

-- ----------------------------
-- 用户表
-- ----------------------------
CREATE TABLE IF NOT EXISTS `fp_user` (
  `id`              int unsigned NOT NULL AUTO_INCREMENT COMMENT '用户 ID，登录后写入 session 的 uid',
  `username`        varchar(50)  NOT NULL DEFAULT '' COMMENT '登录名',
  `password`        varchar(255) NOT NULL DEFAULT '' COMMENT '密码哈希：hash_password() / password_hash() 的结果',
  `nickname`        varchar(50)  NOT NULL DEFAULT '' COMMENT '昵称',
  `email`           varchar(100) NOT NULL DEFAULT '' COMMENT '邮箱',
  `avatar`          varchar(255) NOT NULL DEFAULT '' COMMENT '头像地址',
  `group`           varchar(32)  NOT NULL DEFAULT 'user' COMMENT '所属用户组，对应 fp_usergroup.name（保留字，SQL 中需加反引号）',
  `status`          tinyint(1)   NOT NULL DEFAULT 1 COMMENT '状态：1 正常，0 禁用',
  `last_login_ip`   varchar(45)  NOT NULL DEFAULT '' COMMENT '最后登录 IP（长度兼容 IPv6）',
  `last_login_time` int unsigned NOT NULL DEFAULT 0  COMMENT '最后登录时间（时间戳）',
  `create_time`     int unsigned NOT NULL DEFAULT 0  COMMENT '注册时间（时间戳）',
  `update_time`     int unsigned NOT NULL DEFAULT 0  COMMENT '更新时间（时间戳）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`),
  KEY `idx_group` (`group`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='FastPHP 用户表';

-- 默认管理员：admin / admin123（bcrypt 哈希），上线前务必修改密码
INSERT IGNORE INTO `fp_user`
  (`id`, `username`, `password`, `nickname`, `group`, `status`, `create_time`) VALUES
  (1, 'admin', '$2y$10$Zzz3biLRI0IUVAdARtQTf.SCCMPG.ysNKLvDJIgRNhicstr5TDeRG', '管理员', 'admin', 1, UNIX_TIMESTAMP());
```

配置改成：

```php
'db' => 'usergroup',
```

读取顺序：先按组名查库，查到就用库里的 `rights`；查不到再回落 `groups` 配置。所以配置里的 `groups` 可以只留 `admin`，其余全部走库。

`rights` 字段用逗号或竖线分隔，支持 `post.*` 通配；`allow_ip` 用逗号分隔，会并入 IP 白名单。

默认管理员是 `admin` / `admin123`（脚本里存的是 bcrypt 哈希），上线前务必改密码。改法：

```php
$newHash = hash_password('你的新密码');
db('user')->where('id', 1)->update(array('password' => $newHash));
```

登录时把库里的用户写进 session，`group` 取 `user` 表的 `group` 列：

```php
$user = db('user')->where('username', $username)->find();
if(!$user || !check_password($password, $user['password'])){
	$this->error('账号或密码错误');
}
if((int)$user['status'] !== 1){
	$this->error('账号已被禁用');
}
$this->access()->login(array(
	'uid'   => $user['id'],
	'name'  => $user['nickname'],
	'group' => $user['group'],     // 对应 usergroup.name
));
```

> 注意：仓库自带的演示迁移 `common/migrations/20261214000001_demo_tables.php` 也会建一张 `user` 表（博客示例用，只有 `id` / `nickname` / `avatar` / `status` / `create_time`）。如果先执行过 `php cli.php migrate`，`user` 表已存在，`access.sql` 里的 `CREATE TABLE IF NOT EXISTS` 会被跳过、缺少 `username` / `password` / `group` 等列；请先 `DROP TABLE` 再导入，或按 `access.sql` 的字段自行 `ALTER TABLE` 补齐。

### 16.9 和 set_token() 的关系

框架另有一对单 cookie token 函数 `set_token()` / `get_token()`：不分动作、不设有效期、用完即删，适合简单表单。需要按动作隔离、带有效期、可一次性消费时用 `Access` 的 `token()` / `checkToken()`。

### 16.10 一个完整的登录控制器

```php
class Login extends Controller {

	protected $authRules = array('*' => false);   // 登录页本身不需要鉴权

	public function index(){
		$this->display();
	}

	public function submit(){
		$data = $this->request()->post();

		$validator = $this->validate(array(
			'username' => 'require|length:3,20',
			'password' => 'require|length:6,32',
		));
		if(!$validator->check($data)){
			$this->error($validator->getError());
		}

		$user = db('user')->where('username = ?', array($data['username']))->find();
		if(empty($user) || !password_verify($data['password'], $user['password'])){
			$this->error('账号或密码错误');
		}

		$this->access()->login(array(
			'uid'   => $user['id'],
			'name'  => $user['nickname'],
			'group' => $user['group'],
		));
		$this->success('登录成功', null, u('index', 'index'));
	}
}
```

***

## 17. 安全实践

### 17.1 SQL 注入



* 所有值走 `?` 绑定，默认 `EMULATE_PREPARES = false`

* 字段名、表名、`order` 字段、`raw` 片段过白名单，含 `;`、`--`、`/*`、`#` 直接抛 `FastException`

**不要**这样写：



```php
db('article')->whereRaw("id = ".$_GET['id']);      // 错
```

**要**这样写：



```php
db('article')->where('id', (int)$_GET['id']);
db('article')->whereRaw('id = ?', array((int)$_GET['id']));
```

### 17.2 XSS

输出到 HTML 一律 `e()`：



```php
<?php echo e($row['title']); ?>
```

不要把 1.x 的 `FP_POST_FILTER` 当成主要防线 —— 它会破坏数据（把引号删掉），只在遗留项目里开。

### 17.3 CSRF

框架提供两套机制，任选其一。**方案一（推荐）：Access 内置**——`config/access.php` 里 `'token' => true` 后：



```php
// 表单里（action 可区分不同表单）
<?php echo access()->tokenField('login'); ?>
// 控制器里校验（一次性 token）
$this->access()->checkToken('login');
```

**方案二：token 助手**：



```php
// 表单里
<input type="hidden" name="__token__" value="<?php echo token(); ?>">
// 验证器规则里
'__token__' => 'require|token'
```

1.x 的 `setToken()` / `getToken()`（cookie 模式）仍可用，但新项目建议用上面两种。

### 17.4 上传



```php
$file = $this->request()->file('avatar');
if($file && $file['error'] === UPLOAD_ERR_OK){
	$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
	if(!in_array($ext, array('jpg', 'png', 'webp'))){$this->error('只允许图片');}
	if($file['size'] > 2 * 1024 * 1024){$this->error('不能超过 2MB');}
	$name = date('Ym').'/'.md5_file($file['tmp_name']).'.'.$ext;
	$dir  = FP_PATH.'/../uploads/'.dirname($name);
	if(!is_dir($dir)){mkdir($dir, 0777, true);}
	move_uploaded_file($file['tmp_name'], FP_PATH.'/../uploads/'.$name);
}
```

要点：**白名单扩展名**、**大小上限**、**重命名**、**上传目录禁止执行 PHP**。

Nginx 里给上传目录加：



```nginx
location ^~ /uploads/ {
    location ~ .php$ { deny all; }
}
```

### 17.5 越权

用模型的 `$readonly` 挡住批量赋值里的敏感字段：



```php
protected $readonly = array('user_id', 'is_admin', 'create_time');
```

再加一层业务校验：



```php
$article = model('article')->find($id);
if($article->user_id != $_SESSION['uid']){$this->error('无权操作');}
```



***

### 17.11 Session / Cookie 安全属性

`config/session.php`、`config/cookie.php` 默认 `httponly => true`、`samesite => 'Lax'`，HTTPS 请求下自动加 `Secure`。框架内**所有** session 启动路径（`fast\Session` 门面、`start_session()` / `set_session()` 助手、`Captcha`、`Access`）都统一应用这份配置；`set_cookie()` / `remove_cookie()` 助手同样带 `$httpOnly` / `$sameSite` 参数，且删除时属性与写入时一致（否则浏览器不会覆盖旧 cookie）。

`sessions.prefix` 只作用于 `fast\Session` 门面（`Session::set/get/has/delete/flash`）；`Access` 登录态（`access.session`）、`Captcha`（`captcha.session`）、`token()` 表单令牌、`get_session()` / `set_session()` 仍直接读写 `$_SESSION` 原键名，不自动加前缀——多应用完全隔离请给各应用配置不同的 `session.name` / session 保存路径，或分别指定各自的键名。登录成功后建议 `session_regenerate_id(true)`（`Access::login()` 已自动做）。

### 17.12 IP 白名单与可信代理

`Access::checkIp()` 默认只信 `REMOTE_ADDR`，**伪造 `X-Forwarded-For` 无效**。部署在 nginx / CDN 等可信代理后面时，入口文件：



```php
define('FP_TRUST_PROXY', true);   // 之后才读取 X-Forwarded-For / X-Real-IP
```



### 17.13 上传与 filemime

验证器的 `filemime` / `accept` 规则以**文件真实类型**为准（finfo / mime_content_type），伪造 `Content-Type` 无法绕过；无检测手段时才回退客户端上报类型。配合 `Upload` 类（扩展名白名单 + 真实 MIME + `getimagesize` + `is_uploaded_file`）使用。

### 17.14 密码与限流



```php
// 密码：永远用框架封装，不要自己 md5
$hash = hash_password($pwd);                    // password_hash 自动加盐
if(check_password($input, $row['pwd'])){ ... }  // 校验（防时序攻击）

// 登录 / 验证码发送限流
$ip = request()->ip();
if(!throttle_hit('login:'.$ip, 5, 60)){
	$this->error('尝试次数过多，请 1 分钟后再试', null, 429);
}
```



### 17.15 强制 HTTPS 与其他默认防线

- 全站 HTTPS：`config/app.php` 里 `'forceHttps' => true`（或入口 `define('FP_FORCE_HTTPS', true)`），HTTP 请求 301 跳转。
  - 重定向的 `Host` 会过白名单校验，`Request::url()` 同样校验 `HTTP_HOST` 并去掉 `REQUEST_URI` 里的控制字符，防 Host 头注入 / 缓存投毒。
  - `X-Forwarded-Proto: https` **仅在入口 `define('FP_TRUST_PROXY', true)` 时采信**（与 `Request::ip()` 一致），未开启时任意客户端伪造该头无法绕过强制 HTTPS。
- 跳转地址白名单：控制器 `redirect()/success()/error()`、`Response::redirect()`、`Access::deny()` 的跳转都走 `fast\tools\Url::safeRedirect()`——只放行站内相对路径与同源绝对地址，`//evil.com`、`/\evil.com`、`javascript:`、`data:`、外站地址一律降级为站点根。
- 内容安全头：框架不主动输出 `X-Content-Type-Options` / `X-Frame-Options` / `Referrer-Policy` / CSP，请在 Nginx / Apache 层统一添加，例如：

```nginx
add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "SAMEORIGIN" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
# 按业务需要收紧
add_header Content-Security-Policy "default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'" always;
```

- `Query` 的字段 / 排序 / 表名：函数表达式（`count(*)`、`sum(price)`、`field(id,1,2)`）走正例白名单，`UNION`、子查询、`sleep()`、`load_file()` 等会被拒绝；真正的原生表达式请用 `orderRaw()` / `joinRaw()` / `whereRaw()` 这类**显式原生**入口（注入责任由调用方承担）。
- `lang()` 的语言名来自 cookie，框架已做字母白名单校验（`[A-Za-z]{2,8}`），非法值回落 `zh`，不存在路径注入风险。
- Markdown 输出默认转义 HTML，并拦截 `javascript:` / `vbscript:` / `data:`（图片除外）/ `blob:` / `filesystem:` / `file:` 协议链接。
- 上线前删除 `selftest`、`acl`、`media`（upload/thumb）等演示 / 测试控制器——它们只在开发环境（`FP_DEBUG`）开放，生产环境 404。



***

## 18. 性能实践

### 18.1 别在循环里查库



```php
// 错：N+1
foreach($list as $row){
	$user = db('user')->where('id', $row['user_id'])->find();
}
// 对：预载
$list = model('article')->with(array('user'))->select();
// 或者：一次取出再内存关联
$users = db('user')->whereIn('id', array_column($list, 'user_id'))->column('nickname', 'id');
```

### 18.2 大数据量



* 导出 / 批处理：用 `cursor()` 或 `chunk()`，不要 `select()` 全量

* 批量插入：`insertAll()`，自动分 200 条一批

* 只取需要的列：`field('id, title')`

### 18.3 延迟写入

浏览量、最后活跃时间这类「允许最终一致」的写操作，用 `lazySave()` 合并成一次 UPDATE。

### 18.4 缓存策略



| 数据            | 建议                           |
| ------------- | ---------------------------- |
| 导航、分类树        | 文件缓存 1 小时                    |
| 首页列表          | 文件缓存 5 分钟                    |
| 详情页           | 缓存 10 分钟，更新时 `removeCache()` |
| 用户 session 相关 | 不缓存                          |

### 18.5 OPcache

生产环境务必开：



```ini
zend_extension=opcache
opcache.enable=1
opcache.memory_consumption=128
opcache.max_accelerated_files=10000
opcache.validate_timestamps=0   ; 上线后关掉，改代码要 reload
```

### 18.6 索引

框架帮你写出正确的 SQL，但索引得自己建。常见：



```sql
ALTER TABLE fp_article ADD INDEX idx_status_id (status, id);
ALTER TABLE fp_article ADD INDEX idx_cate_status (cate_id, status);
ALTER TABLE fp_comment ADD INDEX idx_article (article_id, id);
```



***

## 19. 部署上线

### 19.1 上线前检查清单



* [ ] `FP_ENV` 设为 `production`（调试与错误详情会一起关闭，异常只进日志）

* [ ] `config/db.php`（或应用 `app/config/db.php`）里的数据库账号改成最小权限账号（不要用 root）

* [ ] 表前缀、字符集（`utf8mb4`）与库一致

* [ ] `routeFallback` 设为 `false`（生产环境已自动关闭，见 5.4）

* [ ] 删除演示 / 测试控制器：`selftest`、`acl`、`media` 的 `upload`/`thumb`（只在 `FP_DEBUG` 下开放）

* [ ] 全站 HTTPS：`forceHttps => true`；部署在代理后面时入口 `define('FP_TRUST_PROXY', true)`

* [ ] 上传目录、`sessions` 目录可写，且禁止执行 PHP

* [ ] `fastphp/` 目录不能被直接访问（框架目录里有 `.htaccess` 兜底，Nginx 需自己加规则）

* [ ] 开了 OPcache

* [ ] 数据库已建索引

* [ ] 备份策略就位

### 19.2 Nginx 站点配置

站点根指向**项目根的 `public/`**（与 2.2 起的布局一致；Apache 用户直接用包内 `public/.htaccess`）：



```nginx
server {
    listen       80;
    server_name  example.com;
    root         /www/wwwroot/example.com/public;   # 站点根 = public/
    index        index.php index.html;
    # 干净 URL：先分流后台和接口，剩下的交给主入口（等价包内 public/nginx.htaccess）
    location / {
        if (!-e $request_filename){
            rewrite ^/admin/(.*)$ /admin/index.php?pathInfo=$1 last;
            rewrite ^/api/(.*)$   /api/index.php?pathInfo=$1 last;
            rewrite ^(.*)$        /index.php?pathInfo=$1 last;
        }
    }
    location ~ .php(.*)$ {
        fastcgi_pass   127.0.0.1:9000;
        fastcgi_index  index.php;
        fastcgi_split_path_info  ^((?U).+.php)(/?.+)$;
        fastcgi_param  SCRIPT_FILENAME  $document_root$fastcgi_script_name;
        fastcgi_param  PATH_INFO        $fastcgi_path_info;
        fastcgi_param  PATH_TRANSLATED  $document_root$fastcgi_path_info;
        include        fastcgi_params;
    }
    # 框架、配置、应用目录都在 public/ 之外，浏览器访问不到，无需 deny
    # 上传目录禁止执行脚本
    location ^~ /upload/ {
        location ~ .php$ { deny all; }
    }
}
```

### 19.3 Apache

站点根 `public/` 下的 `.htaccess`（框架包内已经带了 `public/.htaccess`，含 `/admin`、`/api` 分流与主应用兜底）：



```text
<IfModule mod_rewrite.c>
RewriteEngine on
# 后台：/admin/xxx -> admin/index.php
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^admin/(.*)$ admin/index.php?pathInfo=$1 [QSA,PT,L]
# 接口：/api/xxx -> api/index.php
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^api/(.*)$ api/index.php?pathInfo=$1 [QSA,PT,L]
# 主应用
RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^(.*)$ ./index.php?pathInfo=$1 [QSA,PT,L]
</IfModule>
```

需要 `AllowOverride All` 且开启 `mod_rewrite`。

> 说明：项目根目录**不需要** `.htaccess`。2.2 起入口统一放在 `public/`，项目根与框架目录（`fastphp/`、`config/`、`app/` 等）都在站点根之外，浏览器访问不到；`fastphp/.htaccess` 只是防误把站点根指向项目根时的兜底。仅当老布局（入口 `index.php` 在项目根）才需要根目录的伪静态。

### 19.4 phpStudy（Windows 本地 / 内网）



1. 把站点放到 `D:\phpstudy_pro\WWW\你的目录`

2. 面板「网站」→ 创建网站，根目录指过去，PHP 版本选 7.3 以上

3. 面板「网站」→「管理」→「伪静态」，填：



```nginx
if (!-e $request_filename){
    rewrite ^(.*)$ /index.php?pathInfo=$1 last;
}
```



1. 确认 `php.ini` 里 `extension=pdo_mysql` 已开启（phpStudy 有时给的是空 php.ini，这就是「明明装了 MySQL 却说 driver not found」的根因）

2. 访问 `http://localhost/你的目录/`

如果不想占用 80 端口做隔离，可以为测试站点单独起一套 Nginx 配置（独立端口 + 独立 vhost 目录），不影响已有站点。

### 19.5 用 CLI 跑自检



```bash
php -l fastphp/FastPHP.php          # 语法检查
php tests/sql_compile_test.php        # SQL 编译测试
php tests/unit_test.php               # 单元测试
```

### 19.6 多入口部署

`admin/` 和 `api/` 是独立目录，Nginx 里不需要额外配置 —— 它们通过 `/admin/index.php`、`/api/index.php` 访问，各自用自己的 `app/`。

想给后台绑独立域名：



```nginx
server {
    listen 80;
    server_name admin.example.com;
    root /www/wwwroot/example.com/admin;
    # 其余同上
}
```

### 19.7 HTTPS



```nginx
server {
    listen 443 ssl http2;
    server_name example.com;
    ssl_certificate     /path/fullchain.pem;
    ssl_certificate_key /path/privkey.pem;
    # location 部分同上
}
```

`Request::url()` 会读 `$_SERVER['HTTPS']` 自动判断协议，不用改代码。



***

## 20. 从 1.2.2 迁移

### 20.1 迁移步骤



1. **备份**整个站点，尤其是 `app/`

2. 用 2.0 的 `fastphp/` 整体替换旧的 `fastphp/`

3. 把旧的 `app/config.php` 拆进 `app/config/*.php`（框架也兼容单文件，不拆也能跑），并补上新增的 `routeFallback`、`allowCacheType`

4. 访问首页，看有没有报错

5. 逐个功能点回归：列表、详情、表单提交、上传、分页、后台登录

6. 把基类统一为 `extends Controller` / `extends Model`，类名去掉 `Controller`、`Model` 后缀

7. 把 `$_GET` / `$_POST` 逐步换成 `request()->param()`（可选）

### 20.2 必须知道的破坏性变更



| 变更                             | 影响                                                | 处理                                           |
| ------------------------------ | ------------------------------------------------- | -------------------------------------------- |
| `FP_POST_FILTER` 默认 `false`    | 提交数据里的引号不再被删                                      | 依赖旧行为的项目在入口 `define('FP_POST_FILTER', true)` |
| `limit($length, $offset)` 长度在前 | 1.x 是 `limit($offset, $length)`                   | 全项目搜 `limit(`，改参数顺序                          |
| `model()` 优先找 `app/model`     | 如果你在 `fastphp/models` 和 `app/model` 都有同名模型，行为会变 | 删掉重复的那个                                      |
| `page(2, 15)` 返回行数组            | 双参形态不再返回 `array(数据, 分页)`                          | 按新语义取值（返回行数组）         |
| 分组 `count()` 结果变准              | 原来算错的数字会变                                         | 如果代码依赖错误值做判断，需要复核                            |
| 找不到控制器返回 404（需手动开）             | 默认仍是回落首页                                          | 想开就设 `routeFallback = false`                 |

### 20.3 逐条替换对照



```php
class Index extends Controller {}
class Article extends Model {}
```



```php
// 1.x 直接读超全局
$id = $_GET['id'];
// 2.0
$id = request()->param('id');
```



```php
// 1.x 手写输出
header('Content-Type: application/json; charset=utf-8');
echo json_encode($data);
exit;
// 2.0
$this->json($data);
```



```php
// 1.x 六参 join 字符串
db('article')->where('a.id = 1')->join('left join fp_user u on u.id = a.user_id')->select();
// 2.0
db('article')->alias('a')->leftJoin('user u', 'a.user_id = u.id')->where('a.id', 1)->select();
```

### 20.4 迁移后建议做的三件事



1. 把查数据的代码从「字符串拼 SQL」改成「数组条件 + 绑定值」

2. 把重复的筛选逻辑收进模型的搜索器

3. 把列表页的 N+1 改成 `with()` 预载



***

## 21. 排错手册

### 21.1 白屏 / 500



1. 入口里写 `define('FP_ENV', 'development')`，开发模式会把错误显示出来

2. 看 `php -l` 是否有语法错误

3. 看 PHP 错误日志（`error_log` 指向的位置）

4. 看 `app/` 目录是否真的生成了

### 21.2 `could not find driver`

`pdo_mysql` 没开。phpStudy 下检查 `php.ini` 是否为空文件、`extension_dir` 是否指向 `ext`：



```ini
extension_dir = "ext"
extension=pdo_mysql
extension=mbstring
```

验证：



```php
php -r "print_r(PDO::getAvailableDrivers());"
# 应输出 Array ( [0] => mysql )
```

### 21.3 `SQLSTATE[HY000] [1045] Access denied`

账号密码错，或该账号没有这个库的权限。注意配置来自 `config/db.php`（全局）或 `app/config/db.php`（本应用），不是 `fastphp/config.php`：



```php
sc('db');   // 打印最终生效的数据库配置
```

### 21.4 `控制器不存在` / 一直是首页



* 文件名与类名大小写是否一致（Linux 敏感）

* 类名与文件名一致：`controller/index.php` → `class Index extends Controller`，不带 `Controller` 后缀

* 是否继承了 `Controller`

* URL 是否是 `?pathInfo=控制器/方法`，注意不是 `/控制器/方法`（除非配了伪静态）

### 21.5 模型里 `$this->m` 是 null

模型没设 `$tableName` 且没设 `$table`。要么在类里声明，要么用 `$this->db()` 取查询对象。

### 21.6 获取器不生效



* 方法名必须是 `get` + 驼峰 + `Attr`，例如字段 `create_time` → `getCreateTimeAttr`

* 读的时候走 `$model->字段` 或 `$model['字段']` 或 `toArray()`；直接读 `getData()['字段']` 不过获取器

### 21.7 虚拟属性读出来是 null

2.0 已支持 `getXxxAttr` 定义的、库里没有的字段。如果仍是 null，检查方法名拼写（大小写）和方法可见性（必须是 `public`）。

### 21.8 软删除 `restore()` 报 `Column 'delete_time' cannot be null`

表结构是 `NOT NULL DEFAULT 0`。改成：



```sql
ALTER TABLE fp_article MODIFY delete_time INT UNSIGNED NULL DEFAULT NULL;
```

### 21.9 分页总数不对



* `group by` 场景 2.0 已修

* 如果自己传了 `field()` 覆盖了 `count(*)`，请用 `paginate()` 而不是手动 count

* `distinct` 场景会自动包 `SELECT DISTINCT 1` 子查询

### 21.10 `Cannot access offset of type string on string`

`page(2, 15)->select()` 返回的是行数组，不是 `array(数据, 分页)`。按新语义取值：



```php
$rows = db('article')->page(2, 15)->select();
foreach($rows as $row){ /* $row['id'] */ }
```

### 21.11 `page_N` 分页链接 404

伪静态没配。Nginx 加 rewrite，Apache 确认 `AllowOverride All`。

### 21.12 联表报「数据库配置 a 不存在」

`db('article', 'a')` 的第二个参数是**连接名**。别名要用 `alias('a')`。

### 21.13 关联取不到数据



* `belongsTo`：本表外键 + 对方主键，别写反

* `hasMany`：对方表的外键 + 本表主键

* 关联方法必须返回 `Relation` 对象（`$this->belongsTo(...)` 的返回值），不要在里面 `->select()`

* 模型类名要能被自动加载：`app/model/user.php` 里写 `class User`，类名与文件名一致

### 21.14 缓存不更新



* `cache()` 的键名里拼了控制器 / 方法名（`$isSuper`），换个方法名就是另一个键

* 更新数据后要显式 `removeCache('键名')`

* 调试期 `define('FP_CLOSE_CACHE', true)`

### 21.15 `headers already sent`

在 `header()` 之前有输出（包括 BOM、空行、`echo`）。检查 PHP 文件开头是否有 BOM，`?>` 后是否有空行。

### 21.16 中文乱码



* 数据库、表、连接三处字符集统一 `utf8mb4`

* 页面 `header('Content-Type: text/html; charset=utf-8')`（框架已设置）

* 文件本身存为 UTF-8 无 BOM

### 21.17 `Class 'Index' not found`

`require_once` 到了文件，但类名不对。文件名 `article.php` 里必须是 `class Index extends Controller`。

### 21.18 上传失败



* `php.ini` 的 `upload_max_filesize`、`post_max_size` 太小

* Nginx `client_max_body_size` 太小（默认 1M）

* 上传目录没有写权限

### 21.19 页面底部 trace 面板挡内容

上线把 `FP_ENV` 设为 `production` 即可；或者控制器里 `public $trace = false;`。

### 21.20 升级后老页面报「必须继承自 controller」

某个控制器没有继承基类，或者继承了一个不存在的类名。检查 `class Index extends Controller` 是否写对。



***

## 22. 附录：助手函数与常量速查

### 22.1 助手函数



| 函数                                                     | 说明                                                       |
| ------------------------------------------------------ | -------------------------------------------------------- |
| `db($table, $conf = 'db')`                             | 取查询对象                                                    |
| `model($name)`                                         | 取模型实例：`model('article')` → `app/model/article.php` 里的 `class Article` |
| `request()`                                            | Request 单例                                               |
| `response($data, $code)`                               | 新建 Response                                              |
| `validate($rules, $messages)`                          | 新建 Validate                                              |
| `collect($items)`                                      | 包装成 Collection                                           |
| `e($str)`                                              | HTML 转义                                                  |
| `u($c, $m, $params, $page)`                            | 生成 URL                                                   |
| `config($key)`                                         | 读配置，支持点语法：`config('db.host')`                            |
| `c($key1, $key2)`                                      | 读配置，与 `sc()` 等价                                        |
| `sc($key1, $key2)`                                     | 读配置（出厂 + 全局 `config/` + 应用 `config/` 合并结果）                |
| `p($var)`                                              | 打印调试                                                     |
| `lang($key)`                                           | 语言包                                                      |
| `set_token()` / `get_token()`                            | CSRF token                                               |
| `set_session()` / `get_session()` / `remove_session()`    | session 读写                                               |
| `set_cookie()` / `get_cookie()` / `remove_cookie()` | cookie 读写                                                |
| `cost()`                                             | 当前耗时与内存                                                  |
| `post($name, $value = '')`                              | 取 POST 参数（已按 `FP_POST_FILTER` 过滤）                     |
| `trim_all($str)`                                        | 递归去空格                                                    |
| `data_to_option($data, $currentId)`                      | 生成 `<option>`                                            |
| `is_selected($a, $b)`                                   | 输出 `selected`                                            |
| `token($name)` / `token_field($name)`                   | 表单令牌值 / 隐藏域（存 session）                              |
| `access()` / `auth($rule)`                              | 权限对象单例 / 只读权限判断                                    |
| `hash_password($pwd)`                                   | 生成密码哈希（password_hash 封装，自动加盐）                      |
| `check_password($pwd, $hash)`                           | 校验密码（password_verify + 防时序攻击）                       |
| `throttle_hit($key, $limit, $window)`                   | 访问限流：窗口内未超限返回 true，超限返回 false                   |
| `throttle_attempts($key)` / `throttle_clear($key)`      | 限流计数查询 / 清除                                         |
| `captcha($config)` / `upload($config)` / `image($src, $font)` / `markdown($config)` | 验证码 / 上传 / 图片 / Markdown 实例 |
| `log_write($level, $msg, $ctx)` / `log_info()` / `log_warning()` / `log_error()` | 写日志 |

### 22.2 常量



| 常量                 | 默认            | 说明                            |
| ------------------ | ------------- | ----------------------------- |
| `FP_VERSION`       | `2.7.3`       | 框架版本                          |
| `FP_COMMON`        | `<根>/common` | 公共应用目录（控制器基类 / 模型 / 验证器 / 命令 / 配置 / 函数） |
| `FP_ENV`           | `production`  | `development` / `production`，决定调试与报错 |
| `FP_DEBUG`         | 由 `FP_ENV` 推导 | 调试模式（trace 面板），显式 define 可覆盖 |
| `FP_SHOWERROR`     | 由 `FP_ENV` 推导 | 是否显示错误详情，显式 define 可覆盖 |
| `FP_VIEW_TYPE`     | `file`        | `file` / `dir` 模板布局           |
| `FP_AUTO_DISPLAY`  | `true`        | 方法结束后是否自动渲染模板                 |
| `FP_API`           | 未定义（兼容判断）     | `true` 时 `success()` / `error()` / 鉴权拒绝输出 JSON；`false` 输出页面 |
| `FP_ROUTE`         | `false`       | 是否启用 `app/router.php`         |
| `FP_POST_FILTER`   | `false`       | 是否对 POST/GET 做删引号过滤           |
| `FP_CLOSE_CACHE`   | `false`       | 是否停用缓存                        |
| `FP_SESSION_START` | `false`       | 是否自动 `session_start()`        |
| `FP_SESSION_TYPE`  | `file`        | `file` / `memcache` / `redis` |
| `FP_SESSION_DIR`   | `storage/sessions` | 文件型 session 目录（相对项目根）        |
| `FP_TRUST_PROXY`   | `false`       | 是否部署在可信代理后面（true 才读 `X-Forwarded-For`） |
| `FP_FORCE_HTTPS`   | `false`       | 是否强制 HTTPS（等价于 config 的 `forceHttps`） |
| `FP_ROOT`          | 框架目录的上级      | 项目根，日志 / session / 全局配置的基准     |
| `FP_WEB_ROOT`      | 项目根的 `public/` | Web 根目录（站点根）                   |
| `FP_APP_NAME`      | `app`         | 当前应用名：`app` / `admin` / `api`   |
| `FP_PATH`          | `<根>/<应用名>/app` | 应用目录（按入口所在位置推导）               |
| `FP_CONTROLLER`    | `controller`  | 控制器目录名                        |
| `FP_VIEW`          | `views`       | 模板目录名                         |
| `FP_PAGE`          | 路由解析          | 当前页码                          |
| `FP_C`             | 路由解析          | 当前控制器名                        |
| `FP_M`             | 路由解析          | 当前方法名                         |
| `FP_URL`           | 路由解析          | 当前 URL 段                      |

### 22.3 工具类一览



| 类                                                                    | 作用                                                    |
| -------------------------------------------------------------------- | ----------------------------------------------------- |
| `\fast\tools\Connection`                                         | PDO 连接池、事务、savepoint、断线重连                        |
| `\fast\tools\Query`                                              | 查询构造器（含 `whereExists` / `whereNotExists`）          |
| `\fast\tools\Database`                                           | 静态入口（`Database::table()` / `Database::transaction()`） |
| `\fast\tools\Model`                                              | 模型基类（含 `whereHas` / `has`）                          |
| `\fast\tools\Relation`                                           | 关联基类                                                  |
| `\fast\tools\HasOne` / `HasMany` / `BelongsTo` / `BelongsToMany` | 四种关联                                                  |
| `\fast\tools\Collection`                                         | 数据集                                                   |
| `\fast\tools\Request`                                            | 请求（`ip()` 默认只信 `REMOTE_ADDR`）                      |
| `\fast\tools\Response`                                           | 响应                                                    |
| `\fast\tools\Validate`                                           | 验证器（`filemime` 以真实文件类型为准）                         |
| `\fast\tools\Throttle`                                           | 访问限流                                                  |
| `\fast\tools\page`                                               | 分页渲染                                                  |
| `\fast\tools\dataChecker`                                        | 1.x 表单检查器（保留）                                         |
| `\fast\tools\caches\*`                                           | file /redis/memcache 缓存                               |

### 22.4 代码风格建议

框架本身用 Tab 缩进、`array()` 语法（兼容 PHP 5 风格），你的业务代码可以用 `[]`，只要不混着来。命名上：



* 控制器 `class Index extends Controller`（`controller/index.php`）、模型 `class Article extends Model`（`model/article.php`）、验证器 `class User extends Validate`（`validate/user.php`）；类名与文件名一致，一律不加 `Controller` / `Model` / `Validate` 后缀

* 方法名小驼峰 `getList()`

* 数据库字段蛇形 `create_time`

* 表名单数 `article`，不要 `articles`

### 22.5 三份文档怎么配合看



| 文档         | 什么时候看                  |
| ---------- | ---------------------- |
| 《开发手册》（本文） | 上手、写业务、部署、排错           |
| 《API 文档》   | 查某个方法的确切签名和行为          |
| 《变更记录》     | 从 1.2.2 升级、确认某处行为为什么变了 |



***

**版本 2.7.3・保持轻量，不保持停滞。**
## 23. 更新日志

完整版见同目录 [CHANGELOG.md](./CHANGELOG.md)，线上地址 <https://fastphp.hawaskar.com/changelog>。格式参考 Keep a Changelog，版本号遵循语义化版本。

### 23.1 2.7.3（2026-12-30，Access 权限表建表脚本）

- 新增 `access.sql`：`usergroup`（`name` / `rights` / `allow_ip`）+ `user`（`username` / `password` / `nickname` / `group` / `status` 等）建表与初始数据，导入即用；预置 `guest` / `user` / `editor` / `admin` 四个组与管理员 `admin`（`admin123`）。
- 手册 16.8 补完整 SQL、默认管理员改密、登录写 session 示例；3.1 目录树补 `access.sql`。
- 详见 [CHANGELOG.md](./CHANGELOG.md) 2.7.3 一节。

### 23.2 2.7.2（2026-12-27，二轮审计整改）

- 安全：新增 `fast\tools\Url` 统一收紧跳转 / Host 校验（`Url::host()` / `trustedHosts()` / `safeRedirect()` / `current()`）；`Response::redirect()` 接入白名单；`safeRedirectUrl()` 拦 `/\evil.com`；`forceHttps` 的 `X-Forwarded-Proto` 仅 `FP_TRUST_PROXY` 时采信；`Request::url()` 校验 Host；`Query` 函数 / 排序 / 派生表改正例白名单（拦 `UNION` / 子查询 / `sleep()`）；路由参数拒绝 `.` / `..`；`RedisCacher` 反序列化 `allowed_classes=false`；`remove_cookie()` 补齐 SameSite / HttpOnly / Secure。
- 修复：`\fast\FastException` 不存在（4 处，改 `\FastException`）；`@` 抑制不再写日志（`error_reporting() & $type`）；`FP_SROOT` 改取 `SCRIPT_NAME` 防路径信息 XSS；500 页真正输出 `$title`；`traits\Cache` 对齐 `Model` 契约（`has()` 判命中、`null` 不缓存）；非 `FastException` 在 JSON 请求下返回 JSON；`Upload::absolute()` 认类 Unix 绝对路径；`get_session()` 自动启停会话；固定文件名日志不参与按天清理。
- 文档：19.3 改为站点根 `public/` 的 `.htaccess`；17.11 / 17.15 补 `session.prefix` 作用范围、内容安全头示例与 `FP_TRUST_PROXY` 等说明。
- 详见 [CHANGELOG.md](./CHANGELOG.md) 2.7.2 一节。

### 23.3 2.7.1（2026-12-27，全量安全与缺陷修复）

- 安全修复：缓存路径穿越（键哈希 + `realpath` 边界 + HMAC 签名）、开放重定向白名单（`safeRedirectUrl()` 拦 `javascript:` / `data:` / 控制字符 / 外部域名）、上传改用真实 `filesize()` 判大小、会话固定（`Access::login()` 先重开会话再 `session_regenerate_id()`）、Markdown `svg` data URI 拦截、zip 解压炸弹像素上限。
- 异常行为：`FastException` 可携带 HTTP 状态码，`showBug()` 按状态码输出并做 JSON 内容协商；「方法不存在」返回 404（与控制器不存在一致，此前为 500）。
- 功能修复：`BelongsToMany::loadCount` 中间表数组行取值（修复 TypeError）、`destroyRaw()` 软删除补 `whereIn` + `withTrashed`、关联 `withCount` 聚合下推、点语法嵌套预加载、模型静态 `update()` / `destroy()` 走模型路径。
- 变更：入口未定义 `FP_ENV` 时按 `production` 处理，开发期需显式注入 `development`；配置加载跳过 `*.local.php`。
- 详见 [CHANGELOG.md](./CHANGELOG.md) 2.7.1 一节。

### 23.4 2.7.0（2026-12-17，验证器图形验证码）

- 新增验证器规则 `captcha`：直接比对 `Captcha` 写进 session 的答案，`'captcha' => 'require|captcha'` 一行搞定，不用再手动 `check()`。
- 支持 `captcha:login_captcha` 指定 session 键（一页多个验证码）；大小写不敏感，按 `config/captcha.php` 的 `ttl` 判断过期。
- 校验通过即销毁，同一验证码不能重复提交；失败保留答案可重填；`captcha` 属于「空值也执行」的规则，留空直接报错。
- 详见 [CHANGELOG.md](./CHANGELOG.md) 2.7.0 一节。

### 23.5 2.6.0（2026-12-16，运行时配置）

- 新增 `config_set($key, $value, $remove = false)`：运行时覆盖配置，支持点语法、数组批量、撤销覆盖，返回写入前的有效值。
- 新增 `config_reset($key = null)`：清空运行时覆盖（不传参清全部）。
- `sc()` / `c()` / `config()` 读取时自动合并运行时覆盖层，优先级高于所有配置文件；未写过覆盖时零开销。
- 边界：已实例化的 `Upload` / `Captcha` 不回溯；CLI 常驻进程需 `config_reset()` 防残留。
- 详见 [CHANGELOG.md](./CHANGELOG.md) 2.6.0 一节。

### 23.6 2.5.0（2026-12-15，安全修复与新能力）

- 安全：`lang()` 语言包 cookie 白名单（修任意文件包含）；session cookie 的 HttpOnly / SameSite / Secure 全入口生效；`Request::ip()` 默认只信 `REMOTE_ADDR`（`FP_TRUST_PROXY` 显式开启）；`filemime` 以真实文件类型为准；Markdown 拦截 `blob:` / `filesystem:` / `file:`；演示控制器仅开发环境开放。
- 功能：软删除模型 `destroy()` 改软删除；`Session::flash()` 前缀一致；`layout()` 无参返回当前布局；错误分级与 500 状态修正；缓存驱动语义统一；`templates/config.php` 补齐配置段；PHP 8.4 兼容。
- 新增：数据库迁移 `php cli.php migrate`；`whereHas()` / `has()` 关联存在查询；断线重连；`hash_password()` / `check_password()`；`Throttle` 限流；`forceHttps`；路由 `method` 限制；composer PSR-4；`public/nginx.htaccess`。
- 详见 [CHANGELOG.md](./CHANGELOG.md) 2.5.0 一节。

### 23.7 2.0.0（2026-12-12）

基于 phpGrace 1.2.2 重写，保留纯原生 PHP、零依赖、无 Composer、单文件入口的宗旨。

**新增**

- 数据层：`Connection`（连接池/事务/savepoint）、`Query`（链式构造器、全参数绑定）、`Database`（门面）、`Model`（基类 + 批量写）。
- 关联：`HasOne`、`HasMany`、`BelongsTo`、`BelongsToMany`，支持 `with` 预载入与 `withCount`；`Collection` 数据集。
- 请求与校验：`Request`、`Response`、`Validate`（中文按字符计长、`scene` 场景）。
- 安全：`Access`（用户组权限、通配、IP 白/黑名单、CSRF token）。
- 视图：`View` 布局与模板继承（`layout`/`section`/`start`/`stop`/`part`），布局可在全局与分组配置开启。
- 基础设施：入口同级 `app` 目录、`routeFallback` 开关、三级回退自动加载、错误分级处理。

**变更**

- 命名对齐 ThinkPHP；类名去 `Controller`/`Model`/`Validate` 后缀；常量前缀 `PG_` → `FP_`。
- `c()` 与 `sc()` 统一读合并配置。
- `FP_POST_FILTER` 默认关闭；`FP_PATH` 默认入口同级 `app`；`model()` 优先 `app/model`。

**修复**

- 9 处 P0：异常类缺前导 `\`、PDO 属性名不一致、聚合空指针、分页常量当布尔、可选参数顺序、表格渲染 XSS、redis 前缀未声明、`model()` 命名空间硬编码等。
- P1：错误分级、JSON 头、trace 污染接口、PHP 8.2 动态属性、中文长度按字节算、缓存原子写、session 守卫。

**移除**

- 1.x 全部函数别名；旧框架缩写前缀命名统一为 `cost()` / `set_cookie()` / `get_cookie()` / `remove_cookie()`；类名后缀。

### 23.8 1.2.2

上一代 phpGrace 的最后一个版本，仅作迁移基线保留，不再维护。升级见第 20 章。
