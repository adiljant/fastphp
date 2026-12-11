<?php
/**
 * 系统 api 接口入口文件
 * @link      http://www.FastPHP.com
 * @copyright Copyright (c) 2010-2020 FastPHP.com
 * @license   http://www.FastPHP.com/license
 * @package   FastPHP
 * @author    haijun liu mail:5213606@qq.com
 * @version   2.0.0
 */
define('FP_DEBUG'       , TRUE ); // 开启调试模式
define('FP_SHOWERROR'   , TRUE ); // 开启运行报错
define('FP_AUTO_DISPLAY', FALSE); // api 接口不需要视图, 关闭框架视图加载
include '../fastphp/FastPHP.php';