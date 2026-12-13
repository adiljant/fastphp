# Markdown 解析

`FastPHP\tools\Markdown` 是一个纯原生 PHP 的 Markdown 转 HTML 类：只用到 `preg_*`、`mb_*`、`htmlspecialchars`，不引入 Composer 包，也不依赖任何 PHP 扩展。博客正文、文档页、评论、公告都能直接用。

## 一行接入

```php
<?php
// 控制器里
$this->assign('content', markdown()->html($post['content']));
```

```php
<?php // 视图里 ?>
<div class="md-body">
	<?php echo $this->content; ?>
</div>
```

`html()` 只是 `parse()` 外套一层 `<div class="md-body">`。想要自己控制容器就分开写：

```php
$md   = markdown();
$html = $md->parse($post['content']);
```

## 支持的语法

| 语法 | 写法 | 说明 |
| --- | --- | --- |
| 标题 | `#` ～ `######`，或 `===` / `---` 下划线式 | 自动生成锚点 id |
| 段落 | 空行分段 | `breaks` 开启时单换行也换行 |
| 强调 | `**粗**`、`*斜*`、`_斜_`、`~~删除~~` | 可组合，`user_name` 不会被误判 |
| 行内代码 | `` `code` `` | 内部不再解析其他语法 |
| 代码块 | 三个反引号或三个波浪线，可带语言 | 输出 `language-xxx` |
| 缩进代码 | 行首 4 空格或 Tab | 无语言名 |
| 引用 | `>`，可嵌套 | 支持内部放列表、代码 |
| 无序列表 | `-`、`+`、`*` | 支持嵌套与紧凑排版 |
| 有序列表 | `1.`、`1)` | 起始数字保留为 `start` |
| 任务列表 | `- [x]` / `- [ ]` | 输出只读 checkbox |
| 表格 | 竖线分隔，第二行 `:---` | 支持左 / 中 / 右对齐 |
| 链接 | `[文字](url "标题")` | 支持 `<url>` 与相对地址 |
| 图片 | `![alt](url "标题")` | `alt` 必填、`title` 可选 |
| 自动链接 | `<https://a.com>`、裸 URL | `autoLink` 可关 |
| 分割线 | `---`、`***`、`___` | |
| 转义 | `\*`、`\_`、`\[` 等 | 输出原字符 |
| HTML | 默认全部转义 | 需 `allowHtml` 才原样输出 |

## 目录

`toc()` 读的是**上一次 `parse()` 收集到的标题**，所以顺序不能反：

```php
$md   = markdown();
$html = $md->parse($post['content']);   // 先解析
$toc  = $md->toc();                     // 再取目录
```

也可以直接把原文交给它，内部会解析一次：

```php
echo markdown()->toc($post['content']);
```

输出是嵌套的 `<ul class="md-toc">`，层级跟着标题级别走。默认 `headingId = 'slug'`：中文标题保留中文、空格变横线、重复标题自动加 `-2`。

```html
<ul class="md-toc">
	<li><a href="#第一篇-安装">第一篇：安装</a>
		<ul><li><a href="#二级标题">二级标题</a></li></ul>
	</li>
</ul>
```

三种 id 策略：

| `headingId` | 效果 |
| --- | --- |
| `slug`（默认） | `#第一篇-安装`，按标题文字生成 |
| `number` | `#h-1`、`#h-2`，按出现顺序 |
| `none` | 不输出 `id`，`toc()` 同时返回空串 |

`headingPrefix` 可以再加前缀，比如 `md-`，避免和页面里其它锚点撞车。

## 摘要

列表页不需要渲染全文，直接取纯文本截断：

```php
$this->assign('summary', markdown()->excerpt($post['content'], 120));
```

`excerpt()` 会去掉代码块、图片、链接地址和强调符号，按 UTF-8 字符截断（中文按 1 个字算），超出才加省略号。要全文纯文本用 `plain()`。

## 配置

默认值在 `config/markdown.php`，应用可在 `app/config/markdown.php` 覆盖同名键；构造时传数组只影响这一次调用：

```php
<?php
// config/markdown.php
return array(
	'allowHtml'     => false,
	'breaks'        => true,
	'headingId'     => 'slug',
	'headingPrefix' => '',
	'toc'           => true,
	'autoLink'      => true,
	'highlight'     => false,
	'xhtml'         => false,
);
```

| 配置项 | 默认 | 作用 |
| --- | --- | --- |
| `allowHtml` | `false` | 正文 HTML 是否原样输出 |
| `breaks` | `true` | 单个换行是否转 `<br>`；按标准 Markdown 就改 `false` |
| `headingId` | `slug` | 标题 id 策略 |
| `headingPrefix` | `''` | 标题 id 前缀 |
| `toc` | `true` | 是否收集标题，关掉后 `toc()` 恒为空 |
| `autoLink` | `true` | 裸 URL 与 `<url>` 是否自动成链接 |
| `highlight` | `false` | 代码块是否轻量着色 |
| `xhtml` | `false` | 自闭合标签输出 `<br>` 还是 `<br />` |

## 代码高亮

`highlight => true` 时，代码块会带一层轻量着色：

- PHP 走 `token_get_all()`，注释、字符串、数字、变量、关键字分类准确；
- JS / TS / SQL / Python 走关键字表，只区分注释、字符串、关键字、数字。

不引入 highlight.js，也不需要前端脚本。要配色就输出默认主题：

```php
<style><?php echo \FastPHP\tools\Markdown::css(); ?></style>
```

`css()` 只返回 CSS 文本，不含 `<style>` 标签，可以塞进任意页面或单独存成静态文件。

## 安全

默认配置下，正文里的 HTML 全部转义，用户投稿写 `<script>` 只会显示成文字；链接会过滤 `javascript:`、`vbscript:`、`data:`（图片允许 `data:image/...;base64`），用数字实体伪装的协议也会被拦。

`allowHtml => true` 会关闭这层保护，只在「内容是作者自己写的」场景开启，比如站内文档、自己录入的文章。开放用户投稿时保持 `false`。

## 完整博客示例

仓库里带一个可运行的例子（发行包只保留最小骨架，示例在 Git 仓库中）：

```text
app/controllers/blog.php          读取 app/data/posts/*.md
app/views/blog/index.php          列表：标题 + excerpt() 摘要
app/views/blog/show.php           详情：parse() + toc()
app/data/posts/*.md               文章文件，第一行 # 即标题
```

访问 `?pathInfo=blog` 看列表，`?pathInfo=blog/show/welcome` 看详情。

控制器只做三件事：读文件、解析、赋值。

```php
public function show(){
	$name = isset($this->gets[0]) ? $this->gets[0] : '';
	if(!preg_match('/^[A-Za-z0-9_-]+$/', $name)){$this->error('文章地址不合法', '?pathInfo=blog', 404);}
	$file = FP_PATH.'/data/posts/'.$name.'.md';
	if(!is_file($file)){$this->error('文章不存在', '?pathInfo=blog', 404);}
	$src = (string)file_get_contents($file);
	$md  = markdown();
	$html = $md->parse($src);
	$toc  = $md->toc();
	$this->assign(array('content' => $html, 'toc' => $toc));
}
```

换成数据库时，只把「读文件」换成「查一条记录」，解析部分不用动。

## 常见坑

1. **先 parse 再 toc**：`toc()` 依赖解析时收集的标题，顺序反了只会得到空串。
2. **标题 id 是中文**：默认保留中文便于阅读，URL 里会出现百分号编码；要纯 ASCII 就改用 `headingId => 'number'`。
3. **表格第二行必须是分隔行**：`| --- |` 这一行不能省，否则整段按普通段落输出。
4. **`breaks` 与标准 Markdown 有差异**：默认一个换行就换行，复制自标准 Markdown 的长文可能看起来更松散，改 `false` 即可。
5. **`allowHtml` 不是「更高级的模式」**：它等于把信任交给正文，只在受控内容上开。
