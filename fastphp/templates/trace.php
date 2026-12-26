<?php if (!defined('FP_VERSION')) {exit;} ?>
<style type="text/css">
:root{
	--fp-bg:#f4f6f8; --fp-card:#ffffff; --fp-title:#1f2430; --fp-text:#667085; --fp-muted:#98a2b3;
	--fp-line:#e6e9ef; --fp-soft:#eef1f5; --fp-ok:#12b76a; --fp-err:#f04438; --fp-link:#2f6fed;
	--fp-panel:#f8fafc; --fp-shadow:0 1px 2px rgba(16,24,40,.04), 0 12px 32px rgba(16,24,40,.07);
}
@media (prefers-color-scheme:dark){
	:root{
		--fp-bg:#0f1216; --fp-card:#171b21; --fp-title:#e6e9ef; --fp-text:#9aa4b2; --fp-muted:#6b7482;
		--fp-line:#242a33; --fp-soft:#1f242c; --fp-link:#6ea0ff;
		--fp-panel:#12161b; --fp-shadow:0 1px 2px rgba(0,0,0,.30), 0 12px 32px rgba(0,0,0,.35);
	}
}
.fp-trace{
	display:none; position:fixed; z-index:999; left:0; right:0; bottom:0; padding:16px;
	background:var(--fp-panel); border-top:1px solid var(--fp-line);
	box-shadow:0 -2px 8px rgba(16,24,40,.06), 0 -12px 32px rgba(16,24,40,.08);
	font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Hiragino Sans GB","Microsoft YaHei",sans-serif;
	-webkit-font-smoothing:antialiased;
}
.fp-trace-inner{display:flex; gap:14px; max-width:1240px; margin:0 auto;}
.fp-trace-item{
	flex:1 1 0; min-width:0; padding:6px 18px 14px; background:var(--fp-card);
	border:1px solid var(--fp-line); border-radius:12px; box-shadow:var(--fp-shadow);
}
.fp-trace-item > .title{
	padding:8px 0 12px; font-size:13px; font-weight:600; line-height:1.6;
	color:var(--fp-title); border-bottom:1px dashed var(--fp-line);
}
.fp-trace-item > .text{
	margin:10px 0 0; height:150px; overflow-y:auto;
	font-size:12.5px; line-height:2; color:var(--fp-text); word-break:break-all;
}
.fp-trace-item > .text .sql{padding-bottom:10px; margin-bottom:10px; border-bottom:1px dashed var(--fp-line);}
.fp-trace-item > .text .sql:last-child{border-bottom:0; margin-bottom:0; padding-bottom:0;}
.fp-trace-item > .text .sql span{color:var(--fp-muted); font-size:12px; font-weight:600;}
.fp-trace-item > .text .sql i{color:var(--fp-err); font-style:normal;}
.fp-trace-item > .text .sql a{color:var(--fp-link);}
.fp-trace-item > .text .sql b{font-weight:600; font-size:12.5px;}
.fp-trace-item > .text .fp-mono{font-family:ui-monospace,SFMono-Regular,Consolas,Monaco,"Liberation Mono",monospace; color:var(--fp-title);}
.green{color:var(--fp-ok);}
.red{color:var(--fp-err);}
.fp-trace-small{
	display:flex; align-items:center; gap:10px; position:fixed; z-index:1000; right:18px; bottom:18px;
	padding:7px 16px 7px 8px; background:var(--fp-card); border:1px solid var(--fp-line);
	border-radius:999px; box-shadow:0 6px 20px rgba(16,24,40,.14); cursor:pointer;
	font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;
	font-size:12px; line-height:1.7; color:var(--fp-title);
	transition:box-shadow .15s, transform .15s;
}
.fp-trace-small:hover{box-shadow:0 8px 26px rgba(16,24,40,.2);}
.fp-trace-small img{width:26px; height:26px; border-radius:50%; display:block;}
.fp-trace-small-msg{white-space:nowrap;}
.fp-trace-small-msg b{font-weight:600; color:var(--fp-title);}
@media (max-width:900px){
	.fp-trace-inner{flex-direction:column;}
	.fp-trace-item > .text{height:120px;}
	.fp-trace{padding:12px;}
}
</style>
<?php
$cost = cost();
$includedFiles = get_included_files();
$sqlLog = isset($GLOBALS['sql_log']) && is_array($GLOBALS['sql_log']) ? $GLOBALS['sql_log'] : array();
$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
?>
<div class="fp-trace" id="fp-trace">
	<div class="fp-trace-inner">
		<div class="fp-trace-item">
			<div class="title">运行信息</div>
			<div class="text">
				远程时间 : <?php echo date('Y-m-d H:i:s');?><br />
				运行耗时 : <?php echo $h($cost[0]);?> 毫秒<br />
				内存消耗 : <?php echo $h($cost[1]);?> k
			</div>
		</div>
		<div class="fp-trace-item">
			<div class="title">引入文件 [ <?php echo count($includedFiles);?> ]</div>
			<div class="text">
				<?php
				foreach($includedFiles as $k => $file){
					echo ($k + 1) . '. <span class="fp-mono">' . $h($file) . '</span><br />';
				}
				?>
			</div>
		</div>
		<div class="fp-trace-item">
			<div class="title">sql 运行日志</div>
			<div class="text">
				<?php if (empty($sqlLog)) { ?>
					<div class="sql">本次请求没有执行 SQL</div>
				<?php } ?>
				<?php foreach($sqlLog as $k => $sql){?>
					<div class="sql">
						<span>记录 <?php echo $k + 1;?></span><br />
						结果 : <?php if(isset($sql[0]) && $sql[0] == '执行成功'){echo '<b class="green">'.$h($sql[0]).'</b>';}else{echo '<b class="red">'.$h(isset($sql[0]) ? $sql[0] : '执行失败').'</b>';}?>
						耗时 : <?php echo $h(isset($sql[2]) ? $sql[2] : '-');?> 毫秒<br />
						语句 : <span class="fp-mono"><?php echo $h(isset($sql[1]) ? $sql[1] : '');?></span><br />
						<?php if(!empty($sql[3])){echo '错误 : <i>'.$h($sql[3]).'</i>&nbsp;&nbsp;[ <a href="https://fanyi.baidu.com/#en/zh/'.rawurlencode($sql[3]).'" target="_blank" rel="noopener">翻译一下</a> ]';}?>
					</div>
				<?php }?>
			</div>
		</div>
	</div>
</div>
<div class="fp-trace-small" id="fp-trace-small" onclick="showTrace()">
	<img src="<?php echo $h((defined('FP_SROOT') ? FP_SROOT : '/').'static/imgs/trace.png');?>" alt="trace"/>
	<div class="fp-trace-small-msg">
		耗时 <b><?php echo $h($cost[0]);?></b> ms · 内存 <b><?php echo $h($cost[1]);?></b> k
	</div>
</div>
<script type="text/javascript">
var fpTraceStatus = false;
function showTrace(){
	var fpTrace  = document.getElementById('fp-trace');
	var fpSmall  = document.getElementById('fp-trace-small');
	fpTraceStatus = !fpTraceStatus;
	if(fpTraceStatus){
		fpTrace.style.display = 'block';
		if(fpSmall){ fpSmall.style.bottom = (fpTrace.offsetHeight + 18) + 'px'; }
	}else{
		fpTrace.style.display = 'none';
		if(fpSmall){ fpSmall.style.bottom = ''; }
	}
}
</script>
