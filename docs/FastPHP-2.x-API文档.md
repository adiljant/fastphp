# FastPHP 2.x API 文档

> 适用范围：FastPHP 2.1.x
> 设计底色没有变：**轻量、零强制依赖（只用 PDO）、多入口（app / admin / api）、一个入口文件就能跑**。
> 2.0 只做加法：数据库分层、数组条件、关联查询、模型特性、Request / Response / Validate。
> **基类命名与 ThinkPHP 对齐**：控制器继承 `Controller`，模型继承 `Model`，验证器继承 `Validate`（类名驼峰、首字母大写，不带后缀）。
> 本文所有示例按 2.0 的目录约定书写：`app/controller`、`app/model`、`app/validate`，类名等于文件名（驼峰首字母大写）。

---

## 目录

1. [五分钟上手](#1-五分钟上手)
2. [目录与入口](#2-目录与入口)
3. [数据库配置](#3-数据库配置)
4. [查询构造器 Query](#4-查询构造器-query)
5. [模型 Model](#5-模型-model)
6. [关联查询 Relation](#6-关联查询-relation)
7. [数据集 Collection](#7-数据集-collection)
8. [请求 Request](#8-请求-request)
9. [响应 Response](#9-响应-response)
10. [验证 Validate](#10-验证-validate)
11. [缓存与分页](#11-缓存与分页)
12. [助手函数](#12-助手函数)
13. [行为变更速查](#13-行为变更速查)
14. [控制器基类 Controller](#14-控制器基类-controller)
15. [权限控制 Access](#15-权限控制-access)

---

## 1. 五分钟上手

```php
<?php
namespace app\controller;

use fast\Session;
use fast\Request;

class Index extends Base{

	public function index(){
		// 数组条件
		$rows = db('article')->where(array('status' => 1))->order('id desc')->limit(10)->select();

		// 2.0 写法：字段 / 运算符 / 值
		$rows = db('article')->where('status', 1)->order('id', 'desc')->limit(10)->select();

		// 变量以属性形式注入，模板里用 $this->rows 取值
		$this->assign('rows', $rows);
		// 不用手动 display()：FP_AUTO_DISPLAY 为 true 时框架会在方法结束后自动渲染
	}

	public function detail(){
		$id  = (int)Request::instance()->param('id');
		$row = model('article')->find($id);
		if(!$row){$this->error('内容不存在');}
		Session::set('last_article', $id);
		$this->assign('row', $row->toArray());
	}
}
```

不用写 `require`、不用 `use`：`db()`、`model()`、`request()`、`response()`、`validate()`、`collect()` 全部由 `functions.php` 提供，类文件由 `autoload_class` 自动加载。
控制器与模型基类的完整方法见 [第 14 章](#14-控制器基类-controller) 与 [第 5 章](#5-模型-model)。

---

## 2. 目录与入口

```text
项目根/
├── public/                Web 根目录（站点只指到这里）
│   ├── index.php          入口一（PC 站点）
│   ├── admin/index.php    入口二（后台，应用目录 admin/app/）
│   ├── api/index.php      入口三（接口，FP_API = true）
│   ├── static/            静态资源
│   └── upload/            上传落盘
├── cli.php                命令行入口
├── common/                公共应用：三个应用共用，不对外访问
│   ├── controller/        common\controller\*（Base 公共基类）
│   ├── model/             common\model\*
│   ├── validate/          common\validate\*
│   ├── middleware/        common\middleware\*
│   ├── command/           common\command\*（与 app/command 合并扫描）
│   ├── lang/              公共语言包
│   ├── config/            公共配置
│   └── functions.php      公共函数
├── config/                全局配置（TP 风格：一个文件管一段）
│   ├── app.php            routeFallback / allowCacheType
│   ├── db.php             数据库
│   ├── cache.php          缓存
│   ├── view.php           布局
│   ├── session.php        session 前缀 / 自动开启
│   ├── cookie.php         cookie 前缀 / 有效期 / 作用域
│   └── ...                captcha / upload / image / markdown / access
├── app/                   入口一的应用目录（命名空间 app\*）
│   ├── config/            应用配置（同名键覆盖全局 config/）
│   ├── router.php         自定义路由
│   ├── controller/        app\controller\*（含 Base.php）
│   ├── model/             app\model\*
│   ├── validate/          app\validate\*
│   └── views/             模板
├── fastphp/               框架核心（命名空间 fast\*）
│   ├── FastPHP.php        常量 + 启动 + 路由分发
│   ├── functions.php      自动加载 + 助手函数
│   ├── Controller.php     fast\Controller
│   ├── Model.php          fast\Model
│   ├── Session.php        fast\Session
│   ├── Cookie.php         fast\Cookie
│   ├── Db.php             fast\Db
│   ├── Cache.php          fast\Cache
│   └── tools/             fast\tools\*（Connection / Query / Model / Validate / Request / Response / View / Image / Captcha / Upload / Markdown …）
├── tests/                 离线测试脚本
└── storage/               运行时目录（日志、session）
```

**命名空间**

| 命名空间 | 目录 | 说明 |
| --- | --- | --- |
| `app\controller\*` | `app/controller/` | 业务控制器，`extends Base` |
| `app\controller\Base` | `app/controller/Base.php` | `extends fast\Controller` |
| `app\model\*` | `app/model/` | 模型，`extends fast\Model` |
| `app\validate\*` | `app/validate/` | 验证器，`extends fast\Validate` |
| `fast\Controller` / `fast\Model` | `fastphp/` | 基类实体文件 |
| `fast\Session` / `fast\Cookie` / `fast\Db` / `fast\Cache` | `fastphp/` | 门面类 |
| `fast\tools\*` | `fastphp/tools/` | 全部工具类 |

`fast\Validate`、`fast\Request`、`fast\Response`、`fast\View`、`fast\Image` 等顶层别名由自动加载回退到 `fast\tools\Xxx` 并注册，无需额外文件；旧 `FastPHP\tools\Xxx` 前缀已在 2.1 移除，必须写 `fast\tools\Xxx` 或顶层别名 `fast\Xxx`。

**FP_PATH 的推导（重要）**：入口都在 `public/` 下，应用目录按下面的规则定：

- 入口目录是 `public`（`public/index.php`）→ `<根>/app`
- 入口目录的上一级是 `public`（`public/admin/index.php`）→ `<根>/admin/app`，应用名取目录名
- 都不是（入口直接放在项目根，旧布局）→ 入口同级的 `app/`

`FP_ROOT`（项目根）、`FP_WEB_ROOT`（`public/`）、`FP_APP_NAME`（应用名）由同一条规则定好，日志、session、全局配置都以 `FP_ROOT` 为基准。已有项目仍然可以在入口文件里手动 `define('FP_PATH', ...);` 覆盖。

每个入口可以有自己的 `app/config.php`，因此「同一个框架、三套应用、三套库配置」是原生支持的。

---

## 3. 数据库配置

`app/config.php`：

```php
<?php
return array(
	'db' => array(
		'host'         => '127.0.0.1',
		'port'         => 3306,
		'dbname'       => 'fastphp',
		'user'         => 'root',
		'pwd'          => '123456',
		'charset'      => 'utf8mb4',
		'pre'          => 'fp_',          // 表前缀
		'databaseType' => 'mysql',        // mysql | sqlsrv
	),
	// 第二个库：只用名字区分，不写就只连 db
	'db_log' => array(
		'host' => '127.0.0.1', 'port' => 3306, 'dbname' => 'logs',
		'user' => 'root', 'pwd' => '123456', 'charset' => 'utf8mb4', 'pre' => '',
	),
);
```

```php
db('article');          // 就是 db('article', 'db')
db('article', 'db_log'); // 指定连接
```

连接是**懒加载**的：不写 SQL 就不会 `new PDO`，因此纯静态页、纯接口转发不会白连一次库。

连接参数固定为：`ERRMODE_EXCEPTION`、`FETCH_ASSOC`、`EMULATE_PREPARES = false`。也就是默认走**真预处理**，SQL 注入面比 1.x 的字符串拼接小得多。

---

## 4. 查询构造器 Query

### 4.1 三种条件写法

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

### 4.2 常用条件方法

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
| `whereExists($query)` / `whereNotExists($query)` | EXISTS / NOT EXISTS 子查询（接收 Query 或闭包），绑定参数按出现顺序自动合并到外层 |
| `when($cond, fn, fn)` | 条件成立才追加，常用于动态筛选 |

```php
// EXISTS 子查询：有「已发布评论」的文章
$sub = db('comment')->whereRaw('comment.article_id = article.id')->where('status', 1);
db('article')->whereExists($sub)->select();

// 等价闭包写法
db('article')->whereExists(function($q){
	$q->table('comment')->whereRaw('comment.article_id = article.id')->where('status', 1);
})->select();
```

> 模型层的 `Model::whereHas()` / `Model::has()` 就是基于 `whereExists` 实现的（见 6.6 节）。

```php
db('article')
	->where('status', 1)
	->whereGroup(function($q){
		$q->where('author_id', 5)->orWhere('is_top', 1);
	})
	->select();
// WHERE status = ? AND ( author_id = ? OR is_top = ? )
```

> 安全边界：所有值都走 `?` 绑定；字段名、表名、`order` 字段、`raw` 片段都要过白名单，`;`、`--`、`/*`、`#` 直接抛 `FastException`。1.x 那种「拼字符串」的 SQL 注入口子在 2.0 默认关掉了。

### 4.3 联表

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

### 4.4 字段 / 分组 / 排序 / 分页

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

> `limit($length, $offset = 0)`：2.0 统一为「长度在前」。1.x 的 `limit($offset, $length)` 属于反的，迁移时注意（见第 13 章）。

### 4.5 取数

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

### 4.6 统计

```php
db('article')->count();
db('article')->where('status',1)->sum('views');
db('article')->avg('views');
db('article')->max('id');
db('article')->exists();
```

2.0 的 `count()` 不再用正则反推 SQL：先克隆查询对象、去掉 order/limit，再统计；遇到 `group / having / distinct` 自动包一层子查询。分页总数因此是准的（1.x 在 group 场景下会算错）。

### 4.7 写入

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

### 4.8 事务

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

### 4.9 原生 SQL

```php
Database::query('SELECT * FROM fp_article WHERE id > ?', array(10)); // 直接返回数组

$q = db('article');
$q->query('SELECT * FROM fp_article LIMIT 5');
$rows = $q->queryFetchAll();
$row  = $q->queryFetch();
```

### 4.10 调试

```php
echo db('article')->where('status',1)->toSql();   // 带反引号的完整 SQL（不含绑定值）
$q = db('article')->where('status',1);
$q->select();
$q->getSql();       // 刚执行过的 SQL
$q->getBindings();  // 绑定值
$GLOBALS['sql_log'] // 本次请求所有 SQL（底部 trace 面板也会展示）
```

---

## 5. 模型 Model

### 5.1 定义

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

`model()` 按文件名解析类名：`app/model/article.php` 里写 `class Article extends Model`，取用 `model('article')` 或 `model('Article')`；`app/model` 里没有时回落到 `common/model`，应用同名模型优先。同理 `validate('User')` 先找 `app/validate`，再回落 `common/validate`。

关联同理：`belongsTo('user')` 直接命中 `app/model/user.php` 里的 `class User`。

### 5.2 查询入口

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

### 5.3 获取器（读时加工）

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

### 5.4 修改器（写时加工）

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

### 5.5 字段映射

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

### 5.6 类型转换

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

### 5.7 JSON 字段

```php
protected $json = array('extra', 'images');
```

跟 `$casts = ['x' => 'json']` 等价，两种写法都行。区别只是语义更明确：`$json` 表示「这一列在库里就是 JSON 字符串」。

### 5.8 自动时间戳

```php
class Article extends Model {
	protected $autoWriteTimestamp = true;    // 开启
	protected $createTime = 'create_time';   // 新增时写入
	protected $updateTime = 'update_time';   // 新增+更新都写
	protected $timestampType = 'int';        // int（默认）| datetime
}
```

也可以写成 `protected $autoWriteTimestamp = 'datetime';`，一行同时决定类型。新增时不会覆盖已有的 `create_time`。

### 5.9 只读字段

```php
protected $readonly = array('create_time', 'user_id');
```

更新时这些字段会被 `writableData()` 剔除，防住「表单里偷偷带上 user_id 改归属」这类越权。

### 5.10 搜索器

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

### 5.11 查询范围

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

### 5.12 模型事件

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

### 5.13 软删除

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

### 5.14 延迟写入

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

### 5.15 虚拟模型（无数据表）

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

### 5.16 实体模型（默认形态）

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

### 5.17 校验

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

### 5.18 其他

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

## 6. 关联查询 Relation

### 6.1 定义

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

### 6.2 读取

```php
$row = model('article')->find(1);
echo $row->user->nickname;          // 懒加载
foreach($row->comments as $c){      // Collection
	echo $c->content;
}
```

### 6.3 预载（解决 N+1）

```php
$list = model('article')->with(array('user', 'comments'))->select();
foreach($list as $row){
	echo $row->user->nickname;   // 已预载，不再发 SQL
}
```

预载会先收集所有父级主键，再用**一条** `IN` 查询把子数据捞回来（`Relation::eagerLoadAll`），10 条文章只发 3 条 SQL，而不是 1+20 条。

### 6.4 统计关联数量

```php
$list = model('article')->withCount(array('comments'))->select();
foreach($list as $row){
	echo $row->comments_count;   // 评论数
}
```

### 6.5 关联写入

```php
// 多对多
$article = model('article')->find(1);
$article->tags()->attach(3);                       // 加一个
$article->tags()->attach(4, array('sort' => 10));  // 带中间表额外字段
$article->tags()->detach(3);                       // 去掉一个
$article->tags()->detach();                        // 全清
$article->tags()->sync(array(5, 6, 7));            // 对齐成这三个
```

### 6.6 关联存在查询（whereHas / has）

只取「存在满足条件的关联数据」的主记录，底层是 `EXISTS` 子查询（`Query::whereExists()`），不会像 JOIN 那样产生重复行：

```php
// 有评论的文章
Article::has('comments')->select();

// 有「状态=已通过」的评论的文章
Article::whereHas('comments', function($q){
	$q->where('status', 1);
})->select();

// 有指定标签的文章（多对多，走中间表）
Article::whereHas('tags', function($q){
	$q->where('name', 'php');
})->select();

// 实例上也能用
model('article')->whereHas('user', function($q){ $q->where('status', 1); })->select();
```

四种关联（`hasOne` / `hasMany` / `belongsTo` / `belongsToMany`）都支持；约束闭包作用于关联查询，自动带上关联模型的软删除过滤。

---

## 7. 数据集 Collection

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

## 8. 请求 Request

```php
$request = request();                 // 助手函数，单例
$request = \fast\tools\Request::instance();

// 方法判断
$request->method();                   // GET / POST / PUT / DELETE ...（支持 _method 覆盖）
$request->isGet(); $request->isPost(); $request->isPut();
$request->isDelete(); $request->isPatch(); $request->isHead(); $request->isOptions();
$request->isAjax(); $request->isPjax(); $request->isJson(); $request->isMobile();

// 取参数
$request->param();                    // 合并 GET + POST
$request->param('id', 0);
$request->get('page', 1);
$request->post('title');
$request->put('title');
$request->json('data.items');         // 取 JSON body，支持点语法
$request->cookie('token');
$request->server('HTTP_HOST');
$request->file('avatar');
$request->header('X-Token');

// 辅助
$request->has('id');
$request->only(array('title', 'content'));
$request->except(array('csrf'));
$request->ip();
$request->url();
$request->pathinfo();

// 过滤器（对取出的值统一处理）
$request->setFilter(function($value){ return is_string($value) ? trim($value) : $value; });
```

`param()` 的优先级：POST > GET（与 1.x 的 `$_POST` / `$_GET` 使用习惯一致）。

---

## 9. 响应 Response

```php
// JSON（接口首选）
return response()->json(array('status' => 'ok', 'data' => $list));
Response::json(array('code' => 0, 'msg' => 'ok'), 200);
// 输出：{"code":0,"msg":"ok"}  头：application/json; charset=utf-8
// 中文不转义、斜杠不转义

Response::html('<h1>hi</h1>');
Response::text('plain');
Response::redirect('/login', 302);
Response::download('/path/file.zip', '下载名.zip');
Response::make('内容', 201, array('X-Trace' => 'abc'));

// 链式
$r = Response::make('x')->code(404)->header('X-Foo', 'bar');
$r->getCode(); $r->getHeaders(); $r->getContent();

$r->send();        // 输出并 exit
$r->send(false);   // 输出但不 exit
```

`$this->json($data)` 输出 JSON，已带 `Content-Type` 与 `JSON_UNESCAPED_UNICODE`，并支持第三个参数设状态码：

```php
$this->json($data);          // {"status":"ok","data":...}
$this->json($data, 404);     // 2.0：带状态码
```

---



## 10. 验证 Validate

`validate()` 接受三种入参：

| 入参 | 说明 |
| --- | --- |
| 数组规则 | `validate(array('title' => 'require'))`，最轻量 |
| 验证器名 | `validate('article')`，加载 `app/validate/article.php` |
| 验证器名 + 场景 | `validate('article', 'edit')`，只校验该场景内的字段 |

验证器类名同样等于文件名、不带 `Validate` 后缀，三种写法：

1. **命名空间类（推荐；与模型同名时必须用）**：`namespace app\validate; class User extends \fast\tools\Validate`，两个同名类靠命名空间隔离 —— ThinkPHP 的 `app\validate\User` 也是这样；
2. **全局类**：`class Goods extends Validate`（继承框架提供的全局别名 `Validate`），要求项目里没有同名类或同名模型；
3. **返回实例**：文件里 `return` 一个 Validate 实例或规则数组，不声明类。

若写了全局类名却没 `namespace`、而项目里已有同名模型，框架会在 include 之前抛 `FastException` 提示，不会白屏。完整示例见开发手册第 1 章。

### 10.1 基本用法

```php
$validate = validate(array(
	'title'    => 'require|length:2,50',
	'email'    => 'require|email',
	'mobile'   => 'mobile',
	'status'   => 'require|in:0,1,2',
	'price'    => 'float|between:0,99999',
	'password' => 'require|min:6|confirm:password_confirm',
	'content'  => 'require|min:10',
));

if(!$validate->check($this->post)){
	// 第一条错误
	$this->json(array('code' => 1, 'msg' => $validate->getError()));
}

// 全部错误
$errors = $validate->getErrors();   // array('title' => '标题不能为空', ...)
```

### 10.2 规则一览

| 规则 | 说明 |
|---|---|
| `require` | 必填（`''`、`null` 视为空） |
| `number` | 数字（整数或小数） |
| `integer` | 整数 |
| `float` | 浮点数 |
| `boolean` | `0/1/true/false` |
| `email` | 邮箱 |
| `mobile` | 中国大陆手机号 `1[3-9]\d{9}` |
| `phone` | 固定电话 |
| `url` / `ip` | URL / IP |
| `date` | 可被 `strtotime` 解析 |
| `alpha` / `alphaNum` / `alphaDash` | 纯字母 / 字母数字 / 字母数字下划线横线 |
| `array` / `json` | 数组 / 合法 JSON 字符串 |
| `accepted` | 同意条款（`1/true/on/yes`） |
| `in:a,b,c` / `notIn:a,b` | 枚举 |
| `between:a,b` / `notBetween:a,b` | 数值区间（含端点） |
| `length:a,b` | 字符长度区间（**中文按字符算**） |
| `max:n` / `min:n` | 长度上限 / 下限（中文按字符数） |
| `confirm:field` / `same:field` / `different:field` | 两次输入一致 / 相同 / 不同 |
| `eq/gt/egt/lt/elt:n` | 与固定值比较 |
| `regex:/^\d+$/` | 自定义正则 |
| `unique:table,field,except_id` | 数据库唯一性（需 DB） |
| `token` | 表单令牌，比对 session 里的 `__token__`（可带参数换键名） |
| `captcha` | 图形验证码，比对 `Captcha` 写进 session 的答案；通过即销毁，空值也执行 |

### 10.3 场景验证

```php
$validate = validate(array(
	'title'    => 'require|length:2,50',
	'email'    => 'require|email',
	'password' => 'require|min:6',
))->scene('edit', array('title', 'email'));   // 编辑场景只校验这两个

$validate->check($data);
```

### 10.4 自定义消息

```php
$validate = validate(
	array(
		'title' => 'require|length:2,50',
		'email' => 'require|email',
	),
	array(
		'title.require'  => '标题必须填写',
		'title.length'   => '标题长度需在 2-50 个字符之间',
		'email'          => '邮箱格式不正确',
	)
);
```

支持 `field.rule` 两级消息，也支持 `field` 级别的通配；消息里可用 `:field`（字段名）、`:rule`（规则名）占位。

### 10.5 批量收集

```php
$validate->batch(true)->check($data);   // 不遇到第一个错误就停
$validate->getErrors();                 // 一次性拿到所有错误
```

### 10.6 闭包规则

```php
$validate = validate(array(
	'code' => array(function($value, $data){
		return $value === 'ABC' ? true : '邀请码不正确';
	}),
));
```

返回 `true` 通过；返回字符串即为错误提示。

---

## 11. 缓存与分页

### 11.1 缓存

```php
// 控制器里（缓存能力由基类提供，参数：缓存名, 缓存 id, 取数方法名, 有效期秒）
public function index(){
	$this->cache('article_list', null, 'queryList', 3600);
	// 取数结果被赋给同名属性，模板里直接 $this->article_list
}

// 取数方法：只在缓存未命中时执行
private function queryList(){
	return db('article')->where('status', 1)->select();
}

// 删除指定缓存
$this->removeCache('article_list');
// 清空全部缓存
$this->clearCache();
```

模型里同名方法 `$this->cache()` 语义一致，返回取数结果。

```php
// 文件 / redis / memcache 由 config 的 cache 段决定，写法不变
```

2.0 修了 `fileCacher` 的原子写（临时文件 + `rename`）、`redisCacher` 的动态属性、`memcacheCacher` 漏掉的 `return`。

### 11.2 分页

```php
// 新写法（推荐）
$result = db('article')->where('status', 1)->paginate(15);
// array('data' => [...], 'total' => 120, 'page' => 1, 'size' => 15, 'pages' => 8, 'pager' => page 对象)

$result = model('article')->where('status', 1)->paginate(15);
$result['data'];        // Collection

$pager = $result['pager'];   // \fast\tools\Page 对象
$pager->currentPage;         // 当前页
$pager->maxPage;             // 总页数
$pager->firstPage;           // 第 1 页 URL
$pager->prePage;             // 上一页 URL（第 1 页仍指向 page_1，自行判断禁用）
$pager->nextPage;            // 下一页 URL（末页仍指向末页）
$pager->lastPage;            // 末页 URL
$pager->listPage;            // 页码窗口 array(页码 => URL)，最多 6 项
$pager->skipPager();         // 跳转下拉 HTML
// 注意：pager() 返回的是 array(first, prev, listPage, next, last)，不是 HTML

// 需要分页对象时
$rows = db('article')->page(15)->select();   // 返回 array(数据, 分页对象)
list($data, $pager) = $rows;
```

`page()` 双语义：
- `page(15)` —— 每页 15 条，取数时返回 `array(数据, 分页对象)`；
- `page(2, 15)` —— 第 2 页、每页 15 条，**取数时直接返回行数组**（不含分页对象，因为页码是你指定的）。

```php
$rows = db('article')->order('id', 'asc')->page(2, 2)->select();  // 第 2 页，每页 2 条
foreach($rows as $row){ /* $row['id'] */ }

list($data, $pager) = db('article')->page(15)->select();           // 每页 15 条
```

2.0 修掉了旧 `page.php` 里 `$suffix = 'FP_SUFFIX' ? ... : ...` 这种恒真表达式导致的分页链接错误。

---

## 12. 助手函数

| 函数 | 说明 |
|---|---|
| `db($table, $conf = 'db')` | 取查询对象 |
| `model($name)` | 取模型实例：`app/model` 优先，再回落 `common/model`；也接受 `app\model\X` 全名 |
| `request()` | Request 单例 |
| `response($data, $code)` | 新的 Response 实例（数组 / 对象自动 JSON） |
| `validate($rules, $messages)` | 新的 Validate 实例；传字符串时加载验证器（`'User.add'` 带场景） |
| `collect($items)` | 包装成 Collection |
| `e($str)` | HTML 转义输出 |
| `config($key)` | 读配置，支持点语法 `config('db.host')` |
| `sc($key1, $key2)` / `c($key1, $key2)` | 读配置（出厂 + common + 全局 + 应用四层合并） |
| `access()` | Access 单例，权限控制入口 |
| `auth($rule)` | 权限判断，只返回 bool，不终止请求 |
| `token($name)` / `token_field($name)` | 表单令牌值 / 隐藏域（存 session） |
| `set_token()` / `get_token()` | 1.x 的 cookie 模式 CSRF token |
| `set_session()` / `get_session()` / `remove_session()` | session 读写删 |
| `set_cookie($name,$val,$expire,$path,$domain,$secure,$httpOnly,$sameSite)` | 写 cookie（HttpOnly / SameSite 默认开启） |
| `get_cookie()` / `remove_cookie()` | cookie 读 / 删 |
| `hash_password($pwd)` | 生成密码哈希（`password_hash` 封装，自动加盐） |
| `check_password($pwd, $hash)` | 校验密码（`password_verify` + 防时序攻击） |
| `throttle_hit($key, $limit, $window)` | 访问限流：窗口内未超限返回 `true`，超限返回 `false` |
| `throttle_attempts($key)` / `throttle_clear($key)` | 限流计数查询 / 清除 |
| `captcha($config)` / `upload($config)` / `image($src, $font)` / `markdown($config)` | 验证码 / 上传 / 图片 / Markdown 实例 |
| `log_write($level, $msg, $ctx)` / `log_info()` / `log_warning()` / `log_error()` | 写日志 |
| `u($c, $m, $params, $page)` | 生成 URL |
| `p($var)` / `cost()` | 调试打印 / 耗时内存 |
| `lang($key)` | 语言包（先 `common/lang`，再应用 `lang/`；cookie 语言名已做白名单校验） |
| `post($name, $value)` / `trim_all($str)` / `data_to_option()` / `is_selected()` | 1.x 遗留表单助手 |

---

## 13. 行为变更速查

| 变更 | 说明 | 处理 |
|---|---|---|
| `limit()` 参数顺序 | 统一为 `limit(长度, 偏移)` | 全项目搜 `limit(` 核对参数顺序 |
| `page(15)` 取数 | 每页 15 条，返回 `array(数据, 分页对象)` | 需要分页对象时用这种形态 |
| `page(2, 15)` 取数 | 第 2 页、每页 15 条，直接返回行数组 | 不再返回分页对象 |
| 分组 `count()` | 包一层子查询再统计，结果准确 | 依赖旧数字做判断的地方需要复核 |
| `FP_POST_FILTER` | 默认关闭，提交时不再删引号 | 需要旧行为时在入口 `define('FP_POST_FILTER', true)` |
| 控制器找不到 | 默认回落首页 | 想返回 404 设 `routeFallback = false` |

完整说明见《FastPHP-2.x-变更记录.md》的「不兼容变更」。

---

## 14. 控制器基类 Controller

控制器写 `extends Controller`，文件与类名都不带后缀：`app/controller/article.php` 里是 `class Article extends Controller`，浏览器访问 `?pathInfo=article/index`。

### 14.1 可用属性

| 属性 | 说明 |
|---|---|
| `$gets` | URL 段解析结果，`?pathInfo=article/detail/5` 时 `$gets = array('5')` |
| `$tableName` / `$tableKey` | 设了 `$tableName` 后 `__init()` 会自动 `$this->db = db($tableName)` |
| `$order` | `dataList()` 的默认排序，默认 `$tableKey desc` |
| `$postFilter` | 是否对 POST 做 1.x 的删引号过滤（还要 `FP_POST_FILTER` 为 true 才生效） |
| `$pageInfo` | `array(标题, 关键字, 描述)` |
| `$templateDir` | 模板目录，默认 `FP_PATH/views/` |
| `$layout` | 布局名（`views/layouts/{name}.php`）；`null` 跟随配置，`false` / `''` 显式关闭 |
| `$pager` | `dataList()` 生成的分页对象 |
| `$trace` | 是否输出底部 SQL 面板，默认 true |

### 14.2 生命周期

```text
index.php → 路由解析 → new Article()
         → __init()            ← 统一在这里做登录校验、公共变量赋值
         → 目标方法()
         → display()           ← 仅当 FP_AUTO_DISPLAY 为 true
```

`__init()` 是最合适的「控制器级前置钩子」：

```php
class Admin extends Controller {
	public function __init(){
		parent::__init();                 // 别忘了这行，否则 $this->db 不会被初始化
		if(empty($_SESSION['uid'])){$this->redirect('/login');}
		$this->assign('menu', $this->menu());
	}
}
```

### 14.3 方法一览

| 方法 | 说明 |
|---|---|
| `assign($name, $value)` / `assign(array)` | 模板变量赋值，模板里用 `$this->name` |
| `fetch($tpl = null, $withLayout = true)` | 渲染并**返回**字符串（不输出）；第二参 `false` 时不套布局 |
| `display($tpl = null)` | 渲染并直接输出 |
| `redirect($url, $code = 302)` | 跳转并 exit |
| `success($msg, $data, $url)` | 成功返回（接口出 JSON，页面出提示页） |
| `error($msg, $url, $code, $data)` | 失败返回 |
| `json($data, $type = 'ok', $code = 200)` | 1.x 的 JSON 输出，已补 Content-Type 与中文不转义 |
| `request()` | 当前 Request 对象 |
| `validate($rules, $messages)` | 快速创建验证器 |
| `isPost()` / `isGet()` / `isAjax()` | 请求方法判断 |
| `dataList($size = 20, $fields = '*')` | 分页列表，返回数据并把分页对象放 `$this->pager`（等价 `paginate()`） |
| `getDataById()` | 用 `$gets[0]` 取一条（需先设 `$tableKey`） |
| `getDefaultVal($except)` | 取一条并回填表单 |
| `skipToIndex()` | 跳回应用首页 |
| `cache()` / `removeCache()` / `clearCache()` | 缓存三件套 |
| `initVal($key, $val)` / `intVal($key)` | 初始化 `$gets` 里的段 |
| `layout($name)` | 切换布局；不传参返回当前布局名 |
| `start($name)` / `stop()` | 捕获区块（模板里用） |
| `section($name, $default = '')` | 输出区块 |
| `hasSection($name)` | 区块是否已定义 |
| `part($name, $data = array())` | 引入片段 |

> 布局解析顺序：`$layout` 属性 → 各入口 `app/config.php` 的 `view.layout` → `fastphp/config.php` 的 `view.layout`。属性为 `null` 时跟随配置，为 `false` 时强制不套布局。

> `layout / start / stop / section / part / hasSection` 通过 `__call` 转发到视图对象，控制器里若自己定义了同名方法，PHP 会优先用你自己的，框架不会覆盖也不会报错。

> 上面这些是**基类方法**。同名方法不允许被当成 URL 动作调用：`?pathInfo=admin/json` 会被路由层拦回 `index`，避免把内部方法暴露成接口。

### 14.4 视图文件命名

`FP_VIEW_TYPE` 决定两种布局：

```php
define('FP_VIEW_TYPE', 'file');  // views/article_detail.php      （1.x 默认）
define('FP_VIEW_TYPE', 'dir');   // views/article/detail.php      （推荐，目录清晰）
```

`fetch('article/list')` 这种显式传参不受 `FP_VIEW_TYPE` 影响，直接按 `views/` 下的相对路径取。

### 14.5 关闭自动渲染与接口模式

API 入口通常在 `public/api/index.php` 里同时关闭视图、声明接口模式：

```php
define('FP_API', true);             // 响应格式：success() / error() 出 JSON
define('FP_AUTO_DISPLAY', false);   // 不自动渲染视图
```

页面应用（后台等）即使为了手动 `display()` 关掉自动渲染，也要写 `define('FP_API', false);`——这样 `success()` / `error()` 仍然出提示页，只有 AJAX 或 `Accept: application/json` 的请求才转 JSON。老入口没写 `FP_API` 时，框架沿用「`FP_AUTO_DISPLAY = false` 即接口」的兼容判断。

### 14.6 方法级请求类型

PHP 8 下用属性声明，不匹配返回 405，且在 `__init()` 之前拦截：

```php
use fast\tools\attribute\Post;
use fast\tools\attribute\Get;
use fast\tools\attribute\Method;

class Login extends Controller {

	#[Post]
	public function dologin(){}

	#[Get]
	public function form(){}

	#[Method('POST', 'PUT')]
	public function save(){}
}
```

支持 `#[Get] #[Post] #[Put] #[Delete] #[Patch] #[Options] #[Head]` 与 `#[Method(...)]`；`_method` 覆盖同样生效。PHP 7 下属性行是注释，方法不受限制。只识别 `fast\tools\attribute\*` 命名空间，避免和第三方同名属性冲突。

### 14.7 路由兜底开关

1.x 的行为是「控制器不存在就回首页」。2.0 保留为默认，但可以关掉：

```php
// app/config.php
return array(
	'routeFallback' => false,   // 控制器 / 方法不存在时返回 404
);
```

关闭后，`?pathInfo=notexist` 会返回 HTTP 404，而不是把首页内容以 200 输出——这对 SEO 和监控都更友好。

### 14.8 完整示例

```php
<?php
// app/controller/article.php
class Article extends Controller {

	public function index(){
		$page  = max(1, (int)$this->request()->get('page', 1));
		$list  = model('article')->published()->order('id', 'desc')->paginate(10, $page);
		$this->assign('list', $list['data']);
		$this->assign('pager', $list['pager']);
		$this->assign('pageInfo', array('文章列表', 'fastphp,文章', ''));
	}

	public function detail(){
		$row = model('article')->find((int)$this->request()->param('id'));
		if(!$row){$this->error('文章不存在', '/article');}
		$row->views = $row->views + 1;
		$row->lazySave();                       // 浏览量延迟写入
		$this->assign('row', $row);
	}

	public function create(){
		if(!$this->isPost()){$this->error('非法请求');}
		$data     = $this->request()->only(array('title', 'content', 'cate_id'));
		$validate = $this->validate(array(
			'title'   => 'require|length:2,80',
			'content' => 'require|min:10',
			'cate_id' => 'require|integer',
		));
		if(!$validate->check($data)){$this->error($validate->getError());}
		$article = model('article')->create($data);
		$this->success('发布成功', array('id' => $article->id), '/article/detail?id='.$article->id);
	}
}
```

---

## 15. 权限控制 Access

`fast\tools\Access`，全局别名 `Access`。设计参考 Typecho 的 `Typecho_Access`，无第三方依赖。

```php
$access = access();              // 助手函数
$access = Access::instance();    // 等价
$access = $this->access();       // 控制器内
```

### 15.1 登录态

| 方法 | 返回 | 说明 |
|---|---|---|
| `login(array $user)` | `$this` | 写入 session，并重建 session id |
| `logout()` | `$this` | 清除用户与全部 token |
| `isLogin()` | bool | 是否已登录 |
| `uid()` | int | 用户主键，未登录为 0 |
| `group()` | string | 用户组名，未登录为 `guest` |
| `user()` | array\|null | 完整用户数组 |
| `setUser($user)` | `$this` | 手动注入，不写 session（测试、跨端接管用） |

`$user` 的结构由配置决定，默认需要 `uid` 与 `group` 两个键：

```php
$access->login(array('uid' => 2, 'name' => '张三', 'group' => 'editor'));
```

### 15.2 权限判断

| 方法 | 返回 | 说明 |
|---|---|---|
| `can($rule)` | bool | 只判断，不终止 |
| `check($rule, $message = null)` | true / 终止 | 失败按场景输出 401、403 或跳转 |
| `checkLogin($message = null)` | true / 终止 | 只校验登录 |
| `rights()` | array | 当前组权限列表 |
| `isSuper()` | bool | 是否超级组 |

`$rule` 支持：

| 写法 | 含义 |
|---|---|
| `post.add` | 精确 |
| `post.*` | 前缀通配 |
| `*` | 只要登录 |
| `a\|b` | 任意一个 |
| `a&b` | 必须都有 |
| `array('a', 'b')` | 任意一个 |

### 15.3 归属、方法与 IP

| 方法 | 说明 |
|---|---|
| `checkOwner($ownerId, $message = null, $field = null)` | 非超级用户只能操作自己的数据；传 `$field` 时，拥有 `$field.all` 权限也放行 |
| `checkMethod($methods, $message = null)` | 只允许指定请求方法，`'post'` 或 `array('post','put')` |
| `checkIp($message = null)` | 按 `ipAllow` / `ipDeny` 校验当前 IP |
| `ipInList($ip, array $list)` | 纯函数，支持精确、`192.168.*`、`10.0.0.0/8` |
| `clientIp()` | 当前客户端 IP |

### 15.4 CSRF

| 方法 | 说明 |
|---|---|
| `token($action = '')` | 取该动作的 token，没有则生成；同动作复用至过期 |
| `checkToken($action = '', $once = null)` | 校验，失败直接 403；`$once` 为 null 时取配置 |
| `tokenField($action = '')` | 直接输出 `<input type="hidden" name="_token" value="...">` |

token 从三处取：请求参数 `_token`、请求头 `X-CSRF-Token`、请求头 `X-Token`。

```php
// 表单
echo $this->access()->tokenField('article_add');

// 校验
$this->access()->checkToken('article_add');
```

### 15.5 配置项

| 键 | 默认 | 说明 |
|---|---|---|
| `session` | `user` | 登录用户存 session 的键名 |
| `uid` | `uid` | 用户数组里的主键字段 |
| `group` | `group` | 用户数组里的组字段 |
| `guest` | `guest` | 未登录时所属组 |
| `super` | `admin` | 超级组，默认全权限 |
| `groups` | `array()` | 组名 => 权限列表 |
| `db` | `null` | 用户组表名，字段 `name` / `rights` / `allow_ip` |
| `loginUrl` | `null` | 401 且页面请求时跳转 |
| `denyUrl` | `null` | 403 且页面请求时跳转 |
| `token` | `false` | 是否启用 CSRF |
| `tokenKey` | `_token` | token 字段名 |
| `tokenTtl` | `7200` | token 有效期（秒） |
| `tokenOnce` | `true` | 是否一次性 |
| `ipAllow` | `array()` | 白名单，非空时只有名单内可进 |
| `ipDeny` | `array()` | 黑名单 |
| `throw` | `false` | true 时拒绝改为抛 `FastException`（单元测试用） |

### 15.6 控制器自动鉴权

```php
class Article extends Controller {

	protected $authRules = array(
		'*'      => '*',
		'index'  => false,
		'add'    => 'post.add',
		'delete' => 'post.delete',
	);
}
```

匹配顺序：方法名 → `'*'` → 放行。`false` 表示跳过。`$authRules = '*'` 为简写。

### 15.7 拒绝行为

| 条件 | 输出 |
|---|---|
| `FP_API = true` / Ajax / `Accept: application/json` | JSON `{"code":403,"msg":"...","data":null}` |
| 未登录 + 规则 `*` | HTTP 401 |
| 页面请求 + 配置了 `loginUrl` / `denyUrl` | 302 跳转 |
| 页面请求 + 未配置跳转 | 抛 `FastException`，走框架错误页 |

---

## 16. 门面类 Session / Cookie / Cache / Db

### 16.1 一览

| 门面 | 配置文件 | 方法 |
| --- | --- | --- |
| `fast\Session` | `config/session.php` | `start` / `started` / `get` / `set` / `has` / `delete` / `pull` / `flash` / `all` / `clear` / `regenerate` / `destroy` |
| `fast\Cookie` | `config/cookie.php` | `get` / `has` / `set` / `forever` / `delete` / `clear` |
| `fast\Cache` | `config/cache.php` | `store` / `get` / `set` / `has` / `delete` / `clear` / `inc` / `dec` / `remember` |
| `fast\Db` | `config/db.php` | `name` / `table` / `query` / `execute` / `fetchAll` / `fetchOne` / `transaction` / `startTrans` / `commit` / `rollback` / `lastInsertId` / `getConfig` / `getTablePrefix` / `__callStatic` |

### 16.2 示例

```php
use fast\Session;
use fast\Cookie;
use fast\Cache;
use fast\Db;

// 会话
Session::set('uid', 7);
$uid = Session::get('uid');
Session::flash('msg', '保存成功');      // 一次性提示
$msg = Session::get('msg');             // 读到即删除

// Cookie
Cookie::set('theme', 'dark', 86400 * 30);
Cookie::forever('remember', 'yes');
Cookie::delete('theme');

// 缓存
Cache::set('hot', $rows, 600);
$rows = Cache::remember('hot', function(){ return db('article')->limit(10)->select(); }, 600);
Cache::inc('pv');

// 数据库
$rows = Db::name('article')->where('status', 1)->select();
Db::transaction(function(){
	Db::name('article')->insert(array('title' => '新文章'));
});
```

### 16.3 行为细节

- `Session::flash()` 写入的数据被 `get()` 读出后自动清除；`has()` 也能检测。
- `Cookie::set($name, $value, $expire)` 的 `$expire`：`0` 会话级；大于 `time()` 视为时间戳；其余按秒（`time()+秒`）。`headers_sent()` 时跳过 `Set-Cookie`，但仍同步 `$_COOKIE`。
- `Cache` 键名自动加 `cache.pre` 前缀；`Cache::store('redis')` 可临时切换驱动。
- `Db` 的其余方法由 `__callStatic` 透传到底层连接对象。
- 四个门面读取配置的顺序与 `sc()` 一致：`fastphp/config.php` → `config/*.php` → `app/config/*.php`。
