<?php
/**
 * Markdown 解析测试
 * 运行：php tests\markdown_test.php
 */
define('FP_DS', DIRECTORY_SEPARATOR);
$base = dirname(__DIR__).FP_DS.'fastphp';
define('FP_IN', $base.FP_DS);
define('FP_ROOT', dirname(__DIR__));
define('FP_PATH', dirname(__DIR__).FP_DS.'app');
define('FP_SHOWERROR', false);
define('FP_DEBUG', false);
require $base.FP_DS.'functions.php';
require $base.FP_DS.'tools'.FP_DS.'Markdown.php';

$pass = 0; $fail = 0;
function ok($title, $cond, $extra = ''){
	global $pass, $fail;
	if($cond){$pass++; echo "[ OK ] {$title}\n";}
	else{$fail++; echo "[FAIL] {$title}".($extra !== '' ? "  -> {$extra}" : '')."\n";}
}

function md($config = array()){
	return new \fast\tools\Markdown($config);
}

/* ---------------- 1. 标题 ---------------- */
$m = md();
ok('ATX h1 与 slug id', $m->parse('# 第一篇：安装') === '<h1 id="第一篇-安装">第一篇：安装</h1>', $m->parse('# 第一篇：安装'));
ok('ATX h6', strpos($m->parse('###### 六级'), '<h6 id="六级">') === 0);
ok('标题结尾多余的 # 被去掉', $m->parse('## 标题 ##') === '<h2 id="标题">标题</h2>', $m->parse('## 标题 ##'));
ok('setext h1', $m->parse("标题一\n===") === '<h1 id="标题一">标题一</h1>');
ok('setext h2', $m->parse("标题二\n---") === '<h2 id="标题二">标题二</h2>');
ok('# 后没有空格不算标题', strpos($m->parse('#hashtag'), '<h1') === false);

/* ---------------- 2. 段落与换行 ---------------- */
ok('普通段落', $m->parse('一段文字') === '<p>一段文字</p>');
ok('breaks 开启单换行变 <br>', strpos($m->parse("第一行\n第二行"), '<br>') !== false);
ok('breaks 关闭保留换行', strpos(md(array('breaks' => false))->parse("第一行\n第二行"), '<br>') === false);
ok('行尾两空格在 breaks 关闭时仍换行', preg_match('~<br\s*/?>~', md(array('breaks' => false))->parse("第一行  \n第二行")) === 1);
ok('空行分成两段', substr_count($m->parse("甲\n\n乙"), '<p>') === 2);

/* ---------------- 3. 强调 ---------------- */
ok('粗体', $m->parse('**粗**') === '<p><strong>粗</strong></p>');
ok('斜体', $m->parse('*斜*') === '<p><em>斜</em></p>');
ok('下划线斜体', $m->parse('_斜_') === '<p><em>斜</em></p>');
ok('删除线', $m->parse('~~删~~') === '<p><del>删</del></p>');
ok('粗中带斜', $m->parse('**粗 *斜* 粗**') === '<p><strong>粗 <em>斜</em> 粗</strong></p>');
ok('snake_case 不被当斜体', strpos($m->parse('user_name 字段'), '<em>') === false);
ok('行内代码', $m->parse('`code`') === '<p><code>code</code></p>');
ok('行内代码里的星号不解析', $m->parse('`**不该加粗**`') === '<p><code>**不该加粗**</code></p>');
ok('转义反斜杠', $m->parse('\*不是斜体\*') === '<p>*不是斜体*</p>', $m->parse('\*不是斜体\*'));

/* ---------------- 4. 代码块 ---------------- */
$code = $m->parse("```php\necho 1;\n```");
ok('围栏代码带语言 class', strpos($code, '<code class="language-php">') !== false);
ok('代码块输出 pre', strpos($code, '<pre><code') === 0);
ok('代码块里的 HTML 被转义', strpos($m->parse("```\n<b>x</b>\n```"), '&lt;b&gt;') !== false);
ok('~~~ 围栏可用', preg_match('~^<pre><code>plain\n?</code></pre>$~', $m->parse("~~~\nplain\n~~~")) === 1);
ok('缩进代码块', strpos($m->parse("    line1\n    line2"), '<pre><code>line1') !== false);
$hl = md(array('highlight' => true))->parse("```php\n<?php echo 1;\n```");
ok('php 高亮有关键字 span', strpos($hl, 'tok-kw') !== false);
ok('高亮默认关闭', strpos($m->parse("```php\necho 1;\n```"), 'tok-kw') === false);

/* ---------------- 5. 引用与列表 ---------------- */
ok('引用', strpos($m->parse('> 引用'), '<blockquote>') !== false);
$nested = $m->parse("> 外\n> > 内");
ok('嵌套引用两层 blockquote', substr_count($nested, '<blockquote>') === 2);
$ul = $m->parse("- 一\n- 二\n- 三");
ok('无序列表三项', substr_count($ul, '<li>') === 3);
ok('列表紧凑不包 <p>', strpos($ul, '<li>一</li>') !== false);
$ol = $m->parse("3. 三\n4. 四");
ok('有序列表 start 保留', strpos($ol, '<ol start="3">') !== false);
$sub = $m->parse("- 父\n  - 子");
ok('嵌套列表', substr_count($sub, '<ul>') === 2);
ok('有序与无序不混在同一列表', substr_count($m->parse("- 无序\n1. 有序"), '<ol') === 1);
$task = $m->parse("- [x] 完成\n- [ ] 未完成");
ok('任务列表已勾选', strpos($task, 'checked') !== false);
ok('任务列表未勾选', preg_match_all('~<input\s+[^>]*type="checkbox"~', $task) === 2);

/* ---------------- 6. 表格 ---------------- */
$tb = $m->parse("| 名称 | 数量 |\n| :--- | ---: |\n| 苹果 | 12 |");
ok('表格 thead', strpos($tb, '<thead>') !== false && preg_match('~<th\s+(?:style="text-align:left"|align="left")>名称</th>~', $tb) === 1);
ok('表格右对齐单元格', preg_match('~<td\s+(?:style="text-align:right"|align="right")>12</td>~', $tb) === 1);
ok('无首尾竖线的表格', strpos($m->parse("a | b\n--- | ---\n1 | 2"), '<th>a</th>') !== false);

/* ---------------- 7. 链接与图片 ---------------- */
ok('链接', $m->parse('[FastPHP](https://fastphp.com)') === '<p><a href="https://fastphp.com">FastPHP</a></p>', $m->parse('[FastPHP](https://fastphp.com)'));
ok('链接 title', strpos($m->parse('[a](https://a.com "说明")'), 'title="说明"') !== false);
ok('图片', $m->parse('![图](/a.png)') === '<p><img src="/a.png" alt="图"></p>', $m->parse('![图](/a.png)'));
ok('图片 title', strpos($m->parse('![图](/a.png "说明")'), 'title="说明"') !== false);
ok('自动链接 <>', strpos($m->parse('<https://a.com>'), '<a href="https://a.com">') !== false);
ok('裸 URL 成链接', strpos($m->parse('见 https://a.com 收尾'), '<a href="https://a.com">') !== false);
ok('链接里的 URL 不重复套链接', substr_count($m->parse('[a](https://a.com)'), '<a ') === 1);

/* ---------------- 8. 安全 ---------------- */
ok('默认转义 HTML', strpos($m->parse('<script>alert(1)</script>'), '<script') === false && strpos($m->parse('<script>alert(1)</script>'), '&lt;script&gt;alert(1)&lt;/script&gt;') !== false, $m->parse('<script>alert(1)</script>'));
ok('allowHtml 保留标签', strpos(md(array('allowHtml' => true))->parse('<b>保留</b> 和 **粗**'), '<b>保留</b>') !== false);
ok('javascript: 协议被拦', stripos($m->parse('[x](javascript:alert(1))'), 'javascript:') === false);
ok('实体绕过的 javascript: 也被拦', stripos($m->parse('[x](java&#x73;cript:alert(1))'), 'javascript:') === false && stripos($m->parse('[x](java&#x73;cript:alert(1))'), 'java&#x73;cript:') === false);
ok('blob: 协议被拦', strpos($m->parse('[x](blob:https://a.com/1)'), 'href="#"') !== false);
ok('filesystem: 协议被拦', strpos($m->parse('[x](filesystem:file:///etc/passwd)'), 'href="#"') !== false);
ok('file: 协议被拦', stripos($m->parse('[x](file:///etc/passwd)'), 'file:///') === false);
ok('普通相对链接不被拦', strpos($m->parse('[x](/post/1)'), 'href="/post/1"') !== false);

/* ---------------- 9. 标题 id 与目录 ---------------- */
$num = md(array('headingId' => 'number', 'headingPrefix' => 'md-'))->parse("# 甲\n## 乙");
ok('number 模式 id 递增', strpos($num, 'id="md-h-1"') !== false && strpos($num, 'id="md-h-2"') !== false);
ok('none 模式不出 id', strpos(md(array('headingId' => 'none'))->parse('# 甲'), 'id=') === false);
$dup = $m->parse("# A\n## A");
ok('重复标题自动加序号', strpos($dup, 'id="a-2"') !== false);

$tocmd = md();
$body  = $tocmd->parse("# 一\n\n## 二\n\n### 三\n\n## 四");
$toc   = $tocmd->toc();
ok('toc 复用上次解析', strpos($toc, '<ul class="md-toc">') === 0);
ok('toc 三层嵌套', substr_count($toc, '<ul>') >= 2);
ok('toc 锚点指向标题 id', strpos($toc, 'href="#三"') !== false);
ok('没有标题时 toc 为空', md()->toc('纯文字') === '');
ok('toc 传原文可直接生成', strpos(md()->toc('# 标题'), 'href="#标题"') !== false);

/* ---------------- 10. 摘要与纯文本 ---------------- */
$src = "# 标题\n\n第一段 **粗** 文字。\n\n```php\necho 1;\n```\n\n结尾 [链接](https://a.com)。";
ok('plain 去掉代码块', strpos($m->plain($src), 'echo') === false);
ok('plain 去掉标记', strpos($m->plain($src), '**') === false);
ok('plain 保留中文正文', strpos($m->plain($src), '第一段 粗 文字') !== false);
ok('excerpt 超长截断加后缀', mb_substr($m->excerpt($src, 8), -1, 1, 'UTF-8') === '…');
ok('excerpt 不超长原样返回', $m->excerpt('短文本', 50) === '短文本');

/* ---------------- 11. 容器、样式、配置 ---------------- */
$h = md(array('headingId' => 'slug'))->html('# 标题');
ok('html() 带容器', strpos($h, '<div class="md-body">') === 0 && strpos($h, '</div>') !== false);
ok('css() 含 .md-body', strpos(\fast\tools\Markdown::css(), '.md-body') !== false);
ok('构造参数覆盖配置', md(array('breaks' => false))->option('breaks') === false);
ok('未覆盖项读配置', md()->option('headingId') === 'slug');
ok('option() 空参返回全部', is_array(md()->option()) && count(md()->option()) >= 8);

/* ---------------- 12. 杂项 ---------------- */
ok('空文本返回空串', $m->parse('') === '');
ok('CRLF 归一化', $m->parse("# 甲\r\n\r\n正文") === "<h1 id=\"甲\">甲</h1>\n<p>正文</p>", $m->parse("# 甲\r\n\r\n正文"));
ok('分割线', $m->parse('---') === '<hr>');
ok('xhtml 自闭合', strpos(md(array('xhtml' => true))->parse('---'), '<hr />') !== false);
ok('可当函数调用', md()('# 甲') === '<h1 id="甲">甲</h1>');
ok('引用里的列表', strpos($m->parse("> - 一\n> - 二"), '<li>一</li>') !== false);

/* ---------------- CommonMark 2.x 增强与 native 回退 ---------------- */
$cm = md();
if(PHP_VERSION_ID >= 70400 && extension_loaded('mbstring')){
	ok('默认启用 league/commonmark 引擎', $cm->useCommonMark() === true);
	ok('带括号 URL 不被截断', strpos($cm->parse('[Wiki](https://en.wikipedia.org/wiki/Foo_(bar))'), 'href="https://en.wikipedia.org/wiki/Foo_(bar)"') !== false);
	ok('支持引用式链接', strpos($cm->parse("[FastPHP][r]\n\n[r]: https://example.com"), 'href="https://example.com"') !== false);
}else{
	ok('PHP < 7.4 自动回退 native 引擎', $cm->useCommonMark() === false);
}
$nat = md(array('engine' => 'native'));
ok('native 回退引擎可用', $nat->useCommonMark() === false && strpos($nat->parse('**ok**'), '<strong>ok</strong>') !== false);
ok('native 清洗 \x02 占位符', strpos($nat->parse("\x020\x02 **x**"), "\x02") === false);

echo "\n通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail > 0 ? 1 : 0);
