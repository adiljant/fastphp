<?php
/**
 * 接口应用入口（public/api/，应用目录为项目根的 api/app/）
 * @link      https://fastphp.hawaskar.com
 * @copyright Copyright (c) 2010-2020 FastPHP.com
 * @license   https://fastphp.hawaskar.com/license
 * @package   FastPHP
 * @author    haijun liu mail:5213606@qq.com
 * @version   2.7.3
 */
// 运行环境 development 开发 / production 生产；缺省 production，本地调试用 SetEnv FP_ENV development
define('FP_ENV'         , (getenv('FP_ENV') ?: 'production'));
define('FP_API'        , true);  // 接口模式：success() / error() 输出 JSON
define('FP_AUTO_DISPLAY', FALSE); // 接口不需要视图，关闭框架视图加载
// 项目里如果用 Composer 装了依赖，先加载它的 autoload，再进框架
if(is_file(__DIR__.'/../../vendor/autoload.php')){require_once __DIR__.'/../../vendor/autoload.php';}
include __DIR__.'/../../fastphp/FastPHP.php';
