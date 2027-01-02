<?php
/**
 * 文件型 Session 驱动
 * ------------------------------------------------------------------
 * 特性：
 *   1. 严格校验 session id 格式（防路径穿越）；
 *   2. 写入使用 flock(LOCK_EX) 原子覆盖，读取使用 flock(LOCK_SH) 共享锁；
 *   3. 文件内部封装过期时间戳 {"e": expireTs, "d": data}，
 *      过期判定精确到秒，不依赖 php.ini 或文件系统 mtime 粒度；
 *   4. 目录不存在时自动以 0750 创建，不可写时自动回退到系统临时目录（0700）。
 */
namespace fast\session;

class FileDriver implements DriverInterface {

	/** @var string */
	protected $path;

	/** @var string */
	protected $prefix;

	/**
	 * @param array $options
	 *   - path   string 存储目录
	 *   - prefix string 文件名前缀，默认 'fpsess_'
	 */
	public function __construct(array $options = array()){
		$path = isset($options['path']) ? (string)$options['path'] : '';
		if($path === ''){
			if(defined('FP_SESSION_DIR') && FP_SESSION_DIR !== ''){
				$path = FP_SESSION_DIR;
			}elseif(defined('FP_ROOT') && FP_ROOT !== ''){
				$path = rtrim(FP_ROOT, '/\\').DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'sessions';
			}else{
				$path = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'fp_sessions';
			}
		}
		$this->prefix = isset($options['prefix']) ? preg_replace('/[^A-Za-z0-9_-]/', '', (string)$options['prefix']) : 'fpsess_';
		if($this->prefix === ''){$this->prefix = 'fpsess_';}
		$this->path = $this->ensureDir($path);
	}

	/**
	 * 获取实际存储目录
	 * @return string
	 */
	public function getPath(){
		return $this->path;
	}

	protected function ensureDir($dir){
		$dir = rtrim($dir, '/\\');
		if(!is_dir($dir)){
			@mkdir($dir, 0750, true);
		}
		if(!is_dir($dir) || !is_writable($dir)){
			$fallback = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'fp_sessions';
			if(!is_dir($fallback)){
				@mkdir($fallback, 0700, true);
			}
			return $fallback;
		}
		return $dir;
	}

	/**
	 * 校验并映射会话文件路径（防路径穿越）
	 * @param string $id
	 * @return string|null
	 */
	protected function fileFor($id){
		$id = (string)$id;
		if(!preg_match('/^[A-Za-z0-9_-]{16,128}$/', $id)){
			return null;
		}
		return $this->path.DIRECTORY_SEPARATOR.$this->prefix.$id;
	}

	public function read($id){
		$file = $this->fileFor($id);
		if($file === null || !is_file($file)){
			return '';
		}
		$fp = @fopen($file, 'rb');
		if(!$fp){
			return '';
		}
		$raw = '';
		if(@flock($fp, LOCK_SH)){
			$raw = stream_get_contents($fp);
			@flock($fp, LOCK_UN);
		}
		@fclose($fp);
		if(!is_string($raw) || $raw === ''){
			return '';
		}
		$env = json_decode($raw, true);
		if(!is_array($env) || !array_key_exists('e', $env) || !array_key_exists('d', $env)){
			return '';
		}
		$expireAt = (int)$env['e'];
		if($expireAt > 0 && time() >= $expireAt){
			@unlink($file);
			return '';
		}
		return is_string($env['d']) ? $env['d'] : '';
	}

	public function write($id, $data, $expire){
		$file = $this->fileFor($id);
		if($file === null){
			return false;
		}
		$expire = (int)$expire;
		$expireAt = $expire > 0 ? (time() + $expire) : 0;
		$payload = json_encode(array('e' => $expireAt, 'd' => (string)$data), JSON_UNESCAPED_UNICODE);
		if($payload === false){
			return false;
		}
		$fp = @fopen($file, 'c+b');
		if(!$fp){
			return false;
		}
		$ok = false;
		if(@flock($fp, LOCK_EX)){
			rewind($fp);
			ftruncate($fp, 0);
			$written = fwrite($fp, $payload);
			fflush($fp);
			$ok = ($written !== false && $written === strlen($payload));
			@flock($fp, LOCK_UN);
		}
		@fclose($fp);
		if($ok){
			@chmod($file, 0640);
		}
		return $ok;
	}

	public function delete($id){
		$file = $this->fileFor($id);
		if($file === null){
			return false;
		}
		if(!is_file($file)){
			return true;
		}
		return @unlink($file);
	}

	public function gc($maxLifetime){
		$dir = $this->path;
		if(!is_dir($dir)){
			return 0;
		}
		$now = time();
		$maxLifetime = (int)$maxLifetime;
		$deleted = 0;
		$pattern = $dir.DIRECTORY_SEPARATOR.$this->prefix.'*';
		$files = @glob($pattern);
		if(!is_array($files)){
			return 0;
		}
		foreach($files as $file){
			if(!is_file($file)){continue;}
			$expired = false;
			$hasEnvelope = false;
			$fp = @fopen($file, 'rb');
			if($fp){
				if(@flock($fp, LOCK_SH)){
					$raw = stream_get_contents($fp);
					@flock($fp, LOCK_UN);
					if(is_string($raw) && $raw !== ''){
						$env = json_decode($raw, true);
						if(is_array($env) && array_key_exists('e', $env)){
							$hasEnvelope = true;
							$exp = (int)$env['e'];
							if($exp > 0 && $now >= $exp){
								$expired = true;
							}
						}
					}
				}
				@fclose($fp);
			}
			// 兜底：仅在没有有效信封时才按文件修改时间判断
			if(!$hasEnvelope && !$expired && $maxLifetime > 0){
				$mtime = @filemtime($file);
				if($mtime !== false && ($now - $mtime) >= $maxLifetime){
					$expired = true;
				}
			}
			if($expired && @unlink($file)){
				$deleted++;
			}
		}
		return $deleted;
	}
}
