<?php
/**
 * 文件型缓存
 * FastPHP 2.0
 *
 * 2.0 修复：原子写入（临时文件 + rename）、base64 承载数据（避免 heredoc 被内容截断）、
 * 过期文件自动清理。
 */
namespace FastPHP\tools\caches;

class FileCacher {

	private static $cacher = null;
	private $cacheDir = 'caches';

	private function __construct($config){
		if(defined('FP_CACHE_DIR')){
			$this->cacheDir = FP_CACHE_DIR;
		}else{
			$this->cacheDir = FP_PATH.'/caches/';
		}
		if(!is_dir($this->cacheDir)){@mkdir($this->cacheDir, 0777, true);}
	}

	public static function getInstance($config){
		if(self::$cacher == null){self::$cacher = new self($config);}
		return self::$cacher;
	}

	public function get($name){
		$cacheFile = $this->cacheDir.$name.'.php';
		if(!is_file($cacheFile)){return false;}
		$cacheData = @include $cacheFile;
		if(!is_array($cacheData) || !isset($cacheData['expire'])){return false;}
		if($cacheData['expire'] < time()){
			@unlink($cacheFile);
			return false;
		}
		return array_key_exists('data', $cacheData) ? $cacheData['data'] : false;
	}

	public function set($name, $data, $expire){
		$cacheFile = $this->cacheDir.$name.'.php';
		$payload   = base64_encode(serialize(array(
			'data'   => $data,
			'expire' => time() + (int)$expire,
		)));
		$content = '<?php if(!defined("FP_PATH")){exit;} return unserialize(base64_decode("'.$payload.'"));';
		$tmp     = $cacheFile.'.'.uniqid('', true).'.tmp';
		if(file_put_contents($tmp, $content, LOCK_EX) === false){return false;}
		if(!@rename($tmp, $cacheFile)){
			@unlink($tmp);
			return false;
		}
		return true;
	}

	public function removeCache($name){
		$cacheFile = $this->cacheDir.$name.'.php';
		if(!is_file($cacheFile)){return true;}
		return @unlink($cacheFile);
	}

	public function clearCache(){
		$files = scandir($this->cacheDir);
		foreach($files as $v){
			if($v === '.' || $v === '..'){continue;}
			$cacheUrl = $this->cacheDir.$v;
			if(is_file($cacheUrl)){@unlink($cacheUrl);}
		}
		return true;
	}

	public function close(){}
}