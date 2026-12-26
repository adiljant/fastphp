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
// 运行环境 development 开发 / production 生产（调试与报错由它推导）
// 缺省按 production 处理（安全默认）；本地调试请在入口上方 .htaccess 里 SetEnv FP_ENV development，
// 或在系统环境变量里设置 FP_ENV，不要再把 development 写死在这里。
define('FP_ENV'       , (getenv('FP_ENV') ?: 'production'));
define('FP_VIEW_TYPE', 'dir'); // 模板路径模式 [ 目录模式 ]
define('FP_API'      , false); // 页面应用：success() / error() 出提示页，不走 JSON
// 项目里如果用 Composer 装了依赖，先加载它的 autoload，再进框架
if(is_file(__DIR__.'/../vendor/autoload.php')){require_once __DIR__.'/../vendor/autoload.php';}
include __DIR__.'/../fastphp/FastPHP.php';
