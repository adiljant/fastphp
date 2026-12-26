<?php
/**
 * Markdown 解析默认配置（首次访问自动生成，可自由修改）
 * 对应 FastPHP\tools\Markdown，说明见开发手册「验证码 / 上传 / 图片 / Markdown」一章
 *
 * config_load() 是「文件名即配置项名」，本文件返回的数组整体成为 sc('markdown')，
 * 所以这里必须直接 return 平铺的键，不能再套一层 'markdown'。
 */
return array(
	// allowHtml 打开后正文 HTML 原样输出，只对「作者自己写的内容」开启
	'allowHtml'     => false,   // 正文 HTML 是否原样输出
	'breaks'        => true,    // 单个换行是否转 <br>
	'headingId'     => 'slug',  // 标题 id：slug（按文字）| number（h-1）| none
	'headingPrefix' => '',      // 标题 id 前缀，如 'md-'
	'toc'           => true,    // 是否收集标题供 toc() 使用
	'autoLink'      => true,    // 裸 URL、<http://> 是否自动成链接
	'highlight'     => false,   // 代码块是否轻量着色（php/js/sql/python 等）
	'xhtml'         => false    // 自闭合标签是否输出 <br />
);
