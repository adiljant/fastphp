---
title: 配置
sidebar_position: 20
---

FastPHP 只有两层配置，不用翻来翻去：

- **框架默认** `fastphp/config.php` —— 出厂值，升级时整目录覆盖，**不要改**；
- **应用配置** `app/config.php` —— 你的项目自己的值，只写需要覆盖的那些项。

框架启动时把两者**深合并**（`array_replace_recursive`），得到一份完整配置，其余代码统一从这份合并结果里读。

## 两个文件的分工

```text
fastphp/config.php        出厂默认（升级会覆盖，不改）
        │
        │  array_replace_recursive
        ▼
app/config.php            入口应用配置（你改这里）
        │
        ▼
   sc('db') 等       运行时读到的最终值
```

`app/config.php` **不需要**抄一份完整配置，只写要改的键即可：

```php
<?php
// app/config.php —— 只覆盖需要的项，其余自动继承框架默认
return array(
	'db'   => array(
		'host'   => '127.0.0.1',
		'port'   => '3307',
		'user'   => 'root',
		'pwd'    => '',
		'dbname' => 'mysite',
		'pre'    => 'fp_',
	),
	'view' => array(
		'layout' => 'main',   // 整站套 views/layouts/main.php
	),
);
```

## 多入口天然隔离

`app/config.php` 的位置跟着**入口文件**走：谁在跑，就用谁的 `app` 目录。

| 入口 | 应用目录 | 配置文件 |
| --- | --- | --- |
| `index.php` | `app/` | `app/config.php` |
| `admin/index.php` | `admin/app/` | `admin/app/config.php` |
| `api/index.php` | `api/app/` | `api/app/config.php` |

所以后台换一个库、接口关掉视图、主站开布局，互不影响：

```php
<?php
// api/app/config.php —— 接口入口不谈视图，连另一个库
return array(
	'db'   => array('dbname' => 'mysite_api'),
	'view' => array('layout' => false),
);
```

:::tip
分不清当前入口用的是哪个配置，打印一下：`p(FP_PATH)`。它指向的就是当前生效的应用目录。
:::

## 读取配置

```php
<?php
sc();                  // 整个配置数组
sc('db');              // db 整段
sc('db', 'host');      // 单项：127.0.0.1
sc('view', 'layout');  // 视图布局名
```

`c()` 是 `sc()` 的别名，两个写法等价：

```php
<?php
c('db', 'port');   // 与 sc('db', 'port') 完全一致
```

:::note
1.x 里 `c()` 只读 `app/config.php`，框架默认值读不到，缺项一律返回 `null`，很容易误判「配置没生效」。2.0 起两者统一读合并结果，**旧代码不用改**。
:::

配置读取有静态缓存，同一个请求里只加载一次文件；改完配置文件刷新页面即可生效，不需要重启 PHP。

## 常用配置项

### 数据库 `db`

```php
<?php
'db' => array(
	'databaseType' => 'mysql',      // 数据库类型
	'host'         => '127.0.0.1',
	'port'         => '3306',
	'user'         => 'root',
	'pwd'          => '',
	'dbname'       => 'test',
	'charset'      => 'utf8',
	'pre'          => '',           // 表前缀，如 fp_ 则 db('article') 实际查 fp_article
),
```

### 缓存 `cache`

```php
<?php
'cache' => array(
	'type'     => 'file',           // file / memcache / redis
	'host'     => '127.0.0.1',
	'password' => '',
	'port'     => '6379',
	'pre'      => 'fastphp_',       // 键名前缀，多站点共用一个 redis 时务必区分
),
```

可选类型由 `allowCacheType` 白名单约束，默认 `array('file', 'memcache', 'redis')`。

### 视图 `view`

```php
<?php
'view' => array(
	'layout' => null,   // null/''/false 不套布局；'main' 套 views/layouts/main.php
),
```

这一项让**整站**开布局，不用每个控制器写一遍。优先级（从高到低）：

1. 模板里 `$this->layout('xxx')`
2. 控制器属性 `public $layout = 'xxx';`
3. 本入口 `app/config.php` 的 `view.layout`
4. 框架默认 `fastphp/config.php` 的 `view.layout`

写 `null` 表示「跟随配置」，写 `false` 或 `''` 表示**强制不套布局**（适合接口页、弹窗片段）。

### 权限 `access`

```php
<?php
'access' => array(
	'session'   => 'user',    // 登录信息在 session 里的键名
	'uid'       => 'uid',
	'group'     => 'group',
	'guest'     => 'guest',   // 未登录时视为的组
	'super'     => 'admin',   // 超级组，拥有全部权限
	'groups'    => array(
		'guest'  => array(),
		'user'   => array('post.add', 'post.edit.own'),
		'editor' => array('post.*'),
		'admin'  => array('*'),
	),
	'db'        => null,      // 也可把组与权限放数据库表：字段 name / rights / allow_ip
	'loginUrl'  => null,      // 未登录跳转
	'denyUrl'   => null,      // 无权限跳转
	'token'     => false,     // CSRF 开关
	'tokenKey'  => '_token',
	'tokenTtl'  => 7200,
	'tokenOnce' => true,
	'ipAllow'   => array(),
	'ipDeny'    => array(),
),
```

详见[权限控制 Access](../advanced/access.md)。

### 验证码 `captcha`

`FastPHP\tools\Captcha` 的默认值。构造时传数组只覆盖对应键，其余沿用这里：

```php
<?php
'captcha' => array(
	'length'   => 4,             // 字符个数
	'width'    => 110,
	'height'   => 36,
	'charset'  => 'abcdefghkmnprstuvwxyzABCDEFGHKMNPRSTUVWXYZ23456789',
	'fontsize' => 16,
	'font'     => null,          // null 用 fastphp/tools/fonts/auxin.otf
	'line'     => 6,             // 干扰线
	'dot'      => 80,            // 干扰点
	'angle'    => 30,            // 单字最大倾斜
	'session'  => 'fp_captcha',  // session 键名
	'ttl'      => 300,           // 有效期（秒）
),
```

```php
// 全局改成 4 位、尺寸 100x36，就不用每次写参数
app/config.php: 'captcha' => array('length' => 4, 'width' => 100, 'height' => 36)

// 临时换一次（只覆盖传入的键）
captcha(array('width' => 160, 'session' => 'login_captcha'))->img();
```

### 上传 `upload`

```php
<?php
'upload' => array(
	'maxSize'   => 2097152,        // 2M，0 不限
	'exts'      => array('jpg', 'jpeg', 'png', 'gif', 'webp'),
	'savePath'  => 'public/upload',// 相对站点根，也可写绝对路径
	'urlPath'   => '/public/upload',
	'autoSub'   => true,           // 年/月/日 分目录
	'autoName'  => true,           // 随机文件名
	'replace'   => true,           // 同名覆盖
	'checkMime' => true,           // 校验真实 MIME
),
```

```php
// 全站统一放到 uploads 下
app/config.php: 'upload' => array('savePath' => 'uploads', 'urlPath' => '/uploads')

// 单次放宽到 5M、只收图片
upload(array('maxSize' => 5 * 1024 * 1024, 'exts' => array('jpg', 'png')))->one('file');
```

### 图片 `image`

```php
<?php
'image' => array(
	'quality' => 90,      // 压缩质量：jpg/webp 0-100，png 换算成压缩级别
	'font'    => null,    // 水印字体，null 用框架自带
),
```

```php
// 全站缩略图统一 85
app/config.php: 'image' => array('quality' => 85)

// 这一张要无损
image('a.jpg')->thumb(600)->save('a2.jpg', 100);
```

三个类的默认值都在 `fastphp/config.php`，实际读取顺序是：

```text
调用时传的参数  >  本入口 app/config.php  >  fastphp/config.php  >  类内兜底
```

详见[图形验证码](../basics/captcha.md)、[文件上传](../basics/upload.md)、[图片处理](../basics/image.md)。

### 其他

| 配置项 | 默认 | 作用 |
| --- | --- | --- |
| `routeFallback` | `true` | 控制器/方法不存在时是否静默回退到 `index`。生产环境建议 `false`，让它老实返回 404 |
| `allowCacheType` | `array('file','memcache','redis')` | 允许使用的缓存驱动 |

## 入口常量：控制「框架行为」的另一半

有些开关必须在框架加载**之前**就确定（比如要不要显示错误、要不要自动渲染视图），这类不用配置文件，用常量，写在入口 `index.php` 里：

```php
<?php
// index.php
define('FP_DEBUG',        TRUE);    // 调试模式：trace 面板 + 详细错误
define('FP_SHOWERROR',    TRUE);    // 显示错误详情（生产环境务必 false）
define('FP_VIEW_TYPE',    'dir');   // 视图用目录形式 views/控制器/方法.php
define('FP_ROUTE',        FALSE);   // 是否启用 app/router.php 自定义路由
define('FP_AUTO_DISPLAY', TRUE);    // 方法结束后自动渲染模板，接口项目设 false
define('FP_SESSION_START', FALSE);  // 是否全应用自动 session_start()

require './fastphp/FastPHP.php';
```

一个记忆法：**常量管「框架怎么跑」，配置管「你的数据怎么连」**。

| 想改什么 | 改哪里 |
| --- | --- |
| 数据库、缓存、权限、布局 | `app/config.php` |
| 调试开关、错误显示、视图目录形式、路由开关 | 入口 `index.php` 的 `define` |
| 框架出厂默认 | `fastphp/config.php`（升级会被覆盖，尽量别动） |

## 自定义配置

配置数组没有任何键名限制，加自己的段即可：

```php
<?php
// app/config.php
return array(
	'site' => array(
		'name'    => '我的站点',
		'icp'     => '新ICP备00000000号',
		'perPage' => 15,
	),
);
```

```php
<?php
// 控制器里
$name = sc('site', 'name');        // 我的站点
$size = sc('site', 'perPage');     // 15
```

## 几个常见坑

**改了配置没反应**：先确认改的是当前入口的 `app/config.php`。`admin/index.php` 跑的是 `admin/app/config.php`，改根目录的没用。

**首次访问自动生成配置**：`fastphp/config.php` 若不存在，框架会用 `fastphp/templates/config.php` 写一份出来（`init_config()`），保证裸包也能跑起来。

**不要把密码写进 `fastphp/config.php`**：升级只覆盖 `fastphp/`，但配置文件被覆盖等于配置丢失。所有项目相关的值都放 `app/config.php`，这个文件本来就该在版本库里单独管理（本框架示例站点已把它加入 `.gitignore`）。