<?php
/**
 * 图形验证码
 * ------------------------------------------------------------------
 * 生成 PNG 验证码图片，并把答案写进 session，供 check() 校验。
 * 只依赖 GD，字体随框架提供（fastphp/tools/fonts/auxin.otf）。
 *
 * 用法：
 *   // 控制器里直接输出图片
 *   function captcha(){
 *       $c = new Captcha();
 *       $c->img();                       // 输出图片并写入 session
 *   }
 *   // 表单提交时校验
 *   if(!(new Captcha())->check($input)){
 *       return json(array('code' => 0, 'msg' => '验证码错误'));
 *   }
 *
 *   // 自定义：长度 4、尺寸 100x36、session 键名、干扰强度
 *   $c = new Captcha(array(
 *       'length' => 4, 'width' => 100, 'height' => 36,
 *       'session' => 'login_captcha', 'line' => 4, 'dot' => 60, 'ttl' => 180
 *   ));
 *
 * 也兼容旧写法 new Captcha(4, 100, 36)。
 */

namespace fast\tools;

class Captcha{
	// 去掉容易混淆的 o/l/i/0/1
	private $charset   = 'abcdefghkmnprstuvwxyzABCDEFGHKMNPRSTUVWXYZ23456789';
	private $length    = 4;
	private $width     = 110;
	private $height    = 36;
	private $fontsize  = 16;
	private $font      = null;
	private $useFont   = true;
	private $lineCount = 6;
	private $dotCount  = 80;
	private $maxAngle  = 30;
	private $session   = 'fp_captcha';
	private $ttl       = 300;                    // 有效期（秒）
	private $image     = null;
	private $code      = '';
	private static $cache = array();             // 无 session 环境（CLI）兜底

	public function __construct($config = array(), $width = null, $height = null){
		// 1. 先套框架配置文件：fastphp/config.php 的 captcha 段（应用 config.php 可覆盖）
		$this->apply(self::config());

		// 2. 再套调用方传入的：数组按 key 覆盖；标量是旧写法的长度
		if(is_array($config)){
			$this->apply($config);
		}else{
			$this->length = (int)$config;
			if(!is_null($width)){$this->width  = (int)$width;}
			if(!is_null($height)){$this->height = (int)$height;}
		}

		$this->length = max(2, (int)$this->length);
		$this->width  = max(60, (int)$this->width);
		$this->height = max(20, (int)$this->height);
		if(is_null($this->font)){
			$this->font = FP_IN.'tools'.FP_DS.'fonts'.FP_DS.'auxin.otf';
		}
		if(!is_file($this->font)){
			throw new \FastException('验证码字体文件不存在：'.$this->font);
		}
		// 没有 FreeType 时退回 GD 内置字体，保证仍能出图
		$this->useFont = function_exists('imagettftext');
	}

	/** 当前生效的配置（$key 为空返回全部） */
	public function option($key = null){
		$all = array(
			'length'   => $this->length,
			'width'    => $this->width,
			'height'   => $this->height,
			'charset'  => $this->charset,
			'fontsize' => $this->fontsize,
			'font'     => $this->font,
			'line'     => $this->lineCount,
			'dot'      => $this->dotCount,
			'angle'    => $this->maxAngle,
			'session'  => $this->session,
			'ttl'      => $this->ttl
		);
		if(is_null($key)){return $all;}
		return array_key_exists($key, $all) ? $all[$key] : null;
	}

	/** 把一组配置套到当前实例上，null 值忽略（沿用默认） */
	private function apply(array $config){
		$map = array(
			'length' => 'length', 'charset' => 'charset', 'width' => 'width', 'height' => 'height',
			'fontsize' => 'fontsize', 'font' => 'font', 'line' => 'lineCount',
			'dot' => 'dotCount', 'angle' => 'maxAngle', 'session' => 'session', 'ttl' => 'ttl'
		);
		foreach($map as $key => $prop){
			if(array_key_exists($key, $config) && !is_null($config[$key])){
				$this->$prop = $config[$key];
			}
		}
	}

	/** 读框架配置（CLI 或未加载配置时返回空数组） */
	private static function config(){
		if(!function_exists('sc')){return array();}
		try{
			$conf = sc('captcha');
			return is_array($conf) ? $conf : array();
		}catch(\Throwable $e){
			return array();
		}
	}

	/**
	 * 生成并输出 PNG，同时把答案写入 session
	 *
	 * @param bool $exit 输出后是否终止脚本。默认 true：
	 *   原先不 exit，框架随后会调 display()，HTML 被追加到图片二进制后面 → 图片损坏。
	 *   需要自己接管后续输出时传 false。
	 */
	public function img($exit = true){
		$this->createBg();
		$this->createCode();
		$this->createLine();
		$this->createFont();
		$this->store();
		$this->outPut();
		if($exit){exit;}
	}

	/** 只生成不输出，返回图片资源（需要自己 header 和 imagepng） */
	public function make(){
		$this->createBg();
		$this->createCode();
		$this->createLine();
		$this->createFont();
		$this->store();
		$this->code = strtolower($this->code);
		return $this->image;
	}

	/** 验证码原文（小写） */
	public function code(){
		return strtolower($this->code);
	}

	/** 校验，$clear 为 true 时校验通过即销毁，防止重复使用 */
	public function check($input, $clear = true){
		$input  = strtolower(trim((string)$input));
		$stored = $this->stored();
		if($stored === '' || $input === ''){return false;}
		$ok = function_exists('hash_equals') ? hash_equals($stored, $input) : ($stored === $input);
		if($ok && $clear){$this->clear();}
		return $ok;
	}

	/**
	 * 确保 session 处于可写状态。
	 * start_session() 为了尽快释放文件锁会立刻 session_write_close()，
	 * 之后再写 $_SESSION 是不会落盘的，所以这里要重新打开一次。
	 */
	private function sessionOpen(){
		if(PHP_SAPI === 'cli' || !defined('FP_SESSION_TYPE')){return;}
		if(session_status() === PHP_SESSION_ACTIVE){return;}
		if(headers_sent()){return;}
		try{
			if(function_exists('start_session')){start_session();}
			if(session_status() !== PHP_SESSION_ACTIVE){@session_start();}
		}catch(\Throwable $e){}
	}

	/** 写入 session（img()/make() 会自动调用，手工生成时可自行调用） */
	public function store(){
		$data = array('code' => strtolower($this->code), 'time' => time());
		self::$cache[$this->session] = $data;
		// CLI / 未开启 session 的环境只用静态缓存，不碰 session
		$wasActive = (session_status() === PHP_SESSION_ACTIVE);
		$this->sessionOpen();
		if(isset($_SESSION)){$_SESSION[$this->session] = $data;}
		if(!$wasActive && session_status() === PHP_SESSION_ACTIVE){@session_write_close();}
		return $this;
	}

	/** 销毁已保存的验证码 */
	public function clear(){
		unset(self::$cache[$this->session]);
		$wasActive = (session_status() === PHP_SESSION_ACTIVE);
		$this->sessionOpen();
		if(isset($_SESSION)){unset($_SESSION[$this->session]);}
		if(!$wasActive && session_status() === PHP_SESSION_ACTIVE){@session_write_close();}
		return $this;
	}

	/** 读取已保存的答案，过期或不存在返回空串 */
	public function stored(){
		$data = null;
		$wasActive = (session_status() === PHP_SESSION_ACTIVE);
		$this->sessionOpen();
		if(isset($_SESSION) && isset($_SESSION[$this->session])){
			$data = $_SESSION[$this->session];
		}elseif(isset(self::$cache[$this->session])){
			$data = self::$cache[$this->session];
		}
		if(!$wasActive && session_status() === PHP_SESSION_ACTIVE){@session_write_close();}
		if(!is_array($data) || !isset($data['code'])){return '';}
		if($this->ttl > 0 && isset($data['time']) && time() - (int)$data['time'] > $this->ttl){
			$this->clear();
			return '';
		}
		return (string)$data['code'];
	}

	/** 释放图片资源 */
	public function destroy(){
		if(is_resource($this->image) || $this->image instanceof \GdImage){
			imagedestroy($this->image);
		}
		$this->image = null;
	}

	private function createCode(){
		$_len   = strlen($this->charset) - 1;
		$this->code = '';
		// 验证码必须用密码学安全的随机数：mt_rand 的序列可被旁路推断，
		// 一旦站点其他位置泄露了同一进程的状态，验证码即可预测。
		for($i = 0; $i < $this->length; $i++){
			try{
				$idx = random_int(0, $_len);
			}catch(\Exception $e){
				$idx = mt_rand(0, $_len);
			}
			$this->code .= $this->charset[$idx];
		}
	}

	private function createBg(){
		$this->destroy();
		$this->image = imagecreatetruecolor($this->width, $this->height);
		$color = imagecolorallocate($this->image, mt_rand(157, 255), mt_rand(157, 255), mt_rand(157, 255));
		imagefilledrectangle($this->image, 0, 0, $this->width - 1, $this->height - 1, $color);
	}

	private function createFont(){
		$x = $this->width / $this->length;
		for($i = 0; $i < $this->length; $i++){
			$color = imagecolorallocate($this->image, mt_rand(0, 156), mt_rand(0, 156), mt_rand(0, 156));
			$angle = mt_rand(-$this->maxAngle, $this->maxAngle);
			if($this->useFont){
				$y = (int)($this->height / 1.35);
				imagettftext($this->image, $this->fontsize, $angle, (int)($x * $i + mt_rand(2, 6)), $y, $color, $this->font, $this->code[$i]);
			}else{
				$fw = imagefontwidth(5);
				imagestring($this->image, 5, (int)($x * $i + max(2, ($x - $fw) / 2)), (int)(($this->height - imagefontheight(5)) / 2), $this->code[$i], $color);
			}
		}
	}

	private function createLine(){
		// 干扰线
		for($i = 0; $i < $this->lineCount; $i++){
			$color = imagecolorallocate($this->image, mt_rand(0, 156), mt_rand(0, 156), mt_rand(0, 156));
			imageline($this->image, mt_rand(0, $this->width), mt_rand(0, $this->height), mt_rand(0, $this->width), mt_rand(0, $this->height), $color);
		}
		// 干扰点
		for($i = 0; $i < $this->dotCount; $i++){
			$color = imagecolorallocate($this->image, mt_rand(200, 255), mt_rand(200, 255), mt_rand(200, 255));
			imagesetpixel($this->image, mt_rand(0, $this->width - 1), mt_rand(0, $this->height - 1), $color);
		}
	}

	private function outPut(){
		if(!headers_sent()){
			header('Content-Type: image/png');
			header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
			header('Pragma: no-cache');
			header('Expires: 0');
		}
		imagepng($this->image);
		$this->destroy();
	}
}
