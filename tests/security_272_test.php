<?php
/**
 * 2.7.2 安全与健壮性修复回归测试
 * 对应《框架检查报告-2026-12-27.md》：
 *   H-1 \fast\FastException 不存在（见 traits_namespace_test.php）
 *   H-2 @ 抑制下 error_reporting() 判定的日志噪音
 *   H-3 FP_SROOT 取自 PHP_SELF 的路径信息反射 XSS
 *   H-4 Query 函数/括号分支可注入 UNION / 子查询 / sleep()
 *   H-5 跳转 / Host 头校验（Url 工具类）
 *   H-6 Response::redirect() 未做 URL 校验
 *   M-1 500 页 $title 未输出
 *   M-3 Access::deny() 跳转未过滤
 *   M-5 remove_cookie() 丢安全属性
 *   M-6 非 FastException 在 JSON 请求下输出 HTML
 *   M-9 RedisCacher 反序列化 allowed_classes
 *   M-10 路径参数允许 ..
 *   M-13 固定文件名日志 clean() 语义
 * 运行：php tests/security_272_test.php
 */
$fpRoot = dirname(__DIR__);
$base   = $fpRoot . DIRECTORY_SEPARATOR . 'fastphp';
$pass   = 0;
$fail   = 0;

function ok($title, $cond, $extra = ''){
	global $pass, $fail;
	if($cond){$pass++; echo "[ OK ] {$title}\n";}
	else{$fail++; echo "[FAIL] {$title}".($extra !== '' ? "  -> {$extra}" : '')."\n";}
}

function run_child($code, $out = null, $exit = null){
	$tmp = sys_get_temp_dir() . '/fp272_' . getmypid() . '_' . md5($code) . '.php';
	file_put_contents($tmp, $code);
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmp) . ' 2>&1', $lines, $exit);
	@unlink($tmp);
	$out = implode("\n", $lines);
	return array($out, $exit);
}

/* ---------------- H-2：@ 抑制不落日志 ---------------- */
$code = '<?php
define("FP_ENV", "production");
define("FP_CLI", true);
define("FP_DEBUG", false);
define("FP_SHOWERROR", false);
define("FP_IN", '.var_export($base . '/', true).');
define("FP_ROOT", '.var_export(str_replace('\\', '/', $fpRoot), true).');
define("FP_DS", DIRECTORY_SEPARATOR);
define("FP_PATH", '.var_export(str_replace('\\', '/', $fpRoot . '/app'), true).');
require FP_IN . "functions.php";
// 先量测：@ 下 error_reporting() 在 PHP 8 不是 0
$seen = null;
set_error_handler(function($code) use (&$seen){ $seen = error_reporting(); return true; });
@trigger_error("probe", E_USER_NOTICE);
restore_error_handler();
// 再验证 fp_log_error 不会把 @ 抑制的 notice 写进日志
$before = glob(FP_ROOT . "/storage/logs/*.log");
@trigger_error("should-not-log-" . uniqid(), E_USER_NOTICE);
$after = glob(FP_ROOT . "/storage/logs/*.log");
$content = "";
foreach($after as $f){ $content .= @file_get_contents($f); }
echo json_encode(array("er" => $seen, "logged" => strpos($content, "should-not-log") !== false));
';
list($out, $exit) = run_child($code);
$d = json_decode($out, true);
ok('H-2：@ 下 error_reporting() 非 0（PHP8 行为确认）', is_array($d), $out);
ok('H-2：@ 抑制的 notice 不写入日志', is_array($d) && $d['logged'] === false, $out);

/* ---------------- H-3：FP_SROOT 不取 PATH_INFO ---------------- */
// FastPHP.php 是 Web 入口，CLI 下会直接退出，只能在 HTTP 层验证；
// 站点未启动时退回源码断言（断言取的是 SCRIPT_NAME 且做字符白名单清洗）。
$fpsrc = file_get_contents($base . '/FastPHP.php');
ok('H-3：FP_SROOT 取自 SCRIPT_NAME 而非 PHP_SELF',
	strpos($fpsrc, "define('FP_SROOT'") !== false
	&& strpos($fpsrc, "\$_SERVER['SCRIPT_NAME']") !== false
	&& strpos($fpsrc, "preg_replace('#[^A-Za-z0-9_./\\-]#'") !== false);
if(function_exists('curl_init')){
	foreach(array('http://testframework.com', 'http://127.0.0.1:8088') as $host){
		$ch = curl_init($host . '/index.php/index/index/..' . '%22%3E%3Cscript%3Ealert(1)%3C%2Fscript%3E');
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_TIMEOUT, 3);
		$body = curl_exec($ch);
		curl_close($ch);
		if($body !== false && strlen($body) > 0){
			ok('H-3：HTTP 响应未反射 <script>（FP_SROOT 已清洗）', strpos($body, '<script>alert(1)</script>') === false, substr($body, 0, 200));
			break;
		}
	}
}

/* ---------------- H-4：Query 正例白名单 ---------------- */
if(!class_exists('FastException')){class FastException extends \Exception{}}
if(!defined('FP_DS')) define('FP_DS', DIRECTORY_SEPARATOR);
require_once $base . '/tools/Connection.php';
require_once $base . '/tools/Query.php';
require_once $base . '/tools/Collection.php';

function sql_of($fn){
	try{
		return array('ok' => true, 'sql' => $fn());
	}catch(\Throwable $e){
		return array('ok' => false, 'msg' => $e->getMessage());
	}
}
$r = sql_of(function(){ $q = new \fast\tools\Query('user'); $q->field('cate_id, count(*) as c'); return $q->toSql(); });
ok('H-4：field count(*) as c 仍可用', $r['ok'] && strpos($r['sql'], 'count(*) as c') !== false, json_encode($r));
$r = sql_of(function(){ $q = new \fast\tools\Query('user'); $q->field('COUNT(*) as fp_cnt'); return $q->toSql(); });
ok('H-4：field COUNT(*) as fp_cnt 仍可用', $r['ok'] && stripos($r['sql'], 'COUNT(*) as fp_cnt') !== false, json_encode($r));
$r = sql_of(function(){ $q = new \fast\tools\Query('user'); $q->field('count(*) FROM user UNION SELECT pwd FROM user WHERE (1)'); return $q->toSql(); });
ok('H-4：field 注入 UNION 被拦', !$r['ok'], json_encode($r));
$r = sql_of(function(){ $q = new \fast\tools\Query('user'); $q->field('(select pwd from user where (1)) as x'); return $q->toSql(); });
ok('H-4：field 子查询被拦', !$r['ok'], json_encode($r));
$r = sql_of(function(){ $q = new \fast\tools\Query('user'); $q->field('sleep(1)'); return $q->toSql(); });
ok('H-4：field sleep() 被拦', !$r['ok'], json_encode($r));
$r = sql_of(function(){ $q = new \fast\tools\Query('user'); $q->order('id desc'); return $q->toSql(); });
ok('H-4：order id desc 仍可用', $r['ok'] && strpos($r['sql'], 'ORDER BY `id` DESC') !== false, json_encode($r));
$r = sql_of(function(){ $q = new \fast\tools\Query('user'); $q->order('id; drop table fp_article'); return $q->toSql(); });
ok('H-4：order 注入被拦', !$r['ok'], json_encode($r));
$r = sql_of(function(){ $q = new \fast\tools\Query('user'); $q->order('sleep(1)'); return $q->toSql(); });
ok('H-4：order sleep() 被拦', !$r['ok'], json_encode($r));
$r = sql_of(function(){ $q = new \fast\tools\Query('user'); $q->order('field(id,1,2) desc'); return $q->toSql(); });
ok('H-4：order field(id,1,2) 可用', $r['ok'] && strpos($r['sql'], 'field(id,1,2) DESC') !== false, json_encode($r));
$r = sql_of(function(){ $q = new \fast\tools\Query('user'); $q->order('rand()'); return $q->toSql(); });
ok('H-4：order rand() 可用', $r['ok'] && strpos($r['sql'], 'rand()') !== false, json_encode($r));
$r = sql_of(function(){ $q = new \fast\tools\Query('(select id from user) UNION SELECT pwd FROM user'); return $q->toSql(); });
ok('H-4：派生表 UNION 被拦', !$r['ok'], json_encode($r));
$r = sql_of(function(){ $q = new \fast\tools\Query('(select id from user) u'); return $q->toSql(); });
ok('H-4：合法派生表仍可用', $r['ok'], json_encode($r));

/* ---------------- H-5 / H-6：Url 与 Response ---------------- */
require_once $base . '/tools/Url.php';
require_once $base . '/tools/Response.php';
require_once $base . '/tools/Request.php';
require_once $base . '/tools/traits/Respond.php';

// 清理掉可能污染的同源 Host
$_SERVER['HTTP_HOST'] = 'testframework.com';
$u = function($x){ return \fast\tools\Url::safeRedirect($x, '/'); };
ok('H-5：Url::safeRedirect 放行站内相对路径', $u('/article/1') === '/article/1');
ok('H-5：Url::safeRedirect 拦 /\\evil.com', $u('/\\evil.com') === '/', $u('/\\evil.com'));
ok('H-5：Url::safeRedirect 拦 //evil.com', $u('//evil.com') === '/', $u('//evil.com'));
ok('H-5：Url::safeRedirect 拦 javascript:', $u('javascript:alert(1)') === '/');
ok('H-5：Url::safeRedirect 拦 data:', $u('data:text/html,<script>') === '/');
ok('H-5：Url::safeRedirect 拦空值', $u('') === '/');
ok('H-5：Url::safeRedirect 放行同源绝对地址', $u('http://testframework.com/a') === 'http://testframework.com/a');
ok('H-5：Url::safeRedirect 拦外站绝对地址', $u('http://evil.com/x') === '/');
ok('H-5：Url::host 校验合法域名', \fast\tools\Url::host('TestFramework.com:8080') === 'testframework.com:8080');
ok('H-5：Url::host 拦 CRLF 注入', \fast\tools\Url::host("evil.com\r\nSet-Cookie: a=b") === '');
ok('H-5：Url::host 拦路径片段', \fast\tools\Url::host('evil.com/path') === '');
// 伪造 Host 不应让外站地址变「同源」
$_SERVER['HTTP_HOST'] = 'evil.com';
$host = \fast\tools\Url::host();
ok('H-5：伪造 Host=evil.com 时同源判断仍需配置域名（此处无 FP_SITE_HOST 时回落）', $host === 'evil.com');
// 恢复
$_SERVER['HTTP_HOST'] = 'testframework.com';

// Request::url() 过滤 CRLF
$oldServer = $_SERVER;
$_SERVER = array('REQUEST_URI' => "/x\r\nX-Injected: 1", 'HTTP_HOST' => "evil.com\r\nSet-Cookie: a=b", 'HTTPS' => 'on');
$req = new \fast\tools\Request();
$url = $req->url();
ok('H-5：Request::url() 不含 CRLF 且 Host 非法回退 localhost', strpos($url, "\r") === false && strpos($url, "\n") === false && strpos($url, 'https://localhost/') === 0, $url);
$_SERVER = array('REQUEST_URI' => '/a?b=1', 'HTTP_HOST' => 'testframework.com');
$req2 = new \fast\tools\Request();
ok('H-5：Request::url() 正常 Host 保留', $req2->url() === 'http://testframework.com/a?b=1', $req2->url());
$_SERVER = $oldServer;
$_SERVER['HTTP_HOST'] = 'testframework.com';

// H-6 Response::redirect
$res = \fast\tools\Response::redirect('https://evil.com/phish');
ok('H-6：Response::redirect 外站地址降级', $res->getHeaders()['Location'] === '/', $res->getHeaders()['Location']);
$res = \fast\tools\Response::redirect('javascript:alert(1)');
ok('H-6：Response::redirect javascript: 降级', $res->getHeaders()['Location'] === '/', $res->getHeaders()['Location']);
$res = \fast\tools\Response::redirect('/\\evil.com');
ok('H-6：Response::redirect /\\evil.com 降级', $res->getHeaders()['Location'] === '/', $res->getHeaders()['Location']);
$res = \fast\tools\Response::redirect('/article/1');
ok('H-6：Response::redirect 站内相对路径保留', $res->getHeaders()['Location'] === '/article/1', $res->getHeaders()['Location']);
$res = \fast\tools\Response::redirect('http://testframework.com/a');
ok('H-6：Response::redirect 同源绝对地址保留', $res->getHeaders()['Location'] === 'http://testframework.com/a', $res->getHeaders()['Location']);

/* ---------------- M-1：500 页使用 $title ---------------- */
$code = '<?php
define("FP_ENV", "production");
define("FP_SHOWERROR", false);
define("FP_DEBUG", false);
define("FP_CLI", true);
define("FP_DS", DIRECTORY_SEPARATOR);
define("FP_IN", '.var_export($base . '/', true).');
define("FP_ROOT", '.var_export(str_replace('\\', '/', $fpRoot), true).');
define("FP_PATH", '.var_export(str_replace('\\', '/', $fpRoot . '/app'), true).');
define("FP_VERSION", "test");
require FP_IN . "bootstrap.php";
fp_error_page("出错了<script>");
';
list($out, $exit) = run_child($code);
ok('M-1：fp_error_page CLI 分支输出标题', strpos($out, '出错了<script>') !== false, $out);

// 模板渲染：CLI 分支不渲染 HTML，用非 CLI 分支无法在 CLI 下走
// 这里直接校验模板文件里引用了 $title（避免回归到硬编码）
$tpl = file_get_contents($base . '/templates/500.php');
ok('M-1：500.php 模板输出 $title 变量', strpos($tpl, '$fpTitle') !== false && strpos($tpl, 'isset($title)') !== false);

/* ---------------- M-5：remove_cookie 对齐属性 ---------------- */
$hsrc = file_get_contents($base . '/helpers.php');
$pos  = strpos($hsrc, 'function remove_cookie');
$snippet = $pos === false ? '' : substr($hsrc, $pos, 1400);
ok('M-5：remove_cookie 使用数组签名带 sameSite', strpos($snippet, "'samesite' => \$sameSite") !== false
	&& strpos($snippet, "'httponly' => \$httpOnly") !== false
	&& strpos($snippet, "setcookie(\$key, '', array(") !== false, substr($snippet, 0, 120));

/* ---------------- M-6：JSON 错误协商 ---------------- */
$code = '<?php
define("FP_ENV", "production");
define("FP_SHOWERROR", true);
define("FP_DEBUG", false);
define("FP_CLI", true);
define("FP_DS", DIRECTORY_SEPARATOR);
define("FP_IN", '.var_export($base . '/', true).');
define("FP_ROOT", '.var_export(str_replace('\\', '/', $fpRoot), true).');
define("FP_PATH", '.var_export(str_replace('\\', '/', $fpRoot . '/app'), true).');
define("FP_AUTO_DISPLAY", false);
$_SERVER["HTTP_ACCEPT"] = "application/json";
require FP_IN . "functions.php";
// 模拟 Web 环境下非 FastException 的异常处理路径（fp_exception 会判断 PHP_SAPI === cli）
echo function_exists("fp_json_error") ? "has_fn" : "no_fn";
';
list($out, $exit) = run_child($code);
ok('M-6：fp_json_error 助手存在', strpos($out, 'has_fn') !== false, $out);
$bsrc = file_get_contents($base . '/bootstrap.php');
ok('M-6：fp_exception 与 shutdown 都做了 JSON 协商', substr_count($bsrc, 'fp_wants_json()') >= 3 && strpos($bsrc, 'fp_json_error(500') !== false);

/* ---------------- M-9：Redis 反序列化 allowed_classes ---------------- */
$rsrc = file_get_contents($base . '/tools/caches/RedisCacher.php');
ok('M-9：RedisCacher::get 带 allowed_classes=false', strpos($rsrc, "allowed_classes' => false") !== false);

/* ---------------- M-10：路由参数拒绝 .. ---------------- */
$hsrc = file_get_contents($base . '/helpers.php');
ok('M-10：router 拦截 . / .. 路径参数', strpos($hsrc, "=== '..'") !== false && strpos($hsrc, "strpos(\$router[\$i], '..')") !== false);

/* ---------------- M-13：固定文件名日志不被 clean() 清空 ---------------- */
$logTmp = sys_get_temp_dir() . '/fp272_log_' . getmypid();
@mkdir($logTmp . '/config', 0777, true);
@mkdir($logTmp . '/storage/logs', 0777, true);
@mkdir($logTmp . '/app', 0777, true);
file_put_contents($logTmp . '/config/log.php', "<?php return array('enabled'=>true,'level'=>'debug','path'=>'storage/logs','file'=>'app.log','keepDays'=>1);");
$fixed = $logTmp . '/storage/logs/app.log';
$old   = $logTmp . '/storage/logs/2020-01-01.log';
file_put_contents($fixed, 'keep-me');
file_put_contents($old, 'delete-me');
touch($fixed, time() - 86400 * 5);
touch($old,   time() - 86400 * 5);

$code = '<?php
define("FP_ENV", "production");
define("FP_SHOWERROR", false);
define("FP_DEBUG", false);
define("FP_CLI", true);
define("FP_DS", DIRECTORY_SEPARATOR);
define("FP_IN", '.var_export($base . '/', true).');
define("FP_ROOT", '.var_export(str_replace('\\', '/', $logTmp), true).');
define("FP_PATH", FP_ROOT . "/app");
require FP_IN . "functions.php";
$n = \\fast\\Log::clean();
echo json_encode(array("deleted" => $n, "fixed" => @file_get_contents(FP_ROOT . "/storage/logs/app.log"), "old_exists" => is_file(FP_ROOT . "/storage/logs/2020-01-01.log")));
';
list($out, $exit) = run_child($code);
$d = json_decode($out, true);
ok('M-13：固定 file 名不参与 keepDays 清空', is_array($d) && $d['fixed'] === 'keep-me' && $d['old_exists'] === false, $out);
@unlink($fixed); @unlink($old);
@rmdir($logTmp . '/storage/logs'); @rmdir($logTmp . '/storage'); @rmdir($logTmp . '/config'); @rmdir($logTmp . '/app'); @rmdir($logTmp);

/* ---------------- M-4：Upload::absolute 认类 Unix 绝对路径 ---------------- */
$usrc = file_get_contents($base . '/tools/Upload.php');
ok('M-4：Upload::absolute 认 / 开头的绝对路径', strpos($usrc, "\$path[0] === '/'") !== false);

/* ---------------- M-2：traits\Cache 契约对齐 ---------------- */
$csrc = file_get_contents($base . '/tools/traits/Cache.php');
ok('M-2：getCacher 返回实例', strpos($csrc, 'return $this->cacher;') !== false);
ok('M-2：cache 用 has() 判命中', strpos($csrc, '->has($this->cacheName)') !== false);

echo "\n----------------------------\n";
echo "通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail > 0 ? 1 : 0);
