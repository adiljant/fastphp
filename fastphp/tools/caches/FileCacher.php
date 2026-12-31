<?php
/**
 * 文件型缓存
 * FastPHP 2.x
 *
 * 2.0 修复：原子写入（临时文件 + rename）、base64 承载数据（避免 heredoc 被内容截断）、
 * 过期文件自动清理。
 *
 * 2.7 安全修复（缓存键路径穿越 + 反序列化对象注入）：
 *   1. 缓存名原先直接拼进文件路径，set('../../public/x', ...) 能在 Web 根写入 .php。
 *      现在键一律经 safeName() 归一化（剥离分隔符与 ..，并追加 md5），
 *      落地路径再用 realpath() 复核必须仍在 cacheDir 之内。
 *   2. 文件内容里的 unserialize() 原先作用于攻击者可控载荷。
 *      现在载荷带 HMAC-SHA256 签名（密钥首次使用时随机生成并落盘），
 *      签名不符一律当未命中处理，篡改过的缓存文件不会被反序列化。
 */
namespace fast\tools\caches;

class FileCacher {

	private static $cacher = null;
	private $cacheDir = 'caches';
	private $secret  = null;

	private function __construct($config){
		if(defined('FP_CACHE_DIR')){
			$this->cacheDir = FP_CACHE_DIR;
		}else{
			$this->cacheDir = FP_PATH.'/caches/';
		}
		$this->cacheDir = rtrim($this->cacheDir, '/\\').DIRECTORY_SEPARATOR;
		if(!is_dir($this->cacheDir)){@mkdir($this->cacheDir, 0755, true);}
	}

	public static function getInstance($config){
		if(self::$cacher == null){self::$cacher = new self($config);}
		return self::$cacher;
	}

	/**
	 * 签名密钥：优先取配置/常量，否则首次使用时随机生成并落到缓存目录（0600）
	 * @return string
	 */
	protected function secret(){
		if($this->secret !== null){return $this->secret;}
		if(defined('FP_CACHE_SECRET') && is_string(FP_CACHE_SECRET) && FP_CACHE_SECRET !== ''){
			$this->secret = FP_CACHE_SECRET;
			return $this->secret;
		}
		$file = $this->cacheDir.'.fp_cache_secret';
		if(is_file($file)){
			$raw = @file_get_contents($file);
			if(is_string($raw) && strlen($raw) >= 32){
				$this->secret = $raw;
				return $this->secret;
			}
		}
		try{
			$raw = bin2hex(random_bytes(32));
		}catch(\Exception $e){
			$raw = bin2hex(hash('sha256', uniqid('', true).microtime(true), true));
		}
		// 密钥写不进去（目录只读等）时退化为进程内密钥：本次请求内自洽，跨请求缓存全部失效
		if(@file_put_contents($file, $raw, LOCK_EX) === false){
			$this->secret = $raw;
			return $this->secret;
		}
		@chmod($file, 0600);
		$this->secret = $raw;
		return $this->secret;
	}

	/**
	 * 把任意缓存名收敛成安全的单层文件名（不含目录分隔符、不含 ..）
	 * @param string $name
	 * @return string
	 */
	protected function safeName($name){
		$name = (string)$name;
		// 整体哈希：无论调用方传什么，落地文件名都与输入的路径语义无关
		$hash = md5($name);
		// 保留一段可读前缀便于排查（只留字母数字下划线，且截断长度）
		$readable = preg_replace('/[^A-Za-z0-9_]/', '_', $name);
		$readable = ltrim($readable, '_');
		if($readable === ''){$readable = 'k';}
		$readable = substr($readable, 0, 40);
		return $readable.'_'.$hash;
	}

	/**
	 * 计算落地路径，并复核它仍在缓存目录内
	 * @param string $name
	 * @return string|false
	 */
	protected function cacheFile($name){
		$file = $this->cacheDir.$this->safeName($name).'.php';
		$realDir = realpath($this->cacheDir);
		if($realDir === false){return false;}
		$realDir = rtrim($realDir, '/\\').DIRECTORY_SEPARATOR;
		// safeName() 已保证单层文件名，这里再校验父目录，双保险
		$dir = realpath(dirname($file));
		if($dir === false){return false;}
		$dir = rtrim($dir, '/\\').DIRECTORY_SEPARATOR;
		if($dir !== $realDir){return false;}
		return $file;
	}

	/**
	 * 键是否存在（与 get() 分开：缓存值本身是 false / 0 / '' 时也能判命中）
	 */
	public function has($name){
		$cacheFile = $this->cacheFile($name);
		if($cacheFile === false || !is_file($cacheFile)){return false;}
		$cacheData = @include $cacheFile;
		if(!is_array($cacheData) || !isset($cacheData['expire'], $cacheData['payload'], $cacheData['sig'])){return false;}
		if($cacheData['expire'] < time()){
			@unlink($cacheFile);
			return false;
		}
		$expected = hash_hmac('sha256', $cacheData['payload'], $this->secret());
		if(!is_string($cacheData['sig']) || !hash_equals($expected, $cacheData['sig'])){
			@unlink($cacheFile);
			return false;
		}
		return true;
	}

	public function get($name){
		$cacheFile = $this->cacheFile($name);
		if($cacheFile === false || !is_file($cacheFile)){return false;}
		$cacheData = @include $cacheFile;
		if(!is_array($cacheData) || !isset($cacheData['expire'], $cacheData['payload'], $cacheData['sig'])){return false;}
		if($cacheData['expire'] < time()){
			@unlink($cacheFile);
			return false;
		}
		// 签名校验：被篡改 / 伪造的缓存文件一律当未命中，绝不反序列化
		$expected = hash_hmac('sha256', $cacheData['payload'], $this->secret());
		if(!is_string($cacheData['sig']) || !hash_equals($expected, $cacheData['sig'])){
			@unlink($cacheFile);
			return false;
		}
		$raw = base64_decode($cacheData['payload'], true);
		if($raw === false){return false;}
		$val = @unserialize($raw, array('allowed_classes' => array('stdClass')));
		return $val === false ? false : $val;
	}

	public function set($name, $data, $expire){
		$cacheFile = $this->cacheFile($name);
		if($cacheFile === false){return false;}
		$payload = base64_encode(serialize($data));
		$sig     = hash_hmac('sha256', $payload, $this->secret());
		$content = '<?php if(!defined("FP_PATH") && !defined("FP_CACHE_DIR")){exit;} return array('
			.'"expire" => '.(int)(time() + (int)$expire).','
			.'"payload" => "'.$payload.'",'
			.'"sig" => "'.$sig.'"'
			.');';
		$tmp     = $cacheFile.'.'.uniqid('', true).'.tmp';
		if(file_put_contents($tmp, $content, LOCK_EX) === false){return false;}
		if(!@rename($tmp, $cacheFile)){
			@unlink($tmp);
			return false;
		}
		return true;
	}

	public function removeCache($name){
		$cacheFile = $this->cacheFile($name);
		if($cacheFile === false){return true;}
		if(!is_file($cacheFile)){return true;}
		return @unlink($cacheFile);
	}

	public function clearCache(){
		if(!is_dir($this->cacheDir)){return true;}
		$files = scandir($this->cacheDir);
		if($files === false){return false;}
		foreach($files as $v){
			if($v === '.' || $v === '..'){continue;}
			// 签名密钥不能删，否则整个缓存实例的已有条目全部失效
			if($v === '.fp_cache_secret'){continue;}
			$cacheUrl = $this->cacheDir.$v;
			if(is_file($cacheUrl)){@unlink($cacheUrl);}
		}
		return true;
	}

	public function close(){}
}
