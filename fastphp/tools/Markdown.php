<?php
/**
 * Markdown 解析
 * ------------------------------------------------------------------
 * 纯原生 PHP 实现，不依赖任何扩展或第三方库，适合博客正文、文档页、评论渲染。
 * 只做「Markdown → HTML」，不做富文本编辑器、不做文件存储。
 *
 * 用法：
 *   $md = markdown();                       // 默认值来自 config/markdown.php
 *   $html = $md->parse($text);              // 正文渲染
 *   echo $md->toc();                        // 目录（parse 之后调用，复用标题）
 *   echo $md->excerpt($text, 120);          // 列表页摘要（纯文本截断）
 *   echo $md->html($text);                  // 带 <div class="md-body"> 容器
 *
 *   markdown(array('allowHtml' => true));   // 临时改配置，只影响这一次
 *
 * 支持：
 *   标题（# 与 === / --- 两种写法）、段落、粗体、斜体、删除线、行内代码、
 *   围栏代码块（``` 与 ~~~，可带语言）、缩进代码块、引用（可嵌套）、
 *   有序 / 无序 / 任务列表（可嵌套）、表格（对齐）、链接、图片、自动链接、
 *   分割线、反斜杠转义、HTML 透传（需显式开启）、目录、摘要。
 *
 * 安全：默认把 HTML 全部转义，链接过滤 javascript: / data: 协议；
 *      allowHtml 打开后按原样输出，只应对「作者自己写的内容」开启。
 */

namespace fast\tools;

class Markdown{

	/** 默认配置（config/markdown.php 与构造参数可覆盖） */
	private $opts = array(
		'allowHtml'     => false,   // 是否允许正文里的 HTML 原样输出
		'breaks'        => true,    // 单个换行是否转 <br>（true 更接近博客习惯）
		'headingId'     => 'slug',  // 标题 id：slug（按文字生成）| number（h-1）| none
		'headingPrefix' => '',      // 标题 id 前缀，如 'md-'
		'toc'           => true,    // 是否收集标题供 toc() 使用
		'autoLink'      => true,    // 裸 URL、<http://> 是否自动成链接
		'highlight'     => false,   // 代码块是否做轻量着色（php/js/sql/python 等）
		'xhtml'         => false,   // 自闭合标签是否输出 <br />（老式 XHTML）
		'engine'        => 'auto'   // 解析引擎：auto（PHP>=7.4且有mbstring优先用 league/commonmark）| commonmark | native
	);

	/** 解析过程中收集的标题：level / id / text */
	private $headings = array();

	/** 标题 slug 去重计数 */
	private $slugCount = array();

	/** @var array<string, object> 缓存 CommonMark 转换器实例 */
	private static $cmConverters = array();

	public function __construct($config = array()){
		// 默认值来自 config/markdown.php（全局）与 <应用>/config/markdown.php（覆盖）
		$conf = self::frameworkConfig();
		if(!empty($conf)){$this->opts = array_merge($this->opts, $conf);}
		if(is_array($config) && !empty($config)){$this->opts = array_merge($this->opts, $config);}
	}

	/** 当前生效的配置（$key 为空返回全部） */
	public function option($key = null){
		if(is_null($key)){return $this->opts;}
		return array_key_exists($key, $this->opts) ? $this->opts[$key] : null;
	}

	/** 读框架配置（CLI 或未加载配置时返回空数组） */
	private static function frameworkConfig(){
		if(!function_exists('sc')){return array();}
		try{
			$conf = sc('markdown');
			return is_array($conf) ? $conf : array();
		}catch(\Throwable $e){
			return array();
		}
	}

	/** 允许直接当函数用：$md($text) */
	public function __invoke($text){
		return $this->parse($text);
	}

	/* ------------------------------------------------------------------ 对外入口 */

	/**
	 * 解析为 HTML
	 * @param $text Markdown 原文
	 * @return string
	 */
	public function parse($text){
		$this->headings = array();
		$this->slugCount = array();
		$text = str_replace(array("\r\n", "\r"), "\n", (string)$text);
		// 去掉 UTF-8 BOM，避免首个标题被当成正文
		if(substr($text, 0, 3) === "\xEF\xBB\xBF"){$text = substr($text, 3);}
		if($text === ''){return '';}
		if($this->useCommonMark()){
			return $this->parseCommonMark($text);
		}
		return trim($this->blocks($text));
	}

	/** 判断当前是否启用内置 league/commonmark 2.x 引擎 */
	public function useCommonMark(){
		$engine = isset($this->opts['engine']) ? strtolower((string)$this->opts['engine']) : 'auto';
		if($engine === 'native'){return false;}
		if(PHP_VERSION_ID < 70400 || !extension_loaded('mbstring')){return false;}
		$autoload = __DIR__.'/lib/commonmark/autoload.php';
		if(!class_exists('League\\CommonMark\\GithubFlavoredMarkdownConverter', false)){
			if(!is_file($autoload)){return false;}
			require_once $autoload;
		}
		return class_exists('League\\CommonMark\\GithubFlavoredMarkdownConverter');
	}

	/** 使用 league/commonmark 2.x 解析，并衔接标题 ID / TOC / 轻量代码着色 / URL 兜底 */
	private function parseCommonMark($text){
		$xhtml = !empty($this->opts['xhtml']) ? ' /' : '';
		$allowHtml = !empty($this->opts['allowHtml']);
		$config = array(
			'html_input'         => $allowHtml ? 'allow' : 'escape',
			'allow_unsafe_links' => false,
			'renderer'           => array(
				'soft_break' => !empty($this->opts['breaks']) ? '<br'.$xhtml.'>' : "\n",
			),
		);
		$ckey = ($allowHtml ? '1' : '0').(!empty($this->opts['breaks']) ? '1' : '0').$xhtml;
		if(!isset(self::$cmConverters[$ckey])){
			self::$cmConverters[$ckey] = new \League\CommonMark\GithubFlavoredMarkdownConverter($config);
		}
		$html = self::$cmConverters[$ckey]->convert($text)->getContent();
		$self = $this;

		// 为标题注入 id 并收集供 toc() 使用
		$collect = !empty($this->opts['toc']) || (isset($this->opts['headingId']) && $this->opts['headingId'] !== 'none');
		if($collect){
			$html = preg_replace_callback('~<h([1-6])>(.*?)</h\1>~s', function($m) use ($self){
				$level = (int)$m[1];
				$inner = $m[2];
				$plain = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
				$id = $self->headingId($plain, $level);
				if($id !== '' && !empty($self->opts['toc'])){
					$self->headings[] = array('level' => $level, 'id' => $id, 'text' => $plain);
				}
				$attr = $id !== '' ? ' id="'.$self->attr($id).'"' : '';
				return '<h'.$level.$attr.'>'.$inner.'</h'.$level.'>';
			}, $html);
		}

		// 可选轻量代码高亮（保持与 native 引擎一致）
		if(!empty($this->opts['highlight'])){
			$html = preg_replace_callback('~<pre><code(?: class="language-([A-Za-z0-9_+-]+)")?>(.*?)</code></pre>~s', function($m) use ($self){
				$lang = isset($m[1]) ? strtolower($m[1]) : '';
				$raw  = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
				return $self->codeBlock($raw, $lang);
			}, $html);
		}

		// URL 协议二次兜底（拦截 blob: / filesystem: / file: / data:image/svg+xml）
		$html = preg_replace_callback('~\b(href|src)="([^"]*)"~i', function($m) use ($self){
			$attr = strtolower($m[1]);
			$url  = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
			$safe = $self->safeUrl($url, $attr === 'src');
			return $m[1].'="'.$self->attr($safe).'"';
		}, $html);

		// 默认 xhtml=false 时将自闭合空标签统一为 HTML5 形态
		if($xhtml === ''){
			$html = preg_replace('~<(br|hr|img|input)\b([^>]*?)\s*/>~i', '<$1$2>', $html);
		}
		return trim($html);
	}

	/**
	 * 渲染并套上容器，博客页一行搞定
	 * @param $text  Markdown 原文
	 * @param $class 容器 class
	 */
	public function html($text, $class = 'md-body'){
		$class = preg_replace('/[^a-zA-Z0-9 _-]/', '', $class);
		$body  = $this->parse($text);
		return '<div class="'.$class.'">'."\n".$body."\n".'</div>';
	}

	/**
	 * 目录
	 * @param $text  传入原文则先解析一次；传 null 则复用上一次 parse() 的标题
	 * @param $class 外层 class
	 * @return string 没有标题时返回空字符串
	 */
	public function toc($text = null, $class = 'md-toc'){
		if(!is_null($text)){$this->parse($text);}
		if(empty($this->headings)){return '';}
		$items = array();
		$min   = 6;
		foreach($this->headings as $h){
			if($h['id'] === ''){continue;}
			$items[] = $h;
			if($h['level'] < $min){$min = $h['level'];}
		}
		if(empty($items)){return '';}

		$class = preg_replace('/[^a-zA-Z0-9 _-]/', '', $class);
		$out   = '<ul class="'.$class.'">';
		$level = 1;
		$first = true;
		foreach($items as $h){
			$l = $h['level'] - $min + 1;
			if($first){
				$level = $l;
				$first = false;
				$out  .= '<li><a href="#'.$h['id'].'">'.$h['text'].'</a>';
				continue;
			}
			if($l > $level){
				while($l > $level){$out .= '<ul>'; $level++;}
			}elseif($l < $level){
				while($l < $level){$out .= '</li></ul>'; $level--;}
				$out .= '</li>';
			}else{
				$out .= '</li>';
			}
			$out .= '<li><a href="#'.$h['id'].'">'.$h['text'].'</a>';
		}
		$out .= '</li>';
		while($level > 1){$out .= '</ul></li>'; $level--;}
		$out .= '</ul>';
		return $out;
	}

	/** 已收集的标题（parse 之后） */
	public function headings(){
		return $this->headings;
	}

	/**
	 * 摘要：去掉标记后的纯文本截断，列表页直接用
	 * @param $text   原文
	 * @param $len    保留字符数（按 UTF-8 字符算，中文按 1 个）
	 * @param $suffix 截断后缀
	 */
	public function excerpt($text, $len = 120, $suffix = '…'){
		$t = $this->plain($text);
		if(function_exists('mb_strlen') && function_exists('mb_substr')){
			if(mb_strlen($t, 'UTF-8') <= $len){return $t;}
			return mb_substr($t, 0, $len, 'UTF-8').$suffix;
		}
		if(strlen($t) <= $len){return $t;}
		return substr($t, 0, $len).$suffix;
	}

	/**
	 * 纯文本：去代码块、去标记、去标签、压空白
	 * @param $text 原文
	 */
	public function plain($text){
		$t = str_replace(array("\r\n", "\r"), "\n", (string)$text);
		$t = preg_replace('@^ {0,3}(`{3,}|~{3,})[^\n]*\n[\s\S]*?^ {0,3}\1@m', ' ', $t);
		$t = preg_replace('/!\[[^\]]*\]\([^)]*\)/u', ' ', $t);
		$t = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $t);
		$t = preg_replace('/^ {0,3}#{1,6}\s*/m', '', $t);
		$t = preg_replace('/^ {0,3}>\s?/m', '', $t);
		$t = preg_replace('/^ {0,3}[-+*]\s+/m', '', $t);
		$t = preg_replace('/^ {0,3}\d{1,9}[.)]\s+/m', '', $t);
		$t = preg_replace('/`|[*_~|]/', '', $t);
		$t = strip_tags($t);
		$t = preg_replace('/\s+/u', ' ', $t);
		return trim($t);
	}

	/**
	 * 默认样式：博客里 echo 一次就能看得过去，不需要可不用
	 * @return string CSS 文本（不含 <style> 标签）
	 */
	public static function css(){
		return implode("\n", array(
			'.md-body{font-size:15px;line-height:1.8;color:#24292f;word-wrap:break-word;}',
			'.md-body h1,.md-body h2,.md-body h3,.md-body h4{line-height:1.4;margin:1.6em 0 .6em;font-weight:600;}',
			'.md-body h1{font-size:26px;} .md-body h2{font-size:22px;border-bottom:1px solid #eaecef;padding-bottom:.3em;}',
			'.md-body h3{font-size:18px;} .md-body h4{font-size:16px;}',
			'.md-body p{margin:.8em 0;}',
			'.md-body a{color:#0969da;text-decoration:none;} .md-body a:hover{text-decoration:underline;}',
			'.md-body code{font-family:Consolas,Monaco,monospace;font-size:13px;background:#f3f4f6;padding:2px 5px;border-radius:3px;}',
			'.md-body pre{background:#f8f9fa;border:1px solid #eaecef;border-radius:6px;padding:12px 14px;overflow:auto;}',
			'.md-body pre code{background:none;padding:0;font-size:13px;line-height:1.6;}',
			'.md-body blockquote{margin:.9em 0;padding:.2em 1em;border-left:3px solid #d0d7de;color:#57606a;background:#f9fafb;}',
			'.md-body table{border-collapse:collapse;margin:1em 0;font-size:14px;width:100%;}',
			'.md-body th,.md-body td{border:1px solid #e1e4e8;padding:6px 10px;}',
			'.md-body th{background:#f6f8fa;}',
			'.md-body img{max-width:100%;height:auto;}',
			'.md-body ul,.md-body ol{padding-left:1.6em;margin:.6em 0;}',
			'.md-body li.task{list-style:none;margin-left:-1.2em;}',
			'.md-body hr{border:0;border-top:1px solid #e1e4e8;margin:1.6em 0;}',
			'.md-toc{list-style:none;padding-left:0;font-size:14px;}',
			'.md-toc ul{list-style:none;padding-left:14px;}',
			'.md-toc a{color:#57606a;}',
			'.md-body .tok-com{color:#6a737d;} .md-body .tok-str{color:#032f62;}',
			'.md-body .tok-kw{color:#d73a49;} .md-body .tok-num{color:#005cc5;}',
			'.md-body .tok-var{color:#e36209;} .md-body .tok-tag{color:#22863a;}'
		));
	}

	/* ------------------------------------------------------------------ 块级 */

	/** 逐行扫描，返回块级 HTML */
	private function blocks($text){
		$lines = explode("\n", $text);
		$n     = count($lines);
		$i     = 0;
		$out   = '';
		while($i < $n){
			$line = $lines[$i];
			if(trim($line) === ''){$i++; continue;}

			// 围栏代码块 ``` / ~~~
			if(preg_match('/^ {0,3}(`{3,}|~{3,})[ \t]*([^\s`~]*)/', $line, $m)){
				$out .= $this->parseFence($lines, $i, $m[1], $m[2]);
				continue;
			}

			// HTML 块（需显式开启；只认块级标签，行内的 <b>、<span> 仍留在段落里）
			if($this->opts['allowHtml']){
				if(preg_match('/^ {0,3}<!--/', $line) || (preg_match('/^ {0,3}<([A-Za-z][A-Za-z0-9-]*)\b/', $line, $hm)
					&& in_array(strtolower($hm[1]), $this->htmlBlockTags(), true))){
					$buf = array();
					while($i < $n && trim($lines[$i]) !== ''){$buf[] = $lines[$i]; $i++;}
					$out .= implode("\n", $buf)."\n";
					continue;
				}
			}

			// 引用
			if(preg_match('/^ {0,3}>/', $line)){
				$out .= $this->parseQuote($lines, $i);
				continue;
			}

			// 缩进代码块（tab 或 4 空格）
			if(preg_match('/^(?:\t| {4})/', $line)){
				$code = array();
				while($i < $n){
					$l = $lines[$i];
					if(trim($l) === ''){$code[] = ''; $i++; continue;}
					if(preg_match('/^(?:\t| {4})/', $l)){
						$code[] = preg_replace('/^(?:\t| {4})/', '', $l);
						$i++;
						continue;
					}
					break;
				}
				while(!empty($code) && end($code) === ''){array_pop($code);}
				$out .= $this->codeBlock(implode("\n", $code), '')."\n";
				continue;
			}

			// ATX 标题 # ～ ######
			if(preg_match('/^ {0,3}(#{1,6})(?:[ \t]+(.*?))?[ \t]*#*[ \t]*$/u', $line, $m)){
				$out .= $this->heading(strlen($m[1]), isset($m[2]) ? $m[2] : '');
				$i++;
				continue;
			}

			// Setext 标题：下一行全是 = 或 -
			if(isset($lines[$i + 1]) && preg_match('/^ {0,3}(=+|-+)[ \t]*$/u', $lines[$i + 1], $sm) && !$this->isBlockStart($lines, $i)){
				$out .= $this->heading($sm[1][0] === '=' ? 1 : 2, trim($line));
				$i += 2;
				continue;
			}

			// 分割线
			if(preg_match('/^ {0,3}(?:(?:\*[ \t]*){3,}|(?:-[ \t]*){3,}|(?:_[ \t]*){3,})$/u', $line)){
				$out .= '<hr'.($this->opts['xhtml'] ? ' /' : '').">\n";
				$i++;
				continue;
			}

			// 列表
			if(preg_match('/^ {0,3}([-+*]|\d{1,9}[.)])[ \t]+/', $line)){
				$out .= $this->parseList($lines, $i);
				continue;
			}

			// 表格
			if($this->isTableStart($lines, $i)){
				$out .= $this->parseTable($lines, $i);
				continue;
			}

			// 段落
			$para = array($line);
			$i++;
			while($i < $n && trim($lines[$i]) !== '' && !$this->isBlockStart($lines, $i)){
				$para[] = $lines[$i];
				$i++;
			}
			$out .= '<p>'.$this->inline(implode("\n", $para)).'</p>'."\n";
		}
		return $out;
	}

	/** 下一行是否开启新块（段落收集时用来断行） */
	private function isBlockStart($lines, $i){
		if(!isset($lines[$i])){return false;}
		$l = $lines[$i];
		if(preg_match('/^ {0,3}(`{3,}|~{3,})/', $l)){return true;}
		if(preg_match('/^ {0,3}#{1,6}[ \t]/', $l)){return true;}
		if(preg_match('/^ {0,3}>/', $l)){return true;}
		if(preg_match('/^ {0,3}([-+*]|\d{1,9}[.)])[ \t]+/', $l)){return true;}
		if(preg_match('/^ {0,3}(?:(?:\*[ \t]*){3,}|(?:-[ \t]*){3,}|(?:_[ \t]*){3,})$/u', $l)){return true;}
		if($this->isTableStart($lines, $i)){return true;}
		return false;
	}

	/** HTML 块级标签白名单 */
	private function htmlBlockTags(){
		return array('address','article','aside','blockquote','details','div','dl','fieldset','figure','footer','form',
			'h1','h2','h3','h4','h5','h6','header','hr','iframe','li','main','nav','ol','p','pre','section','table',
			'tbody','thead','tr','ul','video','audio','img','script','style');
	}

	/** 围栏代码块 */
	private function parseFence($lines, & $i, $fence, $lang){
		$n    = count($lines);
		$len  = strlen($fence);
		$char = $fence[0];
		$code = array();
		$i++; // 跨过开始行
		while($i < $n){
			$l = $lines[$i];
			if(preg_match('/^ {0,3}(`{3,}|~{3,})[ \t]*$/u', $l, $cm) && $cm[1][0] === $char && strlen($cm[1]) >= $len){
				$i++;
				break;
			}
			$code[] = $l;
			$i++;
		}
		return $this->codeBlock(implode("\n", $code), $lang)."\n";
	}

	/** 引用（可嵌套） */
	private function parseQuote($lines, & $i){
		$n   = count($lines);
		$buf = array();
		while($i < $n){
			$l = $lines[$i];
			if(preg_match('/^ {0,3}>[ \t]?(.*)$/u', $l, $m)){
				$buf[] = $m[1];
				$i++;
				continue;
			}
			if(trim($l) === ''){
				// 空行后仍是引用才继续，否则引用结束
				if(isset($lines[$i + 1]) && preg_match('/^ {0,3}>/', $lines[$i + 1])){
					$buf[] = '';
					$i++;
					continue;
				}
				break;
			}
			// 懒续行：只有紧跟在非空引用行之后、且不是块起始才行
			if(!empty($buf) && trim(end($buf)) !== '' && !$this->isBlockStart($lines, $i)){
				$buf[] = $l;
				$i++;
				continue;
			}
			break;
		}
		return '<blockquote>'."\n".$this->blocks(implode("\n", $buf))."\n".'</blockquote>'."\n";
	}

	/** 列表（有序 / 无序 / 任务，可嵌套） */
	private function parseList($lines, & $i){
		$n       = count($lines);
		$ordered = false;
		$start   = 1;
		$indent  = 0;
		$items   = array();
		$first   = true;

		while($i < $n){
			$l = $lines[$i];
			if(!preg_match('/^ {0,3}([-+*]|\d{1,9}[.)])[ \t]+(.*)$/u', $l, $m)){break;}
			$ind = strspn($l, ' ');
			if(!$first && ((bool)preg_match('/^\d/', $m[1]) !== $ordered)){
				break; // 有序与无序不能在同一个列表里混着算
			}
			if($first){
				$indent  = $ind;
				$ordered = !preg_match('/^[-+*]/', $m[1]);
				$start   = $ordered ? (int)$m[1] : 1;
				$first   = false;
			}elseif($ind > $indent + 1 || $ind < $indent){
				break; // 更深缩进归上一项内容，更浅归外层
			}
			$contentIndent = $ind + strlen($m[1]) + 1;
			$cur = $m[2];
			$i++;
			while($i < $n){
				$l2 = $lines[$i];
				if(trim($l2) === ''){$cur .= "\n"; $i++; continue;}
				$ind2 = strspn($l2, ' ');
				if($ind2 >= $contentIndent){
					$cur .= "\n".substr($l2, $contentIndent);
					$i++;
					continue;
				}
				if($ind2 > $indent){
					$cur .= "\n".ltrim($l2);
					$i++;
					continue;
				}
				break;
			}
			$items[] = $cur;
		}

		$out = $ordered
			? '<ol'.($start > 1 ? ' start="'.$start.'"' : '').">\n"
			: "<ul>\n";
		foreach($items as $item){
			$task    = false;
			$hasTask = false;
			if(preg_match('/^\[([ xX])\][ \t]+/', $item, $tm)){
				$hasTask = true;
				$task    = strtolower($tm[1]) === 'x';
				$item    = substr($item, strlen($tm[0]));
			}
			$inner = trim($this->blocks($item));
			// 紧凑列表：首段不进 <p>，后面还有子列表时同样只留文字
			if(substr($inner, 0, 3) === '<p>'){
				$end = strpos($inner, '</p>');
				if($end !== false){
					$inner = substr($inner, 3, $end - 3).ltrim(substr($inner, $end + 4), "\n");
				}
			}
			$out .= '<li'.($hasTask ? ' class="task"' : '').'>';
			if($hasTask){
				$out .= '<input type="checkbox" disabled'.($task ? ' checked' : '').($this->opts['xhtml'] ? ' /' : '').'> ';
			}
			$out .= $inner."</li>\n";
		}
		$out .= $ordered ? "</ol>\n" : "</ul>\n";
		return $out;
	}

	/* ------------------------------------------------------------------ 表格 */

	private function isTableStart($lines, $i){
		if(!isset($lines[$i], $lines[$i + 1])){return false;}
		if(strpos($lines[$i], '|') === false){return false;}
		$sep = trim($lines[$i + 1]);
		if($sep === '' || strpos($sep, '-') === false){return false;}
		$cells = $this->splitRow($sep);
		if(empty($cells)){return false;}
		foreach($cells as $c){
			if(!preg_match('/^:?-{1,}:?$/', $c)){return false;}
		}
		return true;
	}

	private function splitRow($line){
		$line = trim($line);
		if(substr($line, 0, 1) === '|'){$line = substr($line, 1);}
		if(substr($line, -1) === '|'){$line = substr($line, 0, -1);}
		$line = str_replace('\\|', "\x03", $line);
		$row  = explode('|', $line);
		foreach($row as $k => $v){
			$row[$k] = str_replace("\x03", '|', trim($v));
		}
		return $row;
	}

	private function parseTable($lines, & $i){
		$head = $this->splitRow($lines[$i]);
		$sep  = $this->splitRow($lines[$i + 1]);
		$align = array();
		foreach($sep as $k => $c){
			$left  = substr($c, 0, 1) === ':';
			$right = substr($c, -1) === ':';
			$align[$k] = ($left && $right) ? 'center' : ($right ? 'right' : ($left ? 'left' : ''));
		}
		$i += 2;
		$rows = array();
		$n    = count($lines);
		while($i < $n){
			$l = $lines[$i];
			if(trim($l) === '' || strpos($l, '|') === false){break;}
			$rows[] = $this->splitRow($l);
			$i++;
		}

		$cols = count($head);
		$out  = "<table>\n";
		$out .= '<thead><tr>';
		for($c = 0; $c < $cols; $c++){
			$style = !empty($align[$c]) ? ' style="text-align:'.$align[$c].'"' : '';
			$out  .= '<th'.$style.'>'.$this->inline(isset($head[$c]) ? $head[$c] : '').'</th>';
		}
		$out .= "</tr></thead>\n<tbody>\n";
		foreach($rows as $row){
			$out .= '<tr>';
			for($c = 0; $c < $cols; $c++){
				$style = !empty($align[$c]) ? ' style="text-align:'.$align[$c].'"' : '';
				$out  .= '<td'.$style.'>'.$this->inline(isset($row[$c]) ? $row[$c] : '').'</td>';
			}
			$out .= "</tr>\n";
		}
		$out .= "</tbody>\n</table>\n";
		return $out;
	}

	/* ------------------------------------------------------------------ 标题 */

	private function heading($level, $text){
		$text = trim($text);
		$id   = $this->headingId($text, $level);
		$html = $this->inline($text);
		if($this->opts['toc']){
			$this->headings[] = array(
				'level' => $level,
				'id'    => $id,
				'text'  => $html,
				'plain' => $this->plainText($text)
			);
		}
		$attr = $id !== '' ? ' id="'.$id.'"' : '';
		return '<h'.$level.$attr.'>'.$html.'</h'.$level.'>'."\n";
	}

	/** 标题 id：slug / number / none */
	private function headingId($text, $level){
		$mode = (string)$this->opts['headingId'];
		if($mode === 'none'){return '';}
		$prefix = (string)$this->opts['headingPrefix'];
		if($mode === 'number'){
			return $prefix.'h-'.(count($this->headings) + 1);
		}
		$plain = $this->plainText($text);
		$slug  = function_exists('mb_strtolower') ? mb_strtolower($plain, 'UTF-8') : strtolower($plain);
		$slug  = preg_replace('/[^\p{L}\p{N}]+/u', '-', $slug);
		$slug  = trim($slug, '-');
		if($slug === ''){$slug = 'section';}
		if(isset($this->slugCount[$slug])){
			$this->slugCount[$slug]++;
			$slug .= '-'.$this->slugCount[$slug];
		}else{
			$this->slugCount[$slug] = 1;
		}
		return $prefix.$slug;
	}

	/** 去行内标记的纯文字（用于 id、目录、摘要） */
	private function plainText($text){
		$t = preg_replace('/!\[([^\]]*)\]\([^)]*\)/u', '$1', $text);
		$t = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $t);
		$t = preg_replace('/`{1,3}([^`]*?)`{1,3}/u', '$1', $t);
		$t = str_replace(array('**', '__', '~~', '*', '_'), '', $t);
		$t = strip_tags($t);
		return trim($t);
	}

	/* ------------------------------------------------------------------ 代码块 */

	private function codeBlock($code, $lang){
		$lang = preg_replace('/[^a-zA-Z0-9_+-]/', '', (string)$lang);
		$cls  = $lang !== '' ? ' class="language-'.$lang.'"' : '';
		if($this->opts['highlight'] && $lang !== ''){
			$body = $this->highlight($code, $lang);
		}else{
			$body = htmlspecialchars($code, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
		}
		return '<pre><code'.$cls.'>'.$body.'</code></pre>';
	}

	/** 轻量着色：php 用 token_get_all，其它语言用关键字表 */
	private function highlight($code, $lang){
		$lang = strtolower($lang);
		if($lang === 'php' || $lang === 'phtml'){
			return $this->highlightPhp($code);
		}
		return $this->highlightGeneric($code, $lang);
	}

	private function highlightPhp($code){
		$tokens = @token_get_all('<?php '.$code);
		$out    = '';
		$first  = true;
		foreach($tokens as $t){
			if($first){
				$first = false;
				if(is_array($t) && $t[0] === T_OPEN_TAG){continue;}
			}
			if(is_array($t)){
				$text = htmlspecialchars($t[1], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$cls  = $this->phpTokenClass($t[0]);
				if($cls === '' && $t[0] === T_STRING
					&& in_array(strtolower($t[1]), array('true', 'false', 'null', 'self', 'parent'), true)){
					$cls = 'tok-kw';
				}
				$out .= $cls !== '' ? '<span class="'.$cls.'">'.$text.'</span>' : $text;
			}else{
				$out .= htmlspecialchars($t, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
			}
		}
		return $out;
	}

	private function phpTokenClass($id){
		// 用常量名而非常量本身，避免旧版本 PHP 缺 T_ENUM / T_READONLY 时报未定义常量
		$map = array(
			'com' => array('T_COMMENT', 'T_DOC_COMMENT'),
			'str' => array('T_CONSTANT_ENCAPSED_STRING', 'T_ENCAPSED_AND_WHITESPACE'),
			'num' => array('T_LNUMBER', 'T_DNUMBER'),
			'var' => array('T_VARIABLE')
		);
		foreach($map as $cls => $names){
			foreach($names as $name){
				if(defined($name) && constant($name) === $id){return 'tok-'.$cls;}
			}
		}
		$kw = array('T_IF','T_ELSE','T_ELSEIF','T_FOREACH','T_FOR','T_WHILE','T_DO','T_FUNCTION','T_CLASS',
			'T_EXTENDS','T_NEW','T_RETURN','T_PUBLIC','T_PRIVATE','T_PROTECTED','T_STATIC','T_ECHO','T_ARRAY',
			'T_USE','T_NAMESPACE','T_TRY','T_CATCH','T_THROW','T_SWITCH','T_CASE','T_BREAK','T_CONTINUE',
			'T_ISSET','T_EMPTY','T_AS','T_INSTANCEOF','T_ABSTRACT','T_FINAL','T_CONST','T_GLOBAL','T_INCLUDE',
			'T_INCLUDE_ONCE','T_REQUIRE','T_REQUIRE_ONCE','T_DEFAULT','T_LIST','T_PRINT','T_UNSET','T_VAR',
			'T_INTERFACE','T_IMPLEMENTS','T_CLONE','T_YIELD','T_MATCH','T_FN','T_READONLY','T_ENUM');
		foreach($kw as $name){
			if(defined($name) && constant($name) === $id){return 'tok-kw';}
		}
		return '';
	}

	private function highlightGeneric($code, $lang){
		$stash = array();
		$put = function($html) use (& $stash){
			$k = "\x02".count($stash)."\x02";
			$stash[$k] = $html;
			return $k;
		};

		// 先摘出注释与字符串，避免关键字正则误伤
		$code = preg_replace_callback('~(?<![:"\w])(?:\/\/|#)[^\n]*|\/\*[\s\S]*?\*/~u', function($m) use ($put){
			return $put('<span class="tok-com">'.htmlspecialchars($m[0], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8').'</span>');
		}, $code);
		$code = preg_replace_callback('/(["\'`])(?:(?!\1).)*\1/su', function($m) use ($put){
			return $put('<span class="tok-str">'.htmlspecialchars($m[0], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8').'</span>');
		}, $code);

		$code = htmlspecialchars($code, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');

		$kw = $this->keywords($lang);
		if(!empty($kw)){
			$code = preg_replace_callback('/\b('.implode('|', $kw).')\b/i', function($m){
				return '<span class="tok-kw">'.$m[1].'</span>';
			}, $code);
		}
		$code = preg_replace('/\b(\d+(?:\.\d+)?)\b/', '<span class="tok-num">$1</span>', $code);

		$loop = 0;
		while(strpos($code, "\x02") !== false && $loop < 20){
			$code = preg_replace_callback('/\x02(\d+)\x02/', function($m) use (& $stash){
				$k = "\x02".$m[1]."\x02";
				return isset($stash[$k]) ? $stash[$k] : '';
			}, $code);
			$loop++;
		}
		return $code;
	}

	private function keywords($lang){
		$sets = array(
			'php'  => array('function','return','if','else','elseif','foreach','for','while','class','new','public','private','protected','static','echo','array','true','false','null','use','namespace','extends','implements','try','catch','throw','switch','case','break','continue','isset','empty','as','const','global','include','require','fn','match','yield','readonly','enum'),
			'js'   => array('function','var','let','const','return','if','else','for','while','new','this','class','extends','import','export','default','async','await','try','catch','throw','typeof','instanceof','true','false','null','undefined','switch','case','break','continue','of','in'),
			'ts'   => array('function','const','let','interface','type','class','extends','implements','import','export','return','async','await','new','this','public','private','readonly','enum','true','false','null','undefined'),
			'sql'  => array('select','from','where','insert','into','values','update','set','delete','join','left','right','inner','outer','on','group','by','order','limit','offset','as','and','or','not','null','create','table','alter','drop','index','primary','key','default','distinct','count','sum','avg','max','min','union','all','in','exists','like','between','having'),
			'py'   => array('def','class','return','if','elif','else','for','while','import','from','as','try','except','finally','with','lambda','none','true','false','yield','await','async','pass','break','continue','raise','global','self'),
		);
		if($lang === 'javascript'){$lang = 'js';}
		if($lang === 'typescript'){$lang = 'ts';}
		if($lang === 'python'){$lang = 'py';}
		if($lang === 'mysql' || $lang === 'pgsql'){$lang = 'sql';}
		return isset($sets[$lang]) ? $sets[$lang] : array();
	}

	/* ------------------------------------------------------------------ 行内 */

	/**
	 * 行内解析
	 * 顺序很关键：先摘出不能再被解析的片段（代码、标签、实体），
	 * 再整体转义，最后处理强调、链接、换行，最后回填占位。
	 */
	private function inline($text){
		$text = str_replace("\x02", '', (string)$text);
		$stash = array();
		$put = function($html) use (& $stash){
			$k = "\x02".count($stash)."\x02";
			$stash[$k] = $html;
			return $k;
		};
		$xhtml = $this->opts['xhtml'] ? ' /' : '';

		// 1. 行内代码 `code` / ``code``
		$text = preg_replace_callback('/(`{1,3})(?=\S)([\s\S]*?)(?<=\S)\1/u', function($m) use ($put){
			return $put('<code>'.htmlspecialchars(trim($m[2]), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8').'</code>');
		}, $text);

		// 2. 行内 HTML（仅在开启 allowHtml 时保留）
		if($this->opts['allowHtml']){
			$text = preg_replace_callback('~<\/?[A-Za-z][^<>]*>~u', function($m) use ($put){
				return $put($m[0]);
			}, $text);
		}

		// 3. <http://...> 与 <mail@example.com>
		if($this->opts['autoLink']){
			$text = preg_replace_callback('/<((?:https?:\/\/|mailto:)[^\s<>]+|[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,})>/iu', function($m) use ($put){
				$raw = $m[1];
				if(strpos($raw, '@') !== false && stripos($raw, 'mailto:') !== 0){
					$href = 'mailto:'.$raw;
					$txt  = $raw;
				}else{
					$href = $raw;
					$txt  = preg_replace('~^mailto:~i', '', $raw);
				}
				return $put('<a href="'.$this->safeUrl($href).'">'.htmlspecialchars($txt, ENT_NOQUOTES, 'UTF-8').'</a>');
			}, $text);
		}

		// 4. 反斜杠转义：\* \_ \[ 之类原样保留
		$text = preg_replace_callback('/\\\\([\\\\`*_{}\[\]()#+\-.!>~|&<])/u', function($m) use ($put){
			return $put(htmlspecialchars($m[1], ENT_NOQUOTES, 'UTF-8'));
		}, $text);

		// 5. 整体转义（已存在的 &amp; 不重复编码）
		$text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);

		// 6. 图片（先于链接，否则 ![] 会被当链接）
		$text = preg_replace_callback('/!\[([^\]]*)\]\(([^)\n]+)\)/u', function($m) use ($put, $xhtml){
			$t   = $this->linkTarget($m[2]);
			$alt = trim($m[1]);
			$tit = $t['title'] !== '' ? ' title="'.$this->attr($t['title']).'"' : '';
			return $put('<img src="'.$this->attr($this->safeUrl($t['url'], true)).'" alt="'.$alt.'"'.$tit.$xhtml.'>');
		}, $text);

		// 7. 链接
		$text = preg_replace_callback('/\[([^\]]*)\]\(([^)\n]+)\)/u', function($m) use ($put){
			$t = $this->linkTarget($m[2]);
			if($t['url'] === ''){return $m[0];}
			$tit = $t['title'] !== '' ? ' title="'.$this->attr($t['title']).'"' : '';
			return $put('<a href="'.$this->attr($this->safeUrl($t['url'])).'"'.$tit.'>'.$m[1].'</a>');
		}, $text);

		// 8. 强调与删除线（先长后短）
		$text = preg_replace('/~~([^\n]+?)~~/u', '<del>$1</del>', $text);
		$text = preg_replace('/\*\*([^\n]+?)\*\*/u', '<strong>$1</strong>', $text);
		$text = preg_replace('/__([^\n]+?)__/u', '<strong>$1</strong>', $text);
		$text = preg_replace('/(?<![A-Za-z0-9])_([^\s_][^\n]*?)_(?![A-Za-z0-9])/u', '<em>$1</em>', $text);
		$text = preg_replace('/\*([^\s*][^\n]*?)\*/u', '<em>$1</em>', $text);

		// 9. 裸链接：先保护已生成的标签，避免把 href 里的 URL 再链一次
		if($this->opts['autoLink']){
			$text = preg_replace_callback('~<a\b[^>]*>[\s\S]*?<\/a>|<img\b[^>]*>|<code>[\s\S]*?<\/code>~u', function($m) use ($put){
				return $put($m[0]);
			}, $text);
			$text = preg_replace_callback('~(?<!["\'=])((?:https?://)[^\s<>"、。！？）]+[^\s<>"、。！？）.,;:])~iu', function($m) use ($put){
				return $put('<a href="'.$this->safeUrl($m[1]).'">'.$m[1].'</a>');
			}, $text);
		}

		// 10. 换行
		if($this->opts['breaks']){
			$text = str_replace("\n", '<br'.$xhtml.'>', $text);
		}else{
			$text = preg_replace('/[ ]{2,}\n/u', '<br'.$xhtml.'>', $text);
		}

		// 11. 回填
		$loop = 0;
		while(strpos($text, "\x02") !== false && $loop < 20){
			$text = preg_replace_callback('/\x02(\d+)\x02/', function($m) use (& $stash){
				$k = "\x02".$m[1]."\x02";
				return isset($stash[$k]) ? $stash[$k] : '';
			}, $text);
			$loop++;
		}
		return $text;
	}

	/** 拆 ['url' => , 'title' => ]，支持 "..." '...' (...) 三种 title 写法 */
	private function linkTarget($raw){
		// 文本在进入这里前已经 htmlspecialchars，引号成了 &quot;，先还原再拆
		$raw = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		if($raw === ''){return array('url' => '', 'title' => '');}
		if($raw[0] === '<'){
			$end = strpos($raw, '>');
			if($end !== false){
				$url  = substr($raw, 1, $end - 1);
				$rest = trim(substr($raw, $end + 1));
				return array('url' => $url, 'title' => $this->titleOf($rest));
			}
		}
		if(preg_match('/^([^\s]+)[ \t]+("|\')(.*)\2$/u', $raw, $m)){
			return array('url' => $m[1], 'title' => $m[3]);
		}
		if(preg_match('/^([^\s]+)[ \t]+\((.*)\)$/u', $raw, $m)){
			return array('url' => $m[1], 'title' => $m[2]);
		}
		return array('url' => $raw, 'title' => '');
	}

	private function titleOf($s){
		$s = trim($s);
		if($s === ''){return '';}
		if(preg_match('/^("|\')(.*)\1$/u', $s, $m)){return $m[2];}
		if(preg_match('/^\((.*)\)$/u', $s, $m)){return $m[1];}
		return '';
	}

	/** 属性值转义（URL、title 用；已转义过的实体不重复编码） */
	private function attr($value){
		return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
	}

	/** 过滤危险协议 */
	private function safeUrl($url, $isImage = false){
		$u = trim((string)$url);
		if($u === ''){return '#';}
		// 去掉数字实体，防止 java&#x73;cript: 这类绕过
		$check = strtolower(preg_replace('/&#[xX]?[0-9a-fA-F]+;/', '', $u));
		$check = str_replace('&amp;', '&', $check);
		$check = preg_replace('/[\x00-\x20]/', '', $check);
		if(preg_match('/^(javascript|vbscript):/', $check)){return '#';}
		// 禁止 blob: / filesystem: / file:（blob 可承载脚本，filesystem 可指向本地文件）
		if(preg_match('/^(blob|filesystem|file):/', $check)){return '#';}
		if(preg_match('/^data:/', $check)){
			// 只放行位图：SVG 可以内嵌 <script>，在 data: URI 场景下（部分浏览器 / 旧版 WebView /
			// 作为 <object> 或直接导航打开时）脚本会被执行，等于存储型 XSS。
			if($isImage && preg_match('~^data:image/(png|jpeg|jpg|gif|webp);base64,~', $check)){return $u;}
			return '#';
		}
		return $u;
	}
}
