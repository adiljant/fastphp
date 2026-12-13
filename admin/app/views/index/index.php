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
		根目录 <code>index.php</code>、<code>admin/</code>、<code>api/</code> 是三个独立应用，各有自己的 <code>app</code> 目录，
		共用全局 <code>config/</code>，互不影响。
	</div>
	<pre>admin/
├── index.php                 入口：define('FP_ENV'), 引入 ../fastphp/FastPHP.php
├── statics/                  该应用自己的静态资源
└── app/                      应用目录（FP_PATH 自动指向入口同级的 app）
    ├── controller/           控制器（单数；类名与文件名一致，不带 Controller 后缀）
    │   ├── Admin.php         class Admin extends \fast\Controller   后台基类
    │   └── index.php         class Index extends Admin              入口控制器
    ├── views/index/index.php 视图（入口设 FP_VIEW_TYPE = dir，按 控制器/方法.php 取）
    └── lang/zh.php           语言包</pre>
	<div style="font-size:14px;line-height:1.9;margin-top:16px;">
		应用级配置放 <code>admin/app/config/</code>，同名键覆盖全局 <code>config/</code>；<br />
		多应用不需要框架做任何额外配置，入口文件放在哪个目录，<code>FP_PATH</code> 就是那个目录下的 <code>app</code>。
	</div>
</div>
</body>
</html>
