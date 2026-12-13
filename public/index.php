<?php
/**
 * 站点入口（Web 根目录为 public/，应用目录为项目根的 app/）
 * @link      https://fastphp.hawaskar.com
 * @copyright Copyright (c) 2010-2020 FastPHP.com
 * @license   https://fastphp.hawaskar.com/license
 * @package   FastPHP
 * @author    haijun liu mail:5213606@qq.com
 * @version   2.3.0
 */
define('FP_ENV'       , 'development'); // 运行环境 development 开发 / production 生产（调试与报错由它推导）
define('FP_VIEW_TYPE', 'dir'); // 模板路径模式 [ 目录模式 ]
// 项目里如果用 Composer 装了依赖，先加载它的 autoload，再进框架
if(is_file(__DIR__.'/../vendor/autoload.php')){require_once __DIR__.'/../vendor/autoload.php';}
include __DIR__.'/../fastphp/FastPHP.php';
