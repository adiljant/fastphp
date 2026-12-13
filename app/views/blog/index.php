<?php if(!defined('FP_VERSION')){exit;}?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo e($this->title); ?></title>
<style>
	body{margin:0;background:#f6f7f9;color:#24292f;font-family:"Microsoft YaHei",system-ui,sans-serif;}
	.wrap{max-width:760px;margin:0 auto;padding:36px 18px 60px;}
	h1{font-size:22px;margin:0 0 4px;}
	.sub{color:#6b7280;font-size:13px;margin-bottom:22px;}
	.post{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:18px 22px;margin-bottom:14px;}
	.post h2{font-size:17px;margin:0 0 6px;}
	.post h2 a{color:#0969da;text-decoration:none;}
	.post h2 a:hover{text-decoration:underline;}
	.post .date{color:#9ca3af;font-size:12px;margin-bottom:6px;}
	.post p{margin:0;color:#57606a;font-size:14px;line-height:1.7;}
	.empty{color:#9ca3af;font-size:14px;}
</style>
</head>
<body>
<div class="wrap">
	<h1>博客</h1>
	<div class="sub">文章来自 <code>app/data/posts/*.md</code>，由 <code>FastPHP\tools\Markdown</code> 渲染。</div>
	<?php if(empty($this->posts)){ ?>
		<div class="post empty">还没有文章，往 app/data/posts 放一个 .md 文件即可。</div>
	<?php } ?>
	<?php foreach($this->posts as $p){ ?>
	<div class="post">
		<div class="date"><?php echo e($p['date']); ?></div>
		<h2><a href="?pathInfo=blog/show/<?php echo e($p['name']); ?>"><?php echo e($p['title']); ?></a></h2>
		<p><?php echo e($p['summary']); ?></p>
	</div>
	<?php } ?>
</div>
</body>
</html>
