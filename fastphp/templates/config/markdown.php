<?php
/**
 * Markdown 解析默认配置（首次访问自动生成，可自由修改）
 * 对应 FastPHP\tools\Markdown，说明见开发手册「验证码 / 上传 / 图片 / Markdown」一章
 */
return array(
	// Markdown 解析（fast\tools\Markdown 的默认值；同名键在应用配置里可覆盖）
	// 注意：整段必须挂在 'markdown' 键下，Markdown 读的是 sc('markdown')
	'markdown'          => array(
		'allowHtml'     => false,   // 正文 HTML 是否原样输出（只对作者自己写的内容开启）
		'breaks'        => true,    // 单个换行是否转 <br>
		'headingId'     => 'slug',  // 标题 id：slug（按文字）| number（h-1）| none
		'headingPrefix' => '',      // 标题 id 前缀，如 'md-'
		'toc'           => true,    // 是否收集标题供 toc() 使用
		'autoLink'      => true,    // 裸 URL、<http://> 是否自动成链接
		'highlight'     => false,   // 代码块是否轻量着色（php/js/sql/python 等）
		'xhtml'         => false    // 自闭合标签是否输出 <br />
	),
);
