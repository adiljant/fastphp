---
title: 配置
sidebar_position: 20
---

配置按 ThinkPHP 的目录约定组织：**一个文件管一段**，改哪个段就开哪个文件。

- **全局配置** `config/`（项目根，`public/` 的上一级）—— 对所有应用有效；
- **公共配置** `common/config/` —— 对所有应用有效，优先级低于全局 `config/`（适合放多应用共用的公共段）；
- **应用配置** `<应用目录>/config/` —— 只对本应用有效，同名参数覆盖全局；
- **出厂默认** `fastphp/config.php` —— 框架自带兜底，升级时会被整目录覆盖，**不要改**。

```text
config/                      全局：所有应用
├── app.php                  routeFallback、allowCacheType（散键，平铺到顶层）
├── db.php                   数据库
├── cache.php                缓存
├── view.php                 视图布局
├── captcha.php              验证码
├── upload.php               文件上传
├── image.php                图片处理
├── markdown.php             Markdown 解析
└── access.php               权限

app/config/                  应用：只覆盖要改的键（admin、api 各自一份）
├── app.php
├── db.php
└── ...
```

## 分层怎么合并

```text
fastphp/config.php     出厂默认（别改）
        │
        │  array_replace_recursive
        ▼
common/config/         公共配置（多应用共享，可被全局 config/ 覆盖）
        │
        ▼
config/                全局配置（改这里 = 所有应用生效）
        │
        ▼
app/config/            应用配置（同名键覆盖全局）
        │
        ▼
config_set()           运行时覆盖（只在本请求内存里，见下节）
        │
        ▼
sc('db', 'host')       运行时读到的最终值
```

后一层只覆盖它写了的那几个键，没写的自动继承上一层。所以应用配置**不用抄整份**：

```php
<?php
// app/config/db.php —— 本站连测试库，其余沿用全局
return array(
	'port'   => 3307,
	'dbname' => 'fastphp_test',
	'pwd'    => '',
);
```

## 文件与配置项

文件名就是配置项名，文件内容 `return` 该段数组：

| 文件 | 配置项 | 内容 |
| --- | --- | --- |
| `app.php` | （平铺顶层） | `routeFallback`、`allowCacheType` 这类散键 |
| `db.php` | `db` | 数据库 |
| `cache.php` | `cache` | 缓存 |
| `view.php` | `view` | 布局 |
| `captcha.php` | `captcha` | 验证码默认值 |
| `upload.php` | `upload` | 上传默认值 |
| `image.php` | `image` | 图片处理默认值 |
| `markdown.php` | `markdown` | Markdown 解析默认值 |
| `access.php` | `access` | 权限 |

`app.php` 是唯一的例外：里面的键直接落到配置顶层，不套一层 `app`。这样 `sc('routeFallback')` 这种老写法不用改成 `sc('app', 'routeFallback')`。

新增一段也一样，加个 `site.php` 就得到 `sc('site', ...)`：

```php
<?php
// config/site.php
return array(
	'name'    => '我的站点',
	'icp'     => '新ICP备00000000号',
	'perPage' => 15,
);
```

```php
<?php
sc('site', 'name');       // 我的站点
config('site.perPage');   // 15
```

## 多入口各用一套

应用配置的位置跟着**入口**走：谁在跑，就读谁的 `config/`。

| 入口 | 应用目录 | 应用配置 |
| --- | --- | --- |
| `index.php` | `app/` | `app/config/` |
| `admin/index.php` | `admin/app/` | `admin/app/config/` |
| `api/index.php` | `api/app/` | `api/app/config/` |

```php
<?php
// api/app/config/db.php —— 接口连另一个库
return array('dbname' => 'mysite_api');

// api/app/config/view.php —— 接口入口不谈视图
return array('layout' => false);
```

全局 `config/` 三个入口共用；想让某个入口不同，就在它自己的 `config/` 里写同名键。

:::tip
分不清当前入口读的是哪份配置，打印一下：`p(FP_PATH)`。它指向的就是当前生效的应用目录。
:::

## 读取配置

```php
<?php
sc();                  // 整个配置数组
sc('db');              // db 整段
sc('db', 'host');      // 单项：127.0.0.1

c('db', 'port');       // c() 是 sc() 的别名，完全等价

config();                 // 同 sc()，ThinkPHP 风格的入口
config('db.host');        // 点语法取单项，等价 sc('db', 'host')
config('routeFallback');  // 顶层散键同样能取
```

`config()` 多一种点语法写法；`sc()` / `c()` 保持两参数老写法。三个读的是同一份合并结果。

文件层只加载一次（静态缓存），改完文件刷新页面就生效，不用重启 PHP。需要在不改文件的前提下临时改值，用下面这组运行时函数。

## 运行时覆盖配置

文件层之上还有一层「运行时覆盖」，只在当前请求的内存里，**不写任何文件**：

```php
<?php
config_set('view.jump', 'admin/app/views/jump.php');   // 点语法写入
config('view.jump');                                    // 立刻读到新值

config_set(array(                                      // 批量写入
    'site.name'   => '演示站',
    'markdown.hardwrap' => true,
));

config_set('view.jump', null, true);   // 第三个参数 true = 撤销覆盖，回落文件值
config_reset();                        // 清空全部运行时覆盖
config_reset('site.name');             // 只撤销一项
```

`config_set()` 返回写入前的有效值（批量写入返回「键 => 旧值」数组），需要回滚时直接用它：

```php
<?php
$old = config_set('view.jump', 'views/jump_mobile.php');
// ... 渲染 ...
config_set('view.jump', $old);   // 还原
```

优先级：**运行时覆盖 > 应用 `config/` > 全局 `config/` > `common/config/` > 出厂默认**。数组值按深度合并，只改你写的那几个键，不会整体替换整段。

典型用法：后台某个控制器换一套跳转提示页、多站点按域名切 `site.name`、测试与 CLI 里临时指向另一个库。

:::warning 两个边界
- **对已实例化的对象不生效**。`Upload`、`Captcha` 在构造时已经把配置合并进自己的属性，之后再 `config_set` 不会回溯；这类物件仍用构造参数 `new Upload(array('maxSize' => 5))`。
- **CLI 下会跨命令残留**。web 每个请求一个进程，覆盖自然重置；`cli.php` 在同一个进程里连续跑多条命令时，记得在命令末尾 `config_reset()`，测试用例之间也要重置。
:::

## 常用配置项

### 数据库 `config/db.php`

```php
<?php
return array(
	'databaseType' => 'mysql',      // 数据库类型
	'host'         => '127.0.0.1',
	'port'         => 3306,
	'user'         => 'root',
	'pwd'          => '',
	'dbname'       => 'test',
	'charset'      => 'utf8',
	'pre'          => '',           // 表前缀，如 fp_ 则 db('article') 实际查 fp_article
);
```

**本机凭据不要进仓库**：把真实账号密码写在同目录的 `db.local.php`（已在 `.gitignore`），框架加载时会自动合并覆盖：

```php
<?php
// config/db.local.php   —— 只写要覆盖的键
return array(
	'user'    => 'testframework_com',
	'pwd'     => 'testframework_com',
	'dbname'  => 'testframework_com',
	'charset' => 'utf8mb4',
);
```

这样仓库里的 `config/db.php` 永远保持模板值，发行包里也不会带你的数据库密码。

### 缓存 `config/cache.php`

```php
<?php
return array(
	'type'     => 'file',           // file / memcache / redis
	'host'     => '127.0.0.1',
	'password' => '',
	'port'     => '6379',
	'pre'      => 'fastphp_',       // 多站点共用一个 redis 时必须区分
);
```

可用类型由 `config/app.php` 的 `allowCacheType` 白名单约束。

### 视图 `config/view.php`

```php
<?php
return array(
	'layout' => null,   // null/''/false 不套布局；'main' 套 views/layouts/main.php
);
```

这一项让**整站**开布局。优先级（高 → 低）：

1. 模板里 `$this->layout('xxx')`
2. 控制器属性 `public $layout = 'xxx';`
3. 应用 `config/view.php` 的 `layout`
4. 全局 `config/view.php` 的 `layout`
5. 出厂默认

写 `null` 表示「跟随上层」，写 `false` 或 `''` 表示**强制不套布局**（接口页、弹窗片段）。

### 权限 `config/access.php`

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
	'db'        => null,    // 也可把组与权限放数据库表
	'loginUrl'  => null,
	'denyUrl'   => null,
	'token'     => false,   // CSRF
	'tokenKey'  => '_token',
	'tokenTtl'  => 7200,
	'tokenOnce' => true,
	'ipAllow'   => array(),
	'ipDeny'    => array(),
);
```

详见[权限控制 Access](../advanced/access.md)。

### 验证码 / 上传 / 图片 / Markdown

分别看 `config/captcha.php`、`config/upload.php`、`config/image.php`，Markdown 看 `config/markdown.php`。构造函数传的数组只覆盖本次调用：

```text
调用时传的参数  >  应用 config/  >  全局 config/  >  出厂默认  >  类内兜底
```

详见[图形验证码](./captcha.md)、[文件上传](./upload.md)、[图片处理](./image.md)。

### 其他 `config/app.php`

| 配置项 | 默认 | 作用 |
| --- | --- | --- |
| `routeFallback` | `true` | 控制器/方法不存在时是否静默回退到 `index`。生产环境建议 `false`，让它老实返回 404 |
| `allowCacheType` | `array('file','memcache','redis')` | 允许使用的缓存驱动 |

## 入口常量：控制「框架行为」的另一半

有些开关必须在框架加载**之前**就确定，这类不用配置文件，用常量，写在入口 `index.php` 里：

```php
<?php
// index.php
define('FP_ENV',          'development');  // 开发期；上线改 'production'，调试与报错一起关
define('FP_VIEW_TYPE',    'dir');   // 视图用目录形式 views/控制器/方法.php
define('FP_ROUTE',        FALSE);   // 是否启用 app/router.php 自定义路由
define('FP_AUTO_DISPLAY', TRUE);    // 方法结束后自动渲染模板；页面应用手动 display() 时可设 false
define('FP_API',          FALSE);   // 响应格式：true 接口（success/error 出 JSON），false 页面（出提示页）
define('FP_SESSION_START', FALSE);  // 是否全应用自动 session_start()

require './fastphp/FastPHP.php';
```

一个记忆法：**常量管「框架怎么跑」，配置管「你的数据怎么连」**。

| 想改什么 | 改哪里 |
| --- | --- |
| 数据库、缓存、权限、布局、上传 | `config/`（全局）或 `<应用目录>/config/`（单应用） |
| 调试开关、错误显示、视图目录形式、路由开关 | 入口 `index.php` 的 `define` |
| 框架出厂默认 | `fastphp/config.php`（升级会被覆盖，不要动） |

## 从 2.0 单文件迁移

早期版本用 `app/config.php` 一个文件装所有段。这套写法**仍然兼容**：框架先读单文件，再读 `app/config/` 目录，目录里的同名键优先。

新项目直接用目录。老项目迁移：

```text
app/config.php          →  app/config/db.php
                           app/config/cache.php
                           app/config/app.php      （routeFallback 这类散键）
                           app/config/access.php
```

拆完把 `app/config.php` 删掉即可，不用改任何读取代码。

## 几个常见坑

**改了配置没反应**：先确认改的是当前入口读的那一份。`admin/index.php` 跑的是 `admin/app/config/`，改根目录 `app/config/` 的没用。

**`app.php` 别套段名**：`config/app.php` 里 `return array('routeFallback' => false)` 才是顶层散键；写成 `return array('app' => array(...))` 会多出一层，读不到。

**首次访问自动生成**：全局 `config/` 不存在时，框架会从 `fastphp/templates/config/` 复制一份出来（`init_config()`），保证裸包也能跑。生成后就不再碰它，改过的值不会被覆盖。

**不要把密码写进 `fastphp/config.php`**：升级只覆盖 `fastphp/`，写在里面等于配置丢失。库密码放 `config/db.php` 或应用 `app/config/db.php`；后者建议进 `.gitignore`，本地库信息不进仓库。
