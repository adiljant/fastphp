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