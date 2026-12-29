# FastPHP 2.x 变更记录

> 版本：**2.0.0**（基线 1.2.2，2019 年后停更）
> 原则：**不做兼容层**。`db()` / `model()` / `cache()` 等助手函数的用法保留，1.x 的类名与方法别名一律移除；升级按第 4 章的对照表逐条替换，命名按 3.7 节的规范统一。

---

## 1. 一句话总结

| 维度 | 1.2.2 | 2.0.0 |
|---|---|---|
| 数据库层 | 单文件 `db.php` 大杂烩，SQL 靠字符串拼接 | **三层拆分**：`Connection`（连接/事务/日志）→ `Query`（构造器）→ `Model`（模型） |
| 条件查询 | 只支持 `where('id = ?', [1])` 与等值数组 | 数组条件 DSL（11 种运算符）+ 字段/运算符/值三参 + 条件分组 + 原生 |
| SQL 注入面 | 拼接为主，`$_POST/$_GET` 靠 `str_replace` 删引号 | 值全走 `?` 绑定（`EMULATE_PREPARES=false`），字段/表名白名单 |
| 分页总数 | 正则反推 SQL，`group` 场景算错 | 克隆查询对象去 order/limit 统计，`group/having/distinct` 走子查询 |
| 模型能力 | 仅 CRUD 转发 | 关联查询、获取器、修改器、搜索器、字段映射、自动时间戳、虚拟模型、模型事件、只读字段、查询范围、JSON 字段、延迟写入、软删除 |
| 输入/输出 | 无封装 | `Request` / `Response` / `Validate` / `Collection` 四件套 |
| PHP 8 兼容 | 报 Deprecated，动态属性致命 | PHP 7.3 / 8.0 / 8.2 实测全绿，29 文件 `php -l` 零错误 |
| 依赖 | 0 | 0（只用 PDO） |

---

## 2. 9 处 P0 缺陷修复

这些是走查时发现的**会直接导致报错或功能失效**的问题，全部已修：

| # | 位置 | 缺陷 | 修复 |
|---|---|---|---|
| 1 | `tools/db.php` | `throw new FastException(...)` 少了前导 `\`，在 `FastPHP\tools` 命名空间下找不到类，**异常路径直接 Fatal** | 改为 `\FastException` |
| 2 | `tools/db.php` | `catch(Exception $e)` 同样缺 `\`，捕获不到任何异常 | 改为 `catch(\Exception $e)` |
| 3 | `tools/db.php` | 构造函数里写 `$this->pdo_obj`，属性名与声明不一致，取不到 PDO | 统一为内部 `pdo` 访问器 |
| 4 | `tools/db.php` | 聚合函数 `sum/avg/max/min` 直接取 `$where[0]`，无 `where` 时**空指针** | 改为拼接 `buildWhere()`，空条件返回空串 |
| 5 | `tools/page.php` | `$suffix = 'FP_SUFFIX' ? ... : ...`，字符串常量恒为真，分页链接后缀永远走错分支 | 改为读取真实常量并 `defined()` 守卫 |
| 6 | `FastPHP.php` | 4 处函数签名「可选参数在必填参数之前」（原 184 / 275 / 315 / 328 行），PHP 8 报 Deprecated | 调整参数顺序并保持向后兼容（用 `func_num_args()` 判断） |
| 7 | `FastPHP.php` | `getDefaultVal()` 未转义直接拼进 HTML，**存储型 XSS** | 字段名走 `[A-Za-z0-9_]` 白名单，值走 `JSON_HEX_*` 转义，空数据前置守卫 |
| 8 | `tools/caches/redisCacher.php` | `$pre` 未声明，PHP 8.2 动态属性 Deprecated，且 `clearCache()` 用 `keys *` 阻塞 | 声明 `private $pre`，`clearCache()` 改 `scan` 迭代 + 批量 delete |
| 9 | `FastPHP.php` + `functions.php` | `model()` 里把命名空间硬编码成 `FastPHP\models`，模型放在 `app/model` 下找不到 | 改为 `app/model` 优先、`fastphp/models` 回落，并支持传全限定类名 |

### 顺带修掉的隐患（P1）

- **错误处理器分级**：通知级（`E_NOTICE/E_WARNING/E_DEPRECATED`）只 `error_log` 并 `return true`，不再中断渲染；致命级才渲染 `error.php`。`register_shutdown_function` 只接管 `E_ERROR/E_PARSE/E_CORE_ERROR/E_COMPILE_ERROR/E_USER_ERROR`，并用 `defined('systemErrors')` 防重复输出。
- **`FastException::showBug()` 白屏**：非 `FP_DEBUG` 但 `FP_SHOWERROR` 开启时，原来什么都不输出；现在输出**转义后**的错误消息。
- **JSON 输出头缺失**：`json()` 补 `Content-Type: application/json; charset=utf-8`、`JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES`，并支持第三参设状态码。
- **trace 污染接口**：SQL/追踪面板注入加上 `FP_AUTO_DISPLAY` 判断，`api/index.php` 的 JSON 不再被 HTML 尾巴污染。
- **PHP 8 动态属性**：控制器基类补 `$templateDir` / `$pager` 声明；`Model` 加 `#[\AllowDynamicProperties]`；`Collection` 的接口方法补 `#[\ReturnTypeWillChange]`。
- **中文长度校验**：`Validate` 与 `dataChecker` 的 `length/max/min` 在无 `mbstring` 环境下用 `preg_match_all('/./us')` 按**字符**计数，修掉「中文按字节算导致 max 误判」。
- **`fileCacher` 原子写**：临时文件 + `rename()` + `LOCK_EX`，避免并发读到半个文件。
- **`memcacheCacher`**：补回漏掉的 `return self::$cacher;`（单例每次新建），`get()` 的 `false` 统一转 `null`。
- **`setSession/removeSession`**：加 `session_status()` 守卫，避免 CLI 或已输出场景下报 warning。

---

## 3. 新增能力清单

### 3.1 数据库

- 三层架构：`fast\tools\Connection` / `Query` / `Database`（门面）。
- **数组条件 DSL**：

  ```php
  where(array(
      'status' => 1,
      'views'  => array('>=' => 100),
      'title'  => array('like' => '%php%'),
      'cate'   => array('in' => array(1,2,3)),
      'del_at' => array('null' => true),
      'ctime'  => array('between' => array($a, $b)),
      'level'  => array(1,2,3),                 // 列表 = IN
      'age'    => array('>=' => 18, '<=' => 60),// 同字段多运算符
  ))
  ```

- 条件方法 15 个：`where / orWhere / whereOr / whereIn / whereNotIn / whereNull / whereNotNull / whereBetween / whereNotBetween / whereLike / whereNotLike / whereRaw / orWhereRaw / whereGroup / orWhereGroup / when`。
- 联表 5 个：`join / leftJoin / rightJoin / innerJoin / joinRaw`，支持「表+ON 字符串」两参与「字段+运算符+字段」四参两种写法。
- 取数：`find / first / select / value / column / cursor / chunk / each / all`。
- 统计：`count / sum / avg / min / max / exists`（`group/having/distinct` 自动包子查询）。
- 写入：`insert / insertGetId / add / insertAll / update / delete / truncate / increment / decrement / updateOrInsert`。
- 事务：`beginTransaction / commit / rollback / transaction(Closure)`，**嵌套用 SAVEPOINT**。
- 调试：`toSql / getSql / getBindings / debugSql`，SQL 日志统一进 `$GLOBALS['sql_log']`（结构 `[状态, SQL, 毫秒, 错误]`）。

### 3.2 模型（13 项）

> 类名约定：model('article') 对应 class Article，elongsTo('User') 对应 class User；后缀兼容已在 2.0 定稿删除。
> 与 ThinkPHP 的 `XxxModel` 习惯、1.x 的 `class article` 传统都能对上。

| 特性 | 用法 |
|---|---|
| 关联查询 | `hasOne / hasMany / belongsTo / belongsToMany`，预载 `with()`、计数 `withCount()`、多对多 `attach/detach/sync` |
| 获取器 | `getTitleAttr($value, $data)` |
| 修改器 | `setPasswordAttr($value, $data)` |
| 搜索器 | `searchTitleAttr($query, $value, $data)` + `Model::withSearch([...], $data)` |
| 字段映射 | `protected $map = array('db_field' => 'alias')`，读写双向 |
| 自动时间戳 | `$autoWriteTimestamp = true / 'int' / 'datetime'` |
| 虚拟模型 | `protected $virtual = true`，无表也能享受获取器与 `toArray()` |
| 实体模型 | `exists()` 区分「新对象 / 库里的行」，`save()` 自动 INSERT 或 UPDATE |
| 模型事件 | `$event` 数组或 `onBeforeInsert()` 方法，8 个事件点 |
| 只读字段 | `protected $readonly = array(...)`，更新时剔除 |
| 查询范围 | `scopePublished($query)`，`Model::published()` 魔法调用 |
| 数据集 | `select()` 返回 `Collection`，40+ 方法 |
| JSON 字段 | `protected $json = array('extra')` 或 `$casts = array('extra' => 'json')` |
| 延迟写入 | `lazySave()` 入队，请求结束 `flushLazy()` 统一落库 |
| 软删除 | `$softDelete = true`，`delete/restore/forceDelete/withTrashed/onlyTrashed` |

### 3.3 请求 / 响应 / 验证

- **Request**：`method / isGet..isOptions / isAjax / isPjax / isJson / isMobile / param / get / post / put / json（点语法）/ cookie / server / file / header / has / only / except / ip / url / pathinfo / setFilter`。
- **Response**：`make / json / html / text / redirect / download / header / code / content / send`。
- **Validate**：30 条内置规则、`scene()` 场景、`batch()` 批量收集、`field.rule` 两级自定义消息、`:field/:rule` 占位、闭包规则、`unique` 查库。

### 3.4 基础设施

- `functions.php` 新增助手：`request() / response() / validate() / collect() / e()`。
- 自动加载扩展：`app\models\` → `FP_PATH/model/`，`app\` → `FP_PATH/`，其余仍走 `FP_IN`。
- **FP_PATH 改为按入口文件目录推导**，`app/admin/api` 三个入口各自定位自己的 `app` 目录。
- `tests/sql_compile_test.php`（12 项）与 `tests/unit_test.php`（40 项）可离线跑，不需要数据库。

### 3.5 基类命名对齐 ThinkPHP

```php
namespace fast;

class Controller {}                           // 控制器基类
class Model extends \fast\tools\Model {}     // 模型基类（fastphp/Model.php）
```

- 路由校验用 `instanceof \fast\Controller`
- 控制器新增：`assign / fetch / redirect / success / error / renderResult / wantsJson / request / validate / isPost / isGet / isAjax`
- `$baseMethods` 黑名单补齐上述方法，避免被 URL 当成动作调用
- `create.php` 脚手架模板改为 `namespace app\controller; class Index extends Base`，并自动创建 `app/model`、`app/validate` 目录与 `Base.php`

### 3.6 路由兜底开关

```php
// app/config.php
'routeFallback' => false,   // 默认 true（1.x 行为：回落首页）
```

关闭后，控制器或方法不存在直接 `404`，不再把首页内容以 200 输出。

---

### 3.7 命名规范统一（参照 ThinkPHP）

| 项 | 改动 |
|---|---|
| 类名 | 统一改为驼峰首字母大写：`Controller` / `Model` / `CacheBase` / `FastException` / `Db` / `Page` / `DataChecker` / `FileCacher` / `RedisCacher` / `MemcacheCacher` / `Persons` |
| 自动加载 | 新增 `find_file()`：类名转文件时依次尝试 `类名.php`、`首字母小写.php`、`全小写.php`，Linux 下大小写不再踩坑 |
| 控制器加载 | 控制器分支增加长度守卫，避免基类 `Controller` 自身被当成短名去拼 `controller/.php` |
| `tool()` | 改用 `find_file()`，并自动解析 `fast\tools\` 命名空间。`tool('Page')` 现在真能拿到 `fast\tools\Page`——1.x 里这一步是坏的（只 include 文件，却 new 全局 `\Page`） |
| `model()` | 文件查找同样走 `find_file()`，`model('Article')` 大写也能命中 `article.php` |
| 缓存工厂 | 改为 `'fast\\tools\\caches\\'.ucfirst($type).'Cacher'`，`file` → `FileCacher`，`redis` → `RedisCacher` |
| 函数 | 统一小写 + 下划线：`set_session` / `get_session` / `remove_session` / `set_cookie` / `get_cookie` / `remove_cookie` / `set_token` / `get_token` / `trim_all` / `is_selected` / `data_to_option` / `router` / `post` / `cache_name` / `find_file` / `init_config` / `error_handler` / `trace` / `halt` / `cost` / `start_session` |

顺带修掉一个真缺陷：`Db::getInstance()` 之前返回 `new Query()`，导致本类为 1.x 准备的 `$db->pdo` / `$db->tableName` / `$db->conf` 三个兼容访问器永远拿不到值；现改为返回 `Db` 实例（仍是每次新建，链式状态不共享）。

验证：命名规范专项 20 项断言全绿（基类继承、`tool('Page')` 命名空间解析、`db()` 返回值与访问器、`model('article')` 按文件名解析、缓存工厂、session 助手、`FastException` 捕获、文件查找），端到端 73/73 复跑不变。

### 3.8 类名去后缀（与 ThinkPHP 6 / 8 对齐）

| 项 | 改动 |
|---|---|
| 控制器 | `app/controller/article.php` 里写 `namespace app\controller; class Article extends Base`，URL 仍是 `?pathInfo=article/index`；bootstrap 先找 `Article`，找不到再回退 `ArticleController` |
| 模型 | `app/model/article.php` 里写 `namespace app\model; class Article extends \fast\Model`；`model('article')` 与 `model('Article')` 都命中 |
| 验证器 | 新增 `app/validate/` 目录与 `FP_VALIDATOR` 常量，`validate('article')` / `validate('article','edit')` 直接按名加载 |
| 新增函数 | `resolve_class($dir,$name,$suffix='')` 按目录解析类名并返回真实类名，自动处理带/不带后缀；`resolve_validator($name)` 同时支持「返回实例」与「声明类」两种验证器写法 |
| 自动加载 | 全局类名分支改为 model → controller → validate 顺序，且 `require_once` 之后必须 `class_exists($name,false)` 才算命中，避免同名文件挡住后面的目录 |
| 脚手架 | `create.php` 生成 `namespace app\controller; class Index extends Base`，并自动创建 `app/validate` 目录与 `app/controller/Base.php` |

顺带修掉两个真缺陷：

1. `Validate::__construct()` 会用空数组覆盖子类的 `protected $rule` / `$message`，导致「声明类」写法的验证器规则全丢 —— 改为仅在参数非空时覆盖。
2. 验证器名与模型同名时，`validate('article')` 会误拿到模型对象再去调 `scene()` 报 `Call to undefined method ...::scene()` —— `resolve_validator()` 增加 `is_subclass_of(..., 'fast\tools\Validate')` 过滤，模型类文件不再被当成验证器。

验证：去后缀专项 11 项断言全绿，端到端 73/73、CLI 52 项、开箱冒烟 10 项复跑不变。

### 3.9 验证器与模型同名：用 namespace 隔离

| 项 | 改动 |
|---|---|
| 规约 | 验证器类名 = 文件名（`app/validate/user.php` → `class User`），不再要求加 `Validate` 后缀 |
| 命名空间 | 验证器文件支持 `namespace app\validators;`，解析为 `app\validators\User`，与模型 `User` 并存互不干扰 |
| 全局别名 | 新增全局 `class Validate extends \fast\tools\Validate`，文件里可直接 `extends Validate` |
| 解析 | `resolve_validator()` 支持三种写法：命名空间类、全局类、`return` 实例或规则数组；入参 `user` / `User` / `app\validators\User` 都认 |
| 自动加载 | `autoload_class()` 新增 `app\validators\` 分支；`app\models\` 分支改为大小写不敏感 |
| 同名保护 | 文件没写 `namespace`、而项目里已有同名类或同名模型文件时，在 `include` 之前抛 `FastException` 并给出修复指引，避免「Cannot declare class」白屏 |
| 新增函数 | `has_namespace($file)`：用 `token_get_all` 判断文件在 `class` 之前是否声明了 `namespace` |

推荐写法：

```php
<?php
// app/validate/user.php
namespace app\validators;

class User extends \fast\tools\Validate{
	protected $rule = array(
		'nickname' => 'require|length:2,20',
		'email'    => 'email',
	);
	protected $scene = array('edit' => array('nickname'));
}
```

```php
$v = $this->validate('user');          // app\validators\User
$v = $this->validate('user', 'edit');   // edit 场景
```

验证：验证器专项 12 项断言全绿（命名空间类、全局类、旧后缀类、`return` 写法、`model('user')` 与 `validate('user')` 共存、直接 `new \app\validators\User()`、全名传参、冲突提示、缺失提示），端到端 73/73、CLI 52 项不变。

### 3.10 权限控制 Access

| 项 | 说明 |
|---|---|
| 新增类 | `fast\tools\Access`，全局别名 `Access`，助手函数 `access()` / `auth($rule)` |
| 登录态 | `login() / logout() / isLogin() / uid() / group() / user() / setUser()`，登录时重建 session id 防会话固定 |
| 权限判断 | `can() / check() / rights() / isSuper()`；规则支持 `post.add`、`post.*`、`*`、`a\|b`、`a&b`、数组 |
| 自动鉴权 | 控制器声明 `protected $authRules`，框架在 `__init()` 里执行，不用逐个方法写 check |
| 资源归属 | `checkOwner($ownerId, $msg, $field)`，非超级用户只能改自己的数据；有 `xxx.all` 权限可越权 |
| CSRF | `token($action) / checkToken($action, $once) / tokenField($action)`，按 action 隔离、存 session、默认一次性、支持 `X-CSRF-Token` 头 |
| IP 限制 | `checkIp()`，支持精确 IP、`192.168.*`、`10.0.0.0/8` 三种写法 |
| 请求方法 | `checkMethod($methods)`，`'post'` 或 `array('post','put')` |
| 数据来源 | 配置 `access.groups`，或 `access.db` 指向用户组表（字段 `name` / `rights` / `allow_ip`），库里查到优先 |
| 拒绝行为 | 接口返回 JSON + 403/401；页面请求跳 `loginUrl` / `denyUrl`；都没配则抛 `FastException` 走错误页 |
| 兼容性 | 1.x 的 `setToken()` / `getToken()`（cookie 单 token）原样保留，老代码不用改 |

控制器里最省事的用法：

```php
class Article extends Controller {

	protected $authRules = array(
		'*'      => '*',            // 默认都要登录
		'index'  => false,          // 首页放行
		'add'    => 'post.add',
		'delete' => 'post.delete',
	);
}
```

验证：访问控制专项 **CLI 64 项 + HTTP 24 项**全绿（游客 401、无权限 403、权限通配、token 一次性与伪造、资源归属、`$authRules` 自动鉴权、基类方法不可路由、退出后 401），端到端 73/73、CLI 52 项不变。

### 3.11 视图：布局与模板继承（纯原生 PHP）

1.x 的视图只有 `include`，没有布局概念，每个页面都要重复写 `<html><head>` 骨架，改一次头部要动几十个文件。2.0 补上布局与区块，仍然**不引入任何模板引擎**，只靠 `include` 与输出缓冲。

- 新增 `fastphp/tools/View.php`（`fast\tools\View`）：`render()` 捕获模板 → 按 `while` 逐层套布局，最多 10 层防死循环；`start()/stop()` 用 `ob_start` 捕获命名区块，同名区块自动追加；`part()` 引入片段；`locate()` 找不到视图时自动回落 `partials/` 目录。
- 布局取上一层内容统一用 `<?php echo $content; ?>`，多层嵌套天然正确；`section('content')` 作为别名，在没有显式 `content` 区块时输出上一层内容。
- 控制器接入：`public $layout = 'main';` 一次声明全局生效；`$this->layout('blank')` 可在方法里临时切换；`display()` 改走 `View::render()` 并输出；`fetch()` 增加第二参数 `$withLayout`，`false` 时不套布局，适合接口返回 HTML 片段。
- 变量作用域：用 `Closure::bind` 让模板里的 `$this` 仍是控制器本身（`$this->title` 照旧可用），同时对控制器属性做 `extract`，裸变量 `$title` 也能直接取。
- **兼容性**：`layout/start/stop/section/block/hasSection/part` 全部通过 `__call` 转发，业务控制器里已有的同名方法不会被覆盖、不会报「Access level must be public」。这一条是实测踩出来的：`selftest` 控制器自己有一个 `private function section()`，写死成父类方法直接 500。

```php
class Article extends Controller {

	public $layout = 'main';

	public function detail(){
		$this->assign('title', '文章详情');
	}
}
```

```php
<?php /* views/layouts/base.php */ ?>
<!DOCTYPE html>
<html>
<head><title><?php $this->section('title', 'FastPHP'); ?></title></head>
<body>
	<?php $this->part('nav'); ?>
	<div class="container"><?php echo $content; ?></div>
	<?php $this->section('scripts'); ?>
</body>
</html>
```

- **布局不用逐个控制器写**：`fastphp/config.php` 新增 `view.layout`，全局开启；各入口（app / admin / api）的 `app/config.php` 可分组覆盖；控制器 `$layout`、模板 `$this->layout()` 逐级优先；`$layout = false` 可显式关闭。实测主站与 admin 分组各用一套骨架，互不影响。

验证：`tests/view_test.php` 24 项全过（两层继承、标题跨层、`$content` 注入、片段访问控制器变量、连续渲染不串内容、视图不存在返回 false）；HTTP 实测 `?pathInfo=viewo/index` 返回 200 且骨架/区块/片段全部就位；`selftest` 73 项无回归。

---

### 3.12 命名空间重构（fast 根）与门面类

2.0 的命名空间从 `FastPHP\tools\*` 收敛为 `fast\*`，应用目录同步单数化：

| 侧 | 命名空间 | 文件 |
| --- | --- | --- |
| 框架 | `fast\Controller` | `fastphp/Controller.php` |
| 框架 | `fast\Model` | `fastphp/Model.php`（`extends fast\tools\Model`） |
| 框架 | `fast\Session` / `fast\Cookie` / `fast\Db` / `fast\Cache` | `fastphp/` 下的四个门面 |
| 框架 | `fast\tools\*` | `fastphp/tools/*.php` |
| 应用 | `app\controller\*` | `app/controller/*.php` |
| 应用 | `app\controller\Base` | `app/controller/Base.php`（`extends fast\Controller`） |
| 应用 | `app\model\*` | `app/model/*.php` |
| 应用 | `app\validate\*` | `app/validate/*.php` |

要点：

1. 顶层别名：`fast\Validate`、`fast\Request`、`fast\Response`、`fast\View`、`fast\Image`、`fast\Captcha`、`fast\Markdown`、`fast\Upload` 不需要单独建文件，自动加载在顶层缺失时回退 `fast\tools\Xxx` 并 `class_alias`。
2. `app\controller\Base` 让「控制器父类」可以放项目钩子（登录校验、统一返回格式），业务控制器统一 `extends Base`。
3. 旧 `FastPHP\tools\Xxx` 前缀、旧复数目录 `controllers` / `models` / `validators` 在自动加载里保留映射，老代码可直接跑；新代码按新写法。（该兼容层已在 2.1.0 移除）
4. 门面类四个：`fast\Session`（`config/session.php`）、`fast\Cookie`（`config/cookie.php`）、`fast\Cache`（`config/cache.php`）、`fast\Db`（`config/db.php`），静态调用、读 `sc()` 三层配置；`Session::flash()` 写入的数据在 `get()` 读到后自动清除。
5. `create_app()` 生成全局配置模板 11 个（新增 `session.php`、`cookie.php`）；`config_scaffold_test` 断言同步为 11。

验证：`facade_test` 31 项、`config_dir_test` 25 项、`config_scaffold_test` 11 个模板全绿；`selftest` 112 项 0 失败。

## 4. 不兼容变更（升级必读）

只有 3 条，且都可以用一行配置回到旧行为。

### ① `FP_POST_FILTER` 默认由「开」改为 **false**

1.x 在 `__init()` 里对 `$_POST / $_GET` 做 `str_replace` 删引号，这既挡不住注入（编码绕过太多），又会把正常内容里的引号悄悄删掉。

2.0 默认**不动原始数据**，改为输出时转义（`e()` / `getDefaultVal()` 已内置转义）。

> 如果你的老项目依赖「入库前已被删引号」，在入口文件加：
> `define('FP_POST_FILTER', true);`

### ② `model()` 查找顺序改为 `app/model` 优先

原来硬编码 `FastPHP\models`。现在先找 `app/model/x.php`，找不到再回落 `fastphp/model/x.php`。

> 如果你的项目在**两个目录放了同名模型**且依赖旧的那个生效，把 `app/model` 里的同名文件改名或删除。

### ③ `FP_PATH` 默认值改为入口同级 `app`

原来固定 `'./app'`（依赖 `chdir`），多入口会互相抢目录。现在按入口文件推导。

> 如果你的项目入口文件不在框架根目录、或 app 目录不在入口同级，继续在入口文件里显式：
> `define('FP_PATH', './app');`

### 另有一条「语义统一」需注意

- `limit($length, $offset = 0)`：2.0 统一为「**长度在前、偏移在后**」。1.x 的写法是反的。老代码里凡是出现 `->limit($offset, $length)` 的地方要交换参数（`page()` 内部已统一，不受影响）。

---

## 5. 从 1.2.2 升级到 2.0 的步骤

```bash
# 0. 先备份（项目里已保留 legacy_1.2.2）
# 1. 覆盖 fastphp/ 目录
# 2. 核对入口文件里的常量（一般不用改）
# 3. 跑一遍自检
php tests/sql_compile_test.php
php tests/unit_test.php
```

逐条检查：

1. **入口文件**：确认 `FP_PATH`。若不是默认结构，显式 `define('FP_PATH', './app');`。
2. **模型目录**：新模型建议放 `app/model/`；老模型留在 `fastphp/model/` 也能被找到。
3. **`limit()` 参数**：全局搜 `->limit(`，确认是不是「长度, 偏移」。
4. **引号依赖**：搜一下有没有代码依赖「`$_POST` 里的引号已被删掉」。有就 `define('FP_POST_FILTER', true);`，或改用 `e()` 输出转义（更推荐）。
5. **自定义缓存类**：如果你写过 `extends CacheBase` 的缓存类，检查 `cache($name, $queryMethod = null)` 的签名（2.0 把第二参默认值改为 `null`，内部抛异常；原来是字符串默认值，PHP 8 会报 Deprecated）。
6. **`fastphp/models` 里的老模型**：模型基类统一为 `Model`，老模型继承它就能用新能力；如果自己声明了 `$tableName` / `$tableKey`，仍然优先生效。

---

## 6. 验证记录（本机实测）

### 6.1 三解释器离线测试

环境：Windows + phpStudy，**PHP 7.3.4 / 8.0.2 / 8.2.9（NTS）** 三个解释器（`D:\phpstudy_pro\Extensions\php\`）。

| 项目 | 方式 | 7.3.4 | 8.0.2 | 8.2.9 |
|---|---|---|---|---|
| 语法 | `php -l` 全量扫描 `fastphp/`（29 文件） | 0 错误 | 0 错误 | 0 错误 |
| SQL 编译 | `tests/sql_compile_test.php`（12 项） | 12/12 | 12/12 | 12/12 |
| 单元测试 | `tests/unit_test.php`（40 项） | 40/40 | 40/40 | 40/40 |

### 6.2 真实 MySQL + Nginx 端到端测试

环境：MySQL 5.7.26（独立实例，端口 **3307**，库 `fastphp_test`，前缀 `pg_`，InnoDB/utf8mb4）+ Nginx 1.15.11 + php-cgi 8.2.9（FastCGI 9001）+ PHP 8.2.9。

测试站点：`app/controller/selftest.php`，**73 个断言用例**，覆盖 11 组：

| 组 | 用例数 | 覆盖内容 |
|---|---|---|
| 查询构造器 Query | 20 | 三种 where 形态、数组 DSL 全运算符、whereGroup、when、limit/order、field、find/value/column、四种聚合、alias + leftJoin、insert 自增、increment、updateOrInsert |
| 模型 Model | 15 | 修改器、自动时间戳、获取器（含跨字段虚拟属性）、字段映射、JSON 字段、casts、hidden、只读字段、事件、exists、软删除 delete/restore/forceDelete、validate、静态 create/find |
| 关联 Relation | 6 | belongsTo / hasMany / belongsToMany、attach/detach/sync、with 预载、withCount |
| 范围与搜索器 | 5 | scope()、静态魔法 scope、带参 scope、withSearch、空值不生效 |
| 分页 | 4 | paginate 结构、第二页偏移、group 场景总数、page 双参语义 |
| 事务 | 3 | 闭包回滚、闭包提交、嵌套 savepoint |
| 延迟写入 | 1 | lazySave 入队 → flush 落库 |
| 验证 Validate | 8 | 规则组合、中文长度、unique、unique 排除自身、场景、自定义消息、闭包规则、batch |
| 请求响应 | 5 | param/get、only/except、方法/ip、JSON 中文不转义、状态码与头 |
| 虚拟模型与数据集 | 4 | 虚拟模型、禁止查询库、Collection 方法、模型集合 column |
| 安全边界 | 4 | order 注入拦截、无条件 update/delete 拦截、非法字段名拦截 |

结果：**73 通过 / 0 失败**（`http://<站点>/index.php?pathInfo=selftest` 出 HTML 报告，`?pathInfo=selftest/api` 出 JSON）。

另有权限控制专项，独立于上面的 73 项：

- `php tests/access_test.php` —— **64 项**，纯 CLI（权限通配、token 生命周期、IP 列表、归属判断、库/配置两种权限源）
- `php tests/access_http_test.php` —— **24 项**，走真实站点（游客 401、无权限 403、token 一次性与伪造、`$authRules` 自动鉴权、基类方法不可路由、退出后 401）

同时通过 Nginx 真实请求验证：

- 首页、`selftest`、`demo` 全部 200
- 不存在的控制器在 `routeFallback = false` 下返回 **404**
- JSON 接口 body 为纯 JSON，无 trace 面板污染

复跑命令：

```powershell
& "D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe" "D:\fastphp\tests\sql_compile_test.php"
& "D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe" "D:\fastphp\tests\unit_test.php"
& "D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe" "D:\fastphp\tests\access_test.php"
& "D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe" "D:\fastphp\tests\access_http_test.php"
# 端到端（需要测试库 + 站点）
# 浏览器打开 /index.php?pathInfo=selftest
```

### 6.3 端到端阶段修掉的问题

跑真实库才暴露、离线测试发现不了的问题，全部已修：

| # | 问题 | 修复 |
|---|---|---|
| 10 | `sc()` 只读框架 `fastphp/config.php`，导致「多入口各配一套库」实际不成立 | `sc()` 加载框架配置后合并 `FP_PATH/config.php`（`array_replace_recursive`），入口级配置真正生效 |
| 11 | 全局类名模型（`belongsTo('User')`）无法自动加载 `app/model/` | `autoload_class` 增加全局类名分支：先 `FP_PATH/model/<name>.php`，再 `fastphp/model/` |
| 12 | `count()` 在 `group` 场景拼 `SELECT 1` 触发字段白名单报错「非法的字段名：1」 | 改为直接拼 `SELECT 1 ... GROUP BY ...` 再包一层子查询统计 |
| 13 | `Validate` 闭包规则返回错误字符串时被 `(bool)` 转成 true，校验永远通过 | 新增 `$closureError`，返回 `true` 通过 / 返回非空字符串记错误并 `addError()` 优先使用该消息 |
| 14 | `Model::__get` 不认获取器定义的**虚拟字段**（库里没这列就返回 null） | 追加 `getXxxAttr` 检测分支 |
| 15 | `Response` 缺 `getContent()`，与文档承诺不符 | 补 `getContent()` |
| 16 | `Request::json()` 不支持文档里写的点语法 | 支持 `json('data.items.0.id')` |
| 17 | 控制器/方法不存在时静默回落首页并以 200 输出 | 新增 `routeFallback` 配置，`false` 时返回 HTTP 404 |
| 18 | 软删除 `restore()` 在 `delete_time NOT NULL DEFAULT 0` 的表上失败 | 文档明确要求列可空；`softWhere` 同时兼容 `IS NULL` 与 `= 0` |
| 19 | `model()` 只认 `class article`（1.x 传统），文档示范的 `class Article` 反而不认；`belongsTo('User')` 找不到 `class user` | `model()` 与 `Model::newRelated()` 双向兼容：`article` ↔ `articleModel`、`user` ↔ `User` 互通；`autoload_class` 的全局类名分支增加「去掉 `Model` 后缀再试一次」 |

**第 19 条是怎么暴露的**：把发行包解压到干净目录做冒烟，`app/model/article.php` 按文档写成 `class article extends Model`，访问就报「模型 article 不存在」。原因是 `model()` 只拼了 `app\models\<name>`、`<name>`、`FastPHP\models\<name>` 三种类名，`article` 永远匹配不到 `articleModel`。这类问题离线单测（都是 `class xxx`）和真实站点（也是 `class xxx`）都撞不出来，只有「文档示例 + 干净解压」这条路径能撞出来。

### 6.4 发行包开箱冒烟

把 `FastPHP-2.0.0.zip` 解压到一个**从未跑过框架的空目录**，只补一个 `app/config.php` 指向测试库，全部按文档写法（`class article extends Model`、`belongsTo('User')`），跑 `?pathInfo=smoke`：

| 断言 | 期望 |
|---|---|
| `count()` / 数组条件 / like / 分组 count | 5 / 3 / 3 / 3 |
| `alias('a')` + `leftJoin('user u')` | 张三 |
| 获取器（status → 已发布）、虚拟字段（url） | 通过 |
| `with(['user'])` 预载 | 张三 |
| `model('article')` 与 `model('articleModel')` | 均返回 `articleModel` |
| `belongsTo('User')` | 返回 `User` |
| JSON 字段写入编码 / 读取解码 | 通过 |
| 验证器闭包（通过 + 报错消息） | 通过 |
| `Response::json()->getContent()` 中文不转义 | 通过 |
| 事务回滚 / 数据集 `sum()` | 通过 / 12995（100+200+300+50+12345） |

结论：**发行包本身可开箱运行**，不依赖仓库里的 `app/`、`tests/`、`docs/`。

### 6.5 已知限制

1. `pdo_sqlsrv`：DSN 分支已写，未实测。
2. `dataChecker` 保留旧类：新项目请用 `Validate`，它只做兼容与安全加固，不再扩展规则。
3. 无 `mbstring` 时：`strLen()` 用 `preg_match_all('/./us')` 计数，纯 ASCII 与 UTF-8 中文都准，极端非法字节序列可能偏差（有 `mbstring` 时自动优先）。
4. 缓存只实测 `file` 驱动；`redis` / `memcache` 逻辑已修但需对应服务才能验证。

---

## 7. 后续可做（本次未纳入）

按《FastPHP-2.x-升级计划.md》的路线图，P3/P4 留待后续：

- 路由增强：分组、`<id>` 变量、RESTful 资源路由、中间件钩子。
- 视图层：模板继承 / 布局 / 组件标签。
- 缓存：`redis` 连接池、标签缓存（`tag()`）。
- 队列：`lazySave` 之外的通用延迟任务。
- 命令行：`php fastphp make:model` 之类的脚手架。
- 单元测试：接入 PHPUnit + SQLite 内存库，把现在的手写断言迁成标准测试集。

---

## 8. 文件清单（2.0 新增 / 重写）

```text
fastphp/tools/Connection.php      PDO 连接、事务、SQL 日志
fastphp/tools/Query.php           查询构造器（约 1116 行，核心）
fastphp/tools/Database.php        门面
fastphp/tools/Model.php           模型基类
fastphp/tools/Relation.php        关联基类
fastphp/tools/HasOne.php
fastphp/tools/HasMany.php
fastphp/tools/BelongsTo.php
fastphp/tools/BelongsToMany.php
fastphp/tools/Collection.php      数据集
fastphp/tools/Request.php
fastphp/tools/Response.php
fastphp/tools/Validate.php
fastphp/tools/db.php              数据库门面（class Db extends Query）
fastphp/tools/page.php            分页（修 bug，接口不变）
fastphp/tools/dataChecker.php     轻量校验（保留 + 加固）
fastphp/tools/caches/*.php        三个缓存驱动修复
fastphp/functions.php        自动加载 + 助手函数（含 sc 入口配置覆盖、全局类名模型加载）
fastphp/FastPHP.php              核心常量 / controller / model / 路由（含 routeFallback）
fastphp/config.php               框架默认配置（新增 routeFallback）
tests/sql_compile_test.php         12 项 SQL 断言
tests/unit_test.php                40 项单元测试
tests/fixtures/install_test.sql    端到端测试库建表 + 基线数据
app/                               示例应用（随包发布，已剔除测试控制器）
  config.php                       测试库配置（3307）
  controller/selftest.php         73 用例自检
  controller/demo.php
  model/article|user|comment|tag|stat.php
docs/FastPHP-2.x-升级计划.md       第一阶段：诊断 + 设计 + 路线图
docs/FastPHP-2.x-API文档.md        接口逐条清单
docs/FastPHP-2.x-开发手册.md        上手 / 业务 / 部署 / 迁移 / 排错
docs/FastPHP-2.x-变更记录.md        本文件
```

---

## 13. 2.0.0 定稿补充

### 13.1 删除全部 1.x 别名

2.0 是重写，不保留兼容层。以下写法已彻底移除：

| 已删除 | 现在的写法 |
|---|---|
| 旧版控制器基类 | `class Index extends Controller` |
| 旧版模型基类 | `class Article extends Model` |
| `Query::fetch()` | `Query::find()` |
| `Query::fetchAll()` | `Query::select()` |
| `Query::add()` | `Query::insert()` |
| 24 个驼峰函数名 | 全小写下划线（`set_session`、`router`…） |
| `$db->pdo` / `$db->tableName` / `$db->conf` | 通过公开方法访问 |
| 路由对 `xxxController` 的后缀回退 | 类名 = 文件名，不带后缀 |
| `model('articleModel')` 的后缀容错 | `model('article')` |

### 13.2 修复：脚手架会覆盖站点 .htaccess

- **现象**：`create_app()` 用 `file_put_contents('./.htaccess')` 写相对路径，落点取决于 PHP 进程的工作目录，可能写错位置；而且无条件覆盖用户已有的 `.htaccess`。
- **修复**：新增 `FP_ROOT` 常量（入口文件所在目录），改为写入 `FP_ROOT.'/.htaccess'`，并且仅在文件不存在时创建。
- **验证**：自定义 `.htaccess` 内容在首次访问后保持不变，同时 `app/` 骨架正常生成。

### 13.3 文档站

新增 `docs-site/`（Docusaurus 3.7），24 篇文档：

- `npm install && npm start` 本地预览（http://localhost:3000）
- `npm run build` 输出纯静态站点，可直接放到 Nginx / Apache / 对象存储
- 侧边栏分七类：开始、架构、基础、进阶、安全与部署、API 参考、附录

---

## 14. 2.5.0 安全、缺陷修复与新能力（2026-12-15）

针对 2.4.0 全面审查（静态走查 + 测试站点 testframework.com 实测 + 约 700 项断言）发现的问题逐项修复：

### 14.1 安全修复

| # | 位置 | 问题 | 修复 |
|---|---|---|---|
| 1 | `helpers.php lang()` | cookie `fastphp_lang` 直接拼进 include 路径，**任意文件包含**（配合图片马可代码执行） | cookie 值改字母白名单 `[A-Za-z]{2,8}`，非法值回落 `zh` |
| 2 | `helpers.php start_session()` 等 | session cookie 的 HttpOnly / SameSite / Secure 只在 `fast\Session` 门面生效，助手函数、Captcha、Access 路径裸 `session_start()`（实测无 HttpOnly） | 抽公共 `fp_session_cookie_params()`，所有 session 启动路径统一应用 `config/session.php` |
| 3 | `Request::ip()` | 优先读 `X-Forwarded-For`，任何人可伪造，`Access` 的 IP 白黑名单形同虚设 | 默认只信 `REMOTE_ADDR`；新增 `FP_TRUST_PROXY`，可信代理部署时显式开启 |
| 4 | `Validate::checkFileMime()` | 客户端 `Content-Type` 命中白名单即放行，**伪造类型可绕过** | 先以 finfo / mime_content_type 真实类型为准，检测手段缺失才回退客户端类型 |
| 5 | `Markdown::safeUrl()` | 未拦 `blob:` / `filesystem:` / `file:` | 三种协议一律输出 `#` |
| 6 | 演示控制器 | `selftest`（无鉴权 truncate 库表）、`acl`（任何人可登录成 admin）、`media` 的 upload/thumb（无鉴权） | 全部只在 `FP_DEBUG`（开发环境）开放，生产环境 404；文档上线清单加入「删除演示控制器」 |

### 14.2 缺陷修复

| # | 位置 | 问题 | 修复 |
|---|---|---|---|
| 1 | `Model::destroy()` | 软删除模型走 `Query::delete()`，是**物理删除**，与实例 `delete()` 语义矛盾 | 软删除模型改为 `UPDATE delete_time`，真删请用 `withTrashed()` + `forceDelete()` |
| 2 | `Session::flash()` | flash 存无前缀键、get/has 查带前缀键，prefix 非空时读不出 | flash 统一用 `key()` 加前缀 |
| 3 | `Controller::__call()` | `$this->layout()` 无参调用 → `ArgumentCountError` 500 | 无参调用返回当前布局 |
| 4 | `bootstrap.php` | `E_WARNING` 记成 error；`@` 抑制的错误照样落盘；开发模式错误页状态码 200 | 分级改 warning；`error_reporting()==0` 跳过；错误页输出 500 |
| 5 | `RedisCacher::set()` | 过期时间硬截断 30 天，`Cache::forever()` 名不副实 | 去掉 redis 截断（memcache 受协议限制保留）；`MemcacheCacher::set()` 补返回值；redis 缺键统一返回 `false` |
| 6 | `templates/config.php` | 出厂模板缺 view/captcha/upload/image/markdown/session/cookie 段，重建后配置层默认值丢失 | 与 `fastphp/config.php` 全量对齐 |
| 7 | PHP 8.4 兼容 | 隐式 nullable 参数弃用（`\Closure $x = null` 等） | 全部改 `?\Closure` / `?array`；CI 矩阵扩展 7.3–8.4 |
| 8 | 站点伪静态 | 测试站点 `public/.htaccess` 被清空，`/demo/index`、`/admin/`、`/api/` 全部 404 | 恢复 `.htaccess`（含 admin/api 分流），新增 `public/nginx.htaccess` |
| 9 | `media.php` 示例 | `urlPath='/public/upload/demo'`，Web 根就是 public/，返回链接必 404 | 改为 `/upload/demo` |

### 14.3 遗漏补齐

| 项 | 说明 |
|---|---|
| 数据库迁移 | `common/command/Migrate.php`：`migrate` / `rollback` / `status` / `refresh`，`fp_migration` 表记账；自带演示数据迁移（cate/user/article/comment/tag/article_tag，自动带表前缀） |
| 关联存在查询 | `Model::whereHas()` / `Model::has()` + `Query::whereExists()` / `whereNotExists()`，四种关联都支持，EXISTS 子查询避免 JOIN 重复行 |
| 断线重连 | `Connection::query()` 捕获 MySQL 2006/2013，重建连接重试一次（事务中不重连）——兑现文档一直宣称的能力 |
| 密码助手 | `hash_password()` / `check_password()` |
| 访问限流 | `fast\tools\Throttle` + `throttle_hit()` / `throttle_attempts()` / `throttle_clear()` |
| 强制 HTTPS | config `forceHttps` / 常量 `FP_FORCE_HTTPS`，HTTP 301 跳转 |
| 路由方法限制 | `router.php` 第三项 `'method' => 'post'` / `array('get','post')`，不匹配 405 |
| Composer | `autoload.psr-4`：`fast\` → `fastphp/`；CI 矩阵 7.3–8.4 |
| 测试 | 新增 `security_fix_test.php` 14 项；`sql_compile_test` +2 项 EXISTS；`markdown_test` +3 项协议拦截；`selftest` +4 项（whereHas ×3、destroy 软删除语义）→ 116 项 |

### 14.4 验证

- 19 个测试脚本全部通过（约 720 项断言，含 DB 与 HTTP 端到端）
- `php cli.php migrate` 在 testframework_com 库建表成功，站点自检 `?pathInfo=selftest` 116 项全绿
- 线上复测：伪静态 `/demo/index`、`/admin/`、`/api/` 全部 200；session cookie 带 `HttpOnly; SameSite=Lax`；`lang()` 穿越 cookie 无法再读到配置文件

---

## 15. 2.6.0 运行时配置（2026-12-16）

### 15.1 新增

| 项 | 说明 |
|---|---|
| `config_set($key, $value = null, $remove = false)` | 运行时覆盖配置。点语法写入（`view.jump`）、数组批量写入，返回写入前的有效值；`$remove = true` 撤销覆盖、回落文件值 |
| `config_reset($key = null)` | 清空运行时覆盖；不传参清全部，传键（支持数组）只撤销指定项 |
| `fp_config_runtime()` | 内部函数，返回覆盖层数组的引用，供上面两个函数写入，业务代码不用调 |

### 15.2 改动

- `sc()`：把原来的 `static $config` 拆成 `static $base`（文件四层，仍是只加载一次）+ 运行时覆盖层，读取时 `array_replace_recursive` 合并。
- 未调用 `config_set()` 时 `empty($runtime)` 直接返回 `$base`，无合并开销，性能与 2.5.0 一致。
- `c()` / `config()` 无需改动，自动继承新语义；`config()` 从「只读」变成「可被运行时覆盖影响」，不调 `config_set` 时结果不变。

### 15.3 边界

- 已实例化对象不回溯：`Upload`、`Captcha`、`Image` 在构造时已把配置合并进 `$this->config`，之后 `config_set` 不影响它。
- CLI 跨命令残留：`cli.php` 同一进程连跑多条命令时，命令末尾要 `config_reset()`；测试用例之间同样要重置。

### 15.4 验证

- 新增 `tests/config_runtime_test.php` 33 项断言：单键/批量写入、旧值返回、点语法读取、深度合并、撤销回落、`config_reset` 清零、已实例化对象不回溯、空 key 容错。
- PHP 7.3 / 8.2 双版本运行均 33/33 通过；`php -l` 全量无语法错误。

---

## 16. 2.7.0 验证器图形验证码（2026-12-17）

### 16.1 新增

| 项 | 说明 |
|---|---|
| `captcha` 规则 | 校验 `Captcha` 写进 session 的答案，通过即销毁；大小写不敏感，按 `ttl` 判过期 |
| `captcha:键名` 参数 | 指定 session 键（如 `captcha:login_captcha`），一页多码互不干扰；不传参读 `config/captcha.php` 的 `session` |
| 默认文案 | `:field 验证码错误或已失效`，可用 `captcha.captcha` 覆盖 |
| `tests/captcha_validate_test.php` | 14 项断言 |

### 16.2 改动

- `Validate::hasRequiredRule()`：`captcha` 加入「空值也要执行」的规则集合，单独写 `captcha` 也能拦住空提交（与 `token` 一致）。
- `Validate::checkCaptcha()`：优先调用 `Captcha` 类（复用其 TTL、大小写、一次性销毁与 CLI 静态缓存）；类不可用或无 GD、字体缺失时退回直接读 `$_SESSION`，结果一致。
- 之前只能手动 `captcha()->check($code)`，没有对应的验证规则；2.7.0 起两者都能用。

### 16.3 验证

- 14 项断言覆盖：正确通过、通过后销毁、错误被拦且不销毁、空值与缺字段、大小写、`captcha:键名`、过期清除、多码共存、自定义文案。
- PHP 7.3 / 8.2 均 14/14；全量测试 7.3 21/21、8.2 22/22；`php -l` 无语法错误。

---

## 17. 2.7.1 全量安全与缺陷修复（2026-12-27）

基于完整审计的整改版本，业务代码无需改动即可升级。

### 17.1 安全修复

| 缺陷 | 修复方式 |
|---|---|
| 缓存路径穿越 | 文件缓存键先哈希、写入限定在缓存目录 `realpath` 边界内、读取校验 HMAC 签名 |
| PHP 对象注入 | 缓存/会话反序列化入口收紧，不可信数据不再直接反序列化 |
| 反射型 / 存储型 XSS | `Page` 分页链接输出转义、`halt()` 默认转义、路由路径参数字符白名单 |
| CSRF fail-closed | 令牌校验失败一律拒绝，不再存在未通过仍放行的路径 |
| 会话固定 | `Access::login()` 登录前重开会话并 `session_regenerate_id()` |
| 开放重定向 | `safeRedirectUrl()` 仅放行相对路径与白名单同源；`javascript:` / `data:` / 控制字符 / 外部域名拦截 |
| 上传绕过 | `checkFileSize()` 与 `Upload` 用真实 `filesize()`；文件名剥离点号；`checkImage()` 真实校验 |
| Markdown SVG XSS | 协议过滤补 `svg` 的 `data:` URI |
| zip 解压炸弹 | 解压图片按像素上限校验 |
| 入口环境变量化 | `FP_ENV` 由环境变量注入，默认 `production`，trace/异常栈/兜底路由默认关闭 |

### 17.2 功能修复

| 缺陷 | 修复方式 |
|---|---|
| `FastException` 忽略 HTTP 状态码 | 异常携带状态码，`showBug()` 按码输出并做 JSON 内容协商 |
| 「方法不存在」返回 500 | 与「控制器不存在」一致，改返回 404 |
| `BelongsToMany::loadCount` TypeError | 中间表查询返回数组行，直接取键与计数，不再误用 `valueOf(Model)` |
| `destroyRaw()` 软删除失效 | 补 `whereIn` 条件与 `withTrashed()`，软删除分支真正生效 |
| 关联 `withCount` 逐行计数 | 改为 `COUNT(*) + GROUP BY` 聚合下推 |
| 点语法嵌套预载 | `with('comments.article')` 支持点语法嵌套批量预载 |
| 软删除判定 | `withTrashed` / `rowCount` 判定修正 |
| 模型静态写入 | `update()` / `destroy()` 走模型路径；`updateRaw()` / `destroyRaw()` 作逃生舱 |
| PDO 基线 | 真实预处理，标识符走白名单，不再字符串拼接 |
| 配置加载 | 跳过 `*.local.php`，本地敏感配置不随包覆盖 |
| 嵌套事务 | DDL 执行前校验，避免隐式提交导致事务错乱 |
| 缓存契约 | `has()` / `get()` 分离、`remember()` 基于 `has()`，三驱动行为一致 |

另有 `Session` / `Cookie` / `Throttle` / `Log` / `Response` / `Captcha` / `Image` / `Page` / `Request` / `Query` 等十余项细节修正。

### 17.3 行为变更（升级注意）

- 抛 `FastException` 时 HTTP 状态码随异常携带，页面与接口按内容协商区分；自定义错误页需注意状态码变化。
- 入口未定义 `FP_ENV` 时按 `production` 处理：开发期须在入口或服务器环境显式注入 `development`，否则 trace 与异常详情不输出。

### 17.4 验证

- 新增 `tests/relation_db_test.php`：真实 MySQL 关联测试 26 项断言。
- `tests/security_fix_test.php` 补 10 项开放重定向用例，共 24 项。
- 站点端到端：selftest 120/120、鉴权链路 24/24；PHP 7.3 / 8.2 语法检查各 156 文件 0 错误。

---

## 18. 2.7.2 二轮审计整改（2026-12-27）

对 2.7.1 的二次审计（《框架检查报告-2026-12-27.md》）整改。新增 `fast\tools\Url` 统一收敛跳转 / Host 校验，其余为缺陷修复，无破坏性 API 变更。

### 18.1 安全修复

| 编号 | 缺陷 | 修复方式 |
|---|---|---|
| H-1 | `\fast\FastException` 不存在（`traits/Guard.php`、`traits/Cache.php` 4 处），fatal `Error: Class "fast\FastException" not found` | 改为全局 `\FastException`；`tests/traits_namespace_test.php` 同时检查裸写与 `fast\FastException`，并全框架扫描 |
| H-2 | PHP 8 下 `@` 抑制时 `error_reporting()` 返回 4437 而非 0，`fp_log_error()` 的 `=== 0` 判断失效 | 改为 `if(!(error_reporting() & $type)) return false;` |
| H-3 | `FP_SROOT` 取自 `$_SERVER['PHP_SELF']`，含 `PATH_INFO`，`/index.php/"><script>` 会被反射进 `u()` / 分页链接 | 改取 `SCRIPT_NAME` + `parse_url` + 字符白名单清洗 |
| H-4 | `Query` 的「含 `(`」分支只过 `assertSafe()`（只拦 `; -- /* #`），可注入 `UNION`、子查询、`sleep()` | 新增 `safeFuncExpr()` / `safeOrderExpr()` 正例白名单；子查询表名只允许 `(SELECT ...)` 派生表；复杂原生表达式走 `orderRaw()` / `joinRaw()` / `whereRaw()` |
| H-5 | `safeRedirectUrl('/\evil.com')` 原样返回；同源判断用未校验的 `HTTP_HOST`；`forceHttps` 的 301 可被 Host 头利用；`X-Forwarded-Proto` 未检查 `FP_TRUST_PROXY`；`Request::url()` 含 CRLF | 新增 `fast\tools\Url`：`host()` / `trustedHosts()` / `safeRedirect()` / `current()`；拦 `/\`、`//`、反斜杠变体与控制字符；同源优先用 `FP_SITE_HOST` / `FP_DOMAIN` / `siteHost`；`forceHttps` 的 `X-Forwarded-Proto` 仅 `FP_TRUST_PROXY` 时采信；`Request::url()` 校验 Host 并去控制字符 |
| H-6 | `Response::redirect()` 未做 URL 校验，与 2.7.1 变更日志声明不符 | 接入 `Url::safeRedirect()`：`javascript:` / `data:` / 外站 / `//evil.com` 一律降级为 `/` |
| M-3 | `Access::deny()` 的 `loginUrl` / `denyUrl` 跳转未过滤 | 过同一白名单，非法回落 `/` |
| M-5 | `remove_cookie()` 用旧签名 `setcookie()`，丢 SameSite / HttpOnly / Secure | 改用数组签名，属性与 `set_cookie()` 写入时一致 |
| M-9 | `RedisCacher::get()` 裸 `unserialize()` | 加 `allowed_classes => false` |
| M-10 | 路由路径参数白名单允许 `.`，`..` 可通过 | 额外拦截 `.`、`..` 与含 `..` 的段（400） |

### 18.2 功能修复

| 编号 | 缺陷 | 修复方式 |
|---|---|---|
| M-1 | `fp_error_page($title)` 的 `$title` 从未输出，`500.php` 标题硬编码 | `500.php` 输出 `$title`（`$fpTitle`）；`fp_error_page()` 统一转义标题，`showBug()` 不再二次转义 |
| M-2 | `traits\Cache` 的 `getCacher()` 永远返回 `null`；`cache()` 用 `if($cachedRes)` 判命中（0 / '' / false / [] 被当未命中） | 对齐 `fast\Model`：返回缓存对象、`has()` 判命中、`null` 不缓存 |
| M-4 | `Upload::absolute()` 不认类 Unix 绝对路径，`/var/www/upload` 被拼到站点根下 | `$path[0] === '/'` 原样返回 |
| M-6 | 非 `FastException` 的错误在 JSON 请求下仍输出 HTML 500 页 | `fp_exception()` 与 shutdown handler 加 `fp_wants_json()` 协商，新增 `fp_json_error()` |
| M-8 | 8 处 `@version 2.3.0`、composer `branch-alias` 2.6.x | 全部同步到 2.7.2 / `2.7.x-dev` |
| M-12 | `get_session()` 不启动会话（与 `set_session()` 不对称） | 未启动时按同一套 cookie 参数启动，读完 `session_write_close()` |
| M-13 | 固定 `log.file` 时 `clean()` 会清空整个文件，与 `keepDays` 语义冲突 | 固定文件名不参与按天清理（请用 logrotate） |
| L-2 | `create.php` 里 `mkdir(..., 0777)` | 改 `0755` |

### 18.3 文档

- `开发手册` 19.3 改为「站点根 `public/` 的 `.htaccess`（包内已带）」，说明项目根不需要 `.htaccess`。
- `开发手册` 17.11 说明 `session.prefix` 只作用于 `fast\Session` 门面（`Access` / `Captcha` / `token()` / `get_session()` 不自动加前缀）。
- `开发手册` 17.15 补内容安全头示例、`FP_TRUST_PROXY` 与 `forceHttps`、跳转白名单、`Query` 白名单；11.12 补 500 模板 `$title` 用法。
- `config/session.php`、`fastphp/config.php` 补 `prefix` 作用范围注释；`docs/CHANGELOG.md` 2.7.1 的开放重定向条目补注「`Response::redirect()` 在 2.7.2 才接入」。

### 18.4 验证

- 新增 `tests/security_272_test.php`（46 项）：`@` 抑制、`FP_SROOT`（含 HTTP 层 `<script>` 反射检查）、`Query` 正反例、`Url` 与 `Response::redirect()`、500 模板 `$title`、`remove_cookie` 属性、JSON 协商、Redis `allowed_classes`、路由 `..`、固定文件名日志、`Upload` 绝对路径、`traits\Cache` 契约。
- `tests/traits_namespace_test.php` 扩到 4 项（含全框架 `\fast\FastException` 扫描）。
- 全量 26 个测试文件通过；PHP 7.3 / 8.2 双版本 `php -l` 0 错误；testframework.com 测试站鉴权链路 24/24。

## 19. 2.7.3 Access 权限表建表脚本（2026-12-30）

### 19.1 新增 `access.sql`

框架包根目录新增 `access.sql`，按 `fast\tools\Access` 的读取约定给出 `usergroup` / `user` 两张表的建表语句与初始数据，开发者可直接导入或粘贴到 phpMyAdmin / Navicat 执行：

- `fp_usergroup`：`id` / `name` / `rights` / `allow_ip` / `sort` / `remark` / `create_time` / `update_time`，`name` 唯一；预置 `guest`、`user`、`editor`、`admin` 四个组（与 `config/access.php` 出厂 `groups` 一致）。
- `fp_user`：`id` / `username` / `password` / `nickname` / `email` / `avatar` / `group` / `status` / `last_login_ip` / `last_login_time` / `create_time` / `update_time`，`username` 唯一，`group` 与 `status` 建索引；预置管理员 `admin`（`admin123` 的 bcrypt 哈希）。
- 表名按 `config/db.php` 的 `pre = 'fp_'` 书写，前缀不同时整体替换或去掉 `fp_`。
- 幂等：`CREATE TABLE IF NOT EXISTS` + `INSERT IGNORE`，重复执行不报错、不覆盖已有数据。
- `fp_user.group` 是 MySQL 保留字，SQL 里用反引号包裹；框架 `Query` 的 `quoteField()` 会自动加反引号，业务代码不用手写。

### 19.2 与演示迁移的关系

`common/migrations/20261214000001_demo_tables.php` 也会建一张 `fp_user`（博客示例用，只有 `id` / `nickname` / `avatar` / `status` / `create_time`）。先跑过 `php cli.php migrate` 的环境里 `fp_user` 已存在，`access.sql` 的 `CREATE TABLE IF NOT EXISTS` 会被跳过、缺登录字段；文档与脚本注释都写了处理办法：先 `DROP TABLE` 再导入，或按脚本字段 `ALTER TABLE` 补齐。

### 19.3 验证

- 在本机 MySQL 5.7.26 临时库执行 `access.sql`：建表与初始数据成功，重复执行无报错（幂等）。
- 用 `fast\tools\Access` 实测读库：`editor` 组得到 `post.*,comment.*`、`can('post.add')` 为真、`admin` 组 `isSuper()` 为真。
- `admin123` 用 `password_verify()` 校验通过。
- PHP 7.3 / 8.2 语法检查 0 错误；全部测试文件通过。

