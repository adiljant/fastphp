<?php
/**
 * 后台应用入口（public/admin/，应用目录为项目根的 admin/app/）
 * @link      https://fastphp.hawaskar.com
 * @copyright Copyright (c) 2010-2020 FastPHP.com
 * @license   https://fastphp.hawaskar.com/license
 * @package   FastPHP
 * @author    haijun liu mail:5213606@qq.com
 * @version   2.3.0
 */
// 运行环境 development 开发 / production 生产；缺省 production，本地调试用 SetEnv FP_ENV development
define('FP_ENV'       , (getenv('FP_ENV') ?: 'production'));
define('FP_VIEW_TYPE', 'dir');
define('FP_API'      , false);  // 页面应用：success() / error() 出提示页，不走 JSON
// 项目里如果用 Composer 装了依赖，先加载它的 autoload，再进框架
if(is_file(__DIR__.'/../../vendor/autoload.php')){require_once __DIR__.'/../../vendor/autoload.php';}
include __DIR__.'/../../fastphp/FastPHP.php';
