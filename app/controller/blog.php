<?php
namespace app\controller;
/*
 * 博客示例控制器
 * 文章就是 app/data/posts/*.md 里的一个文件，文件名即 URL 段，第一行 # 即标题。
 *
 * 访问：
 *   ?pathInfo=blog          列表
 *   ?pathInfo=blog/show/welcome   详情
 *
 * 只依赖 Markdown 解析与文件读取，不需要数据库；换成读库时把 posts() 换掉即可。
 */
class Blog extends Base{

	private $dir;

	public function __init(){
		parent::__init();
		$this->dir = FP_PATH.'/data/posts';
	}

	/** 文章列表 */
	public function index(){
		$posts = array();
		foreach((array)glob($this->dir.'/*.md') as $file){
			$name = basename($file, '.md');
			$src  = (string)file_get_contents($file);
			$posts[] = array(
				'name'    => $name,
				'title'   => $this->titleOf($src, $name),
				'summary' => markdown()->excerpt($src, 110),
				'date'    => date('Y-m-d', filemtime($file)),
			);
		}
		// 新的在前
		usort($posts, function($a, $b){
			return strcmp($a['date'], $b['date']) * -1;
		});
		$this->assign('title', '博客 · FastPHP '.FP_VERSION);
		$this->assign('posts', $posts);
	}

	/** 文章详情（路径参数从 $this->gets 取，框架按 ?pathInfo=blog/show/welcome 切段） */
	public function show(){
		$name = isset($this->gets[0]) ? $this->gets[0] : '';
		// 只允许字母数字下划线横线，挡掉 ../ 之类的路径穿越
		if(!preg_match('/^[A-Za-z0-9_-]+$/', (string)$name)){
			$this->error('文章地址不合法', '?pathInfo=blog', 404);
		}
		$file = $this->dir.'/'.$name.'.md';
		if(!is_file($file)){
			$this->error('文章不存在', '?pathInfo=blog', 404);
		}
		$src = (string)file_get_contents($file);

		$md  = markdown();
		$html = $md->parse($src);   // 解析一次
		$toc  = $md->toc();         // 复用上面收集的标题

		$this->assign(array(
			'title'   => $this->titleOf($src, $name),
			'content' => $html,
			'toc'     => $toc,
			'date'    => date('Y-m-d', filemtime($file)),
			'fileName' => $name
		));
	}

	/** 取第一行 # 作为标题，没有就用文件名 */
	private function titleOf($src, $fallback){
		if(preg_match('/^ {0,3}#[ \t]+(.+)$/m', $src, $m)){
			return trim($m[1]);
		}
		return $fallback;
	}
}
