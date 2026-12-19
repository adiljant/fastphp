---
title: 模型 Model
sidebar_position: 25
---

## 定义

`app/model/article.php`：



```php
<?php
class Article extends Model {
	protected $table = 'article';   // 不写则按类名推断：Article -> article
	protected $pk    = 'id';
}
```

用起来：



```php
$m = model('article');               // 单例式取用
$row = model('article')->find(1);    // 模型对象 | null
$row = Article::find(1);             // 静态调用
```

`model()` 的加载顺序：`app/model/article.php` → `common/model/article.php`，都没有就抛异常。应用同名模型优先，所以公共模型可以被单个应用覆盖；升级框架也不会覆盖你的模型。

模型类名就是文件名（驼峰首字母大写）：

```php
class Article extends Model {}      // app/model/article.php
```

取模型写短名：`model('article')` 与 `model('Article')` 等价。

关联同理：`belongsTo('user')` 直接命中 `app/model/user.php` 里的 `class User`。

### 定义项一览

模型的行为全靠这些属性，按需覆盖，不用全写：

| 属性 | 作用 | 默认 |
| --- | --- | --- |
| `$name` | 模型名，表名按它推导 | 类名转下划线 |
| `$table` | 直接指定表名（不含前缀） | 由 `$name` / 类名推导 |
| `$pk` | 主键字段 | `id` |
| `$connection` | 使用的数据库配置名 | `db` |
| `$field` | 字段中文名，供验证时 `:field` 用 | 空 |
| `$auto` | 字段自动完成，新增与更新都处理 | 空 |
| `$insert` | 字段自动完成，仅新增 | 空 |
| `$update` | 字段自动完成，仅更新 | 空 |
| `$type` | 类型转换（ThinkPHP 写法） | 空 |
| `$casts` | 类型转换（框架原生写法） | 空 |
| `$json` | JSON 字段，读写自动编解码 | 空 |
| `$append` | 输出追加的访问器字段 | 空 |
| `$hidden` / `$visible` | 输出隐藏 / 只输出 | 空 |
| `$map` | 字段映射 `db_field => alias` | 空 |
| `$readonly` | 更新时忽略的字段 | 空 |
| `$allowWrite` | 写入白名单，空表示不限制 | 空 |
| `$autoWriteTimestamp` | 自动写入时间戳 | `false` |
| `$createTime` / `$updateTime` | 时间戳字段名 | `create_time` / `update_time` |
| `$timestampType` | 时间戳类型 `int` / `datetime` | `int` |
| `$softDelete` / `$deleteTime` | 软删除开关与字段 | `false` / `delete_time` |
| `$event` | 模型事件绑定 | 空 |
| `$virtual` | 虚拟模型（无表） | `false` |
| `$rule` / `$message` / `$scene` | 模型内验证规则、提示、场景 | 空 |
| `$autoValidate` | 保存时是否自动验证 | `true` |

表名推导顺序：`$table` → `$name` → 类名去 `Model` 后缀转下划线。

```php
class UserLog extends Model {
    protected $name = 'UserLog';   // 表名 user_log
}
```

## 模型初始化

模型实例化时自动调用 `initialize()`，适合放「不依赖请求数据的一次性准备」：

```php
class Article extends Model
{
    protected function initialize()
    {
        $this->connection = 'db2';       // 换库
        $this->readonly   = array('user_id');
    }
}
```

`new Article()`、`Article::get(1)`、`model('article')` 都会触发它。不要在 `initialize()` 里查数据库——那时还没有具体业务条件，容易变成隐式查询。

## 使用

### 新增

```php
// 最常用：创建并返回模型对象
$article = Article::create(array(
    'title'   => '标题',
    'content' => '正文',
    'cate_id' => 1,
));
echo $article->id;
```

`create()` 的第二个参数控制是否走模型内验证：

```php
Article::create($data);        // 定义了 $rule 就验证
Article::create($data, false); // 跳过验证
```

手动组装也行：

```php
$m = new Article();
$m->title = '标题';
$m->save();     // INSERT，返回自增 ID
```

### 查询

```php
$row  = Article::get(1);                       // 主键取一条，无记录返回 null
$row  = Article::get(array('title' => '标题')); // 条件取一条
$list = Article::all();                        // 全部
$list = Article::all(array('status' => 1));     // 带条件
$row  = Article::find(1);                      // 同 get(1)
```

返回的都是模型对象 / `Collection`，不是裸数组。要数组用 `toArray()`。

条件复杂时用静态链式，写法和查询构造器一致：

```php
$list = Article::where('status', 1)
    ->where('cate_id', 2)
    ->order('id desc')
    ->limit(10)
    ->select();
```

### where 条件：模型里怎么写

模型静态调用会把方法转给查询构造器，所以 `db('article')->where(...)` 能用的写法，`Article::where(...)` 都能用。

```php
// 运算符
Article::where('views', '>=', 100)->select();
Article::where('status', '<>', 0)->select();

// 关联数组 + 运算符 DSL
Article::where(array(
    'status'      => 1,
    'views'       => array('>=' => 100, '<=' => 500),
    'title'       => array('like' => '%ThinkPHP%'),
    'cate_id'     => array('in' => array(1, 2, 3)),
    'deleted_at'  => array('null' => true),
    'create_time' => array('between' => array(1600000000, 1700000000)),
))->select();

// OR 分组：status = 1 AND ( is_top = 1 OR is_hot = 1 )
Article::where('status', 1)
    ->whereGroup(function($q){
        $q->where('is_top', 1)->orWhere('is_hot', 1);
    })
    ->select();

// 常用快捷方法
Article::whereIn('id', array(1, 2, 3))->select();
Article::whereNotIn('cate_id', array(5, 6))->select();
Article::whereNull('cover')->select();
Article::whereNotNull('cover')->select();
Article::whereBetween('id', array(1, 100))->select();
Article::whereLike('title', '%教程%')->select();

// 原生片段 + 绑定
Article::whereRaw('views > ? AND status = ?', array(100, 1))->select();

// 动态筛选：参数为空就不加条件
$keyword = trim((string)request()->get('keyword', ''));
$cateId  = (int)request()->get('cate_id', 0);

$list = Article::when($keyword !== '', function($q) use ($keyword){
        $q->whereLike('title', '%'.$keyword.'%');
    })
    ->when($cateId > 0, function($q) use ($cateId){
        $q->where('cate_id', $cateId);
    })
    ->order('id desc')
    ->paginate(15);
```

关联条件用 `whereHas()`（只保留“有符合条件的关联数据”的记录）：

```php
// 有已审核评论的文章
$list = Article::whereHas('comments', function($q){
    $q->where('status', 1);
})->select();

// 只要有评论即可，不附加条件
$list = Article::has('comments')->select();
```

查询范围和 `where` 可以叠加：

```php
$list = Article::published()          // scopePublished()
    ->where('cate_id', 2)
    ->order('id desc')
    ->select();
```

软删除模型不需要手写 `delete_time IS NULL`，查询构造器会自动补；要包含已删除数据时用 `withTrashed()`。

### 更新

```php
$m = Article::get(1);
$m->title = '新标题';
$m->save();          // UPDATE，返回影响行数
```

只更新部分字段时用写入白名单，防止表单里多传的字段被写进库：

```php
$m = Article::get(1);
$m->allowField('title,content');   // 只允许这两个字段
$m->save($this->request()->post());
```

### 删除

```php
$m = Article::get(1);
$m->delete();                 // 软删除模型走软删除，否则真删
$m->forceDelete();            // 真删

Article::destroy(1);          // 按主键删
Article::destroy(array(1, 2)); // 批量
Article::destroy('1,2,3');    // 逗号串
```

`destroy()` 内部走 `Query::delete()`，软删除模型自动变成更新 `delete_time`。

### 批量保存

```php
$list = Article::saveAll(array(
    array('title' => '第一篇'),
    array('title' => '第二篇'),
));
echo $list->count();
```

### 输出

```php
$m->toArray();        // 应用 $hidden / $visible / $map / $append
$m->toJson();         // JSON 字符串
json($m);             // 响应里自动转数组
```

`$append` 用来把访问器字段带到输出里：

```php
class Article extends Model {
    protected $append = array('url');

    public function getUrlAttr($value, $data){
        return '/article/'.$data['id'].'.html';
    }
}
```

```php
Article::get(1)->toArray();   // 含 url 键
```

### 静态调用与实例调用的分工

| 写法 | 走哪里 |
| --- | --- |
| `Article::create/get/all/destroy/saveAll/find` | 模型静态方法 |
| `Article::where(...)` | 转发到查询对象 |
| `Article::published()`（有 `scopePublished`） | 查询范围 |
| `$m->save()/delete()/fill()/toArray()` | 模型实例方法 |
| `$m->where(...)->select()` | 转发到查询对象 |

## 获取器：读的时候加工



```php
class Article extends Model {
	// 命名：get + 驼峰字段名 + Attr
	public function getStatusAttr($value, $data){
		$map = array(0 => '草稿', 1 => '已发布', 2 => '已下线');
		return isset($map[$value]) ? $map[$value] : $value;
	}
	// 跨字段虚拟属性：数据库里没有 url 这一列
	public function getUrlAttr($value, $data){
		return '/article/'.$data['id'].'.html';
	}
}
```



```php
$row = model('article')->find(1);
echo $row->status;             // 已发布
echo $row->url;                // /article/1.html
echo $row->toArray()['status'];// 也走获取器
```

> 虚拟属性（库里没这一列）在 2.0 可用，1.x 不行。这是 2.0 修的一个坑。

## 修改器：写的时候加工



```php
public function setTitleAttr($value, $data){
	return trim($value);
}
public function setPasswordAttr($value, $data){
	return password_hash($value, PASSWORD_DEFAULT);
}
```



```php
$m = model('article');
$m->title = '  带空格的标题  ';   // 落库自动 trim
$m->save();
```

## 字段映射

应对「数据库叫 `cate_id`，前端想叫 `category_id`」：



```php
protected $map = array(
	'cate_id'     => 'category_id',
	'create_time' => 'created_at',
);
```



```php
$m->fill(array('category_id' => 3));  // 自动还原成 cate_id 落库
echo $m->category_id;                 // 读时自动映射
print_r($m->toArray());               // 输出用别名键
```

## 类型转换与 JSON 字段



```php
protected $casts = array(
	'views'       => 'int',
	'price'       => 'float',
	'is_top'      => 'bool',
	'create_time' => 'datetime',   // 时间戳 -> Y-m-d H:i:s
	'config'      => 'json',
);
// 或者只标 JSON 列（等价于 casts = json）
protected $json = array('extra', 'images');
```



```php
$m->extra = array('a' => 1, 'b' => array(2, 3));  // 自动 json_encode 落库
$m->save();
echo $m->extra['b'][0];   // 2，读出时自动 json_decode
```

## 自动时间戳



```php
protected $autoWriteTimestamp = true;      // 开启
protected $createTime = 'create_time';     // 新增时写
protected $updateTime = 'update_time';     // 新增 + 更新都写
protected $timestampType = 'int';          // int（默认）| datetime
```

也可以一行搞定类型：`protected $autoWriteTimestamp = 'datetime';`

新增时不会覆盖已有的 `create_time`，只补空的。

## 只读字段



```php
protected $readonly = array('create_time', 'user_id');
```

更新时这些字段会被剔除，防住「表单偷偷带 `user_id` 改文章归属」这类越权。

## 字段自动完成

在写库前按规则填字段，省掉控制器里的重复赋值：

```php
class Article extends Model
{
    // 新增与更新都处理
    protected $auto = array(
        'status' => 1,
    );

    // 仅新增
    protected $insert = array(
        'create_ip' => array('get_client_ip'),
        'is_top'    => 0,
    );

    // 仅更新
    protected $update = array(
        'update_ip' => array('get_client_ip'),
    );
}
```

两种写法：

- `'字段' => 值`：直接赋值。
- `'字段' => array('函数名', 参数数组)`：调用函数，返回值写进去。

```php
protected $insert = array(
    'code' => array('strtoupper', array('abc')),   // ABC
);
```

执行顺序：`before_insert` 事件 → 自动时间戳 → 字段自动完成 → 写库。所以自动完成能覆盖时间戳，反过来不行。

> 只做「写前加工」的字段推荐用修改器 `setXxxAttr()`；`$auto` / `$insert` / `$update` 留给固定值注入和函数处理。

## 搜索器

把「关键词 / 状态 / 时间区间」这类筛选条件写进模型，控制器只负责传参：



```php
class Article extends Model {
	public function searchTitleAttr($query, $value, $data){
		if($value !== '' && !is_null($value)){
			$query->where('title', 'like', '%'.$value.'%');
		}
	}
	public function searchStatusAttr($query, $value, $data){
		if($value !== '' && !is_null($value)){$query->where('status', $value);}
	}
	public function searchCreateTimeAttr($query, $value, $data){
		if(!empty($value[0]) && !empty($value[1])){
			$query->whereBetween('create_time', array(strtotime($value[0]), strtotime($value[1])));
		}
	}
}
```



```php
// 控制器
$query = Article::withSearch(array('title', 'status'), $this->request()->param());
$list  = $query->order('id', 'desc')->paginate(15);
```

空值不会生效，所以「用户没填就不筛选」是自动的。

## 查询范围



```php
protected function scopePublished($query){
	$query->where('status', 1);
}
protected function scopeCate($query, $cateId){
	$query->where('cate_id', $cateId);
}
```

三种调用方式：



```php
Article::scope('published')->select();      // 显式
Article::published()->select();             // 静态魔法
model('article')->published()->cate(2)->select();// 实例链式
```

## 模型事件



```php
class Article extends Model {
	protected $event = array(
		'before_insert' => 'fillSlug',
		'after_insert'  => 'clearCache',
	);
	protected function fillSlug($model){
		if(empty($model->slug)){$model->slug = md5($model->title);}
	}
	protected function clearCache($model){ /* ... */ }
	// 也可以直接用方法名约定，不写 $event
	protected function onBeforeUpdate($model){ /* ... */ }
}
```

可用事件：`before_write`、`after_write`、`before_insert`、`after_insert`、`before_update`、`after_update`、`before_delete`、`after_delete`。

## 软删除



```php
protected $softDelete = true;
protected $deleteTime = 'delete_time';
```

> 表结构建议
> `delete_time INT UNSIGNED NULL DEFAULT NULL`
> （与 ThinkPHP 一致）。如果你的列是
> `NOT NULL DEFAULT 0`
> ，2.0 也兼容查询，但
> `restore()`
> 会失败 —— 迁移时把列改成可空。



```php
$m = model('article')->find(1);
$m->delete();          // UPDATE ... SET delete_time = now()
$m->trashed();         // true
$m->restore();         // 恢复
$m->forceDelete();     // 真删
// 查询侧自动过滤
model('article')->select();                  // delete_time IS NULL
model('article')->withTrashed()->select();    // 含已删
model('article')->onlyTrashed()->select();    // 只看已删
```

软删除条件拼在 `Query::buildWhere()` 里，`count()`、`paginate()`、关联查询都会自动带上，不用每处手写。

## 延迟写入

一次请求里要改很多行（浏览量、最后活跃时间），不想每次都发 SQL：



```php
$m = model('article')->find(1);
$m->views = $m->views + 1;
$m->lazySave();     // 进队列
// 请求结束时自动 flush；也可以手动
\fast\tools\Model::flushLazy();
```

同一主键多次入队只保留最后一次，最终只写一条 SQL。失败会 `error_log`，不影响主流程。

## 虚拟模型

把「计算结果 / 外部接口 / 多表聚合」包装成模型的样子，享受获取器和 `toArray()`：



```php
class Stat extends Model {
	protected $virtual = true;   // 没有数据表
	public function dashboard(){
		$m = new self();
		$m->setRawData(array(
			'user_total'    => 1024,
			'article_total' => 5600,
			'today_total'   => 38,
		));
		return $m;
	}
	public function getUserTotalAttr($value, $data){
		return number_format($value);
	}
}
```



```php
$stat = (new Stat())->dashboard();
echo $stat->user_total;   // 1,024
print_r($stat->toArray());
```

虚拟模型调用 `newQuery()` 会抛异常，从设计上就不允许它误操作数据库。

## 实体模型与 save 的判定

`find()` 出来的对象 `exists() === true`，`new` 出来的是 `false`。同一个 `save()` 靠这个状态决定 INSERT 还是 UPDATE：



```php
$m = new Article();
$m->title = '新文章';
$m->save();          // INSERT
$m = Article::find(1);
$m->title = '改标题';
$m->save();          // UPDATE
```

## 模型事务

```php
Article::transaction(function () {
    Article::create(array('title' => 'A'));
    Article::create(array('title' => 'B'));
});
```

闭包里抛异常即整体回滚，不抛即提交。模型事务用的是模型自己的连接（`$connection`），跨库模型不会互相干扰。

需要手动控制时用查询层：

```php
$conn = db('article')->getConnection();
$conn->startTrans();
try {
    // ...
    $conn->commit();
} catch (\Exception $e) {
    $conn->rollback();
    throw $e;
}
```

## 在模型里校验

模型自己定义 `$rule`，保存时自动校验，不用控制器每次手写：

```php
class Article extends Model {
    protected $rule = array(
        'title'   => 'require|length:2,80',
        'content' => 'require|min:10',
        'status'  => 'in:0,1,2',
    );

    protected $message = array(
        'title.require' => '标题不能为空',
        'title.length'  => '标题长度必须是 2 ~ 80 个字符',
    );

    protected $field = array(
        'title'   => '标题',
        'content' => '正文',
    );

    // 可选：按 insert / update 自动选场景
    protected $scene = array(
        'add'  => array('title', 'content'),
        'edit' => array('title', 'content', 'status'),
    );
}
```

```php
try {
    Article::create(array('title' => '', 'content' => '正文'));
} catch (\fast\tools\ValidateException $e) {
    $e->getErrors();   // array('title' => '标题不能为空')
}
```

`save()` 会先验证再写库。要临时关掉：

```php
$m = new Article();
$m->autoValidate = false;   // 或在 create 第二参传 false
$m->save($data);
```

也可以手动验证，并复用验证器文件：

```php
$m = model('article');
if (!$m->validate('Article.add')) {   // 走 app/validate/article.php
    echo $m->error;
}

$m = model('article');
if (!$m->validate(array('title' => 'require|length:2,50'))) {   // 临时规则
    echo $m->error;
}
```



***

## 数据集 Collection

模型查询返回的不是裸数组，而是 `Collection`（数据集）：既能当数组用，也能链式加工。

```php
$list = Article::where('status', 1)->select();

foreach($list as $item){          // 可迭代
	echo $item->title;
}
count($list);                     // 可计数
$list[0]->title;                  // 可按下标取
$list->first();                   // 第一条
$list->last();                    // 最后一条
$list->isEmpty();                 // 是否为空
```

常用方法（除 `each` / `push` 外都返回新集合，不破坏原数据）：

| 方法 | 说明 | 示例 |
| --- | --- | --- |
| `all()` / `toArray()` | 转成数组（模型会逐个 `toArray()`） | `$list->toArray()` |
| `column('title')` | 取一列 | `$list->column('title')` |
| `column('title', 'id')` | 取一列并以 id 为键 | `$list->column('title', 'id')` |
| `map(闭包)` | 逐条转换 | `$list->map(function($m){ return $m->id; })` |
| `filter(闭包)` | 过滤 | `$list->filter(function($m){ return $m->status == 1; })` |
| `each(闭包)` | 逐条执行（就地） | `$list->each(function($m){ $m->hit(); })` |
| `sum('view')` | 求和 | `$total = $list->sum('view')` |
| `avg/max/min('view')` | 平均 / 最大 / 最小 | `$list->max('view')` |
| `chunk(100, 闭包)` | 分批处理，导出大表时用 | `$list->chunk(100, function($part){ ... })` |
| `merge(集合或数组)` | 合并 | `$list->merge($other)` |
| `push($item)` | 追加一条 | `$list->push($m)` |
| `where('status', 1)` | 在已取回的数据里筛 | `$list->where('status', 1)` |

返回类型一览：

| 调用 | 返回 |
| --- | --- |
| `Article::select()` / `Article::where(...)->select()` | `Collection` |
| `Article::find(1)` / `Article::get(1)` | 模型对象，找不到为 `null` |
| `Article::all()` | `Collection` |
| `Article::create($data)` | 模型对象（含主键） |
| `Article::destroy($ids)` | 影响行数 |
| `db('article')->select()` | 数组（查询构造器层不做包装） |
| `db('article')->find()` | 数组 |

接口里直接输出：

```php
return json($list->toArray());        // 或者 json_encode($list)，集合实现了 JsonSerializable
```
