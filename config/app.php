<?php
/**
 * 应用开关（散键，直接平铺到配置顶层）
 *
 * 改这里对所有应用生效；某个应用要不同，就在 应用目录/config/app.php 里写同名键。
 */
return array(
	// 控制器/方法不存在时是否静默回退到 index（仅开发环境生效）
	// 生产环境自动关闭，老实返回 404；确需在生产打开时，入口文件 define('FP_ROUTE_FALLBACK', TRUE)
	'routeFallback'  => true,

	// 允许使用的缓存驱动
	'allowCacheType' => array('file', 'memcache', 'redis'),
	// 中间件（全局 / 按控制器分组 / 按控制器.方法）
	'middleware' => array(
		// 全局中间件：所有请求都跑
		'global' => array(
			'app\middleware\Debug'
		),
		// 按控制器分组：'admin' => array('app\middleware\AdminAuth')
		'group'  => array(),
		// 按控制器/方法：'article/edit' => array('app\middleware\Login')
		'route'  => array()
	)
);
