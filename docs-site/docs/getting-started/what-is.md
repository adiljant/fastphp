---
title: FastPHP 是什么
sidebar_position: 12
---

**是**：1.2.2 的向后兼容升级。老项目的目录、视图、URL、`db()` 调用方式不变，控制器与模型把基类改成 `Controller` / `Model`、类名去掉后缀即可，只是多了「数据库分层 + 模型特性 + 请求响应验证」。

**不是**：不是 ThinkPHP 的复刻。没有容器、没有中间件管道、没有 Composer 依赖、没有注解路由。你要的是「一个入口文件 + 一个 app 目录」就能上线，这一点没变。

能力对照：



| 能力    | 1.2.2                   | 2.0                                                               |
| ----- | ----------------------- | ----------------------------------------------------------------- |
| 查询条件  | 只有字符串 / 单层数组            | 数组运算符 DSL、闭包分组、`when`、联表别名                                        |
| 数据库错误 | 静默 / 拼字符串               | PDO 真预处理 + 异常 + 字段白名单                                             |
| 模型    | 只有 `$this->m` 查询对象      | 获取器 / 修改器 / 搜索器 / 字段映射 / 时间戳 / 软删除 / 事件 / 关联                      |
| 关联    | 无                       | `hasOne / hasMany / belongsTo / belongsToMany` + 预载 + `withCount` |
| 验证    | `dataChecker`（表单场景）     | 新增 `Validate`，规则 30+，支持场景 / 批量 / 闭包 / 唯一性                         |
| 请求响应  | 直接用 `$_GET` / `$_POST`  | `Request` / `Response` 对象                                         |
| 缓存    | file / redis / memcache | 同上，修了原子写等缺陷                                                       |
| 基类命名  | `Controller` / `Model`，类名驼峰首字母大写                                  |

**核心宗旨没有变**：不引入任何第三方库，不用 Composer 也能跑，删掉 `vendor` 不影响任何功能。

## 命名规范（2.0 起统一，参照 ThinkPHP）

2.0 把全框架的命名统一到 ThinkPHP 的规范上，方便从 TP 迁过来的同学一眼看懂。



| 类型       | 规则        | 正例                                                     | 反例                            |
| -------- | --------- | ------------------------------------------------------ | ----------------------------- |
| 类        | 驼峰，首字母大写  | `Controller`、`Model`、`Article`、`UserType`、`FileCacher` | `controller`、`article_model`  |
| 函数       | 全小写 + 下划线 | `get_client_ip`、`find_file`、`set_session`      | `getClientIp`、`GetClientIp`   |
| 方法       | 驼峰，首字母小写  | `getUserName`、`paginate`、`withCount`                   | `GetUserName`、`get_user_name` |
| 属性       | 驼峰，首字母小写  | `tableName`、`instance`、`cacher`                        | `TableName`、`table_name`      |
| 常量       | 全大写 + 下划线 | `FP_PATH`、`FP_DS`、`FP_ENV`                           | `pgPath`                      |
| 魔术方法     | 双下划线开头    | `__construct`、`__call`、`__get`、`__autoload`            | `_construct`                  |
| 数据表 / 字段 | 小写 + 下划线  | `fp_article`、`create_time`                             | `pgArticle`、`createTime`      |

**文件名与类名的对应关系**

框架自动加载不是「文件名必须等于类名」，而是三级回退查找（`find_file()`）：



```text
app\controller\Index   →  app/controller/index.php    （首字母小写）
app\model\Article      →  app/model/article.php       （全小写）
app\validate\User      →  app/validate/user.php       （全小写）
fast\tools\Table       →  fastphp/tools/table.php
```

也就是说：**文件名用小写，类名用大写驼峰**，这是 2.0 的统一写法，Linux 服务器上也不会因为大小写失配而 404。



**函数命名**

函数统一用小写 + 下划线，与 ThinkPHP 的助手函数风格一致：

| 函数 | 说明 |
| --- | --- |
| `set_session()` / `get_session()` / `remove_session()` | 读写删 session |
| `set_cookie()` / `get_cookie()` / `remove_cookie()` | 读写删 cookie |
| `set_token()` / `get_token()` | 生成 token、取出并销毁 token |
| `trim_all()` | 递归去空白 |
| `router()` | 路由解析 |
| `post()` | 修正 POST |
| `cache_name()` | 缓存命名 |
| `find_file()` | 类名转文件路径（三级回退） |
| `cost()` | 耗时 / 内存 |
| `data_to_option()` / `is_selected()` | 模板辅助 |

`db()`、`model()`、`u()`、`e()`、`p()`、`c()`、`sc()`、`tool()`、`request()`、`response()`、`validate()`、`collect()` 这类短名与 TP 一致，直接使用。

**控制器、模型、验证器：只写类名，不加后缀**

2.0 起与 ThinkPHP 6 / 8 一致，类名就是文件名去掉 `.php` 的那部分，不再带 `Controller`、`Model` 后缀：



| 类型  | 文件                            | 类名                                                   | 取用方式                                    |
| --- | ----------------------------- | ---------------------------------------------------- | --------------------------------------- |
| 控制器 | `app/controller/article.php` | `class Article extends Controller`                   | URL `?pathInfo=article/index`           |
| 模型  | `app/model/article.php`      | `class Article extends Model`                        | `model('article')` / `model('Article')` |
| 验证器 | `app/validate/article.php`  | `class Article extends Validate`（同名模型时加 `namespace`） | `$this->validate($data, 'Article')` |

路由按「文件名 → 类名驼峰」解析，取模型只写 `model('article')`，类名上不带后缀。

**验证器：`class User extends Validate`，与模型同名时加 `namespace`**

验证器的类名同样等于文件名（`app/validate/user.php` → `class User`），有三种组织方式，按项目情况选一种。

**写法一（推荐；项目里有同名模型时必须用）**：文件顶部写 `namespace app\validate;`



```php
<?php
// app/validate/user.php
namespace app\validate;
class User extends \fast\tools\Validate{
    protected $rule = array(
        'nickname' => 'require|length:2,20',
        'email'    => 'email',
    );
    protected $message = array('nickname' => '昵称 2 ~ 20 字');
    protected $scene   = array('edit' => array('nickname'));
}
```

`namespace` 让 `app\validate\User` 和模型 `User` 变成两个不同的类，互不干扰 —— ThinkPHP 的 `app\validate\User` 就是这么做的。

**写法二（项目里没有同名模型时）**：直接用全局类名，继承框架提供的全局别名 `Validate`



```php
<?php
// app/validate/goods.php
class Goods extends Validate{
    protected $rule = array('name' => 'require|length:2,30');
}
```

**写法三（不想写类）**：文件里 `return` 一个实例或规则数组



```php
<?php
// app/validate/article.php
$v = new \fast\tools\Validate(array(
    'title' => 'require|max:100',
));
$v->scene('edit', array('title'));
return $v;
```

调用三种写法完全一样：



```php
$v = $this->validate($data, 'User');       // 全部规则，失败抛 ValidateException
$v = $this->validate($data, 'User.edit');  // 使用 edit 场景
$v = validate('User');                     // 全局函数直接取验证器实例
if(!$v->check($data)){ echo $v->getError(); }
```

**同名保护**：如果验证器文件写了全局类名（没 `namespace`）而项目里已有同名模型，框架会在 `include` 之前抛 `FastException`，提示加 `namespace app\validate;`，不会出现白屏的「Cannot declare class」。

**新写代码的建议**



1. 控制器：文件 `app/controller/article.php`，类 `class Article extends Controller`。

2. 模型：文件 `app/model/article.php`，类 `class Article extends Model`。

3. 工具类：文件 `fastphp/tools/foo.php`，类 `class Foo`，`tool('Foo')` 或 `new \fast\tools\Foo()` 都能拿到。

4. 不要用 `class article_model`（下划线类名）—— 能跑，但不符合规范，且容易和表名混淆。



***
