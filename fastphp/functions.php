<?php
/**
 * 框架函数入口（聚合）
 * FastPHP 2.x
 *
 * 历史上所有函数都堆在这一个文件里，2.1 起按职责拆开：
 *   bootstrap.php  错误处理 + FastException
 *   autoload.php   文件定位与类自动加载
 *   helpers.php    全局助手函数（配置 / 路由 / DB / 请求响应 / 会话 / 视图 / 缓存）
 *
 * 只 require 本文件即可，行为与拆分前完全一致。
 */
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/autoload.php';
require_once __DIR__.'/helpers.php';

/* 公共函数：<站点根>/common/functions.php 存在时载入，纯框架目录可以没有 */
if(defined('FP_COMMON') && is_file(FP_COMMON.FP_DS.'functions.php')){
	require_once FP_COMMON.FP_DS.'functions.php';
}
