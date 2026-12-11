<?php if(!defined('FP_VERSION')){exit;}?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title><?php echo e($this->title); ?></title>
<style>
	body{font-family:"Microsoft YaHei",sans-serif;background:#f6f7f9;color:#222;margin:0;padding:40px 20px;}
	.box{max-width:720px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:24px 28px;}
	h1{font-size:22px;margin:0 0 6px;}
	.sub{color:#6b7280;font-size:13px;margin-bottom:18px;}
	table{width:100%;border-collapse:collapse;font-size:14px;}
	td{padding:8px 10px;border-bottom:1px solid #f0f1f3;}
	td:first-child{color:#6b7280;width:150px;}
	code{background:#f3f4f6;padding:1px 5px;border-radius:3px;font-size:13px;}
</style>
</head>
<body>
<div class="box">
	<h1><?php echo e($this->title); ?></h1>
	<div class="sub">控制器继承 Controller，模型继承 Model，验证器继承 Validate，类名不带后缀。</div>
	<table>
		<tr><td>框架版本</td><td><?php echo e($this->version); ?></td></tr>
		<tr><td>当前控制器</td><td><code><?php echo e($this->controller); ?></code></td></tr>
		<tr><td>控制器基类</td><td><code><?php echo e($this->baseClass); ?></code></td></tr>
		<?php foreach($this->modelInfo as $k => $v){ ?>
		<tr><td>模型 · <?php echo e($k); ?></td><td><code><?php echo e($v); ?></code></td></tr>
		<?php } ?>
	</table>
</div>
</body>
</html>