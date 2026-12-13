<?php if (!defined('FP_VERSION')) {exit;} ?>
<?php
/**
 * PHP 错误页（FP_DEBUG 打开时由 error_handler / shutdown 渲染）
 * 数据来自常量 systemErrors：json_encode(array(类型, 消息, 文件, 行))
 */
$fpErrRaw = defined('systemErrors') ? (string)systemErrors : '';
$fpErr    = json_decode($fpErrRaw, true);
if (!is_array($fpErr) || count($fpErr) < 4) {
	$fpErr = array(E_ERROR, '未知错误', '', 0);
}
$fpErr = array_values($fpErr);
$fpCode = (int)$fpErr[0];
$fpMap  = array(
	E_ERROR             => '致命错误 E_ERROR',
	E_WARNING           => '警告 E_WARNING',
	E_PARSE             => '解析错误 E_PARSE',
	E_NOTICE            => '通知 E_NOTICE',
	E_CORE_ERROR        => '核心错误 E_CORE_ERROR',
	E_CORE_WARNING      => '核心警告 E_CORE_WARNING',
	E_COMPILE_ERROR     => '编译错误 E_COMPILE_ERROR',
	E_COMPILE_WARNING   => '编译警告 E_COMPILE_WARNING',
	E_USER_ERROR        => '用户错误 E_USER_ERROR',
	E_USER_WARNING      => '用户警告 E_USER_WARNING',
	E_USER_NOTICE       => '用户通知 E_USER_NOTICE',
	E_RECOVERABLE_ERROR => '可恢复错误 E_RECOVERABLE_ERROR',
	E_DEPRECATED        => '已废弃 E_DEPRECATED',
	E_USER_DEPRECATED   => '用户废弃 E_USER_DEPRECATED',
);
$fpCodeName = isset($fpMap[$fpCode]) ? $fpMap[$fpCode] : '错误码 ' . $fpCode;
$fpMsg      = (string)$fpErr[1];
$fpFile     = (string)$fpErr[2];
$fpLine     = (int)$fpErr[3];
$fpVer      = defined('FP_VERSION') ? FP_VERSION : '';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>出错了 - FastPHP</title>
<?php include __DIR__ . '/_base.php'; ?>
</head>
<body>
<div class="fp-card">
	<div class="fp-icon">
		<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v5"/><path d="M12 16.5h.01"/><circle cx="12" cy="12" r="9"/></svg>
	</div>
	<h1>出错了</h1>
	<p class="fp-lead">下面是这次错误的原始信息，修复后刷新页面即可。</p>
	<div class="fp-body">
		<dl class="fp-kv">
			<dt>类型</dt>
			<dd><?php echo htmlspecialchars($fpCodeName, ENT_QUOTES, 'UTF-8'); ?></dd>
			<dt>文件</dt>
			<dd class="fp-mono"><?php echo $fpFile !== '' ? htmlspecialchars($fpFile, ENT_QUOTES, 'UTF-8') : '—'; ?></dd>
			<dt>位置</dt>
			<dd class="fp-mono">第 <?php echo $fpLine; ?> 行</dd>
		</dl>
		<div class="fp-code"><?php echo htmlspecialchars($fpMsg, ENT_QUOTES, 'UTF-8'); ?></div>
	</div>
	<div class="fp-foot">
		FastPHP<?php echo $fpVer !== '' ? ' ' . htmlspecialchars($fpVer, ENT_QUOTES, 'UTF-8') : ''; ?>
		· <a href="https://fastphp.hawaskar.com" target="_blank" rel="noopener">fastphp.hawaskar.com</a>
	</div>
</div>
</body>
</html>
