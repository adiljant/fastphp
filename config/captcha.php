<?php
/**
 * 图形验证码（FastPHP\tools\Captcha 的默认值）
 *
 * 构造时传数组只覆盖对应键，其余读这里。
 */
return array(
	'length'   => 4,              // 字符个数，最少 2
	'width'    => 110,            // 宽，最小 60
	'height'   => 36,             // 高，最小 20
	'charset'  => 'abcdefghkmnprstuvwxyzABCDEFGHKMNPRSTUVWXYZ23456789',  // 去掉了 o/l/i/0/1
	'fontsize' => 16,             // 字号
	'font'     => null,           // null 用 fastphp/tools/fonts/auxin.otf，写了路径但文件不存在会报错
	'line'     => 6,              // 干扰线条数
	'dot'      => 80,             // 干扰点数
	'angle'    => 30,             // 单字最大倾斜角度
	'session'  => 'fp_captcha',   // session 键名，一页多个验证码时用它区分
	'ttl'      => 300,            // 有效期（秒）
);
