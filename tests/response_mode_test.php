<?php
/**
 * 响应模式测试：FP_API（接口/页面）与 FP_AUTO_DISPLAY（是否自动渲染）解耦
 * 运行：php tests\response_mode_test.php
 */
$base = dirname(__DIR__).DIRECTORY_SEPARATOR.'fastphp';
$pass = 0;
$fail = 0;

function ok($title, $cond, $extra = ''){
	global $pass, $fail;
	if($cond){$pass++; echo "[ OK ] {$title}\n";}
	else{$fail++; echo "[FAIL] {$title}".($extra !== '' ? "  -> {$extra}" : '')."\n";}
}

/**
 * 在独立 PHP 进程里定义常量后探测 wantsJson()，避免常量无法重复定义
 * @return array [退出码, 输出]
 */
function probe(array $defines, array $server = array(), $target = 'controller'){
	global $base;
	$code = "<?php\n";
	foreach($defines as $k => $v){
		$code .= 'define('.var_export($k, true).', '.($v ? 'true' : 'false').");\n";
	}
	$code .= '$_SERVER = '.var_export($server, true).";\n";
	if($target === 'access'){
		$code .= 'require '.var_export($base.DIRECTORY_SEPARATOR.'tools'.DIRECTORY_SEPARATOR.'Access.php', true).";\n";
		$code .= "class ModeProbe extends \\fast\\tools\\Access { public function probe(){ return \$this->wantsJson(); } }\n";
	}else{
		foreach(array('Render', 'Respond', 'Cache', 'Guard') as $trait){
			$code .= 'require '.var_export($base.DIRECTORY_SEPARATOR.'tools'.DIRECTORY_SEPARATOR.'traits'.DIRECTORY_SEPARATOR.$trait.'.php', true).";\n";
		}
		$code .= 'require '.var_export($base.DIRECTORY_SEPARATOR.'Controller.php', true).";\n";
		$code .= "class ModeProbe extends \\fast\\Controller { public function probe(){ return \$this->wantsJson(); } }\n";
	}
	$code .= "\$p = new ModeProbe(); echo \$p->probe() ? 'json' : 'html';";

	$tmp = tempnam(sys_get_temp_dir(), 'fp_mode_');
	file_put_contents($tmp, $code);
	$out = array();
	$rc  = 0;
	exec('"'.PHP_BINARY.'" "'.$tmp.'" 2>&1', $out, $rc);
	@unlink($tmp);
	return array($rc, trim(implode("\n", $out)));
}

/* 1. 接口入口：显式 FP_API = true */
list($rc, $out) = probe(array('FP_API' => true, 'FP_AUTO_DISPLAY' => false));
ok('FP_API = true 时输出 JSON', $rc === 0 && $out === 'json', "rc={$rc} out={$out}");

/* 2. 页面入口：关闭自动渲染，但 FP_API = false，不再被当成接口 */
list($rc, $out) = probe(array('FP_API' => false, 'FP_AUTO_DISPLAY' => false));
ok('FP_API = false 且关闭自动渲染时仍出页面', $rc === 0 && $out === 'html', "rc={$rc} out={$out}");

/* 3. 旧入口兼容：没有 FP_API，沿用“关闭自动渲染 = 接口” */
list($rc, $out) = probe(array('FP_AUTO_DISPLAY' => false));
ok('旧入口（无 FP_API）保持 JSON 兼容', $rc === 0 && $out === 'json', "rc={$rc} out={$out}");

/* 4. 页面入口 + AJAX / JSON 请求头，仍走 JSON */
list($rc, $out) = probe(array('FP_API' => false), array('HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'));
ok('页面入口 AJAX 请求走 JSON', $rc === 0 && $out === 'json', "rc={$rc} out={$out}");

list($rc, $out) = probe(array('FP_API' => false), array('HTTP_ACCEPT' => 'application/json'));
ok('页面入口 Accept: application/json 走 JSON', $rc === 0 && $out === 'json', "rc={$rc} out={$out}");

list($rc, $out) = probe(array('FP_API' => false), array('CONTENT_TYPE' => 'application/json; charset=utf-8'));
ok('页面入口 JSON 请求体走 JSON', $rc === 0 && $out === 'json', "rc={$rc} out={$out}");

/* 5. 页面入口普通浏览器请求 */
list($rc, $out) = probe(array('FP_API' => false), array('HTTP_ACCEPT' => 'text/html,application/xhtml+xml'));
ok('页面入口普通请求走提示页', $rc === 0 && $out === 'html', "rc={$rc} out={$out}");

/* 6. 接口入口无视 Accept，始终 JSON */
list($rc, $out) = probe(array('FP_API' => true), array('HTTP_ACCEPT' => 'text/html'));
ok('FP_API = true 无视 Accept 始终 JSON', $rc === 0 && $out === 'json', "rc={$rc} out={$out}");

/* 7. 鉴权拒绝（Access::wantsJson）与控制器同一套规则 */
list($rc, $out) = probe(array('FP_API' => false, 'FP_AUTO_DISPLAY' => false), array(), 'access');
ok('Access 在页面应用下不再误判 JSON', $rc === 0 && $out === 'html', "rc={$rc} out={$out}");

list($rc, $out) = probe(array('FP_API' => true), array(), 'access');
ok('Access 在接口应用下输出 JSON', $rc === 0 && $out === 'json', "rc={$rc} out={$out}");

echo "\n结果：{$pass} 通过，{$fail} 失败\n";
exit($fail > 0 ? 1 : 0);
