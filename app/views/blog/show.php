<?php if(!defined('FP_VERSION')){exit;}?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo e($this->title); ?></title>
<style>
	body{margin:0;background:#f6f7f9;color:#24292f;font-family:"Microsoft YaHei",system-ui,sans-serif;}
	.wrap{max-width:1040px;margin:0 auto;padding:32px 18px 60px;display:flex;gap:24px;align-items:flex-start;flex-wrap:wrap;}
	.main{flex:1;min-width:280px;background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:26px 30px;}
	.side{width:230px;flex:0 0 230px;background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px 18px;}
	.side h3{font-size:14px;margin:0 0 10px;color:#57606a;}
	.back{display:inline-block;margin-bottom:16px;font-size:13px;color:#0969da;text-decoration:none;}
	.meta{color:#9ca3af;font-size:12px;margin:0 0 14px;}
	<?php echo \FastPHP\tools\Markdown::css(); ?>
</style>
</head>
<body>
<div class="wrap">
	<div class="main">
		<a class="back" href="?pathInfo=blog">← 返回列表</a>
		<div class="meta"><?php echo e($this->date); ?> · <?php echo e($this->fileName); ?>.md</div>
		<div class="md-body">
			<?php echo $this->content; ?>
		</div>
	</div>
	<?php if(!empty($this->toc)){ ?>
	<div class="side">
		<h3>本文目录</h3>
		<?php echo $this->toc; ?>
	</div>
	<?php } ?>
</div>
</body>
</html>
