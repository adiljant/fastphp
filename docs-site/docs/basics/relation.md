---
title: 关联查询
sidebar_position: 24
---

## 四种关联



```php
class Article extends Model {
	// 文章 -> 作者：本表 user_id 指向 user.id
	public function user(){
		return $this->belongsTo('User', 'user_id', 'id');
	}
	// 文章 -> 评论：评论表 article_id 指向本表 id
	public function comments(){
		return $this->hasMany('Comment', 'article_id', 'id');
	}
	// 文章 -> 封面：一对一
	public function cover(){
		return $this->hasOne('Attach', 'article_id', 'id');
	}
	// 文章 <-> 标签：中间表 article_tag
	public function tags(){
		return $this->belongsToMany('Tag', 'article_tag', 'article_id', 'tag_id');
	}
}
```

`belongsTo('User', ...)` 里的 `User` 就是 `app/models/user.php` 中 `class User` 的类名；类名与文件名一致，不带 `Model` 后缀。

框架只认这一种写法：写 `belongsTo('userModel')` 会直接抛「关联模型不存在」，不会有后缀回退。

## 读取



```php
$row = model('article')->find(1);
echo $row->user->nickname;      // 懒加载，第一次访问才发 SQL
foreach($row->comments as $c){  // 返回 Collection
	echo $c->content;
}
```

## 预载：解决 N+1



```php
$list = model('article')->with(array('user', 'comments'))->select();
foreach($list as $row){
	echo $row->user->nickname;   // 已预载，零额外 SQL
}
```

预载先收集所有父级主键，再用**一条** `IN` 查询把子数据捞回来。10 条文章从 1+20 条 SQL 降到 3 条。

支持嵌套：`with(array('comments.user'))`。

## 统计关联数量



```php
$list = model('article')->withCount(array('comments'))->select();
foreach($list as $row){
	echo $row->comments_count;
}
```

## 关联写入（多对多）



```php
$article = model('article')->find(1);
$article->tags()->attach(3);                        // 加一个
$article->tags()->attach(4, array('sort' => 10));   // 带中间表附加字段
$article->tags()->detach(3);                        // 去掉一个
$article->tags()->detach();                         // 全清
$article->tags()->sync(array(5, 6, 7));             // 对齐成这三条
```

## 什么时候用关联，什么时候用 join



| 场景                          | 选择                             |
| --------------------------- | ------------------------------ |
| 列表页只要子表的一个字段（如作者昵称）         | `leftJoin` + `field`，一条 SQL 更省 |
| 列表页要完整子对象、还要 `toArray()` 输出 | `with()` 预载                    |
| 详情页只取一条                     | 懒加载就行                          |
| 要按子表条件筛选主表                  | `join` 或 `whereExists`         |

关联的优势是「代码语义清晰 + 自动转模型对象」，join 的优势是「一次网络往返」。别为了统一而统一。



***
