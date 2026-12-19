---
title: 数据库与查询构造器
sidebar_position: 24
---

## 连接是懒加载的



```php
db('article');               // 什么都没执行，不会连库
db('article')->count();      // 这时才 new PDO
```

连接参数固定：`ERRMODE_EXCEPTION`、`FETCH_ASSOC`、`EMULATE_PREPARES = false`（真预处理）。

## 取查询对象



```php
db('article');                // 默认连接 db
db('article', 'db_log');      // 指定连接（配置里的键名）
db('article')->alias('a');    // 表别名用 alias()
```

> 第二个参数是
> **连接名**
> ，不是别名。想要别名请用
> `alias()`
> 。

## 条件：三种写法



```php
// ① 关联数组 + 运算符 DSL
db('article')->where(array(
	'status'      => 1,
	'views'       => array('>=' => 100, '<=' => 500),   // 同字段多运算符自动加括号
	'title'       => array('like' => '%php%'),
	'cate_id'     => array('in' => array(1, 2, 3)),
	'deleted_at'  => array('null' => true),
	'create_time' => array('between' => array(1600000000, 1700000000)),
	'level'       => array(1, 2, 3),                    // 列表 = IN
))->select();
// ② 字段 / 运算符 / 值
db('article')->where('status', 1)->where('views', '>=', 100)->select();
db('article')->where('id', 'in', array(1, 2, 3))->select();
// ③ 原生 + 绑定
db('article')->where('id = ? and status = ?', array(1, 1))->find();
```

支持的运算符：`= != <> > >= < <= like not like in not in between not between is null is not null`，别名 `eq neq ne gt egt lt elt`。

## 更多 where 组合

```php
// OR：status = 1 OR is_top = 1
db('article')->where('status', 1)->orWhere('is_top', 1)->select();

// 一组 OR 整体加括号：status = 1 AND ( is_top = 1 OR is_hot = 1 )
db('article')->where('status', 1)
	->whereOr(array('is_top' => 1, 'is_hot' => 1))
	->select();

// 同一个字段的 OR 用 whereGroup 更直观
db('article')->where('status', 1)
	->whereGroup(function($q){
		$q->where('cate_id', 2)->orWhere('cate_id', 3);
	})
	->select();
```

```php
// IN / NOT IN（空数组会编译成 1 = 0 / 1 = 1，不会报 SQL 错）
db('article')->whereIn('id', array(1, 2, 3))->select();
db('article')->whereNotIn('cate_id', array(5, 6))->select();

// NULL
db('article')->whereNull('deleted_at')->select();
db('article')->whereNotNull('cover')->select();

// BETWEEN（包含边界）
db('article')->whereBetween('views', array(100, 500))->select();
db('article')->whereNotBetween('id', array(1, 100))->select();

// LIKE：百分号要自己写
db('article')->whereLike('title', '%ThinkPHP%')->select();
db('article')->whereNotLike('title', '草稿%')->select();

// 原生片段 + 绑定，不要直接把变量拼进 SQL
db('article')->whereRaw('views > ? AND created_at >= ?', array(100, $start))->select();

// EXISTS 子查询：有评论的文章
db('article')->whereExists(function($q){
	$q->table('comment')->whereRaw('comment.article_id = article.id');
})->select();
```

`when()` 适合后台筛选表单，参数为空就自动跳过：

```php
$keyword = trim((string)request()->get('keyword', ''));
$cateId  = (int)request()->get('cate_id', 0);

$list = db('article')
	->when($keyword !== '', function($q) use ($keyword){
		$q->whereLike('title', '%'.$keyword.'%');
	})
	->when($cateId > 0, function($q) use ($cateId){
		$q->where('cate_id', $cateId);
	})
	->order('id desc')
	->paginate(15);
```

几个容易踩的点：

| 写法 | 结果 | 建议 |
| --- | --- | --- |
| `where('status', '')` | 生成 `status = ''`，不是“不加条件” | 用 `when($status !== '', ...)` |
| `where('deleted_at', null)` | 生成 `IS NULL` | 明确语义时用 `whereNull()` |
| `where('id', 'in', array())` | 生成 `1 = 0`，查不到数据 | 正常行为，避免拼出全表 |
| `where('title', 'like', $kw)` | `%` 要自己加 | `'%'.$kw.'%'` |
| `order($str)` / `field($str)` | 字符串会走白名单 | 不接受用户原样传入的字段名 |

## 条件分组与动态筛选



```php
// 括号分组：WHERE status = 1 AND ( user_id = 5 OR is_top = 1 )
db('article')
	->where('status', 1)
	->whereGroup(function($q){
		$q->where('user_id', 5)->orWhere('is_top', 1);
	})
	->select();
// 动态追加：条件成立才加
db('article')
	->when($keyword !== '', function($q) use ($keyword){
		$q->where('title', 'like', '%'.$keyword.'%');
	})
	->when($cateId > 0, function($q) use ($cateId){
		$q->where('cate_id', $cateId);
	})
	->select();
```

## 联表



```php
db('article')->alias('a')
	->leftJoin('user u', 'a.user_id = u.id')
	->field('a.id, a.title, u.nickname')
	->where('a.status', 1)
	->order('a.id', 'desc')
	->select();
// 四参写法
db('article')->alias('a')->leftJoin('user u', 'a.user_id', '=', 'u.id')->select();
```

表名会自动补前缀，别名会自动加反引号。`join / leftJoin / rightJoin / innerJoin / joinRaw` 都在。

## 字段 / 分组 / 排序 / 分页



```php
db('article')
	->field('cate_id, count(*) as total, max(views) as max_views')
	->group('cate_id')
	->having('count(*) > 2')
	->order('total', 'desc')
	->limit(10, 0)     // 长度在前，偏移在后
	->select();
```

`order('views desc, id asc')` 和 `order('views', 'desc')` 都支持；`orderRaw()` 用于特殊写法。

## 取数



```php
$one   = db('article')->where('id', 1)->find();      // 一行 | null
$list  = db('article')->where('status', 1)->select();// 二维数组
$ids   = db('article')->column('id');                // [1,2,3]
$map   = db('article')->column('title', 'id');       // [1 => '标题1']
$title = db('article')->where('id', 1)->value('title');
$n     = db('article')->count();
$sum   = db('article')->sum('views');
```

大数据量场景，别用 `select()` 全量拉：



```php
// 游标：一批一批取，内存平稳
foreach(db('article')->cursor(1000) as $row){ /* ... */ }
// 分块：返回 false 可提前结束
db('article')->chunk(500, function($rows){
	foreach($rows as $row){ /* ... */ }
});
// 逐行
db('article')->each(function($row){ /* ... */ });
```

## 写入



```php
$id = db('article')->insert(array('title' => '标题', 'status' => 1)); // 返回自增 ID
db('article')->insertAll($rows);                                     // 批量（自动 200 条一批）
db('article')->where('id', 1)->update(array('title' => '新标题'));
db('article')->where('id', 1)->increment('views', 1);
db('article')->where('id', 1)->decrement('stock', 2);
db('article')->updateOrInsert(array('id' => 1), array('title' => 'x')); // 有则更新无则插入
db('article')->where('id', 1)->delete();
db('article')->truncate();                                           // 危险操作
```

**保护**：`update()` / `delete()` 不带条件直接抛异常。确实要全表就显式写 `whereRaw('1 = 1')`。

## 事务



```php
// 闭包式：异常自动回滚，正常自动提交
\fast\tools\Database::transaction(function($conn){
	db('account')->where('id', 1)->decrement('money', 100);
	db('account')->where('id', 2)->increment('money', 100);
});
// 手动式
$q = db('account');
$q->beginTransaction();
try{
	$q->where('id', 1)->decrement('money', 100);
	$q->commit();
}catch(\Throwable $e){
	$q->rollback();
	throw $e;
}
```

嵌套事务自动用 `SAVEPOINT`，内层回滚不影响外层。

## 调试 SQL



```php
echo db('article')->where('status', 1)->toSql();   // 带反引号的 SQL（值用 ? 占位）
$q = db('article')->where('status', 1);
$q->select();
echo $q->getSql();        // 刚执行的 SQL
print_r($q->getBindings()); // 绑定值
// 本次请求所有 SQL（配合底部 trace 面板）
print_r($GLOBALS['sql_log']);
```

开发期把 `FP_ENV` 设为 `development`，页面底部会出现 trace 面板，列出 SQL、耗时、内存。



***

## 慢 SQL 日志

`config/db.php` 里加一个阈值（毫秒），超过就写 `storage/logs/slow.log`：

```php
return array(
	// ...
	'slowSql' => 500,   // 0 表示关闭
);
```

日志每行一条，格式为「时间 + 耗时 + 状态 + SQL」：

```
[2026-12-13 15:20:31] 523.4ms OK SELECT * FROM fp_article WHERE status = 1 ORDER BY id DESC
```

应用级可以在 `<应用目录>/config/db.php` 单独覆盖，比如后台应用设 200、前台设 1000。

慢 SQL 只写文件，不影响响应；文件目录不存在时框架自动创建。生产环境建议把它接进日志采集，配合 `EXPLAIN` 定位索引问题。
