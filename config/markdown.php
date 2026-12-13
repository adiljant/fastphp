<?php
return array(
	// Markdown 解析（FastPHP\tools\Markdown 的默认值；config/markdown.php 可覆盖）
	// allowHtml 打开后正文 HTML 原样输出，只对「作者自己写的内容」开启
	'markdown'          => array(
		'allowHtml'     => false,   // 是否允许正文 HTML 原样输出
		'breaks'        => true,    // 单个换行转 <br>
		'headingId'     => 'slug',  // 标题 id：slug | number | none
		'headingPrefix' => '',      // 标题 id 前缀
		'toc'           => true,    // 收集标题供 toc() 使用
		'autoLink'      => true,    // 裸 URL 自动成链接
		'highlight'     => false,   // 代码块轻量着色（php/js/sql/python）
		'xhtml'         => false    // 自闭合标签输出 <br />
	),
);
