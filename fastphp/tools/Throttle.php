<?php
/**
 * 访问限流（文件存储，零依赖）
 * ------------------------------------------------------------------
 * 登录、验证码发送、接口防刷等场景用：同一个 key 在一个时间窗口内最多允许 limit 次。
 *
 * 用法：
 *   $ip = request()->ip();
 *   if(!\fast\tools\Throttle::hit('login:'.$ip, 5, 60)){
 *       return $this->error('尝试次数过多，请 1 分钟后再试', null, 429);
 *   }
 *   或使用助手函数：throttle_hit('login:'.$ip, 5, 60) / throttle_clear(...)
 *
 * 存储：<站点根>/storage/throttle/*.json（放在 Web 根之外，避免限流键——通常含 IP——被直接下载）。
 * 多进程下用 LOCK_EX 写文件，计数仍有误差；高频精确计数请换 redis 或数据库实现。
 *
 * 2.7 修复：
 *   - window 一起写进 JSON，attempts() 读回，不再硬编码 60 秒
 *     （原先 hit($k, 5, 3600) 后 60 秒 attempts() 就返回 0，与实际仍被限流的状态矛盾）
 *   - 存储目录移到 storage/（旧布局下 caches/ 可能在 Web 根内）
 */
namespace fast\tools;

class Throttle {

	protected static $dir = null;

	/** 存储目录：站点根 storage/throttle（Web 根之外） */
	protected static function dir(){
		if(self::$dir === null){
			if(defined('FP_THROTTLE_DIR')){
				$dir = FP_THROTTLE_DIR;
			}elseif(defined('FP_ROOT')){
				$dir = FP_ROOT.FP_DS.'storage'.FP_DS.'throttle';
			}elseif(defined('FP_PATH')){
				$dir = FP_PATH.'/caches/throttle';
			}else{
				$dir = sys_get_temp_dir().'/fp_throttle';
			}
			self::$dir = rtrim(str_replace('\\', '/', $dir), '/');
		}
		return self::$dir;
	}

	protected static function file($key){
		return self::dir().'/'.md5((string)$key).'.json';
	}

	/**
	 * 命中一次计数：未超限返回 true（放行），超限返回 false
	 * @param string $key    限流标识（建议带 IP / 用户 id / 动作）
	 * @param int    $limit  窗口内最大次数
	 * @param int    $window 窗口秒数
	 */
	public static function hit($key, $limit = 5, $window = 60){
		$limit  = max(1, (int)$limit);
		$window = max(1, (int)$window);
		$dir    = self::dir();
		if(!is_dir($dir)){@mkdir($dir, 0750, true);}
		if(mt_rand(1, 100) === 1){self::gc();}
		$file = self::file($key);
		$now  = time();
		$fp   = @fopen($file, 'c+');
		if(!$fp){return true;}
		if(!@flock($fp, LOCK_EX)){fclose($fp); return true;}
		$raw  = stream_get_contents($fp);
		$data = ($raw !== false && $raw !== '') ? json_decode($raw, true) : null;
		if(!is_array($data) || !isset($data['count'], $data['start']) || $now - (int)$data['start'] >= $window){
			$data = array('count' => 1, 'start' => $now, 'window' => $window);
		}else{
			$data['count']  = (int)$data['count'] + 1;
			$data['window'] = $window;
		}
		rewind($fp);
		ftruncate($fp, 0);
		fwrite($fp, json_encode($data));
		fflush($fp);
		flock($fp, LOCK_UN);
		fclose($fp);
		return $data['count'] <= $limit;
	}

	/** 清除某个 key 的计数 */
	public static function clear($key){
		$file = self::file($key);
		if(is_file($file)){@unlink($file);}
		return true;
	}

	/**
	 * 当前窗口内已使用次数
	 * window 从存储里读回（hit() 时写入）；老数据没有该字段时按 60 秒兜底
	 */
	public static function attempts($key){
		$file = self::file($key);
		if(!is_file($file)){return 0;}
		$data = json_decode((string)@file_get_contents($file), true);
		if(!is_array($data) || !isset($data['count'], $data['start'])){return 0;}
		$window = isset($data['window']) ? max(1, (int)$data['window']) : 60;
		$elapsed = time() - (int)$data['start'];
		return $elapsed >= $window ? 0 : (int)$data['count'];
	}

	/** 清理已过期的限流文件 */
	public static function gc(){
		$dir = self::dir();
		$files = @glob($dir.'/*.json');
		if(empty($files)){return 0;}
		$now = time();
		$removed = 0;
		foreach($files as $f){
			$data = json_decode((string)@file_get_contents($f), true);
			if(!is_array($data) || !isset($data['start'])){continue;}
			$window = isset($data['window']) ? max(1, (int)$data['window']) : 60;
			if($now - (int)$data['start'] >= $window){
				if(@unlink($f)){$removed++;}
			}
		}
		return $removed;
	}
}
