---
title: 缓存
sidebar_position: 29
---

## 配置



```php
// config/cache.php
'cache' => array(
	'type'     => 'file',      // file | redis | memcache
	'host'     => '127.0.0.1',
	'port'     => '6379',
	'password' => '',
	'pre'      => 'fastphp_',  // 键前缀
),
'allowCacheType' => array('file', 'memcache', 'redis'),
```

## 控制器里用



```php
public function index(){
	$this->cache('article_list', null, 'queryList', 3600);
	// 取数结果写入 $this->article_list，模板里直接用
}
private function queryList(){
	return db('article')->where('status', 1)->order('id', 'desc')->limit(10)->select();
}
```

参数：`cache($name, $id = null, $queryMethod, $timer = 3600, $isSuper = true)`



* `$name`：缓存名

* `$id`：区分同一缓存的不同维度（如栏目 id），会拼进最终键名

* `$queryMethod`：缓存未命中时调用的方法名（必须是本类的方法）

* `$timer`：有效期秒数

* `$isSuper`：是否把当前控制器 / 方法名拼进键名（默认拼，避免不同页面互相覆盖）

## 清理



```php
$this->removeCache('article_list');   // 删一个
$this->clearCache();                  // 清全部（慎用，会清掉整个前缀下的键）
```

模型里也有同名 `cache()` / `removeCache()`，语义一致，区别是模型版直接返回数据而不是赋属性。

## 模型里用



```php
class Article extends Model {
	public function hotList($limit = 10){
		return $this->cache('hot', $limit, 'queryHot', 600);
	}
	private function queryHot(){
		return $this->where('status', 1)->order('views', 'desc')->limit(10)->select();
	}
}
```

## 调试时关掉缓存

入口里：



```php
define('FP_CLOSE_CACHE', true);
```

所有 `cache()` 调用退化成直接执行取数方法，方便观察数据变化。



***
