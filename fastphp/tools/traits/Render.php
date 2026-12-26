<?php
/**
 * 视图渲染：display / assign / fetch
 * FastPHP 2.x · fast\Controller 的组成 trait
 *
 * 由 fast\Controller 通过 use 组合，不要在项目里直接 use 本 trait。
 */
namespace fast\tools\traits;

trait Render {

	public function display($tplName = null){
		if(is_null($tplName)){
			$tplName = (defined('FP_VIEW_TYPE') && FP_VIEW_TYPE == 'file')
				? FP_C.'_'.FP_M
				: FP_C.'/'.FP_M;
		}
		$view = $this->getView();
		$view->setLayout($this->resolveLayout());
		$html = $view->render($tplName);
		if($html !== false){echo $html;}
		return $this;
	}
	
	// 语言包设置

	/**
	 * 模板变量赋值
	 * assign('name', $value)  或  assign(array('a' => 1, 'b' => 2))
	 * 变量以属性形式存在，模板里用 $this->name 取（与 1.x 的用法一致）
	 */
	public function assign($name, $value = null){
		if(is_array($name)){
			foreach($name as $k => $v){$this->$k = $v;}
		}else{
			$this->$name = $value;
		}
		return $this;
	}

	/**
	 * 渲染模板并返回字符串（不直接输出）
	 */
	public function fetch($tplName = null, $withLayout = true){
		if(is_null($tplName)){
			$tplName = (defined('FP_VIEW_TYPE') && FP_VIEW_TYPE == 'file')
				? FP_C.'_'.FP_M
				: FP_C.'/'.FP_M;
		}
		$view = $this->getView();
		ob_start();
		try{
			if($withLayout){
				$view->setLayout($this->resolveLayout());
				$html = $view->render($tplName);
			}else{
				$saved = $view->getLayout();
				$view->setLayout(null);
				$html = $view->render($tplName);
				$view->setLayout($saved);
			}
			if($html !== false){echo $html;}
		}finally{
			// 渲染抛异常时也必须收掉缓冲，否则长驻进程会持续泄漏
			$out = ob_get_clean();
		}
		return $out;
	}
}
