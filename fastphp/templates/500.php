<?php if (!defined('FP_VERSION')) {exit;} ?>
<?php $fpRequestId = class_exists('fast\\Log') ? \fast\Log::requestId() : ''; ?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>服务器开小差了</title>
<style type="text/css">
*{margin:0; padding:0; box-sizing:border-box;}
body{background:#f5f6f8; font-family:"微软雅黑","PingFang SC",sans-serif; color:#2d3440; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px;}
.fp-500{width:520px; max-width:100%; background:#fff; border:1px solid #e4e7ec; border-radius:10px; padding:36px;}
.fp-500-icon{font-size:44px; line-height:1; color:#c9ced8;}
.fp-500-title{font-size:22px; font-weight:700; margin-top:16px;}
.fp-500-text{font-size:14px; color:#6b7280; line-height:1.9; margin-top:14px;}
.fp-500-rid{font-size:12px; color:#9aa1ad; margin-top:22px; padding-top:14px; border-top:1px dashed #e4e7ec;}
.fp-500-rid code{font-family:Consolas,Monaco,monospace; color:#6b7280;}
</style>
</head>
<body>
<div class="fp-500">
	<div class="fp-500-icon">:(</div>
	<div class="fp-500-title">服务器开小差了</div>
	<div class="fp-500-text">
		刚才的请求没能完成，请稍后重试。<br>
		如果页面反复出现这个问题，把下面的请求编号发给管理员，可以更快定位原因。
	</div>
	<?php if ($fpRequestId !== '') { ?>
	<div class="fp-500-rid">请求编号：<code><?php echo htmlspecialchars($fpRequestId, ENT_QUOTES, 'UTF-8'); ?></code></div>
	<?php } ?>
</div>
</body>
</html>
