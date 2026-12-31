<?php
/**
 * 响应输出：JSON、列表、成功失败、跳转
 * FastPHP 2.x · fast\Controller 的组成 trait
 *
 * 由 fast\Controller 通过 use 组合，不要在项目里直接 use 本 trait。
 */
namespace fast\tools\traits;

trait Respond {

	protected function json($data = null, $type = 'ok', $code = 200){
		if(!headers_sent()){
			http_response_code($code);
			header('Content-Type: application/json; charset=utf-8');
		}
		halt(json_encode(array('status' => $type, 'data' => $data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), true);
	}
	
	// 获取数据列表

	protected function dataList($everyPagerNum = 20, $fields = '*'){
		if($this->order === null && !empty($this->tableKey)){$this->order = $this->tableKey.' desc';}
		$q = $this->db->page($everyPagerNum);
		if(!empty($this->order)){$q = $q->order($this->order);}
		$arr = $q->select($fields);
		$this->pager = $arr[1];
		return $arr[0];
	}
	
	// 利用 id 获取一条数据

	protected function getDataById(){
		if(empty($this->gets[0])){return null;}
		return $this->db->where($this->tableKey .' = ?', array(intval($this->gets[0])))->find();
	}
	
	// 获取一条数据并以默认值形式复制给对应表单元素

	protected function getDefaultVal($exception = array()){
		if(empty($this->gets[0])){return null;}
		$data = $this->db->where($this->tableKey .' = ?', array(intval($this->gets[0])))->find();
		if(empty($data)){return null;}
		$jsonPreData = array();
		if(!empty($exception) && !is_array($exception)){$exception = explode(',', $exception);}
		foreach($data as $k => $v){
			if(!in_array($k, $exception)){
				$jsonPreData[$k] = $v;
			}
		}
		$flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		echo '<script>$(function(){';
		echo 'var dataobject = '.json_encode($jsonPreData, $flags).';';
		foreach($data as $k => $v){
			if(in_array($k, $exception)){continue;}
			// 只允许合法字段名进入选择器，防止字段名闭合出脚本
			if(!preg_match('/^[A-Za-z0-9_\-]+$/', $k)){continue;}
			echo '$("input[name=\"'.$k.'\"]").val(dataobject['.json_encode($k).']);';
		}
		echo '});</script>';
		return $data;
	}
	
	// 跳转到应用首页

	public function skipToIndex(){header('location:'.FP_SROOT); exit;}
	
	// 获取缓存对象

	/**
	 * 跳转
	 *
	 * $url 会做协议白名单校验：只允许站内相对路径或同源绝对地址，
	 * 其余（javascript: / data: / 外站）降级为站点根，避免开放重定向与反射型 XSS。
	 */
	public function redirect($url, $code = 302){
		$url = $this->safeRedirectUrl($url);
		if(!headers_sent()){
			http_response_code($code);
			header('Location: '.$url);
		}
		exit;
	}

	/**
	 * 跳转地址白名单：只放行站内相对路径与同源绝对地址
	 * @param mixed $url
	 * @return string
	 */
	protected function safeRedirectUrl($url){
		$fallback = defined('FP_SROOT') && FP_SROOT !== '' ? FP_SROOT : '/';
		// 统一走 fast\tools\Url：/\\evil.com 这类反斜杠变体、HTTP_HOST 伪造都在那里拦
		if(class_exists('fast\\tools\\Url')){
			return \fast\tools\Url::safeRedirect($url, $fallback);
		}
		if(!is_string($url) || $url === ''){return $fallback;}
		$u = trim($url);
		$check = preg_replace('/[\x00-\x20\x7F]/', '', strtolower($u));
		if($check === ''){return $fallback;}
		if($check[0] === '/' && strlen($check) > 1 && ($check[1] === '/' || $check[1] === '\\')){return $fallback;}
		if($check[0] === '\\'){return $fallback;}
		if($check[0] === '/' || $check[0] === '?' || $check[0] === '#'){return $u;}
		return $fallback;
	}

	/**
	 * 成功返回：接口（FP_API = true / ajax / json）返回 JSON，页面返回提示页
	 *
	 * 参数顺序：success($msg, $data, $url, $code)
	 */
	public function success($msg = '操作成功', $data = null, $url = null, $code = 200){
		return $this->renderResult(0, $msg, $data, $url, $code);
	}



	/**
	 * 失败返回
	 * 默认 HTTP 200：业务失败（校验不过、账号密码错）不是服务器错误，
	 * 前端按 JSON 里的 code 判断即可；需要真正的 HTTP 错误码时显式传 $code，
	 * 例如 $this->error('页面不存在', null, 404)。
	 *
	 * 参数顺序：error($msg, $url, $code, $data) —— 与 success() 不同，第 2 参是 url。
	 * 历史原因保留此签名；为了不写错，传入数组到第 2 参会自动识别为 $data（见 renderResult）。
	 * 新代码建议用 errorResult($msg, $data, $url, $code)，与 success() 完全对齐。
	 */
	public function error($msg = '操作失败', $url = null, $code = 200, $data = null){
		// 兼容：有人按 success() 的顺序写 error($msg, $data)，第 2 参传了数组
		if(is_array($url) || is_object($url)){
			$data = $url;
			$url  = null;
		}
		return $this->renderResult(1, $msg, $data, $url, $code);
	}

	/**
	 * 失败返回（与 success() 参数顺序完全一致，推荐新代码使用）
	 */
	public function errorResult($msg = '操作失败', $data = null, $url = null, $code = 200){
		return $this->renderResult(1, $msg, $data, $url, $code);
	}

	// 统一结果输出
	protected function renderResult($status, $msg, $data, $url, $code){
		// 跳转地址先过白名单，再进 JSON / 模板 / 兜底页
		if(!is_null($url)){$url = $this->safeRedirectUrl($url);}
		if(!headers_sent()){http_response_code((int)$code > 0 ? (int)$code : 200);}
		$payload = array('code' => $status, 'msg' => $msg, 'data' => $data);
		if(!is_null($url)){$payload['url'] = $url;}
		if($this->wantsJson()){
			if(!headers_sent()){header('Content-Type: application/json; charset=utf-8');}
			halt(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), true);
		}
		if(!headers_sent()){header('Content-Type: text/html; charset=utf-8');}
		// 页面模式：用模板渲染，模板可用 config/view.php 的 'jump' 键自定义
		$tpl = $this->jumpTemplate();
		if($tpl !== '' && is_file($tpl)){
			include $tpl;   // 模板内可用 $status / $msg / $url / $code / $data
			exit;
		}
		// 模板缺失时的兜底页面，保证不白屏
		$msgHtml = htmlspecialchars((string)$msg, ENT_QUOTES, 'UTF-8');
		$urlHtml = is_null($url) ? '' : htmlspecialchars((string)$url, ENT_QUOTES, 'UTF-8');
		echo '<!DOCTYPE html><html><head><meta charset="utf-8">';
		if($urlHtml !== ''){echo '<meta http-equiv="refresh" content="3;url='.$urlHtml.'">';}
		echo '<title>'.$msgHtml.'</title></head>';
		echo '<body style="font-family:-apple-system,sans-serif;text-align:center;padding:80px 20px;color:#333;">';
		echo '<h2>'.$msgHtml.'</h2>';
		if($urlHtml !== ''){echo '<p><a href="'.$urlHtml.'">如果没有自动跳转，请点击这里</a></p>';}
		echo '</body></html>';
		exit;
	}

	// 解析提示页模板路径：'jump' 配置为空用出厂模板，可用绝对路径或相对站点根目录的路径
	protected function jumpTemplate(){
		$tpl = sc('view', 'jump');
		if(is_null($tpl) || $tpl === '' || $tpl === false){
			$ds = defined('FP_DS') ? FP_DS : DIRECTORY_SEPARATOR;
			return FP_IN.'templates'.$ds.'jump.php';
		}
		$tpl = (string)$tpl;
		if(strpos($tpl, '://') !== false){return '';}
		// 绝对路径（Windows 盘符或 / 开头）原样使用，其余按站点根目录解析
		if(!preg_match('/^([A-Za-z]:[\\\\\/]|[\\\\\/])/', $tpl)){
			$ds   = defined('FP_DS') ? FP_DS : DIRECTORY_SEPARATOR;
			$root = defined('FP_ROOT') ? FP_ROOT : dirname(FP_IN);
			$tpl  = rtrim($root, '/\\').$ds.$tpl;
		}
		return $tpl;
	}
	
	// 当前请求是否期望 JSON

	protected function wantsJson(){
		// 接口模式由入口显式声明 FP_API，与是否自动渲染视图（FP_AUTO_DISPLAY）解耦
		if(defined('FP_API')){
			if(FP_API){return true;}
		}elseif(defined('FP_AUTO_DISPLAY') && !FP_AUTO_DISPLAY){
			// 兼容 2.7 及更早的入口：当时用“关闭自动渲染”代表接口模式
			return true;
		}
		if(!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'){return true;}
		if(isset($_SERVER['HTTP_ACCEPT']) && stripos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false){return true;}
		if(isset($_SERVER['CONTENT_TYPE']) && stripos($_SERVER['CONTENT_TYPE'], 'application/json') !== false){return true;}
		return false;
	}
}
