<?php
/**
 * 分页类
 * FastPHP 2.x
 *
 * 2.0 起不再强依赖 FP_C / FP_M / FP_URL 常量，可在模型、命令行中复用；
 * 传入 $baseUrl 即可自定义链接前缀。
 */
namespace fast\tools;

class Page {

	public $totalRows;
	public $eachPage;
	public $maxPage;
	public $limit;
	public $currentPage = 1;
	public $firstPage;
	public $prePage;
	public $nextPage;
	public $lastPage;
	public $skipPage;
	public $listPage = array();
	public $currentUrl = '';

	/**
	 * @param int      $totalRows   总条数
	 * @param int      $eachPage    每页条数
	 * @param int|null $currentPage 当前页（默认取 FP_PAGE）
	 * @param string   $baseUrl     链接前缀（默认按当前控制器方法推导）
	 */
	public function __construct($totalRows, $eachPage = 10, $currentPage = null, $baseUrl = null){
		$this->totalRows = max(0, (int)$totalRows);
		$this->eachPage  = max(1, (int)$eachPage);
		$this->maxPage   = $this->totalRows < 1 ? 1 : (int)ceil($this->totalRows / $this->eachPage);

		if(is_null($currentPage)){$currentPage = defined('FP_PAGE') ? (int)FP_PAGE : 1;}
		if($currentPage < 1){$currentPage = 1;}
		if($currentPage > $this->maxPage){$currentPage = $this->maxPage;}
		$this->currentPage = $currentPage;

		$suffix = (defined('FP_SUFFIX') && FP_SUFFIX) ? FP_SUFFIX : '/';

		if(is_null($baseUrl)){$baseUrl = $this->guessBaseUrl();}
		// currentUrl 保留原始值（便于调试与拼接），对外暴露的链接成员一律转义后再给模板，
		// 避免路径参数里的 " < > 被反射到页面上（分页是列表页标配，XSS 面很大）。
		$this->currentUrl = $baseUrl;
		$safeUrl          = self::esc($baseUrl);
		$safeSuffix       = self::esc($suffix);
		$this->limit      = ' limit '.((($this->currentPage - 1) * $this->eachPage)).','.$this->eachPage;

		$getsRec         = $this->addGet();
		$safeGets        = self::esc($getsRec);
		$this->firstPage = $safeUrl.'/page_1'.$safeSuffix.$safeGets;
		$this->prePage   = $safeUrl.'/page_'.max(1, $this->currentPage - 1).$safeSuffix.$safeGets;
		$this->nextPage  = $safeUrl.'/page_'.min($this->maxPage, $this->currentPage + 1).$safeSuffix.$safeGets;
		$this->lastPage  = $safeUrl.'/page_'.$this->maxPage.$safeSuffix.$safeGets;

		if($this->currentPage <= 3){
			$start = 1; $end = 6;
		}else{
			$start = $this->currentPage - 2; $end = $this->currentPage + 3;
		}
		if($end > $this->maxPage){$end = $this->maxPage;}
		if($end - $start < 5){$start = $end - 5;}
		if($start < 1){$start = 1;}
		for($i = $start; $i <= $end; $i++){
			$this->listPage[$i] = $safeUrl.'/page_'.$i.$safeSuffix.$safeGets;
		}

		// skipPage 是内嵌在 onchange 里的 JS 字符串：先按 JS 字符串转义，再按 HTML 属性转义
		$jsUrl    = str_replace(array('\\', "'", '"', "\r", "\n"), array('\\\\', "\\'", '\\"', '', ''), $this->currentUrl);
		$jsSuffix = str_replace(array('\\', "'", '"', "\r", "\n"), array('\\\\', "\\'", '\\"', '', ''), $suffix);
		$jsGets   = str_replace(array('\\', "'", '"', "\r", "\n"), array('\\\\', "\\'", '\\"', '', ''), $getsRec);
		$this->skipPage = '<select onchange="'.self::esc("location.href='".$jsUrl.'/page_\'+this.value+\''.$jsSuffix.$jsGets.'\';').'">';
		for($i = 1; $i <= $this->maxPage; $i++){
			if($i == $this->currentPage){
				$this->skipPage .= '<option value="'.$i.'" selected="selected">'.$i.'</option>';
			}else{
				$this->skipPage .= '<option value="'.$i.'">'.$i.'</option>';
			}
		}
		$this->skipPage .= '</select>';
	}

	/**
	 * 统一 HTML 转义（属性与文本都安全）
	 */
	protected static function esc($value){
		return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	protected function guessBaseUrl(){
		if(defined('FP_SROOT') && defined('FP_C') && defined('FP_M')){
			$url = FP_SROOT.FP_C.'/'.FP_M;
			if(defined('FP_URL') && FP_URL != ''){$url .= '/'.FP_URL;}
			return $url;
		}
		return '';
	}

	public function pager(){
		return array($this->firstPage, $this->prePage, $this->listPage, $this->nextPage, $this->lastPage);
	}

	public function skipPager(){return $this->skipPage;}

	public function addGet(){
		if(empty($_GET)){return '';}
		$str = array();
		foreach($_GET as $k => $v){
			if(is_array($v)){continue;}
			$str[] = rawurlencode($k).'='.rawurlencode($v);
		}
		return empty($str) ? '' : '?'.implode('&', $str);
	}
}