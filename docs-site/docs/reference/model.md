---
title: 模型 API
sidebar_position: 61
---

### 定义

```php
<?php
// app/model/article.php
class Article extends Model {

	// 表名与主键：不写则表名按类名推断（Article -> article），主键默认 id
	protected $table = 'article';
	protected $pk    = 'id';
}
```

模型统一继承 `Model`，`$this->m` 是模型内部的查询对象，可以直接链式调用：

```php
class Article extends Model {
	public function getList(){
		return $this->m->where('status', 1)->select();
	}
}
```

`model()` 按文件名解析类名：`app/model/article.php` 里写 `class Article extends Model`，取用 `model('article')` 或 `model('Article')`。

关联同理：`belongsTo('user')` 直接命中 `app/model/user.php` 里的 `class User`。

### 查询入口

```php
$m = model('article');

$row  = $m->find(1);                       // 主键查一条，返回模型对象 | null
$row  = $m->where('id', 1)->find();
$list = $m->where('status', 1)->select();  // 返回 Collection（元素是模型对象）
$list = $m->where('status', 1)->limit(10)->select();

$m->insert(array(...));                    // 直接写
$m->where('id',1)->update(array(...));
```

静态调用也通（`__callStatic` 转发到查询对象）：

```php
$row = Article::find(1);
$new = Article::create(array('title' => 'x', 'status' => 1)); // 返回模型对象
```

### 关联存在查询（whereHas / has）

只取「存在满足条件的关联数据」的主记录，用 `EXISTS` 子查询实现，不会因 JOIN 产生重复行：

```php
// 有评论的文章
Article::has('comments')->select();

// 有「状态=已通过」的评论的文章
Article::whereHas('comments', function($q){
	$q->where('status', 1);
})->select();

// 实例上也能用
model('article')->whereHas('tags', function($q){ $q->where('name', 'php'); })->select();
```

四种关联（`hasOne` / `hasMany` / `belongsTo` / `belongsToMany`）都支持，约束闭包作用于关联查询（自动带软删除过滤）。

### 获取器（读时加工）

```php
class Article extends Model {

	// status 字段读出来时变成中文
	public function getStatusAttr($value, $data){
		$map = array(0 => '草稿', 1 => '已发布', 2 => '已下线');
		return isset($map[$value]) ? $map[$value] : $value;
	}

	// 拼接字段
	public function getUrlAttr($value, $data){
		return '/article/'.$data['id'].'.html';
	}
}

$row = model('article')->find(1);
echo $row->status;  // 已发布
echo $row->url;     // /article/1.html
echo $row->toArray()['status']; // 也走获取器
```

命名规则：`get` + 驼峰字段名 + `Attr`。第二个参数是整行数据，方便跨字段计算。

### 修改器（写时加工）

```php
class Article extends Model {
	public function setTitleAttr($value, $data){
		return trim($value);
	}
	public function setPasswordAttr($value, $data){
		return password_hash($value, PASSWORD_DEFAULT);
	}
}

$m = model('article');
$m->title = '  带空格的标题  ';   // 落库时自动 trim
$m->save();
```

### 字段映射

```php
class Article extends Model {
	// 数据库字段 => 对外字段名
	protected $map = array(
		'cate_id'     => 'category_id',
		'create_time' => 'created_at',
	);
}

$m->fill(array('category_id' => 3));  // 自动还原成 cate_id 落库
echo $m->category_id;                 // 读时自动映射
print_r($m->toArray());               // 输出用别名
```

### 类型转换

```php
protected $casts = array(
	'views'      => 'int',
	'price'      => 'float',
	'is_top'     => 'bool',
	'config'     => 'json',      // 或 'array'
	'create_time'=> 'datetime',  // 时间戳 -> Y-m-d H:i:s
);
```

`json / array` 类型写入时自动 `json_encode`，读取时自动 `json_decode`，所以可以直接：

```php
$m->config = array('a' => 1, 'b' => array(2,3));
$m->save();
echo $m->config['b'][0];  // 2
```

### JSON 字段

```php
protected $json = array('extra', 'images');
```

跟 `$casts = ['x' => 'json']` 等价，两种写法都行。区别只是语义更明确：`$json` 表示「这一列在库里就是 JSON 字符串」。

### 自动时间戳

```php
class Article extends Model {
	protected $autoWriteTimestamp = true;    // 开启
	protected $createTime = 'create_time';   // 新增时写入
	protected $updateTime = 'update_time';   // 新增+更新都写
	protected $timestampType = 'int';        // int（默认）| datetime
}
```

也可以写成 `protected $autoWriteTimestamp = 'datetime';`，一行同时决定类型。新增时不会覆盖已有的 `create_time`。

### 只读字段

```php
protected $readonly = array('create_time', 'user_id');
```

更新时这些字段会被 `writableData()` 剔除，防住「表单里偷偷带上 user_id 改归属」这类越权。

### 搜索器

```php
class Article extends Model {

	// 关键词搜索：search + 驼峰字段 + Attr
	public function searchTitleAttr($query, $value, $data){
		if($value !== '' && !is_null($value)){$query->where('title', 'like', '%'.$value.'%');}
	}
	public function searchStatusAttr($query, $value, $data){
		if($value !== '' && !is_null($value)){$query->where('status', $value);}
	}
	public function searchCreateTimeAttr($query, $value, $data){ /* 时间区间 */ }
}

// 控制器里
$query = Article::withSearch(array('title', 'status'), $this->get);
$list  = $query->order('id', 'desc')->paginate(15);
```

### 查询范围

```php
class Article extends Model {

	protected function scopePublished($query){
		$query->where('status', 1);
	}
	protected function scopeCate($query, $cateId){
		$query->where('cate_id', $cateId);
	}
}

$list = Article::scope('published')->select();
$list = Article::published()->cate(3)->select();  // 静态魔法调用
$list = model('article')->published()->select();        // 实例调用也支持
```

### 模型事件

支持两种写法：事件数组，或 `onXxx` 方法。

```php
class Article extends Model {

	// 写法一：事件数组
	protected $event = array(
		'before_insert' => 'fillSlug',
		'after_insert'  => 'clearCache',
	);

	protected function fillSlug($model){
		if(empty($model->slug)){$model->slug = md5($model->title);}
	}

	// 写法二：方法（on + 驼峰事件名）
	protected function onBeforeUpdate($model){
		// 记录修改日志
	}
}
```

可用事件：`before_write` / `after_write` / `before_insert` / `after_insert` / `before_update` / `after_update` / `before_delete` / `after_delete`。

### 软删除

```php
class Article extends Model {
	protected $softDelete = true;
	protected $deleteTime = 'delete_time';  // 类型跟随 $timestampType
}

$m = model('article')->find(1);
$m->delete();            // UPDATE ... SET delete_time = now()
$m->trashed();           // true
$m->restore();           // 恢复
$m->forceDelete();       // 真删

// 批量删除同样是软删除（与实例 delete() 语义一致）
Article::destroy(array(1, 2, 3));   // 置 delete_time，而不是物理删除

// 查询侧
$list = model('article')->select();                    // 自动加 delete_time IS NULL
$list = model('article')->withTrashed()->select();     // 含已删
$list = model('article')->onlyTrashed()->select();     // 只看已删
```

软删除条件是在 `Query::buildWhere()` 里拼接的，所以 `count()`、`paginate()`、关联查询都会自动带上，不用每处手写。

### 延迟写入

适合「一次请求里要改很多行，但不想每次都发 SQL」的场景：

```php
$m = model('article')->find(1);
$m->views = $m->views + 1;
$m->lazySave();      // 进队列，不立即执行

// 请求结束（shutdown）时统一 save()
// 也可以手动 flush
\fast\tools\Model::flushLazy();
```

同一主键多次入队会覆盖，最终只写一次。失败会 `error_log` 记录，不会拖垮主流程。

### 虚拟模型（无数据表）

用于把「计算结果 / 外部接口 / 多表聚合」包装成模型的样子，享受获取器和 `toArray()`：

```php
class Stat extends Model {
	protected $virtual = true;

	public function dashboard(){
		$m = new self();
		$m->setRawData(array(
			'user_total' => 1024,
			'article_total' => 5600,
		));
		return $m;
	}

	public function getUserTotalAttr($value, $data){
		return number_format($value);
	}
}

$stat = (new Stat())->dashboard();
echo $stat->user_total;   // 1,024
print_r($stat->toArray());
```

虚拟模型调 `newQuery()` 会抛 `FastException`，从设计上就不允许它误操作数据库。

### 实体模型（默认形态）

不做任何声明就是实体模型：有表、有主键、能 CRUD。所谓「实体模型」在 2.0 里指的是**带 `$exists` 状态的真实行对象**——`find()` 出来的对象 `exists() === true`，`new` 出来的是 `false`，所以：

```php
$m = new Article();
$m->title = '新文章';
$m->save();      // 自动 INSERT

$m = Article::find(1);
$m->title = '改标题';
$m->save();      // 自动 UPDATE
```

同一个 `save()` 靠 `exists` 决定 INSERT 还是 UPDATE，这是和 ThinkPHP 一致的行为。

### 校验

```php
$m = model('article');
$m->fill($this->post);
if(!$m->validate(array(
	'title'  => 'require|length:2,50',
	'status' => 'require|in:0,1,2',
))){
	echo $m->error;   // 第一条错误
	exit;
}
$m->save();
```

### 其他

```php
$m->getData();          // 当前数据（原始值，不过获取器）
$m->getOrigin();        // 从库里读出来时的快照
$m->getOrigin('title'); // 单字段快照，用于判断是否被改过
$m->exists();           // 是否是库里的行
$m->toArray();          // 过获取器 + 字段映射 + 过滤 hidden/visible
$m->toJson();           // JSON 字符串
$m['title'];            // ArrayAccess
isset($m['title']);
```

---

## 关联查询 Relation

### 定义

```php
class Article extends Model {

	// 文章 -> 作者（belongsTo：本表 user_id 指向 user.id）
	public function user(){
		return $this->belongsTo('User', 'user_id', 'id');
	}

	// 文章 -> 评论（hasMany：评论表 article_id 指向本表 id）
	public function comments(){
		return $this->hasMany('Comment', 'article_id', 'id');
	}

	// 文章 -> 封面（hasOne）
	public function cover(){
		return $this->hasOne('Attach', 'article_id', 'id');
	}

	// 文章 <-> 标签（belongsToMany：中间表 article_tag）
	public function tags(){
		return $this->belongsToMany('Tag', 'article_tag', 'article_id', 'tag_id');
	}
}
```

### 读取

```php
$row = model('article')->find(1);
echo $row->user->nickname;          // 懒加载
foreach($row->comments as $c){      // Collection
	echo $c->content;
}
```

### 预载（解决 N+1）

```php
$list = model('article')->with(array('user', 'comments'))->select();
foreach($list as $row){
	echo $row->user->nickname;   // 已预载，不再发 SQL
}
```

预载会先收集所有父级主键，再用**一条** `IN` 查询把子数据捞回来（`Relation::eagerLoadAll`），10 条文章只发 3 条 SQL，而不是 1+20 条。

### 统计关联数量

```php
$list = model('article')->withCount(array('comments'))->select();
foreach($list as $row){
	echo $row->comments_count;   // 评论数
}
```

### 关联写入

```php
// 多对多
$article = model('article')->find(1);
$article->tags()->attach(3);                       // 加一个
$article->tags()->attach(4, array('sort' => 10));  // 带中间表额外字段
$article->tags()->detach(3);                       // 去掉一个
$article->tags()->detach();                        // 全清
$article->tags()->sync(array(5, 6, 7));            // 对齐成这三个
```

---

## 数据集 Collection

`select()` 在模型场景下返回 `Collection`（纯查询构造器场景返回原生数组，零开销）。Collection 实现了 `IteratorAggregate / ArrayAccess / Countable / JsonSerializable`，可以直接 `foreach`、`count()`、`json_encode()`。

```php
$list = model('article')->where('status', 1)->select();

$list->count();
$list->isEmpty();
$list->first();
$list->last();
$list->toArray();          // 模型数组 -> 二维数组
$list->column('title');    // 抽一列
$list->column('title','id');
$list->pluck('title');     // column 别名
$list->sum('views');
$list->avg('views');
$list->max('views');
$list->min('views');

$list->map(function($item){ return $item->id; })->all();
$list->filter(function($item){ return $item->views > 100; })->all();
$list->where('status', 1);   // 集合内筛选
$list->chunk(100, function($chunk){ /* ... */ });
$list->each(function($item){ echo $item->title; });
$list->merge($other);
$list->push($item);
$list->keys();
$list->values();
```

注意：`filter()` 内部已做 `array_values`，链式之后直接 `->all()` 即可，索引是连续的。

---
