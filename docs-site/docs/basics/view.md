---
title: 视图与模板
sidebar_position: 27
---

# 视图与模板

FastPHP 没有模板引擎：`.php` 文件就是模板，`include` + 输出缓冲渲染，`<?php ?>`、`if`、`foreach` 都是原生写法。布局、区块、片段是围绕 `include` 做的一层薄封装，学一次就够用。

先看一眼渲染顺序，后面所有内容都在这个流程里：

```text
浏览器请求 /about
      │
      ▼
控制器 About::index()  ── assign() 变量 ──┐
      │                                  │
      ▼                                  │
app/views/about/index.php   ← 页面正文（可声明区块、可声明布局）
      │  捕获成 $content                  │
      ▼                                  │
app/views/layouts/main.php  ← 中间层（可再声明上层布局）  ← 变量在这里也能用
      │  捕获成 $content                  │
      ▼                                  │
app/views/layouts/base.php  ← 最外层骨架
      │
      ▼
输出一整页 HTML
```

## 1. 三步跑通第一个页面

只要三个文件，访问一次就能看到结果。

**① 控制器**：`app/controller/about.php`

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
		// 不用写 display()：FP_AUTO_DISPLAY 开启时框架会自动渲染
	}
}
```

**② 模板**：`app/views/about/index.php`

```php
<?php if(!defined('FP_VERSION')){exit;}?>   <!-- 防止模板被直接访问 -->
<h1><?php echo e($this->title); ?></h1>
<ul>
<?php foreach($this->team as $member){ ?>
	<li><?php echo e($member['name']); ?> · <?php echo e($member['role']); ?></li>
<?php } ?>
</ul>
```

**③ 访问**

```text
http://你的域名/about          或     http://你的域名/?pathInfo=about
```

目录长这样：

```text
app/
├── controller/
│   └── about.php        类名 About，文件名小写
└── views/
    └── about/
        └── index.php    模板 = views/控制器名/方法名.php
```

记住这一条命名规则就够了：**模板路径 = `views/` + 控制器名 + `/` + 方法名**。URL 里的方法名一变，模板文件名也要跟着变。

## 2. 模板文件名怎么定

框架按 `FP_VIEW_TYPE` 决定路径形态，在入口文件里定义：

```php
// public/index.php
define('FP_VIEW_TYPE', 'dir');    // views/about/index.php   ← 推荐，目录即层级
define('FP_VIEW_TYPE', 'file');   // views/about_index.php   扁平文件
```

两种模式的对照：

| URL | 控制器 / 方法 | `dir` 模式（默认） | `file` 模式 |
| --- | --- | --- | --- |
| `/about` | `About::index` | `views/about/index.php` | `views/about_index.php` |
| `/article/detail` | `Article::detail` | `views/article/detail.php` | `views/article_detail.php` |
| `/admin/user/list`（后台入口） | `User::list` | `admin/app/views/user/list.php` | `admin/app/views/user_list.php` |

显式指定模板可以绕过约定，路径相对 `views/`：

```php
$this->display('common/header.php');   // views/common/header.php
$this->display('article/detail');      // views/article/detail.php（自动补 .php）
```

模板根目录默认是 `应用目录/views/`，个别控制器想换一个目录时：

```php
class Report extends Base {
	public $templateDir = null;   // 保持默认
}

// 或者在 __init 里改成绝对路径（极少用）
$this->templateDir = FP_PATH.'/tpl/';
```

## 3. 模板里怎么取值、怎么转义

`assign()` 的变量是控制器的属性，所以两种写法都能取到：

```php
<h1><?php echo e($this->title); ?></h1>
<h1><?php echo e($title); ?></h1>          <!-- 裸变量也可以 -->
```

推荐统一用 `$this->变量名`：裸变量是把控制器全部属性展开到模板作用域，`$view`、`$db`、`$layout` 这些框架属性也在里头，容易和业务变量撞名。

**所有用户输入输出前必须过 `e()`**（内部就是 `htmlspecialchars($v, ENT_QUOTES, 'UTF-8')`）：

```php
<!-- 对：用户提交的标题 -->
<h2><?php echo e($post['title']); ?></h2>

<!-- 错：直接输出，一个 <script> 就中招 -->
<h2><?php echo $post['title']; ?></h2>
```

完整一点的列表页：

```php
<?php if(!defined('FP_VERSION')){exit;}?>
<table>
	<thead><tr><th>标题</th><th>时间</th></tr></thead>
	<tbody>
	<?php if(empty($this->list)){ ?>
		<tr><td colspan="2">暂无数据</td></tr>
	<?php }else{ foreach($this->list as $row){ ?>
		<tr>
			<td><?php echo e($row['title']); ?></td>
			<td><?php echo e($row['created_at']); ?></td>
		</tr>
	<?php } } ?>
	</tbody>
</table>
```

## 4. 布局：一处配置，整站骨架

布局就是一个普通模板，放在 `应用目录/views/layouts/` 下，用 `$content` 接住页面正文。

### 4.1 先写一个布局

`app/views/layouts/main.php`

```php
<?php if(!defined('FP_VERSION')){exit;}?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php $this->section('title', 'FastPHP'); ?></title>
</head>
<body>
	<header><?php $this->part('nav'); ?></header>

	<main class="container">
		<?php echo $content; ?>
	</main>

	<footer>© FastPHP</footer>
	<?php $this->section('scripts'); ?>
</body>
</html>
```

这里出现了三个东西，后面各有小节：

- `$content`：页面正文（**别忘 `echo`**）；
- `section('title', 'FastPHP')`：输出 `title` 区块，没定义时用默认值；
- `part('nav')`：引入 `views/partials/nav.php` 片段。

### 4.2 四种方式开启布局

优先级从低到高，后一层覆盖前一层：

| 层级 | 写在哪 | 写法 |
| --- | --- | --- |
| ① 全局配置 | `config/view.php` | `return array('layout' => 'main');` |
| ② 应用配置 | 应用目录 `config/view.php`（如 `admin/app/config/view.php`） | `return array('layout' => 'admin');` |
| ③ 控制器属性 | 控制器类里 | `public $layout = 'article';` |
| ④ 模板声明 | 模板第一行 | `<?php $this->layout('blank'); ?>` |

**① 全局**：`config/view.php`（项目根的 `config/` 目录，文件名就是配置名）

```php
<?php
return array(
	'layout' => 'main',
	'jump'   => null,
);
```

**② 应用（分组）**：每个入口可以有自己的配置目录，键同名覆盖全局

```php
// admin/app/config/view.php
<?php
return array(
	'layout' => 'admin',
);
```

结果：主站套 `main`，后台套 `admin`，互不干扰。

:::warning 单文件 config.php 要多包一层
如果用的是老的**单文件** `app/config.php`（不是 `config/` 目录），配置名要自己写出来：

```php
return array(
	'view' => array('layout' => 'main'),
	'db'   => array('host' => '127.0.0.1'),
);
```

而 `config/view.php` 这种"一文件一配置"的写法，文件名已经是 `view`，所以直接返回 `layout`。**这两种写法混用是"布局配了但不生效"最常见的原因。**
:::

**③ 控制器**：只影响这个控制器

```php
class Article extends Base {

	public $layout = 'article';   // views/layouts/article.php
}
```

**④ 模板**：只影响这一次渲染

```php
<?php $this->layout('blank'); ?>
```

关掉布局：`public $layout = false;`（或 `''`）。属性保持 `null` 表示"跟随配置"，这是默认状态。

### 4.3 `$content` 还是 `section('content')`

两者在布局里输出的是同一个东西：上一层渲染结果。

```php
<?php echo $content; ?>              <!-- 推荐，直白 -->
<?php $this->section('content'); ?>  <!-- 等价：没有自定义 content 区块时输出 $content -->
```

区别只在一种情况：页面模板自己声明了 `content` 区块，此时 `section('content')` 输出区块内容，而 `$content` 仍是整块正文。

不要用 `$layout` 当正文变量——它是控制器属性，值是**布局名字符串**。

### 4.4 布局不生效怎么查

| 检查项 | 说明 |
| --- | --- |
| 文件在不在 | `views/layouts/main.php`，扩展名 `.php` |
| 名字对不对 | `'main'` 对应 `main.php`，带 `/` 时按普通视图找 |
| 配置格式 | 见上面的 warning，`config/view.php` 与 `app/config.php` 写法不同 |
| 控制器是否显式关掉 | `public $layout = false;` 会压过配置 |
| 视图是否走了"不套布局" | `fetch($tpl, false)` 不套布局 |

布局名写错时框架**静默跳过**（不报错，页面就"没骨架"），这是最容易蒙人的地方。

## 5. 区块：往骨架的任意位置塞内容

页面模板知道布局里有哪些坑位，就可以按名字往里放东西，不用改布局。

`app/views/about/index.php`

```php
<?php if(!defined('FP_VERSION')){exit;}?>
<?php $this->start('title'); ?>关于我们 - <?php echo e($this->siteName); ?><?php $this->stop(); ?>

<h1>关于我们</h1>
<p><?php echo e($this->intro); ?></p>

<?php $this->start('scripts'); ?>
<script src="/static/js/about.js"></script>
<?php $this->stop(); ?>
```

三个要点：

- `start('name')` 与 `stop()` 之间的所有输出（HTML、PHP、空白）都会被捕获，**不写到页面**，直到布局里 `section('name')` 才出现；
- 一定要配对，忘了 `stop()` 后面的内容就全部被吞进区块；
- 同名区块可以多次 `start/stop`，内容按顺序追加——收集零散脚本很方便。

`section('name', '默认值')`：区块没定义时输出默认值；`hasSection('name')` 判断有没有：

```php
<aside>
<?php if($this->hasSection('sidebar')){ ?>
	<?php $this->section('sidebar'); ?>
<?php }else{ ?>
	<p>暂无侧栏</p>
<?php } ?>
</aside>
```

区块是**按名字**跨层共享的：页面里定义的 `title`，在 `main` 和 `base` 里都能 `section('title')`——所以多层布局不需要一层层往上传递。

## 6. 片段：可复用的模板块

片段和布局的区别：片段是"插进来的一小段"，不接管整页。

`app/views/partials/nav.php`

```php
<?php if(!defined('FP_VERSION')){exit;}?>
<nav class="nav">
	<a href="/">首页</a>
	<a href="/about">关于</a>
	<a href="/blog">博客</a>
</nav>
```

在布局或页面里引入：

```php
<?php $this->part('partials/nav'); ?>
<?php $this->part('nav'); ?>          <!-- 等价：找不到时自动去 views/partials/ 再找一次 -->
```

片段里同样能访问控制器变量、能用 `section()`。带参数传数据：

```php
<?php $this->part('partials/avatar', array('src' => '/static/avatar/1.png', 'name' => $this->userName)); ?>
```

`app/views/partials/avatar.php`

```php
<img class="avatar" src="<?php echo e($src); ?>" alt="<?php echo e($name); ?>">
```

注意取法：`part()` 的第二个参数是**注入成裸变量**（`$src`、`$name`），不是 `$this->src`。控制器 `assign()` 过的变量仍然两种都能用。

片段文件找不到时 `part()` 返回 `false`，页面不会有任何报错——路径写错就静默少一块，调试时优先查这里。

## 7. 多层继承：detail → main → base

三层是最常见的形态：`base` 管 `<html>`，`main` 管导航和容器，页面只管自己那段。三个文件一次 `display()` 全部渲染完。

`app/views/layouts/base.php`

```php
<?php if(!defined('FP_VERSION')){exit;}?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
	<meta charset="utf-8">
	<title><?php $this->section('title', 'FastPHP'); ?></title>
	<link rel="stylesheet" href="/static/css/app.css">
</head>
<body>
	<?php echo $content; ?>
	<?php $this->section('scripts'); ?>
</body>
</html>
```

`app/views/layouts/main.php`（在 base 之上再套一层）

```php
<?php if(!defined('FP_VERSION')){exit;}?>
<?php $this->layout('base'); ?>
<header><?php $this->part('nav'); ?></header>
<div class="wrap">
	<?php echo $content; ?>
</div>
```

`app/views/article/detail.php`（正文只管自己）

```php
<?php if(!defined('FP_VERSION')){exit;}?>
<?php $this->start('title'); ?><?php echo e($this->article['title']); ?> - FastPHP<?php $this->stop(); ?>
<?php $this->start('scripts'); ?><script src="/static/js/detail.js"></script><?php $this->stop(); ?>

<h1><?php echo e($this->article['title']); ?></h1>
<div class="content"><?php echo $this->article['html']; ?></div>
```

控制器只需要声明默认布局：

```php
class Article extends Base {

	public $layout = 'main';     // main → base 自动链路，控制器不用管

	public function detail(){
		$this->assign('article', $this->loadArticle());
	}
}
```

渲染顺序：`detail` 先渲染 → 结果作为 `$content` 交给 `main` → `main` 的结果再交给 `base`。任一布局里写 `$this->layout('xxx')` 就会再多套一层。

规则与限制：

- **最多 10 层**，第 11 层起静默停止（防止布局互相引用死循环）；
- 每一层都能读控制器变量、都能 `section()` 已定义的区块、都能 `part()` 片段；
- 布局文件里不需要（也不该）再 `assign()`，数据在控制器里准备好。

## 8. 某一页换骨架 / 不套布局

**整站一套，个别页另一套**：控制器给默认，方法里临时换。

```php
class Article extends Base {

	public $layout = 'main';

	public function preview(){          // 打印预览：换成空白骨架
		$this->layout('blank');
		$this->assign('title', '打印预览');
	}
}
```

**完全不套布局，只要一段 HTML 字符串**（接口返回局部片段、AJAX 刷新一块区域）：

```php
public function itemHtml(){
	$html = $this->fetch('article/item', false);   // false = 不套布局，返回字符串
	$this->json(array('html' => $html));
}
```

`fetch($tpl, $withLayout)`：第二个参数默认 `true`，与 `display()` 行为一致，区别只是返回字符串而不直接输出。

## 9. 常用场景配方

**① 前台 + 后台不同骨架**（多入口）

```text
config/view.php                  layout => 'main'      主站
admin/app/config/view.php        layout => 'admin'     后台（新建这个文件即可）
```

**② 后台某个页面临时换成弹窗骨架**

```php
public function picker(){
	$this->layout('popup');           // views/layouts/popup.php
}
```

**③ 一个控制器里两种渲染**

```php
public function list(){
	$this->assign('list', $this->dataList(15));
	// 自动套 main
}

public function listJson(){
	$this->assign('list', $this->dataList(15));
	echo $this->fetch('user/list', false);   // 同一模板，只要表格部分
}
```

**④ 模板里的公共头部**（不套布局的小页面）

```php
$this->assign('title', '登录');
$this->display('auth/login');      // 显式指定，文件自己 include 需要的东西
```

## 10. 常见坑速查

| 现象 | 原因 | 解决 |
| --- | --- | --- |
| 白页 / 提示模板不存在 | 模板路径不匹配 | `dir` 模式是 `views/控制器/方法.php`；不确定时 `display('article/detail')` 显式指定 |
| 页面出来了，但没有页头页脚 | 布局没生效 | 查配置格式（`config/view.php` vs `app/config.php`）、布局名与文件名、控制器是否 `$layout = false` |
| 布局里正文是空的 | 忘了 `echo` | `<?php echo $content; ?>` |
| 区块位置是空白 | `start()` 没配 `stop()`，或名字写错 | 区块名区分大小写，逐个核对 |
| 同一请求第二次渲染，布局变了 | 模板里 `$this->layout('base')` 会改写控制器 `$layout` 属性 | 需要固定布局时在方法开头显式 `$this->layout('main')` |
| 模板里 `$layout` 是字符串 | 那是控制器属性（布局名） | 正文用 `$content`，区块用 `section()` |
| 模板变量取到框架对象 | 裸变量把控制器属性全展开了 | 统一写 `$this->变量名` |
| `part()` 之后少一块内容 | 片段路径写错，`part()` 返回 `false` | 路径相对 `views/`，或省略 `partials/` 前缀让它自动兜底 |
| 第 11 层布局没了 | 上限 10 层 | 把中间层合并，别真的套十层 |
| 同一请求第二次渲染，布局变了 | 模板里 `$this->layout('base')` 会改写控制器 `$layout` 属性 | 需要固定布局时在方法开头显式 `$this->layout('main')` |
| 想知道当前用的是哪个布局 | — | `$this->layout()` 不传参数返回当前布局名（`null` 表示不套布局） |

## 11. 提示 / 跳转页模板

`$this->success()` / `$this->error()` 在页面模式下渲染 `fastphp/templates/jump.php`（成功绿、失败红、3 秒倒计时 + 按钮），可以整体换掉：

```php
// config/view.php
return array(
	'jump' => 'app/views/error/jump.php',   // 相对站点根；也可以写绝对路径
);                                          // null 用内置模板
```

模板里能用的变量：`$status`（0 成功 / 1 失败）、`$msg`、`$url`、`$code`（HTTP 状态码）、`$data`。`$msg` 是原始值，输出前请自己 `e()`。

模板文件不存在时自动回落到内置极简页，不会白屏。

`templates/` 下其它页面模板（`500.php` 生产错误页、`error.php` PHP 错误页、`debug.php` 调试异常页、`trace.php` 调试面板）与 `jump.php` 共用 `templates/_base.php` 的设计令牌，风格一致并支持深色模式。

## 12. 为什么不引入模板引擎

- 零解析开销：`include` + 输出缓冲，结果能被 opcache 缓存；
- 零学习成本：`<?php ?>`、`foreach`、`if` 就是原生 PHP；
- 零依赖：不需要 Composer、不需要独立编译目录、不需要清缓存。

代价只有一个：模板里别写业务逻辑，查询和计算留在控制器。

## 13. 方法重名会不会冲突

不会。`layout / start / stop / section / block / hasSection / part` 都通过 `__call` 转发到视图对象，控制器里若自己定义了同名方法，PHP 优先用你的，框架不覆盖也不报错。

## 14. 速查表

| 写法 | 写在哪 | 作用 |
| --- | --- | --- |
| `define('FP_VIEW_TYPE', 'dir')` | 入口文件 | 目录式模板路径（默认） |
| `define('FP_VIEW_TYPE', 'file')` | 入口文件 | 扁平式模板路径 |
| `$this->display('article/detail')` | 控制器 | 指定模板并输出 |
| `$this->display()` | 控制器 | 按约定找 `views/控制器/方法.php` |
| `$this->fetch('article/detail', false)` | 控制器 | 取字符串，不套布局 |
| `$this->assign('name', $value)` | 控制器 | 模板变量 |
| `echo e($this->name)` | 模板 | 转义输出 |
| `return array('layout' => 'main')` | `config/view.php` | 全局默认布局 |
| `return array('layout' => 'admin')` | `admin/app/config/view.php` | 应用（分组）布局 |
| `return array('view' => array('layout' => 'main'))` | 单文件 `app/config.php` | 同样的作用，注意多包一层 |
| `public $layout = 'main';` | 控制器 | 声明默认布局 |
| `public $layout = false;` | 控制器 | 显式关闭布局 |
| `$this->layout('blank');` | 控制器 / 模板 | 切换布局；不传参数则返回当前布局名 |
| `$this->start('name');` | 模板 | 开始捕获区块 |
| `$this->stop();` | 模板 | 结束捕获 |
| `$this->section('name', '默认值');` | 布局 | 输出区块 |
| `$this->hasSection('name');` | 布局 | 判断区块是否已定义 |
| `$this->part('nav', $data);` | 任意模板 | 引入片段（数据注入成裸变量） |
| `<?php echo $content; ?>` | 布局 | 上一层渲染结果 |
