<?php
/**
 * 权限控制 HTTP 端到端测试
 * 需要站点已启动且根目录指向 public/。
 *
 * 默认依次探测：FP_TEST_BASE 环境变量 → http://testframework.com → http://127.0.0.1:8088
 * 例：$env:FP_TEST_BASE='http://testframework.com'; php tests\access_http_test.php
 */
$bases   = array();
$envBase = getenv('FP_TEST_BASE');
if ($envBase !== false && $envBase !== '') {
    $bases[] = (strpos($envBase, 'pathInfo=') !== false) ? $envBase : rtrim($envBase, '/') . '/index.php?pathInfo=';
}
$bases[] = 'http://testframework.com/index.php?pathInfo=';
$bases[] = 'http://127.0.0.1:8088/index.php?pathInfo=';
$bases[] = 'http://127.0.0.1:8088/public/index.php?pathInfo=';
$base    = $bases[0];
$cookies = array();

// 没有 curl 扩展或站点未启动时跳过（CI 里不会因此变红）
if (!function_exists('curl_init')) {
    echo "SKIP：缺少 curl 扩展，跳过 HTTP 端到端测试\n";
    exit(0);
}
$probeOk = false;
foreach ($bases as $cand) {
    $probe = @curl_init($cand . 'index');
    if ($probe === false) { continue; }
    curl_setopt($probe, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($probe, CURLOPT_TIMEOUT, 3);
    $body = @curl_exec($probe);
    curl_close($probe);
    if ($body !== false && strpos((string)$body, 'FastPHP') !== false) {
        $base    = $cand;
        $probeOk = true;
        break;
    }
}
if (!$probeOk) {
    echo "SKIP：未找到以 public/ 为根目录的站点（testframework.com / 127.0.0.1:8088 都没响应，或站点根不对），跳过 HTTP 端到端测试\n";
    exit(0);
}
$pass    = 0;
$fail    = 0;

function req($path, $post = null){
	global $base, $cookies;
	$ch = curl_init($base.$path);
	$opt = array(
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_HEADER         => true,
		CURLOPT_TIMEOUT        => 15,
		CURLOPT_HTTPHEADER     => array('Accept: application/json'),
	);
	if(!empty($cookies)){
		$pairs = array();
		foreach($cookies as $k => $v){$pairs[] = $k.'='.$v;}
		$opt[CURLOPT_COOKIE] = implode('; ', $pairs);
	}
	if(!is_null($post)){
		$opt[CURLOPT_POST]       = true;
		$opt[CURLOPT_POSTFIELDS] = http_build_query($post);
	}
	curl_setopt_array($ch, $opt);
	$raw  = curl_exec($ch);
	$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$hs   = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
	$head = substr((string)$raw, 0, $hs);
	$body = substr((string)$raw, $hs);
	$err  = curl_error($ch);
	curl_close($ch);
	if(preg_match_all('/^Set-Cookie:\s*([^=]+)=([^;]*)/mi', $head, $m, PREG_SET_ORDER)){
		foreach($m as $one){$cookies[trim($one[1])] = trim($one[2]);}
	}
	return array('code' => (int)$code, 'body' => $body, 'error' => $err);
}

function ok($title, $cond, $extra = ''){
	global $pass, $fail;
	if($cond){$pass++; echo "[ OK ] {$title}\n";}
	else{$fail++; echo "[FAIL] {$title}".($extra !== '' ? "  -> {$extra}" : '')."\n";}
}

function json($res){
	$data = json_decode($res['body'], true);
	return is_array($data) ? $data : array();
}

// 预热（php-cgi 重启后第一次请求可能被重置）
req('acl/index');

/* 1. 未登录 */
$r = req('acl/index');
ok('游客访问受保护动作 → 401', $r['code'] === 401, 'code='.$r['code'].' body='.$r['body']);
ok('401 返回 JSON', isset(json($r)['msg']), $r['body']);

/* 2. 登录 user */
$r = req('acl/login/user');
$d = json($r);
$tok = isset($d['data']['token']) ? $d['data']['token'] : '';
ok('登录 user → 200', $r['code'] === 200, $r['body']);
ok('返回 32 位 token', strlen($tok) === 32, $tok);

/* 3. 身份 */
$r = req('acl/whoami');
$d = json($r);
ok('whoami → 200', $r['code'] === 200, $r['body']);
ok('group = user', isset($d['data']['group']) && $d['data']['group'] === 'user', $r['body']);
ok('uid = 2', isset($d['data']['uid']) && (int)$d['data']['uid'] === 2, $r['body']);
ok('rights 3 项', isset($d['data']['rights']) && count($d['data']['rights']) === 3, $r['body']);

/* 4. 权限判断 */
$r = req('acl/can/post.edit.own');
ok('can post.edit.own = true', isset(json($r)['data']['can']) && json($r)['data']['can'] === true, $r['body']);
$r = req('acl/can/post.delete');
ok('can post.delete = false', isset(json($r)['data']['can']) && json($r)['data']['can'] === false, $r['body']);
$r = req('acl/can/post.add|user.manage');
// 安全加固：竖线 | 不是合法路径字符，路由的路径参数白名单应拦截为 400，
// 避免 |、<、> 等字符经分页/参数反射回页面（a|b 多权限运算已在单元测试覆盖）。
ok('竖线 | 被路径白名单拦截 → 400', $r['code'] === 400, 'code='.$r['code'].' body='.$r['body']);

/* 5. 无权限 */
$r = req('acl/admin');
ok('普通用户访问 admin → 403', $r['code'] === 403, 'code='.$r['code'].' body='.$r['body']);

/* 6. CSRF */
$r = req('acl/form', array('title' => 'hello'));
ok('无 token 提交 → 403', $r['code'] === 403, 'code='.$r['code'].' body='.$r['body']);
$r = req('acl/form', array('_token' => $tok, 'title' => 'hello'));
ok('带正确 token 提交 → 200', $r['code'] === 200, 'code='.$r['code'].' body='.$r['body']);
ok('参数回传正确', isset(json($r)['data']['title']) && json($r)['data']['title'] === 'hello', $r['body']);
$r = req('acl/form', array('_token' => $tok, 'title' => 'again'));
ok('token 重复使用 → 403', $r['code'] === 403, 'code='.$r['code'].' body='.$r['body']);
$r = req('acl/form', array('_token' => 'deadbeef', 'title' => 'x'));
ok('伪造 token → 403', $r['code'] === 403, 'code='.$r['code'].' body='.$r['body']);

/* 7. 切换 admin */
$r = req('acl/login/admin');
ok('登录 admin → 200', $r['code'] === 200, $r['body']);
$r = req('acl/admin');
ok('admin 访问 → 200', $r['code'] === 200, 'code='.$r['code'].' body='.$r['body']);
$r = req('acl/whoami');
ok('group = admin', isset(json($r)['data']['group']) && json($r)['data']['group'] === 'admin', $r['body']);
ok('admin rights 含 *', isset(json($r)['data']['rights'][0]) && json($r)['data']['rights'][0] === '*', $r['body']);

/* 8. 基类方法不能被 URL 直接调到 */
$r = req('acl/access');
$d = json($r);
ok('acl/access 被拦回 index', isset($d['data']['login']) && $d['data']['login'] === true, $r['body']);

/* 9. 退出 */
$r = req('acl/logout');
ok('退出 → 200', $r['code'] === 200, $r['body']);
$r = req('acl/whoami');
ok('退出后 → 401', $r['code'] === 401, 'code='.$r['code'].' body='.$r['body']);

echo "\n----------------------------------------\n";
echo "通过 {$pass} / ".($pass + $fail)." 项\n";
if($fail > 0){echo "失败 {$fail} 项\n"; exit(1);}
echo "全部通过\n";