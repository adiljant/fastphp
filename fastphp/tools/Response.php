<?php
/**
 * 响应对象
 * FastPHP 2.0
 *
 * 统一 Content-Type、状态码、JSON 编码选项，避免每个接口手写 header + exit。
 */
namespace FastPHP\tools;

class Response {

	protected $content = '';
	protected $code    = 200;
	protected $headers = array();
	protected $send    = false;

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
		$headers['Location'] = $url;
		return new static('', $code, $headers);
	}

	public static function download($file, $name = null, array $headers = array()){
		if(!is_file($file)){throw new \FastException('下载文件不存在：'.$file);}
		$name = is_null($name) ? basename($file) : $name;
		$headers['Content-Type']        = 'application/octet-stream';
		$headers['Content-Disposition'] = 'attachment; filename="'.rawurlencode($name).'"';
		$headers['Content-Length']      = (string)filesize($file);
		$response = new static((string)file_get_contents($file), 200, $headers);
		return $response;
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
		echo $this->content;
		if($exit){exit;}
		return $this;
	}

	public function __toString(){return (string)$this->content;}
}