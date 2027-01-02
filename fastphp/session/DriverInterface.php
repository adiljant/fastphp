<?php
/**
 * Session 存储驱动接口
 * ------------------------------------------------------------------
 * 所有自定义 Session 驱动（File / Cache / Redis / Database 等）均实现本接口。
 * 彻底脱离 PHP 原生 $_SESSION 与 php.ini 的 session.gc_maxlifetime 限制。
 */
namespace fast\session;

interface DriverInterface {

	/**
	 * 读取原始会话数据字符串；不存在或已过期时返回空字符串 ''
	 *
	 * @param string $id 会话 ID
	 * @return string
	 */
	public function read($id);

	/**
	 * 写入原始会话数据并设置服务端过期时间（秒）
	 *
	 * @param string $id     会话 ID
	 * @param string $data   序列化后的会话数据
	 * @param int    $expire 过期秒数（<= 0 时按永久或默认策略处理）
	 * @return bool
	 */
	public function write($id, $data, $expire);

	/**
	 * 删除指定会话
	 *
	 * @param string $id 会话 ID
	 * @return bool
	 */
	public function delete($id);

	/**
	 * 垃圾回收：清理已过期会话
	 *
	 * @param int $maxLifetime 最大存活秒数
	 * @return int|bool 清理的条目数或布尔结果
	 */
	public function gc($maxLifetime);
}
