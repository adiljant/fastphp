<?php
/**
 * 视图
 *
 * layout 设了之后所有控制器默认套这个骨架：
 *   模板 $this->layout() > 控制器 $layout > 本项 > 不套
 */
return array(
	// 默认布局名，对应 应用目录/views/layouts/{name}.php
	// null / '' / false 都表示不套布局
	'layout' => null,
);
