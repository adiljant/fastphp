---
title: 性能实践
sidebar_position: 41
---

## 别在循环里查库

```php
// 错：N+1
foreach($list as $row){
	$user = db('user')->where('id', $row['user_id'])->find();
}
// 对：预载
$list = model('article')->with(array('user'))->select();
// 或者：一次取出再内存关联
$users = db('user')->whereIn('id', array_column($list, 'user_id'))->column('nickname', 'id');
```

## 大数据量

* 导出 / 批处理：用 `cursor()` 或 `chunk()`，不要 `select()` 全量

* 批量插入：`insertAll()`，自动分 200 条一批

* 只取需要的列：`field('id, title')`

## 延迟写入

浏览量、最后活跃时间这类「允许最终一致」的写操作，用 `lazySave()` 合并成一次 UPDATE。

## 缓存策略

| 数据            | 建议                           |
| ------------- | ---------------------------- |
| 导航、分类树        | 文件缓存 1 小时                    |
| 首页列表          | 文件缓存 5 分钟                    |
| 详情页           | 缓存 10 分钟，更新时 `removeCache()` |
| 用户 session 相关 | 不缓存                          |

高并发回源用 `Cache::remember()`，内置文件锁防击穿。

## OPcache

生产环境务必开：

```ini
zend_extension=opcache
opcache.enable=1
opcache.memory_consumption=128
opcache.max_accelerated_files=10000
opcache.validate_timestamps=0   ; 上线后关掉，改代码要 reload
```

## 索引

框架帮你写出正确的 SQL，但索引得自己建。常见：

```sql
ALTER TABLE fp_article ADD INDEX idx_status_id (status, id);
ALTER TABLE fp_article ADD INDEX idx_cate_status (cate_id, status);
ALTER TABLE fp_comment ADD INDEX idx_article (article_id, id);
```

## 连接复用与断线重连

同一请求内同名连接只建一次（按配置名复用 PDO）；连接被 MySQL 断开（2006 / 2013）时，框架自动重建连接并重试当前 SQL 一次，长驻 CLI 任务不会因为空闲超时中断。

***

