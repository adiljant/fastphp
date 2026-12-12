<?php
/**
 * 图片处理（FastPHP\tools\Image 的默认值）
 *
 * quality 小于 100 时 jpg/webp 按质量压缩，png 换算成压缩级别。
 */
return array(
	'quality' => 90,      // 0-100
	'font'    => null,    // 水印字体，null 用框架自带
);
