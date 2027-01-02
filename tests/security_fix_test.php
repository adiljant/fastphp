<?php
/**
 * FastPHP 2.x 安全修复专项测试
 * 覆盖本次安全修复的回归用例：
 *   1. lang() 语言包路径注入（cookie 白名单）
 *   2. start_session() 路径的 session cookie 安全属性
 *   3. Request::ip() 可信代理（REMOTE_ADDR 优先，FP_TRUST_PROXY 才读 XFF）
 *   4. filemime 规则以真实文件类型为准（伪造 Content-Type 无法绕过）
 *   5. Markdown blob:/filesystem:/file: 协议拦截（详见 markdown_test）
 *   6. hash_password / check_password
 *   7. Throttle 访问限流
 * 运行：php tests\security_fix_test.php
 */

// 先加载工具类（框架启动会注册自己的 autoload，此处手动 require 以保持独立）
$base = dirname(__DIR__).DIRECTORY_SEPARATOR.'fastphp';
require $base.DIRECTORY_SEPARATOR.'tools'.DIRECTORY_SEPARATOR.'Request.php';
require $base.DIRECTORY_SEPARATOR.'tools'.DIRECTORY_SEPARATOR.'Validate.php';
require $base.DIRECTORY_SEPARATOR.'tools'.DIRECTORY_SEPARATOR.'Throttle.php';
require $base.DIRECTORY_SEPARATOR.'tools'.DIRECTORY_SEPARATOR.'traits'.DIRECTORY_SEPARATOR.'Respond.php';

// 用 Respond trait 的测试桩，反射调用 protected 的 safeRedirectUrl
class FpRespondProbe {
    use fast\tools\traits\Respond;
}
$_SERVER['HTTP_HOST'] = 'testframework.com';
$safeRedirect = null;
try{
    $ref = new ReflectionMethod('FpRespondProbe', 'safeRedirectUrl');
    $ref->setAccessible(true);
    $probe = new FpRespondProbe();
    $safeRedirect = function($url) use ($ref, $probe){ return $ref->invoke($probe, $url); };
}catch(\Throwable $e){
    $safeRedirect = null;
}

$pass = 0; $fail = 0;
function ok($title, $cond, $extra = ''){
	global $pass, $fail;
	if($cond){$pass++; echo "[ OK ] {$title}\n";}
	else{$fail++; echo "[FAIL] {$title}".($extra !== '' ? "  -> {$extra}" : '')."\n";}
}

/* ---------------- Request::ip 可信代理 ---------------- */
// 默认（未定义 FP_TRUST_PROXY）：只信 REMOTE_ADDR，伪造的 XFF 被忽略
$_SERVER['REMOTE_ADDR']          = '1.2.3.4';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '6.6.6.6, 7.7.7.7';
$_SERVER['HTTP_CLIENT_IP']       = '8.8.8.8';
$req = new \fast\tools\Request();
ok('Request ip：默认忽略伪造的 XFF', $req->ip() === '1.2.3.4', $req->ip());

// 可信代理模式在子进程验证（FP_TRUST_PROXY 是常量，同进程内无法翻转）
$baseChild = str_replace('\\', '/', $base);
$child = '<?php
define("FP_TRUST_PROXY", true);
require "'.$baseChild.'/tools/Request.php";
$_SERVER["REMOTE_ADDR"] = "1.2.3.4";
$_SERVER["HTTP_X_FORWARDED_FOR"] = "6.6.6.6, 7.7.7.7";
$r = new \fast\tools\Request();
exit($r->ip() === "6.6.6.6" ? 0 : 1);
';
$tmp = sys_get_temp_dir().'/fp_ip_'.getmypid().'.php';
file_put_contents($tmp, $child);
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($tmp), $out, $code);
@unlink($tmp);
ok('Request ip：FP_TRUST_PROXY 时取 XFF 第一个', $code === 0, 'child exit='.$code);

/* ---------------- filemime 真实类型优先 ---------------- */
$tmpPhp = sys_get_temp_dir().'/fp_mime_'.getmypid().'.txt';
file_put_contents($tmpPhp, "<?php echo 1; ?>");
$file = array('name' => 'x.jpg', 'tmp_name' => $tmpPhp, 'size' => 20, 'type' => 'image/jpeg', 'error' => 0);
$v = \fast\tools\Validate::make(array('f' => 'filemime:image/jpeg'));
ok('filemime：伪造 image/jpeg 的 PHP 文件被拦', $v->check(array('f' => $file)) === false, $v->getError());

if(function_exists('imagecreatetruecolor')){
	$tmpPng = sys_get_temp_dir().'/fp_mime_'.getmypid().'.png';
	$im = imagecreatetruecolor(4, 4);
	imagepng($im, $tmpPng);
	imagedestroy($im);
	$file2 = array('name' => 'a.png', 'tmp_name' => $tmpPng, 'size' => filesize($tmpPng), 'type' => 'text/plain', 'error' => 0);
	$v2 = \fast\tools\Validate::make(array('f' => 'filemime:image/png'));
	ok('filemime：真实 png 即使客户端类型错也通过', $v2->check(array('f' => $file2)) === true, $v2->getError());
	@unlink($tmpPng);
}
@unlink($tmpPhp);

/* ---------------- 框架启动（lang / session / 密码 / 限流） ---------------- */
define('FP_CLI', TRUE);
define('FP_AUTO_DISPLAY', FALSE);
define('FP_SESSION_START', FALSE);
include $base.DIRECTORY_SEPARATOR.'FastPHP.php';

// 1. lang() cookie 白名单：路径穿越值回落默认语言，不再 include 任意文件
$_COOKIE['fastphp_lang'] = '../../config/db';
ok('lang：路径穿越 cookie 被拦截回落 zh', lang('APP_NAME') === 'FastPHP', (string)lang('APP_NAME'));
ok('lang：穿越 cookie 未读到 db 配置', lang('dbname') === null);
$_COOKIE['fastphp_lang'] = 'en';
ok('lang：正常语言名可用（回落 zh）', in_array(lang('APP_NAME'), array('FastPHP', null), true));

// 2. start_session() 路径的 cookie 安全属性（配置 httponly=true / samesite=Lax）
// 注意：CLI 下只要 echo 过内容 headers_sent() 即为 true，cookie 参数会被框架正确跳过，
// 所以放到干净的子进程里验证（对应 Web 请求「输出前启动 session」的真实时序）。
$child = '<?php
define("FP_CLI", TRUE);
define("FP_AUTO_DISPLAY", FALSE);
define("FP_SESSION_START", FALSE);
include "'.$baseChild.'/FastPHP.php";
start_session();
$p = \fast\Session::cookieParams();
echo json_encode(array(
	"httponly" => !empty($p["httponly"]),
	"samesite" => strtolower(isset($p["samesite"]) ? $p["samesite"] : "")
));
';
$tmp = sys_get_temp_dir().'/fp_sess_'.getmypid().'.php';
file_put_contents($tmp, $child);
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($tmp), $out, $code);
@unlink($tmp);
$sessInfo = json_decode(implode('', $out), true);
if(!is_array($sessInfo)){$sessInfo = array();}
ok('session：start_session 路径 HttpOnly', !empty($sessInfo['httponly']), implode('|', $out));
ok('session：start_session 路径 SameSite=Lax', isset($sessInfo['samesite']) && $sessInfo['samesite'] === 'lax', implode('|', $out));

// 3. 密码助手
$hash = hash_password('s3cret');
ok('密码：hash 生成且可校验', check_password('s3cret', $hash) === true && check_password('wrong', $hash) === false);

// 4. 开放重定向拦截（safeRedirectUrl）
if($safeRedirect !== null){
    $sr = $safeRedirect;
    $fpsroot = defined('FP_SROOT') ? FP_SROOT : '/';
    ok('开放重定向：站内相对路径放行', $sr('/article/1') === '/article/1', $sr('/article/1'));
    ok('开放重定向：带 query 的相对路径放行', $sr('/list?a=1') === '/list?a=1', $sr('/list?a=1'));
    ok('开放重定向：javascript: 被拦回落', $sr('javascript:alert(1)') === $fpsroot, $sr('javascript:alert(1)'));
    ok('开放重定向：控制字符绕过 javascript: 被拦', $sr('java\tscript:alert(1)') === $fpsroot, $sr('java\tscript:alert(1)'));
    ok('开放重定向：data: 被拦回落', $sr('data:text/html,<script>') === $fpsroot, $sr('data:text/html,<script>'));
    ok('开放重定向：协议相对 //evil.com 被拦', $sr('//evil.com/x') === $fpsroot, $sr('//evil.com/x'));
    ok('开放重定向：外站绝对地址被拦', $sr('http://evil.com/x') === $fpsroot, $sr('http://evil.com/x'));
    ok('开放重定向：同源绝对地址放行', $sr('http://testframework.com/a') === 'http://testframework.com/a', $sr('http://testframework.com/a'));
    ok('开放重定向：空值回落', $sr('') === $fpsroot, $sr(''));
    ok('开放重定向：非字符串回落', $sr(123) === $fpsroot, var_export($sr(123), true));
}

// 5. Throttle 限流
$key = 'test:'.getmypid().':'.uniqid();
throttle_clear($key);
$results = array();
for($i = 0; $i < 6; $i++){
	$results[] = throttle_hit($key, 3, 60);
}
ok('限流：前 3 次放行', $results[0] === true && $results[1] === true && $results[2] === true);
ok('限流：第 4 次起拦截', $results[3] === false && $results[5] === false);
ok('限流：计数正确', throttle_attempts($key) === 6, (string)throttle_attempts($key));
throttle_clear($key);
ok('限流：清除后重新放行', throttle_hit($key, 3, 60) === true && throttle_attempts($key) === 1);
throttle_clear($key);

echo "\n----------------------------\n";
echo "通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail > 0 ? 1 : 0);
