---
title: 分页
sidebar_position: 28
---

## 两种写法

**新式（推荐）**：



```php
$result = db('article')->where('status', 1)->order('id', 'desc')->paginate(15);
$result['data'];    // 当前页数据
$result['total'];   // 总条数
$result['page'];    // 当前页
$result['size'];    // 每页条数
$result['pages'];   // 总页数
$result['pager'];   // 分页对象
```

模型场景返回的 `data` 是 `Collection`（元素是模型对象）；纯 `db()` 场景返回二维数组。

**另一种取数方式**：



```php
list($data, $pager) = db('article')->page(15)->select();
```

## `page()` 的两种语义



```php
db('article')->page(15)->select();        // 每页 15 条 → array(数据, 分页对象)
db('article')->page(2, 15)->select();     // 第 2 页每页 15 条 → 直接返回行数组
```

双参形态页码是你指定的，所以不再返回分页对象。

## 输出分页 HTML



```php
echo $pager->pager();
```

样式在 `fastphp/tools/page.php` 里，想改外观就改这个文件的 HTML 片段，或者自己按 `page` / `pages` / `total` 拼。

## GROUP BY 场景的总数

1.x 在 `group by` 时 `count()` 会算错。2.0 改成「包一层子查询再 count」，所以：



```php
$r = db('article')->field('cate_id, count(*) as c')->group('cate_id')->paginate(10);
$r['total'];   // 分类数，正确
```



***
