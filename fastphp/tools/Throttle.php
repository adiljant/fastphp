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
 * 存储：<应用目录>/caches/throttle/*.json（多进程下用 LOCK_EX 追加，计数误差可接受；
 * 高频精确计数请换 redis 或数据库实现）。
 */
namespace fast\tools;

class Throttle {

	protected static $dir = null;

	/** 存储目录：应用缓存目录下的 throttle/ */
	protected static function dir(){
		if(self::$dir === null){
			$dir = defined('FP_PATH') ? FP_PATH.'/caches/throttle' : (sys_get_temp_dir().'/fp_throttle');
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
		if(!is_dir($dir)){@mkdir($dir, 0777, true);}
		$file = self::file($key);
		$data = null;
		if(is_file($file)){
			$raw  = (string)@file_get_contents($file);
			$data = json_decode($raw, true);
		}
		if(!is_array($data) || !isset($data['count'], $data['start']) || time() - (int)$data['start'] > $window){
			$data = array('count' => 1, 'start' => time());
		}else{
			$data['count'] = (int)$data['count'] + 1;
		}
		@file_put_contents($file, json_encode($data), LOCK_EX);
		return $data['count'] <= $limit;
	}

	/** 清除某个 key 的计数 */
	public static function clear($key){
		$file = self::file($key);
		if(is_file($file)){@unlink($file);}
		return true;
	}

	/** 当前窗口内已使用次数 */
	public static function attempts($key){
		$file = self::file($key);
		if(!is_file($file)){return 0;}
		$data = json_decode((string)@file_get_contents($file), true);
		if(!is_array($data) || !isset($data['count'], $data['start'])){return 0;}
		$window = time() - (int)$data['start'];
		// 无窗口信息时按 60 秒估算过期
		return $window > 60 ? 0 : (int)$data['count'];
	}
}
