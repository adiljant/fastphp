<?php if (!defined('FP_VERSION')) {exit;} ?>
<?php
/**
 * 提示 / 跳转页模板（$this->success() / $this->error() 的页面输出）
 * FastPHP 2.x
 *
 * 可用变量（由 fast\tools\traits\Respond::renderResult() 传入）：
 *   $status  0 成功 / 1 失败
 *   $msg     提示文字
 *   $url     跳转地址，null 表示不跳转
 *   $code    HTTP 状态码
 *   $data    附加数据（页面模式下不展示）
 *
 * 换模板：config/view.php 的 'jump' 键，写绝对路径或相对站点根的路径。
 */
$fpOk      = ($status === 0);
$fpAccent  = $fpOk ? 'var(--fp-ok)' : 'var(--fp-err)';
$fpMsgSafe = htmlspecialchars((string)$msg, ENT_QUOTES, 'UTF-8');
$fpUrlSafe = is_null($url) ? '' : htmlspecialchars((string)$url, ENT_QUOTES, 'UTF-8');
$fpDelay   = 3;
$fpVer     = defined('FP_VERSION') ? FP_VERSION : '';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo $fpMsgSafe; ?></title>
<?php if ($fpUrlSafe !== '') { ?>
<meta http-equiv="refresh" content="<?php echo $fpDelay; ?>;url=<?php echo $fpUrlSafe; ?>">
<?php } ?>
<?php include __DIR__ . '/_base.php'; ?>
<style type="text/css">
.fp-btn-primary{background:<?php echo $fpAccent; ?>; border-color:<?php echo $fpAccent; ?>;}
.fp-btn:hover{border-color:<?php echo $fpAccent; ?>; color:<?php echo $fpAccent; ?>;}
.fp-count{color:<?php echo $fpAccent; ?>; font-weight:600;}
</style>
</head>
<body>
<div class="fp-card fp-card-sm">
	<div class="fp-icon <?php echo $fpOk ? 'fp-icon-ok' : ''; ?>">
		<?php if ($fpOk) { ?>
		<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
		<?php } else { ?>
		<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v5"/><path d="M12 16.5h.01"/><circle cx="12" cy="12" r="9"/></svg>
		<?php } ?>
	</div>
	<h1><?php echo $fpMsgSafe; ?></h1>
	<?php if ($fpUrlSafe !== '') { ?>
	<p class="fp-lead">页面将在 <b class="fp-count" id="fp-count"><?php echo $fpDelay; ?></b> 秒后自动跳转，也可以点击下面的按钮直接前往。</p>
	<div class="fp-actions">
		<a class="fp-btn fp-btn-primary" href="<?php echo $fpUrlSafe; ?>">立即前往</a>
	</div>
	<?php } else { ?>
	<p class="fp-lead">可以返回上一页继续操作。</p>
	<div class="fp-actions">
		<a class="fp-btn" href="javascript:history.back()">返回上一页</a>
	</div>
	<?php } ?>
	<div class="fp-foot">
		FastPHP<?php echo $fpVer !== '' ? ' ' . htmlspecialchars($fpVer, ENT_QUOTES, 'UTF-8') : ''; ?>
		· <a href="https://fastphp.hawaskar.com" target="_blank" rel="noopener">fastphp.hawaskar.com</a>
	</div>
</div>
<?php if ($fpUrlSafe !== '') { ?>
<script type="text/javascript">
(function(){
	var el = document.getElementById('fp-count'), n = <?php echo (int)$fpDelay; ?>;
	if(!el){return;}
	var t = setInterval(function(){
		n = n - 1;
		if(n <= 0){clearInterval(t); return;}
		el.innerHTML = n;
	}, 1000);
})();
</script>
<?php } ?>
</body>
</html>
