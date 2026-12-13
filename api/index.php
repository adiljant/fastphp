<?php
/**
 * 系统 api 接口入口文件
 * @link      https://fastphp.hawaskar.com
 * @copyright Copyright (c) 2010-2020 FastPHP.com
 * @license   https://fastphp.hawaskar.com/license
 * @package   FastPHP
 * @author    haijun liu mail:5213606@qq.com
 * @version   2.1.2
 */
define('FP_ENV'         , 'development'); // 运行环境 development 开发 / production 生产
define('FP_AUTO_DISPLAY', FALSE); // api 接口不需要视图, 关闭框架视图加载
// 项目里如果用 Composer 装了依赖，先加载它的 autoload，再进框架
if(is_file(__DIR__.'/../vendor/autoload.php')){require_once __DIR__.'/../vendor/autoload.php';}
include '../fastphp/FastPHP.php';