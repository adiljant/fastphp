<?php
/**
 * 响应对象
 * FastPHP 2.x
 *
 * 统一 Content-Type、状态码、JSON 编码选项，避免每个接口手写 header + exit。
 */
namespace fast\tools;

class Response {

	protected $content = '';
	protected $code    = 200;
	protected $headers = array();
	protected $send    = false;
	// 大文件下载时记录路径，send() 走流式输出
	protected $streamFile = null;

	public function __construct($content = '', $code = 200, array $headers = array()){
		$this->content = $content;
		$this->code    = (int)$code;
		$this->headers = $headers;
	}

	public static function make($content = '', $code = 200, array $headers = array()){
		return new static($content, $code, $headers);
	}

	/**
	 * JSON 响应
	 * @param mixed $data
	 * @param int   $code
	 * @param array $headers
	 */
	public static function json($data = null, $code = 200, array $headers = array()){
		$body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if($body === false){$body = json_encode(array('error' => 'json encode error'));}
		$headers['Content-Type'] = 'application/json; charset=utf-8';
		return new static($body, $code, $headers);
	}

	public static function html($html, $code = 200, array $headers = array()){
		$headers['Content-Type'] = 'text/html; charset=utf-8';
		return new static($html, $code, $headers);
	}

	public static function text($text, $code = 200, array $headers = array()){
		$headers['Content-Type'] = 'text/plain; charset=utf-8';
		return new static($text, $code, $headers);
	}

	public static function redirect($url, $code = 302, array $headers = array()){
		// 与控制器跳转共用同一白名单：站内相对路径 / 同源绝对地址放行，
		// javascript:、data:、外站地址、//evil.com 一律降级为站点根（2.7.2 H-6）
		if(class_exists('fast\\tools\\Url')){
			$url = Url::safeRedirect($url, '/');
		}else{
			$check = preg_replace('/[\x00-\x20\x7F]/', '', strtolower(trim((string)$url)));
			if($check === '' || $check[0] === '\\'){
				$url = '/';
			}elseif($check[0] === '/'){
				if(strlen($check) > 1 && ($check[1] === '/' || $check[1] === '\\')){$url = '/';}
			}elseif($check[0] !== '?' && $check[0] !== '#'){
				$url = '/';
			}
		}
		$headers['Location'] = $url;
		return new static('', $code, $headers);
	}

	/**
	 * 文件下载
	 *
	 * 大文件走流式通道：send() 时用 readfile() 分块输出，不把整个文件读进内存
	 * （原先 file_get_contents 一次性载入，下载 500MB 就申请 500MB 内存）。
	 * 小文件（默认 2MB 以内）仍读进内存，便于中间件改写内容。
	 */
	public static function download($file, $name = null, array $headers = array()){
		if(!is_file($file)){throw new \FastException('下载文件不存在：'.$file);}
		$name = is_null($name) ? basename($file) : $name;
		$size = (int)filesize($file);
		$headers['Content-Type']        = 'application/octet-stream';
		$headers['Content-Disposition'] = 'attachment; filename="'.rawurlencode($name).'"';
		$headers['Content-Length']      = (string)$size;
		$threshold = defined('FP_DOWNLOAD_STREAM_THRESHOLD') ? (int)FP_DOWNLOAD_STREAM_THRESHOLD : 2097152;
		if($size > $threshold){
			$response = new static('', 200, $headers);
			$response->streamFile = $file;
			return $response;
		}
		return new static((string)file_get_contents($file), 200, $headers);
	}

	public function header($name, $value = null){
		if(is_array($name)){
			foreach($name as $k => $v){$this->headers[$k] = $v;}
		}else{
			$this->headers[$name] = $value;
		}
		return $this;
	}

	public function code($code){
		$this->code = (int)$code;
		return $this;
	}

	public function content($content = null){
		if(is_null($content)){return $this->content;}
		$this->content = $content;
		return $this;
	}

	public function getHeaders(){return $this->headers;}
	public function getCode(){return $this->code;}
	public function getContent(){return $this->content;}

	/**
	 * 输出并结束
	 */
	public function send($exit = true){
		if(!headers_sent()){
			http_response_code($this->code);
			foreach($this->headers as $name => $value){
				header($name.': '.$value);
			}
		}
		if($this->streamFile !== null && is_file($this->streamFile)){
			// 流式输出：分块读取，不占内存
			$fh = @fopen($this->streamFile, 'rb');
			if($fh !== false){
				// 关掉输出缓冲，避免整份内容在内存里再攒一份
				while(ob_get_level() > 0){@ob_end_flush();}
				while(!feof($fh)){
					echo fread($fh, 262144);
					flush();
				}
				fclose($fh);
			}
		}else{
			echo $this->content;
		}
		if($exit){exit;}
		return $this;
	}

	public function __toString(){return (string)$this->content;}
}