<?php
/**
 * 应用开关（散键，直接平铺到配置顶层）
 *
 * 改这里对所有应用生效；某个应用要不同，就在 应用目录/config/app.php 里写同名键。
 */
return array(
	// 控制器/方法不存在时是否静默回退到 index
	// 默认 false：不存在的 URL 老实返回 404（安全默认）。
	// 开发环境想保留 1.x 的静默兜底，入口文件 define('FP_ROUTE_FALLBACK', TRUE)
	'routeFallback'  => false,

	// 强制 HTTPS：true 时 HTTP 请求 301 跳转到 https
	'forceHttps'     => false,

	// 允许使用的缓存驱动
	'allowCacheType' => array('file', 'memcache', 'redis'),
	// 中间件（全局 / 按控制器分组 / 按控制器.方法）
	//
	// 中间件类属于某个应用（类文件放 应用目录/middleware/），所以这里默认留空：
	// 多应用共用这份全局配置，谁需要中间件就在自己的 应用目录/config/app.php 里登记，避免某个应用缺类直接报错。
	//
	// 示例（写在 应用目录/config/app.php 里）：
	//     'middleware' => array(
	//         'global' => array('app\middleware\Debug'),
	//         'group'  => array('admin' => array('app\middleware\AdminAuth')),
	//         'route'  => array('article/edit' => array('app\middleware\Login'))
	//     )
	'middleware' => array(
		'global' => array(),
		'group'  => array(),
		'route'  => array()
	)
);
