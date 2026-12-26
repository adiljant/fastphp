<?php if (!defined('FP_VERSION')) {exit;} ?>
<?php
/**
 * 生产环境 500 页（不暴露任何异常细节）
 * 应用可写 <应用目录>/views/error/500.php 覆盖本模板。
 */
$fpRequestId = class_exists('fast\\Log') ? \fast\Log::requestId() : '';
$fpVer       = defined('FP_VERSION') ? FP_VERSION : '';
// $title 由 fp_error_page() 传入并已做过 HTML 转义（M-1）；自定义模板直接输出即可
$fpTitle     = isset($title) && $title !== '' ? $title : '服务器开小差了';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo $fpTitle; ?></title>
<?php include __DIR__ . '/_base.php'; ?>
</head>
<body>
<div class="fp-card fp-card-sm">
	<div class="fp-icon fp-icon-muted">
		<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v5"/><path d="M12 16.5h.01"/><circle cx="12" cy="12" r="9"/></svg>
	</div>
	<h1><?php echo $fpTitle; ?></h1>
	<p class="fp-lead">
		刚才的请求没能完成，请稍后重试。<br>
		如果页面反复出现这个问题，把下面的请求编号发给管理员，可以更快定位原因。
	</p>
	<?php if ($fpRequestId !== '') { ?>
	<div class="fp-body">
		<dl class="fp-kv">
			<dt>请求编号</dt>
			<dd class="fp-mono"><?php echo htmlspecialchars($fpRequestId, ENT_QUOTES, 'UTF-8'); ?></dd>
		</dl>
	</div>
	<?php } ?>
	<div class="fp-foot">
		FastPHP<?php echo $fpVer !== '' ? ' ' . htmlspecialchars($fpVer, ENT_QUOTES, 'UTF-8') : ''; ?>
		· <a href="https://fastphp.hawaskar.com" target="_blank" rel="noopener">fastphp.hawaskar.com</a>
	</div>
</div>
</body>
</html>
