---
title: 视图与模板
sidebar_position: 21
---

## 两种布局



```
define('FP_VIEW_TYPE', 'file');  // views/article_detail.php
define('FP_VIEW_TYPE', 'dir');   // views/article/detail.php   ← 推荐
```

`display()` 找模板的规则是「`views/` + `FP_C`（控制器）+ `FP_M`（方法）」，所以 URL 里换了方法名，模板文件名也要跟着换。

显式指定模板可绕过约定：



```
$this->display('common/header.php');
$this->display('article/detail');       // 相对 views/ 的路径
```

## 模板里怎么取值

所有 `assign()` 的变量都是控制器的属性，模板中通过 `$this->` 访问：



```
<title><?php echo e($this->pageInfo[0]); ?></title>
<?php if(!empty($this->list)){ foreach($this->list as $row){ ?>
	<div class="item"><?php echo e($row['title']); ?></div>
<?php } } ?>
```

## 转义

\*\* 所有用户输入输出到 HTML 前都要过 \*\*`e()`：



```
<?php echo e($row['title']); ?>
```

2.0 默认关掉了 1.x 的 `FP_POST_FILTER`（提交时删引号），改成「输出时转义」—— 这是更正确的做法。若老项目依赖旧行为，在入口里：



```
define('FP_POST_FILTER', true);
```

## 公共片段



```
<?php include FP_PATH.'/views/common/header.php'; ?>
... 正文 ...
<?php include FP_PATH.'/views/common/footer.php'; ?>
```

或者用 `fetch()` 拼装：



```
$header = $this->fetch('common/header');
$body   = $this->fetch('article/list');
echo $header.$body;
```

## 布局与局部变量

FastPHP 没有模板引擎，就是原生 PHP，所以任何 PHP 语法都能用：



```
<?php $active = $this->gets[0] === 'about' ? 'active' : ''; ?>
<li class="<?php echo $active; ?>"><a href="/about">关于</a></li>
```

好处是没有学习成本、没有编译开销；代价是模板里别写业务逻辑 —— 查询、计算都放控制器。



***
