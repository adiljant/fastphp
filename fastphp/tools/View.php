<?php
/**
 * 视图引擎（原生 PHP，无模板语法）
 * ------------------------------------------------------------------
 * 只用 include 与输出缓冲，不引入任何模板引擎。
 *
 * 一、布局
 *   控制器：protected $layout = 'main';        // 全局默认布局
 *   模板里：<?php $this->layout('main'); ?>    // 单页指定
 *   布局文件放在 app/views/layouts/ 下，布局里用下面任一方式取内容：
 *     <?php $this->section('content'); ?>      有区块时输出区块
 *     <?php echo $content; ?>                  没有分块时输出整页
 *
 * 二、区块（模板继承）
 *   子模板：<?php $this->start('content'); ?>
 *                 ... 任意 html/php ...
 *           <?php $this->stop(); ?>
 *   布局：  <?php $this->section('content'); ?>
 *   区块可重复 start/stop，内容会追加；section 支持默认值 section('title', 'FastPHP')
 *
 * 三、片段
 *   <?php $this->part('partials/nav'); ?>
 *   <?php $this->part('widget/user', array('uid' => 1)); ?>
 *
 * 四、变量
 *   控制器 assign 的变量在模板里仍是 $this->变量名，同时也能用 $变量名 直接取。
 */
namespace fast\tools;

class View {

	protected $root;
	protected $type;
	protected $owner;
	protected $blocks  = array();
	protected $stack   = array();
	protected $layout  = null;
	protected $content = '';

	public function __construct($root, $type, $owner){
		$this->root  = rtrim($root, '/\\');
		$this->type  = ($type === 'file') ? 'file' : 'dir';
		$this->owner = $owner;
	}

	public function root(){return $this->root;}

	/* ======================= 布局 ======================= */

	public function setLayout($name){
		$this->layout = $name;
		return $this;
	}

	public function getLayout(){return $this->layout;}

	/* ======================= 区块 ======================= */

	/**
	 * 开始捕获一个区块
	 */
	public function start($name){
		$this->stack[] = (string)$name;
		ob_start();
	}

	/**
	 * 结束捕获；区块同名时会追加
	 */
	public function stop(){
		if(empty($this->stack)){return false;}
		$name = array_pop($this->stack);
		$buf  = ob_get_clean();
		if(isset($this->blocks[$name])){$this->blocks[$name] .= $buf;}
		else{$this->blocks[$name] = $buf;}
		return $name;
	}

	/**
	 * 输出区块；不存在时输出默认值
	 */
	public function section($name, $default = ''){
		// content 是“上一层输出”的便捷通道：没有显式定义同名区块时直接输出它
		if($name === 'content' && !isset($this->blocks['content'])){
			echo $this->content;
			return;
		}
		echo isset($this->blocks[$name]) ? $this->blocks[$name] : $default;
	}

	public function hasSection($name){return isset($this->blocks[$name]);}

	public function blocks(){return $this->blocks;}

	public function content(){return $this->content;}

	/* ======================= 片段 ======================= */

	/**
	 * 引入片段，片段同样能访问控制器的变量与 $this->section()
	 */
	public function part($name, array $data = array()){
		$file = $this->locate($name);
		if(!$file){return false;}
		$this->includeFile($file, $data);
		return true;
	}

	/* ======================= 渲染 ======================= */

	/**
	 * 渲染视图，并按需套一层或多层布局
	 *
	 * @param string $name 视图名：index/index / pages/about / about.php
	 * @param array  $data 额外变量
	 * @return string|false
	 */
	public function render($name, array $data = array()){
		$file = $this->locate($name);
		if(!$file){return false;}
		$layout = $this->layout;          // 保留控制器属性 / 上次 setLayout 指定的布局
		$this->blocks  = array();
		$this->stack   = array();
		$this->layout  = null;            // 模板里可以再声明并覆盖
		$this->content = '';

		$body = $this->capture($file, $data);
		if(is_null($this->layout)){$this->layout = $layout;}
		$guard = 0;
		while(!is_null($this->layout) && $guard++ < 10){
			$layout       = $this->layout;
			$this->layout = null;
			if(!isset($this->blocks['content']) || trim($this->blocks['content']) === ''){
				$this->blocks['content'] = $body;
			}
			$this->content = $body;
			$layoutFile    = $this->locateLayout($layout);
			if(!$layoutFile){break;}
			$body = $this->capture($layoutFile, array());
		}
		return $body;
	}

	/* ======================= 内部 ======================= */

	protected function capture($file, array $data){
		$owner   = $this->owner;
		$vars    = array_merge(get_object_vars($owner), $data);
		// 注意：$content 由框架注入（区块内容），会覆盖模板变量里同名的 content。
		// 想在模板里用自定义的 content 变量，请换一个名字。
		$content = $this->content;
		$fn = function($__file, $__vars, $__content){
			extract($__vars, EXTR_SKIP);
			$content = $__content;
			include $__file;
		};
		$bound = \Closure::bind($fn, $owner, get_class($owner));
		ob_start();
		try{
			$bound($file, $vars, $content);
		}finally{
			// 模板抛异常时也必须收掉缓冲，否则长驻进程（CLI 常驻 / swoole）会持续泄漏
			$html = ob_get_clean();
		}
		return $html;
	}

	protected function includeFile($file, array $data){
		$owner = $this->owner;
		$vars  = array_merge(get_object_vars($owner), $data);
		$fn = function($__file, $__vars){
			extract($__vars, EXTR_SKIP);
			include $__file;
		};
		$bound = \Closure::bind($fn, $owner, get_class($owner));
		$bound($file, $vars);
	}

	/**
	 * 视图名 → 文件路径；找不到时再试 partials/ 目录
	 *
	 * 防路径穿越：$name 来自 display($tplName) / part($name)，
	 * 应用侧若手动传参（如 $this->display($_GET['tpl'])），../../config/db 就能读到
	 * Web 根外的 PHP 文件并 include 执行。这里拦掉 .. 与绝对路径，
	 * 并用 realpath() 复核结果仍在视图根之内。
	 */
	protected function locate($name){
		$name = trim((string)$name, '/\\');
		if($name === ''){return null;}
		// 拦掉 .. 段与盘符 / 绝对路径
		if(strpos($name, '..') !== false){return null;}
		if(preg_match('/^[A-Za-z]:/', $name)){return null;}
		$rel = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $name);
		if(substr($rel, -4) !== '.php'){
			if($this->type === 'file'){
				$rel = str_replace(DIRECTORY_SEPARATOR, '_', $rel).'.php';
			}else{
				$rel .= '.php';
			}
		}
		$file = $this->root.DIRECTORY_SEPARATOR.$rel;
		if(is_file($file) && $this->insideRoot($file)){return $file;}
		$alt = $this->root.DIRECTORY_SEPARATOR.'partials'.DIRECTORY_SEPARATOR.$rel;
		if(is_file($alt) && $this->insideRoot($alt)){return $alt;}
		return null;
	}

	/**
	 * 复核文件真实路径仍在视图根目录内（防符号链接逃逸）
	 */
	protected function insideRoot($file){
		$realRoot = realpath($this->root);
		$realFile = realpath($file);
		if($realRoot === false || $realFile === false){return false;}
		$realRoot = rtrim($realRoot, '/\\').DIRECTORY_SEPARATOR;
		return strpos($realFile, $realRoot) === 0;
	}

	/**
	 * 布局名 → layouts/<name>.php，找不到再按普通视图找
	 */
	protected function locateLayout($name){
		$name = trim((string)$name, '/\\');
		if($name === ''){return null;}
		if(strpos($name, '..') !== false){return null;}
		if(preg_match('/^[A-Za-z]:/', $name)){return null;}
		if(strpos($name, 'layouts/') !== 0 && strpos($name, 'layouts\\') !== 0){
			$file = $this->root.DIRECTORY_SEPARATOR.'layouts'.DIRECTORY_SEPARATOR.$name.'.php';
			if(is_file($file) && $this->insideRoot($file)){return $file;}
		}
		return $this->locate($name);
	}
}