<?php if(!defined('FP_VERSION')){exit;}?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>FastPHP <?php echo FP_VERSION;?> · 后台应用示例</title>
</head>
<body>
<style>
*{font-family:"微软雅黑";color:#333;}
code{background:#F5F5F5;padding:1px 5px;border-radius:2px;font-family:Consolas,monospace;}
pre{background:#F5F5F5;padding:14px;border-radius:4px;font-family:Consolas,monospace;font-size:13px;line-height:1.7;overflow:auto;}
</style>
<div style="width:820px;margin:80px auto;">
	<div style="font-size:30px;">FastPHP <?php echo FP_VERSION;?> · 多应用示例</div>
	<div style="font-size:14px;color:#666;margin-top:10px;">
		<code>public/index.php</code>、<code>public/admin/index.php</code>、<code>public/api/index.php</code> 是三个独立入口，
		各有自己的 <code>app</code> 目录，共用全局 <code>config/</code> 与 <code>storage/</code>，互不影响。
	</div>
	<pre>public/admin/
└── index.php                 入口：define('FP_ENV')，引入 ../../fastphp/FastPHP.php
admin/app/                    应用目录（FP_PATH 自动指向 &lt;根&gt;/admin/app）
    ├── controller/           控制器（单数；类名与文件名一致，不带 Controller 后缀）
    │   ├── Admin.php         class Admin extends \fast\Controller   后台基类
    │   └── index.php         class Index extends Admin              入口控制器
    ├── views/index/index.php 视图（入口设 FP_VIEW_TYPE = dir，按 控制器/方法.php 取）
    └── lang/zh.php           语言包</pre>
	<div style="font-size:14px;line-height:1.9;margin-top:16px;">
		应用级配置放 <code>admin/app/config/</code>，同名键覆盖全局 <code>config/</code>；<br />
		多应用不需要框架做任何额外配置：入口放在 <code>public/&lt;应用名&gt;/</code> 下，<code>FP_PATH</code> 就是
		<code>&lt;根&gt;/&lt;应用名&gt;/app</code>；入口直接在 <code>public/</code> 下则用 <code>&lt;根&gt;/app</code>。
	</div>
</div>
</body>
</html>
