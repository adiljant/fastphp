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

## 防缓存击穿：remember

高并发下最容易出事的是「缓存刚好过期，几百个请求同时回源查库」。`Cache::remember()` 用文件锁保证同一个键只有一次回源，其余请求短暂等待后直接复用结果：

```php
use fast\Cache;

$hot = Cache::remember('home_hot', function(){
	return db('article')->where('status', 1)->order('id', 'desc')->limit(10)->select();
}, 600);
```

签名：`remember($name, \Closure $callback, $expire = null, $wait = 2.0)`

- 命中直接返回，不执行回调；
- 未命中时抢锁，抢到的进程执行回调并写缓存；
- 没抢到的进程每 20 毫秒重试一次读缓存，最多等 `$wait` 秒；
- 等待超时则阻塞抢锁，拿到锁后先再读一次缓存，确实没有才由自己回源（避免请求挂死）。

回调返回 `null` 或 `false` 时不写缓存，适合「查不到就是查不到」的场景。

## 驱动兼容性说明（2.7.4）

- **Redis（phpredis 5+/6+）**：`RedisCacher` 已将废弃/移除的 `delete()` 替换为 `del()`，并为 `scan()` 增加 `$keys === false` 保护，支持 `timeout` 与 `database` 配置项。
- **FileCacher**：`get()` 在校验 HMAC-SHA256 签名后额外传入 `array('allowed_classes' => array('stdClass'))`（兼容 `stdClass` 对象缓存，同时拦截任意类反序列化）；独立使用且仅定义 `FP_CACHE_DIR` 时不再因缺少 `FP_PATH` 而退出。
- **Memcache / Memcached**：`removeCache()` 现返回底层删除结果；注意新版 Memcached 上 `getAllKeys()` 可能不可用，按前缀清理不保证覆盖全部键。
