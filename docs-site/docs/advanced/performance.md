---
title: 性能实践
sidebar_position: 41
---

## SQL 注入



* 所有值走 `?` 绑定，默认 `EMULATE_PREPARES = false`

* 字段名、表名、`order` 字段、`raw` 片段过白名单，含 `;`、`--`、`/*`、`#` 直接抛 `FastException`

**不要**这样写：



```php
db('article')->whereRaw("id = ".$_GET['id']);      // 错
```

**要**这样写：



```php
db('article')->where('id', (int)$_GET['id']);
db('article')->whereRaw('id = ?', array((int)$_GET['id']));
```

## XSS

输出到 HTML 一律 `e()`：



```php
<?php echo e($row['title']); ?>
```

不要把 1.x 的 `FP_POST_FILTER` 当成主要防线 —— 它会破坏数据（把引号删掉），只在遗留项目里开。

## CSRF

框架没内置 CSRF 中间件（保持轻量），但提供了 token 助手：



```php
// 表单里
<input type="hidden" name="_token" value="<?php echo setToken(); ?>">
// 控制器里校验
if(!hash_equals(getToken(), (string)$this->request()->post('_token'))){
	$this->error('请求已过期，请刷新页面');
}
```

## 上传



```php
$file = $this->request()->file('avatar');
if($file && $file['error'] === UPLOAD_ERR_OK){
	$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
	if(!in_array($ext, array('jpg', 'png', 'webp'))){$this->error('只允许图片');}
	if($file['size'] > 2 * 1024 * 1024){$this->error('不能超过 2MB');}
	$name = date('Ym').'/'.md5_file($file['tmp_name']).'.'.$ext;
	$dir  = FP_PATH.'/../uploads/'.dirname($name);
	if(!is_dir($dir)){mkdir($dir, 0777, true);}
	move_uploaded_file($file['tmp_name'], FP_PATH.'/../uploads/'.$name);
}
```

要点：**白名单扩展名**、**大小上限**、**重命名**、**上传目录禁止执行 PHP**。

Nginx 里给上传目录加：



```nginx
location ^~ /uploads/ {
    location ~ .php$ { deny all; }
}
```

## 越权

用模型的 `$readonly` 挡住批量赋值里的敏感字段：



```php
protected $readonly = array('user_id', 'is_admin', 'create_time');
```

再加一层业务校验：



```php
$article = model('article')->find($id);
if($article->user_id != $_SESSION['uid']){$this->error('无权操作');}
```



***
