<?php if(!defined('FP_VERSION')) exit();?>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<title>出错了 (:</title>
<style type="text/css">
*{margin:0; padding:0; font-size:15px;}
body{background:#FFFFFF; font-family:"微软雅黑"; color:#323233; padding:25px;}
.fp-title{font-size:32px; line-height:1.2em; padding-bottom:30px; border-bottom: 1px dashed #D1D1D1;}
.fp-title span{font-size:50px;}
.fp-content{line-height:2.5em; margin-top:28px;}
.fp-content span{color:#666666;}
.fp-copy-right{margin-top:28px; text-align:center;}
.fp-copy-right sup{font-size:10px;}
a{color:#3688ff;}
.fp-wrap{width:800px; margin:0 auto; margin-top:150px; background:#F8F8F8; padding:38px; border-radius:3px; border-top:5px solid #009688;}
</style>
</head>
<body>
<?php $errors = json_decode(systemErrors);?>
<div class="fp-wrap">
	<div class="fp-title">
		<span style="padding-right:20px;">:(</span>出错了!
	</div>
	<div class="fp-content">
		<span>错误遍码 : </span><?php echo $errors[0];?><br />
		<span>错误信息 : </span><?php echo $errors[1];?><br />
		<span>相关文件 : </span><?php echo $errors[2];?><br />
		<span>错误位置 : </span><?php echo $errors[3];?>行<br />
	</div>
	<div class="fp-copy-right">
		<a href="http://www.FastPHP.com" target="_blank">power by www.FastPHP.com</a>
	</div>
</div>
</body>
</html>