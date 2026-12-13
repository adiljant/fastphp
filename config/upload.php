<?php
/**
 * 文件上传（FastPHP\tools\Upload 的默认值）
 *
 * savePath 相对项目根（Web 根 public/ 的上一级），写绝对路径也认；urlPath 是对外访问前缀（Web 根下的相对地址）。
 */
return array(
	'maxSize'   => 2097152,                            // 2M，0 表示不限
	'exts'      => array('jpg', 'jpeg', 'png', 'gif', 'webp'),  // 允许的扩展名
	'savePath'  => 'public/upload',                    // 保存目录（相对项目根）
	'urlPath'   => '/upload',                   // 返回 url 的前缀（Web 根即 public/）
	'autoSub'   => true,                               // 按 年/月/日 分子目录
	'autoName'  => true,                               // 随机文件名
	'replace'   => true,                               // 同名文件覆盖
	'checkMime' => true,                               // 校验真实 MIME，防改名木马
);
