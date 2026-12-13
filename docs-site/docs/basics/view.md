---
title: 视图与模板
sidebar_position: 27
---

## 两种布局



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

## 模板里怎么取值

所有 `assign()` 的变量都是控制器的属性，模板中通过 `$this->` 访问：



```php
<title><?php echo e($this->pageInfo[0]); ?></title>
<?php if(!empty($this->list)){ foreach($this->list as $row){ ?>
	<div class="item"><?php echo e($row['title']); ?></div>
<?php } } ?>
```

## 转义

** 所有用户输入输出到 HTML 前都要过 **`e()`：



```php
<?php echo e($row['title']); ?>
```

2.0 默认关掉了 1.x 的 `FP_POST_FILTER`（提交时删引号），改成「输出时转义」—— 这是更正确的做法。若老项目依赖旧行为，在入口里：



```php
define('FP_POST_FILTER', true);
```

## 布局：一处配置，整站生效

布局文件放在 `views/layouts/` 下。开启有四种层级，优先级从低到高：**全局配置 → 分组配置 → 控制器属性 → 模板声明**。

**① 全局配置**：`config/view.php`（所有应用共用）

```php
'view' => array(
	'layout' => 'main',          // 对应 views/layouts/main.php
),
```

设好之后所有入口、所有控制器默认都套 `main`，控制器里一行都不用写。

**② 分组配置**：各入口自己的 `app/config/view.php`

app / admin / api 是多入口，每个入口有独立的 `app` 目录，它的 `config.php` 会覆盖全局配置：

```php
// admin/app/config/view.php
return array(
	'view' => array(
		'layout' => 'admin',     // 后台换一套骨架
	),
);
```

结果就是：主站套 `main`，后台套 `admin`，互不干扰。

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

## 区块：往布局的任意位置塞东西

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

## 片段：可复用的模板块

```php
<?php $this->part('partials/nav'); ?>
<?php $this->part('widget/user', array('uid' => $this->uid)); ?>
```

片段里同样能访问控制器变量（`$this->xxx`），也能用 `start/section`。
名字可以不写 `partials/` 前缀，框架找不到时会自动去 `views/partials/` 下再找一次：

```php
<?php $this->part('nav'); ?>
```

## 换布局：整站一套，个别页面另一套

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

`$this->layout()` 不传参数时返回当前布局名。

模板里也能声明，写在文件第一行即可覆盖控制器的设置：

```php
<?php $this->layout('main'); ?>
```

## 不套布局：取一段 HTML 字符串

接口里要返回一小段 HTML，不希望带整站骨架：

```php
$html = $this->fetch('article/item', false);   // 第二个参数 false = 不套布局
$this->json(array('html' => $html));
```

`fetch()` 第二个参数默认 `true`，行为与 `display()` 一致，区别只是返回字符串不直接输出。

## 布局里能用哪些变量

- 控制器 `assign()` 过的变量，都能用 `$this->变量名` 取；
- 同时会被展开成裸变量，`$title`、`$intro` 也能直接用；
- `$content` 是保留名，指向下一层的渲染结果，不要拿它存业务数据。

## 为什么不引入模板引擎

- 零解析开销：`include` + 输出缓冲，编译结果还能被 opcache 缓存；
- 零学习成本：`<?php ?>`、`foreach`、`if` 都是原生 PHP；
- 零依赖：不需要 Composer、不需要独立的编译目录、不需要清缓存。

代价只有一个：模板里别写业务逻辑，查询和计算留在控制器。

## 和业务方法重名会不会冲突

不会。`layout / start / stop / section / part / hasSection` 都是通过 `__call` 转发的，控制器里如果自己定义了同名方法，PHP 会优先用你自己的那个，框架既不覆盖也不报错。

## 提示 / 跳转页模板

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

`templates/` 下其它页面模板（`500.php` 生产错误页、`error.php` PHP 错误页、`debug.php` 调试异常页、`trace.php` 调试面板）与 `jump.php` 共用 `templates/_base.php` 的设计令牌：浅灰底、白卡片、14px 圆角、细边线、同一套字体栈，并且都支持深色模式。

## 视图相关写法速查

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

