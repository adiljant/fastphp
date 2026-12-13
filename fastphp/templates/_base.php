<?php if (!defined('FP_VERSION')) {exit;} ?>
<?php
/**
 * 模板公共样式（templates 目录内所有页面模板共用）
 * ------------------------------------------------------------------
 * 设计令牌：浅灰底 + 白色卡片 + 细边线 + 柔和阴影，支持深色模式。
 * 各模板只写自己的结构与局部样式，配色/圆角/字体一律从这里来。
 */
?>
<style type="text/css">
:root{
	--fp-bg:#f4f6f8; --fp-card:#ffffff; --fp-title:#1f2430; --fp-text:#667085; --fp-muted:#98a2b3;
	--fp-line:#e6e9ef; --fp-soft:#eef1f5; --fp-ok:#12b76a; --fp-err:#f04438; --fp-link:#2f6fed;
	--fp-shadow:0 1px 2px rgba(16,24,40,.04), 0 12px 32px rgba(16,24,40,.07);
}
@media (prefers-color-scheme:dark){
	:root{
		--fp-bg:#0f1216; --fp-card:#171b21; --fp-title:#e6e9ef; --fp-text:#9aa4b2; --fp-muted:#6b7482;
		--fp-line:#242a33; --fp-soft:#1f242c; --fp-link:#6ea0ff;
		--fp-shadow:0 1px 2px rgba(0,0,0,.30), 0 12px 32px rgba(0,0,0,.35);
	}
}
*,*::before,*::after{box-sizing:border-box;}
body{
	margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px;
	background:var(--fp-bg); color:var(--fp-text);
	font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Hiragino Sans GB","Microsoft YaHei",sans-serif;
	-webkit-font-smoothing:antialiased; -moz-osx-font-smoothing:grayscale;
}
a{color:var(--fp-link); text-decoration:none;}
a:hover{text-decoration:underline;}
.fp-card{
	width:580px; max-width:100%; padding:44px 36px 26px;
	background:var(--fp-card); border:1px solid var(--fp-line); border-radius:14px; box-shadow:var(--fp-shadow);
	text-align:center;
}
.fp-card-sm{width:420px;}
.fp-icon{
	width:56px; height:56px; margin:0 auto 22px; display:flex; align-items:center; justify-content:center;
	border-radius:50%; background:var(--fp-soft); color:var(--fp-err);
}
.fp-icon-ok{color:var(--fp-ok);}
.fp-icon-muted{color:var(--fp-muted);}
.fp-icon svg{width:26px; height:26px; display:block;}
.fp-card h1, .fp-card h2{
	margin:0; font-size:19px; line-height:1.6; font-weight:600; color:var(--fp-title);
	letter-spacing:.2px; word-break:break-word;
}
.fp-lead{margin:12px 0 0; font-size:13.5px; line-height:1.9; color:var(--fp-text);}
.fp-lead b{color:var(--fp-title); font-weight:600;}
.fp-body{margin-top:24px; text-align:left;}
.fp-kv{
	display:grid; grid-template-columns:84px 1fr; gap:10px 16px; margin:0;
	font-size:13px; line-height:1.75;
}
.fp-kv dt{color:var(--fp-muted);}
.fp-kv dd{margin:0; color:var(--fp-title); word-break:break-word;}
.fp-mono{font-family:ui-monospace,SFMono-Regular,Consolas,Monaco,"Liberation Mono",monospace; font-size:12.5px;}
.fp-code{
	margin:16px 0 0; padding:14px 16px; max-height:260px; overflow:auto;
	background:var(--fp-soft); border-radius:10px; border:1px solid var(--fp-line);
	font-family:ui-monospace,SFMono-Regular,Consolas,Monaco,"Liberation Mono",monospace;
	font-size:12.5px; line-height:1.8; color:var(--fp-title); white-space:pre-wrap; word-break:break-all;
	text-align:left;
}
.fp-actions{margin-top:26px; display:flex; gap:10px; justify-content:center; flex-wrap:wrap;}
.fp-btn{
	display:inline-block; min-width:112px; padding:9px 20px; border-radius:8px;
	border:1px solid var(--fp-line); background:var(--fp-card); color:var(--fp-title);
	font-size:13px; line-height:1.6; text-decoration:none; cursor:pointer;
	transition:border-color .15s, color .15s, background-color .15s, opacity .15s;
}
.fp-btn:hover{border-color:var(--fp-link); color:var(--fp-link); text-decoration:none;}
.fp-btn-primary{background:var(--fp-link); border-color:var(--fp-link); color:#fff;}
.fp-btn-primary:hover{color:#fff; opacity:.9;}
.fp-foot{
	margin-top:30px; padding-top:16px; border-top:1px dashed var(--fp-line);
	font-size:12px; line-height:1.8; color:var(--fp-muted);
}
.fp-foot a{color:var(--fp-muted);}
.fp-foot a:hover{color:var(--fp-text);}
.-fp-c{text-align:center;}
@media (max-width:480px){
	.fp-card{padding:34px 22px 22px;}
	.fp-card h1, .fp-card h2{font-size:17px;}
	.fp-kv{grid-template-columns:1fr; gap:2px 0;}
	.fp-kv dt{margin-top:8px;}
}
</style>
