<?php
/**
 * 命名空间回归测试：fast\tools\traits 下引用框架异常必须写 \fast\FastException
 * 背景：trait 文件位于 fast\tools\traits 命名空间，裸写 FastException 会被解析成
 *       fast\tools\traits\FastException 而报 "Class not found"（2.7.0 曾出现）。
 * 运行：php tests\traits_namespace_test.php
 */
$dir = dirname(__DIR__).DIRECTORY_SEPARATOR.'fastphp'.DIRECTORY_SEPARATOR.'tools'.DIRECTORY_SEPARATOR.'traits';
$pass = 0;
$fail = 0;

function ok($title, $cond, $extra = ''){
	global $pass, $fail;
	if($cond){$pass++; echo "[ OK ] {$title}\n";}
	else{$fail++; echo "[FAIL] {$title}".($extra !== '' ? "  -> {$extra}" : '')."\n";}
}

$files = glob($dir.DIRECTORY_SEPARATOR.'*.php');
ok('traits 目录存在', is_array($files) && count($files) > 0, $dir);

$bad = array();
foreach($files as $file){
	$code = file_get_contents($file);
	if(strpos($code, 'namespace fast\\tools\\traits;') === false){continue;}
	// 匹配裸写的 FastException（前面不是反斜杠）
	if(preg_match('/(?<!\\\\)\bFastException\b/', $code, $m)){
		$bad[] = basename($file);
	}
}
ok('traits 内无裸 FastException 引用', count($bad) === 0, implode(', ', $bad));

// ValidateException 同理，必须带 \fast\tools\ 前缀
$bad2 = array();
foreach($files as $file){
	$code = file_get_contents($file);
	if(preg_match('/(?<!\\\\)\bnew\s+ValidateException\b/', $code)){$bad2[] = basename($file);}
}
ok('traits 内无裸 ValidateException 引用', count($bad2) === 0, implode(', ', $bad2));

echo "\n结果：{$pass} 通过，{$fail} 失败\n";
exit($fail === 0 ? 0 : 1);
