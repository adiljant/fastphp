<?php
/**
 * 自建 Session Store + 驱动接口 严格测试
 * 覆盖：CRUD、前缀隔离、跨请求持久化、精确过期、滑动续期、GC、
 *       CacheDriver、JSON/PHP 序列化、防路径穿越、防会话固定、空会话不落盘、
 *       自定义驱动注入、并发文件锁、零原生 $_SESSION 依赖
 */
define('FP_SHOWERROR', false);
define('FP_DEBUG', false);
$fpRoot = dirname(__DIR__);
define('FP_IN', $fpRoot . '/fastphp/');
define('FP_ROOT', $fpRoot);
define('FP_DS', DIRECTORY_SEPARATOR);
define('FP_PATH', $fpRoot . '/app');

require $fpRoot . '/fastphp/functions.php';

$pass = 0; $fail = 0;
function ok($name, $cond, $detail = ''){
	global $pass, $fail;
	if($cond){
		echo "[ OK ] $name\n";
		$pass++;
	}else{
		echo "[FAIL] $name" . ($detail !== '' ? " -> $detail" : '') . "\n";
		$fail++;
	}
}

$tmpBase = sys_get_temp_dir() . '/fp_sess_store_test_' . uniqid();
$fileDir = $tmpBase . '/files';
$cacheDir = $tmpBase . '/cache';
@mkdir($fileDir, 0750, true);
@mkdir($cacheDir, 0750, true);

function rrmdir($dir){
	if(!is_dir($dir)){return;}
	foreach(scandir($dir) as $item){
		if($item === '.' || $item === '..'){continue;}
		$p = $dir . '/' . $item;
		if(is_dir($p)){rrmdir($p);}else{@unlink($p);}
	}
	@rmdir($dir);
}

try {
	// 1. 基础 CRUD + 零原生 $_SESSION
	$store = new \fast\session\Store(array(
		'type' => 'file',
		'save_path' => $fileDir,
		'expire' => 60,
		'lifetime' => 0,
		'serialize' => 'json',
		'gc_probability' => 0,
	));
	$store->start();
	ok('未触发原生 session_start', session_status() === PHP_SESSION_NONE);
	ok('Store 已启动', $store->isStarted() === true);
	$sid = $store->getId();
	ok('CSPRNG ID 长度合法 (32 hex)', (bool)preg_match('/^[a-f0-9]{32}$/', $sid), $sid);

	$store->set('uid', 1001);
	$store->set(array('name' => 'alice', 'roles' => array('admin', 'editor')));
	ok('get 整数', $store->get('uid') === 1001);
	ok('get 数组', $store->get('roles') === array('admin', 'editor'));
	ok('get 默认值', $store->get('missing', 'fallback') === 'fallback');
	ok('has 存在', $store->has('name') === true && $store->has('missing') === false);
	$store->flash('notice', 'saved');
	ok('flash 首次可读', $store->get('notice') === 'saved');
	ok('flash 读后消失', $store->has('notice') === false);
	$store->set('temp', 'x');
	ok('pull 取后删除', $store->pull('temp') === 'x' && !$store->has('temp'));
	$all = $store->all();
	ok('all 隐藏 __fp_expire', !array_key_exists('__fp_expire', $all));
	ok('save() 成功落盘', $store->save() === true);

	// 2. 跨请求持久化（新 Store 实例读取同一 ID）
	$store2 = new \fast\session\Store(array(
		'type' => 'file',
		'save_path' => $fileDir,
		'expire' => 60,
		'serialize' => 'json',
		'gc_probability' => 0,
	));
	$store2->start($sid);
	ok('跨请求读取 uid', $store2->get('uid') === 1001);
	ok('跨请求读取 name', $store2->get('name') === 'alice');
	ok('跨请求读取 roles', $store2->get('roles') === array('admin', 'editor'));

	// 3. 前缀隔离与 clear()
	$pStore = new \fast\session\Store(array(
		'type' => 'file',
		'save_path' => $fileDir,
		'prefix' => 'admin_',
		'expire' => 60,
		'gc_probability' => 0,
	));
	$pStore->start();
	$pStore->set('uid', 7);
	$pStore->flash('msg', 'hi');
	$pStore->setRaw('uid', 99);
	ok('prefix 不影响 setRaw', $pStore->get('uid') === 7 && $pStore->getRaw('uid') === 99);
	$pStore->clear();
	ok('clear 仅清前缀键与 flash', !$pStore->has('uid') && !$pStore->has('msg') && $pStore->getRaw('uid') === 99);
	$pStore->destroy();

	// 4. regenerate(true) 防会话固定攻击
	$oldId = $store2->getId();
	$store2->regenerate(true);
	$newId = $store2->getId();
	$store2->save();
	ok('regenerate 生成新 ID', $newId !== $oldId && \fast\session\Store::isValidId($newId));
	ok('regenerate(true) 删除旧文件', $store2->getDriver()->read($oldId) === '');
	$store3 = new \fast\session\Store(array(
		'type' => 'file',
		'save_path' => $fileDir,
		'expire' => 60,
		'gc_probability' => 0,
	));
	$store3->start($newId);
	ok('新 ID 保留会话数据', $store3->get('uid') === 1001);

	// 5. destroy() 删除服务端数据
	$store3->destroy();
	ok('destroy 后文件已删除', $store3->getDriver()->read($newId) === '');
	ok('destroy 后未启动', $store3->isStarted() === false);

	// 6. 空会话不制造垃圾文件
	$emptyBefore = count(glob($fileDir . '/fpsess_*') ?: array());
	$emptyStore = new \fast\session\Store(array(
		'type' => 'file',
		'save_path' => $fileDir,
		'expire' => 60,
		'gc_probability' => 0,
	));
	$emptyStore->start();
	$emptyStore->save();
	$emptyAfter = count(glob($fileDir . '/fpsess_*') ?: array());
	ok('空会话不落盘', $emptyAfter === $emptyBefore);

	// 7. 服务端精确过期 + GC
	$expStore = new \fast\session\Store(array(
		'type' => 'file',
		'save_path' => $fileDir,
		'expire' => 1,
		'gc_probability' => 0,
	));
	$expStore->start();
	$expId = $expStore->getId();
	$expStore->set('k', 'soon_gone');
	$expStore->save();
	sleep(2);
	$expCheck = new \fast\session\Store(array(
		'type' => 'file',
		'save_path' => $fileDir,
		'expire' => 1,
		'gc_probability' => 0,
	));
	$expCheck->start($expId);
	ok('过期后读不到数据', $expCheck->get('k') === null);
	ok('过期后自动换新 ID', $expCheck->getId() !== $expId);

	// GC 测试：直接通过驱动写入一个 1 秒过期会话 + 一个长期会话
	$fd = new \fast\session\FileDriver(array('path' => $fileDir));
	$gcOld = str_repeat('a', 32);
	$gcNew = str_repeat('b', 32);
	$fd->write($gcOld, json_encode(array('v' => 1)), 1);
	$fd->write($gcNew, json_encode(array('v' => 2)), 300);
	sleep(2);
	$deleted = $fd->gc(1);
	ok('GC 清理过期文件', $deleted >= 1 && $fd->read($gcOld) === '' && $fd->read($gcNew) !== '');
	$fd->delete($gcNew);

	// 8. 滑动续期（活跃请求刷新 TTL）
	$slStore = new \fast\session\Store(array(
		'type' => 'file',
		'save_path' => $fileDir,
		'expire' => 2,
		'gc_probability' => 0,
	));
	$slStore->start();
	$slId = $slStore->getId();
	$slStore->set('alive', 1);
	$slStore->save();
	sleep(1);
	$slMid = new \fast\session\Store(array(
		'type' => 'file',
		'save_path' => $fileDir,
		'expire' => 2,
		'gc_probability' => 0,
	));
	$slMid->start($slId);
	ok('滑动续期前仍存活', $slMid->get('alive') === 1);
	$slMid->save(); // 刷新 expireAt = now + 2
	sleep(1);
	sleep(1);
	// 共过去 ~3s (> 初始 2s)，但距上次 save 仅 ~2s -> 检查更稳妥用 expire=3 做 2s+save+2s
	$sl2 = new \fast\session\Store(array(
		'type' => 'file',
		'save_path' => $fileDir,
		'expire' => 3,
		'gc_probability' => 0,
	));
	$sl2->start();
	$sl2Id = $sl2->getId();
	$sl2->set('alive', 'yes');
	$sl2->save();
	sleep(2);
	$sl2Mid = new \fast\session\Store(array('type' => 'file', 'save_path' => $fileDir, 'expire' => 3, 'gc_probability' => 0));
	$sl2Mid->start($sl2Id);
	$sl2Mid->save(); // 续期到 t=5
	sleep(2);        // 当前 t=4 (> 初始 t=3，但 < 续期 t=5)
	$sl2End = new \fast\session\Store(array('type' => 'file', 'save_path' => $fileDir, 'expire' => 3, 'gc_probability' => 0));
	$sl2End->start($sl2Id);
	ok('滑动续期生效（超过初始 TTL 仍存活）', $sl2End->get('alive') === 'yes');
	$sl2End->destroy();

	// 9. CacheDriver（复用 FileCacher）
	$cacher = \fast\tools\caches\FileCacher::getInstance(array('cacheDir' => $cacheDir));
	$cDriver = new \fast\session\CacheDriver(array('cacher' => $cacher));
	$cStore = new \fast\session\Store(array('expire' => 60, 'gc_probability' => 0), $cDriver);
	$cStore->start();
	$cId = $cStore->getId();
	$cStore->set('from_cache', 'ok');
	$cStore->save();
	$cStore2 = new \fast\session\Store(array('expire' => 60, 'gc_probability' => 0), $cDriver);
	$cStore2->start($cId);
	ok('CacheDriver 跨请求读取', $cStore2->get('from_cache') === 'ok');
	$cStore2->destroy();
	ok('CacheDriver destroy 后清除', $cDriver->read($cId) === '');

	// 10. 序列化模式：php（stdClass 允许）
	$phpStore = new \fast\session\Store(array(
		'type' => 'file',
		'save_path' => $fileDir,
		'expire' => 60,
		'serialize' => 'php',
		'gc_probability' => 0,
	));
	$phpStore->start();
	$phpId = $phpStore->getId();
	$obj = new stdClass();
	$obj->n = 42;
	$phpStore->set('obj', $obj);
	$phpStore->save();
	$phpStore2 = new \fast\session\Store(array(
		'type' => 'file',
		'save_path' => $fileDir,
		'expire' => 60,
		'serialize' => 'php',
		'gc_probability' => 0,
	));
	$phpStore2->start($phpId);
	$got = $phpStore2->get('obj');
	ok('php 序列化支持 stdClass', is_object($got) && $got->n === 42);
	$phpStore2->destroy();

	// 11. 安全：路径穿越 ID 拦截
	$badIds = array('../../etc/passwd', '../evil', 'short', "valid\0id1234567890", str_repeat('x', 200));
	$allBlocked = true;
	foreach($badIds as $bid){
		if(\fast\session\Store::isValidId($bid)){$allBlocked = false;}
		if($fd->write($bid, 'hack', 60) !== false){$allBlocked = false;}
		if($fd->read($bid) !== ''){$allBlocked = false;}
		if($fd->delete($bid) !== false){$allBlocked = false;}
	}
	ok('非法 / 路径穿越 ID 全部拦截', $allBlocked);

	// 12. Cookie 参数（lifetime=null 跟随 expire）
	$ckStore = new \fast\session\Store(array('expire' => 3600, 'lifetime' => null));
	$cp = $ckStore->cookieParams();
	ok('Cookie HttpOnly=true', $cp['httponly'] === true);
	ok('Cookie SameSite=Lax', $cp['samesite'] === 'Lax');
	ok('Cookie lifetime=null 跟随 expire', $cp['lifetime'] === 3600);

	// 13. 自定义 DriverInterface 注入
	$memDriver = new class implements \fast\session\DriverInterface {
		public $bag = array();
		public function read($id){ return isset($this->bag[$id]) ? $this->bag[$id] : ''; }
		public function write($id, $data, $expire){ $this->bag[$id] = $data; return true; }
		public function delete($id){ unset($this->bag[$id]); return true; }
		public function gc($maxLifetime){ return 0; }
	};
	$mStore = new \fast\session\Store(array('expire' => 60, 'gc_probability' => 0), $memDriver);
	$mStore->start();
	$mStore->set('mem', 'yes');
	$mStore->save();
	ok('自定义驱动写入生效', isset($memDriver->bag[$mStore->getId()]));

	// 14. FileDriver 并发读写压力测试（20 个并行进程）
	$concId = str_repeat('c', 32);
	$workerCode = '<?php require ' . var_export($fpRoot . '/fastphp/session/DriverInterface.php', true) . ';'
		. 'require ' . var_export($fpRoot . '/fastphp/session/FileDriver.php', true) . ';'
		. '$d = new fast\\session\\FileDriver(array("path" => ' . var_export($fileDir, true) . '));'
		. '$id = ' . var_export($concId, true) . ';'
		. 'for($i=0;$i<25;$i++){'
		. '  $ok = $d->write($id, json_encode(array("pid"=>getmypid(),"i"=>$i)), 60);'
		. '  if(!$ok){fwrite(STDERR,"write fail\n"); exit(2);}'
		. '  $r = $d->read($id);'
		. '  $arr = json_decode($r, true);'
		. '  if(!is_array($arr) || !isset($arr["pid"])){fwrite(STDERR,"corrupt: $r\n"); exit(3);}'
		. '}';
	$workerFile = $tmpBase . '/worker.php';
	file_put_contents($workerFile, $workerCode);
	$procs = array();
	for($p = 0; $p < 20; $p++){
		$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($workerFile);
		$procs[] = proc_open($cmd, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes[$p]);
	}
	$concErrors = 0;
	for($p = 0; $p < 20; $p++){
		stream_get_contents($pipes[$p][1]);
		$err = stream_get_contents($pipes[$p][2]);
		fclose($pipes[$p][1]);
		fclose($pipes[$p][2]);
		$rc = proc_close($procs[$p]);
		if($rc !== 0 || $err !== ''){$concErrors++;}
	}
	ok('FileDriver 20 进程 × 25 轮并发无损坏', $concErrors === 0, "errors=$concErrors");
	$fd->delete($concId);

	// 15. reset() 清理常驻内存态
	\fast\Session::init(array('type' => 'file', 'save_path' => $fileDir, 'expire' => 60, 'gc_probability' => 0));
	\fast\Session::set('sw', 'req1');
	ok('reset 前读到 req1', \fast\Session::get('sw') === 'req1');
	\fast\Session::reset();
	ok('reset 后状态已清空', \fast\Session::started() === false);

} finally {
	rrmdir($tmpBase);
}

echo "----------------------------\n";
echo "Session Store 测试: 通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail > 0 ? 1 : 0);
