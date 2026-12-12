<?php
/**
 * 自定义路由表
 * 键：URL 第一段；值：array(控制器, 方法, 参数数组)
 *
 * 用法示例（去掉注释即可生效）：
 * return array(
 *     'login'  => array('User', 'login',  array('validate' => 'UserAuth.login')),
 *     'signup' => array('User', 'signup', array('validate' => 'User.add')),
 *     'post'   => array('Post', 'detail', array('id' => 1)),
 * );
 *
 * 第三项支持：
 * - validate => '验证器名.场景'：请求进入控制器前先验证，失败返回 HTTP 422
 * - 其它键值对会作为参数传给方法（validate 键会被剔除）
 *
 * 注意：需要在入口文件里 define('FP_ROUTE', true) 才启用。
 */
return array();