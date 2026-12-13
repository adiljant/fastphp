<?php
/**
 * 日志配置
 * 日志按天写入 storage/logs/日期.log，可用 \fast\Log::info() 等方法记录。
 */
return array(
	// 总开关，关闭后所有日志不落盘
	'enabled'  => true,

	// 最低记录级别：debug < info < notice < warning < error < critical
	// 生产环境推荐 'warning'，只留问题和告警，避免日志膨胀
	'level'    => 'debug',

	// 日志目录，相对路径按站点根目录解析
	'path'     => 'storage/logs',

	// 留空按日期分文件（2026-12-13.log）；填 'app.log' 则所有日志写一个文件
	'file'     => '',

	// 日志保留天数，写入时随机触发清理，0 表示不清理
	'keepDays' => 30
);
