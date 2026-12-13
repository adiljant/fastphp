<?php if (!defined('FP_VERSION')) {exit;} ?>
<?php
/**
 * 调试异常页（FP_DEBUG 打开时由 FastException::showBug() 渲染）
 * $this 即当前的 FastException 实例。
 */
$fpMsg   = $this->getMessage();
$fpFile  = $this->getFile();
$fpLine  = $this->getLine();
$fpType  = get_class($this);
$fpFrames = array();
foreach (array_slice($this->getTrace(), 0, 6) as $i => $frame) {
	$where = isset($frame['file']) ? $frame['file'] : '[internal]';
	if (isset($frame['line'])) { $where .= ':' . $frame['line']; }
	$fn = isset($frame['function']) ? $frame['function'] . '()' : '';
	$fpFrames[] = '#' . ($i + 1) . '  ' . $where . ($fn !== '' ? '  ' . $fn : '');
}
$fpTrace  = implode("\n", $fpFrames);
$fpVer    = defined('FP_VERSION') ? FP_VERSION : '';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>FastPHP 调试 - <?php echo htmlspecialchars($fpType, ENT_QUOTES, 'UTF-8'); ?></title>
<?php include __DIR__ . '/_base.php'; ?>
</head>
<body>
<div class="fp-card">
	<div class="fp-icon">
		<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v5"/><path d="M12 16.5h.01"/><circle cx="12" cy="12" r="9"/></svg>
	</div>
	<h1>出错了</h1>
	<p class="fp-lead">这是调试模式的异常详情，只在本机/开发环境显示。</p>
	<div class="fp-body">
		<dl class="fp-kv">
			<dt>异常</dt>
			<dd class="fp-mono"><?php echo htmlspecialchars($fpType, ENT_QUOTES, 'UTF-8'); ?></dd>
			<dt>文件</dt>
			<dd class="fp-mono"><?php echo htmlspecialchars($fpFile, ENT_QUOTES, 'UTF-8'); ?></dd>
			<dt>位置</dt>
			<dd class="fp-mono">第 <?php echo (int)$fpLine; ?> 行</dd>
		</dl>
		<div class="fp-code"><?php echo htmlspecialchars($fpMsg, ENT_QUOTES, 'UTF-8'); ?></div>
		<?php if ($fpTrace !== '') { ?>
		<div class="fp-code"><?php echo htmlspecialchars($fpTrace, ENT_QUOTES, 'UTF-8'); ?></div>
		<?php } ?>
	</div>
	<div class="fp-foot">
		FastPHP<?php echo $fpVer !== '' ? ' ' . htmlspecialchars($fpVer, ENT_QUOTES, 'UTF-8') : ''; ?>
		· <a href="https://fastphp.hawaskar.com" target="_blank" rel="noopener">fastphp.hawaskar.com</a>
	</div>
</div>
</body>
</html>
