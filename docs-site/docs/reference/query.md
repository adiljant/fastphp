---
title: 查询构造器 API
sidebar_position: 60
---

### 三种条件写法

```php
// ① 关联数组条件 + 运算符 DSL
db('article')->where(array(
	'status'      => 1,                          // status = 1
	'views'       => array('>=' => 100),         // views >= 100
	'title'       => array('like' => '%php%'),   // title LIKE '%php%'
	'cate_id'     => array('in' => array(1,2,3)),// cate_id IN (1,2,3)
	'deleted_at'  => array('null' => true),      // deleted_at IS NULL
	'create_time' => array('between' => array(1600000000, 1700000000)),
	'level'       => array(1, 2, 3),             // 列表 = IN：level IN (1,2,3)
	'age'         => array('>=' => 18, '<=' => 60), // 同字段多运算符自动 AND 括号
))->select();

// ② 字段 / 运算符 / 值
db('article')->where('status', 1)->where('views', '>=', 100)->select();
db('article')->where('id', 'in', array(1,2,3))->select();

// ③ 原生 + 占位符（自动识别）
db('article')->where('id = ? and status = ?', array(1, 1))->find();
```

运算符别名：`eq/neq/ne/gt/egt/lt/elt`，以及 `like / not like / in / not in / between / not between / null / not null / exp`。

### 常用条件方法

| 方法 | 说明 |
|---|---|
| `where($field,$op,$value)` | 主条件，支持上表三种形态 |
| `orWhere(...)` | OR 条件，参数同上 |
| `whereOr(array)` | 把数组条件整体包成 `( a OR b )` |
| `whereIn / whereNotIn` | IN / NOT IN |
| `whereNull / whereNotNull` | IS NULL / IS NOT NULL |
| `whereBetween / whereNotBetween` | 区间 |
| `whereLike / whereNotLike` | 模糊 |
| `whereRaw($sql,$bind)` | 原生片段 + 绑定 |
| `whereGroup(function($q){...})` | 条件分组，自动加括号 |
| `whereExists($query)` / `whereNotExists($query)` | EXISTS / NOT EXISTS 子查询（接收 Query 或闭包），绑定参数自动合并 |
| `when($cond, fn, fn)` | 条件成立才追加，常用于动态筛选 |

```php
db('article')
	->where('status', 1)
	->whereGroup(function($q){
		$q->where('author_id', 5)->orWhere('is_top', 1);
	})
	->select();
// WHERE status = ? AND ( author_id = ? OR is_top = ? )
```

### 每个条件方法的样子

```php
// OR
db('article')->where('status', 1)->orWhere('is_top', 1)->select();

// 整组 OR 自动加括号
db('article')->whereOr(array('is_top' => 1, 'is_hot' => 1))->select();
// WHERE ( is_top = ? OR is_hot = ? )

// IN / NOT IN（空数组不会报错：IN 编译成 1 = 0，NOT IN 编译成 1 = 1）
db('article')->whereIn('id', array(1, 2, 3))->select();
db('article')->whereNotIn('cate_id', array(5, 6))->select();

// NULL
db('article')->whereNull('deleted_at')->select();
db('article')->whereNotNull('cover')->select();

// BETWEEN
db('article')->whereBetween('views', array(100, 500))->select();

// LIKE：% 自己加
db('article')->whereLike('title', '%ThinkPHP%')->select();

// 原生条件，值必须走绑定
db('article')->whereRaw('views > ? AND status = ?', array(100, 1))->select();
db('article')->orWhereRaw('is_top = ?', array(1))->select();

// EXISTS
db('article')->whereExists(function($q){
	$q->table('comment')->whereRaw('comment.article_id = article.id');
})->select();

// 动态追加 / 否则分支
db('article')->when($kw !== '', function($q) use ($kw){
	$q->whereLike('title', '%'.$kw.'%');
}, function($q){
	$q->where('status', 1);
})->select();
```

字段名、表名、`order` 字段都会走白名单，用户输入不能直接当字段名传进来；值全部用 `?` 绑定。

> 安全边界：所有值都走 `?` 绑定；字段名、表名、`order` 字段、`raw` 片段都要过白名单，`;`、`--`、`/*`、`#` 直接抛 `FastException`。1.x 那种「拼字符串」的 SQL 注入口子在 2.0 默认关掉了。

### 联表

```php
// 两参写法（推荐，和 ThinkPHP 的 join 一致）
db('article')->alias('a')
	->leftJoin('user u', 'a.user_id = u.id')
	->field('a.*, u.nickname')
	->where('a.status', 1)
	->select();

// 四参写法
db('article')->alias('a')->leftJoin('user u', 'a.user_id', '=', 'u.id')->select();

// 原生（极少用）
db('article')->joinRaw('INNER JOIN fp_user u ON u.id = fp_article.user_id')->select();
```

> 注意 `db($table, $config)` 的第二个参数是**连接名**（配置键），不是表别名。表别名一律用 `alias('a')`。

`join / leftJoin / rightJoin / innerJoin` 全部支持这两种写法；表名自动加前缀，别名自动加反引号。

### 字段 / 分组 / 排序 / 分页

```php
db('article')
	->field('id, title, views')
	->field('count(*) as total')     // 也可以传数组
	->group('cate_id')
	->having('count(*) > 3')
	->order('views desc, id asc')
	->limit(10, 0)                   // 长度在前，偏移在后
	->select();
```

> `limit($length, $offset = 0)`：2.0 统一为「长度在前」。1.x 的 `limit($offset, $length)` 属于反的，迁移时注意（见 13）。

### 取数

```php
$one   = db('article')->where('id', 1)->find();      // 一行 | null
$one   = db('article')->where('id', 1)->first();     // 同上
$list  = db('article')->where('status', 1)->select();// 二维数组
$ids   = db('article')->column('id');                // [1,2,3]
$map   = db('article')->column('title', 'id');       // [1 => '标题1', ...]
$title = db('article')->where('id',1)->value('title');
$all   = db('article')->all();

// 大数据量
foreach(db('article')->cursor(1000) as $row){ /* 游标，不占内存 */ }
db('article')->chunk(500, function($rows){ /* 分块，返回 false 提前结束 */ });
db('article')->each(function($row){ /* 逐行 */ });
```

### 统计

```php
db('article')->count();
db('article')->where('status',1)->sum('views');
db('article')->avg('views');
db('article')->max('id');
db('article')->exists();
```

2.0 的 `count()` 不再用正则反推 SQL：先克隆查询对象、去掉 order/limit，再统计；遇到 `group / having / distinct` 自动包一层子查询。分页总数因此是准的（1.x 在 group 场景下会算错）。

### 写入

```php
$id = db('article')->insert(array('title' => '标题', 'status' => 1)); // 返回自增ID
$id = db('article')->insert(array(...));
$id = db('article')->insertGetId(array(...));

db('article')->where('id', 1)->update(array('title' => '新标题'));
db('article')->where('id', 1)->increment('views', 1);                  // views = views + 1
db('article')->where('id', 1)->increment('views', 1, array('update_time' => time()));
db('article')->where('id', 1)->decrement('stock', 2);

db('article')->insertAll($rows);          // 批量，自动 200 条一批
db('article')->updateOrInsert(array('id'=>1), array('title'=>'x')); // 有则更新，无则插入
db('article')->where('id', 1)->delete();
db('article')->truncate();                // 清空（危险操作，显式调用才行）
```

> 保护：`update()` / `delete()` 没有条件时直接抛异常，防止手抖全表操作。确实要全表就显式 `whereRaw('1 = 1')`。
> 兼容：`field('views', 1)` 这种 1.x 的「字段自增」语义被保留，等价于 `increment('views', 1)`。

### 事务

```php
// 闭包式，异常自动回滚
Database::transaction(function($conn){
	db('account')->where('id', 1)->decrement('money', 100);
	db('account')->where('id', 2)->increment('money', 100);
});

// 手动式
$q = db('account');
$q->beginTransaction();
try{
	$q->where('id', 1)->decrement('money', 100);
	$q->commit();
}catch(\Exception $e){
	$q->rollback();
	throw $e;
}
```

嵌套调用会自动使用 `SAVEPOINT fp_trans_N`，内层回滚不影响外层。

### 原生 SQL

```php
Database::query('SELECT * FROM fp_article WHERE id > ?', array(10)); // 直接返回数组

$q = db('article');
$q->query('SELECT * FROM fp_article LIMIT 5');
$rows = $q->queryFetchAll();
$row  = $q->queryFetch();
```

### 调试

```php
echo db('article')->where('status',1)->toSql();   // 带反引号的完整 SQL（不含绑定值）
$q = db('article')->where('status',1);
$q->select();
$q->getSql();       // 刚执行过的 SQL
$q->getBindings();  // 绑定值
$GLOBALS['sql_log'] // 本次请求所有 SQL（底部 trace 面板也会展示）
```

---
