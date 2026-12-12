<?php
/**
 * 应用开关（散键，直接平铺到配置顶层）
 *
 * 改这里对所有应用生效；某个应用要不同，就在 应用目录/config/app.php 里写同名键。
 */
return array(
	// 控制器/方法不存在时是否静默回退到 index
	// 生产环境建议 false：老实返回 404，而不是把错误 url 当首页内容输出
	'routeFallback'  => true,

	// 允许使用的缓存驱动
	'allowCacheType' => array('file', 'memcache', 'redis'),
);
