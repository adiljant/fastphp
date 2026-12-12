<?php
/**
 * 视图层（布局 / 区块 / 片段）单元测试
 * 运行：php tests/view_test.php
 */
require dirname(__DIR__).'/fastphp/tools/View.php';

/**
 * 模拟控制器：只提供视图转发方法与变量
 */
class FakeOwner {

	public $title    = '关于我们';
	public $author   = 'adiljan';
	public $siteName = 'FastPHP';
	public $intro    = '轻快的实力派';

	public $view;

	public function __construct($root){
		$this->view = new \FastPHP\tools\View($root, 'dir', $this);
	}
	public function layout($name = null){
		if(!is_null($name)){$this->view->setLayout($name);}
		return $this->view;
	}
	public function start($name){$this->view->start($name);return $this;}
	public function stop(){return $this->view->stop();}
	public function section($name, $default = ''){$this->view->section($name, $default);return $this;}
	public function hasSection($name){return $this->view->hasSection($name);}
	public function part($name, array $data = array()){return $this->view->part($name, $data);}
}

$root = __DIR__.'/view_fixtures';
$pass = 0;
$fail = 0;

function check($name, $ok, $extra = ''){
	global $pass, $fail;
	if($ok){$pass++; echo "  [OK]   {$name}\n";}
	else{$fail++; echo "  [FAIL] {$name} {$extra}\n";}
}

echo "视图层测试\n";

/* ---------- 1. 两层布局 + 区块 + 片段 ---------- */
$o  = new FakeOwner($root);
$h1 = $o->view->render('pages/about');
echo "\n[1] 两层布局（about → main → base）\n";
check('渲染成功', $h1 !== false);
check('base 骨架生效', strpos($h1, '<!DOCTYPE html>') === 0);
check('标题区块传递（跨两层）', strpos($h1, '<title>关于我们 - FastPHP</title>') !== false);
check('内容主体进入 base 的 container', strpos($h1, '<div class="container">') !== false);
check('中间布局的 wrap 保留', strpos($h1, '<div class="wrap">') !== false);
check('正文渲染', strpos($h1, '<h1>关于我们</h1>') !== false);
check('控制器变量 $this->author', strpos($h1, '作者：adiljan') !== false);
check('额外变量 $intro', strpos($h1, '轻快的实力派') !== false);
check('片段 partials/nav 被引入', strpos($h1, '<nav class="nav">') !== false);
check('片段里可用控制器变量', strpos($h1, '<span>FastPHP</span>') !== false);
check('scripts 区块进入 base 末尾', strpos($h1, "console.log('about')") !== false);
check('页面里不出现未解析的 PHP', strpos($h1, '<?php') === false);

/* ---------- 2. 单层布局 + 无区块 ---------- */
$o  = new FakeOwner($root);
$h2 = $o->view->render('pages/plain');
echo "\n[2] 单层布局（plain → base，不用区块）\n";
check('渲染成功', $h2 !== false);
check('正文通过 $content 注入', strpos($h2, '<h1>纯静态页</h1>') !== false);
check('没有 wrap（未走 main）', strpos($h2, '<div class="wrap">') === false);
check('标题使用默认值', strpos($h2, '<title>FastPHP</title>') !== false);
check('空区块输出为空', strpos($h2, "console.log('about')") === false);

/* ---------- 3. 直接渲染布局文件 ---------- */
$o  = new FakeOwner($root);
$h3 = $o->view->render('layouts/base');
echo "\n[3] 直接把布局当视图渲染\n";
check('渲染成功', $h3 !== false);
check('骨架完整', strpos($h3, '</html>') !== false);
check('$content 为空时不报错', strpos($h3, '<div class="container">') !== false);

/* ---------- 4. 不存在的视图 ---------- */
$o  = new FakeOwner($root);
$h4 = $o->view->render('pages/nothing');
echo "\n[4] 不存在的视图\n";
check('返回 false 不抛错', $h4 === false);

/* ---------- 5. 连续渲染不串内容 ---------- */
$o   = new FakeOwner($root);
$h5a = $o->view->render('pages/about');
$h5b = $o->view->render('pages/plain');
echo "\n[5] 同一实例连续渲染\n";
check('第一次含 about 内容', strpos($h5a, '作者：adiljan') !== false);
check('第二次不含 about 残留', strpos($h5b, '作者：adiljan') === false);
check('第二次标题不残留', strpos($h5b, '关于我们 - FastPHP') === false);

echo "\n结果：{$pass} 通过，{$fail} 失败\n";
exit($fail > 0 ? 1 : 0);