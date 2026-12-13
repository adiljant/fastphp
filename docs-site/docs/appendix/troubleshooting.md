---
title: 排错手册
sidebar_position: 71
---

## 白屏 / 500



1. 入口里写 `define('FP_ENV', 'development')`，等价于同时打开 `FP_DEBUG` 与 `FP_SHOWERROR`

2. 看 `php -l` 是否有语法错误

3. 看 PHP 错误日志（`error_log` 指向的位置）

4. 看 `app/` 目录是否真的生成了

## `could not find driver`

`pdo_mysql` 没开。phpStudy 下检查 `php.ini` 是否为空文件、`extension_dir` 是否指向 `ext`：



```ini
extension_dir = "ext"
extension=pdo_mysql
extension=mbstring
```

验证：



```php
php -r "print_r(PDO::getAvailableDrivers());"
# 应输出 Array ( [0] => mysql )
```

## `SQLSTATE[HY000] [1045] Access denied`

账号密码错，或该账号没有这个库的权限。注意配置来自 `config/db.php`（全局）或 `app/config/db.php`（本应用），不是 `fastphp/config.php`：



```php
sc('db');   // 打印最终生效的数据库配置
```

## `控制器不存在` / 一直是首页



* 文件名与类名大小写是否一致（Linux 敏感）

* 类名与文件名一致：`controller/index.php` → `class Index extends Controller`，不带 `Controller` 后缀

* 是否继承了 `Controller` 基类

* URL 是否是 `?pathInfo=控制器/方法`，注意不是 `/控制器/方法`（除非配了伪静态）

## 模型里 `$this->m` 是 null

模型没设 `$tableName` 且没设 `$table`。要么在类里声明，要么用 `$this->db()` 取查询对象。

## 获取器不生效



* 方法名必须是 `get` + 驼峰 + `Attr`，例如字段 `create_time` → `getCreateTimeAttr`

* 读的时候走 `$model->字段` 或 `$model['字段']` 或 `toArray()`；直接读 `getData()['字段']` 不过获取器

## 虚拟属性读出来是 null

2.0 已支持 `getXxxAttr` 定义的、库里没有的字段。如果仍是 null，检查方法名拼写（大小写）和方法可见性（必须是 `public`）。

## 软删除 `restore()` 报 `Column 'delete_time' cannot be null`

表结构是 `NOT NULL DEFAULT 0`。改成：



```sql
ALTER TABLE fp_article MODIFY delete_time INT UNSIGNED NULL DEFAULT NULL;
```

## 分页总数不对



* `group by` 场景 2.0 已修

* 如果自己传了 `field()` 覆盖了 `count(*)`，请用 `paginate()` 而不是手动 count

* `distinct` 场景会自动包 `SELECT DISTINCT 1` 子查询

## `Cannot access offset of type string on string`

`page(2, 15)->select()` 返回的是行数组，不是 `array(数据, 分页)`。按新语义取值：



```php
$rows = db('article')->page(2, 15)->select();
foreach($rows as $row){ /* $row['id'] */ }
```

## `page_N` 分页链接 404

伪静态没配。Nginx 加 rewrite，Apache 确认 `AllowOverride All`。

## 联表报「数据库配置 a 不存在」

`db('article', 'a')` 的第二个参数是**连接名**。别名要用 `alias('a')`。

## 关联取不到数据



* `belongsTo`：本表外键 + 对方主键，别写反

* `hasMany`：对方表的外键 + 本表主键

* 关联方法必须返回 `Relation` 对象（`$this->belongsTo(...)` 的返回值），不要在里面 `->select()`

* 模型类名要能被自动加载：`app/model/user.php` 里写 `class User`，类名与文件名一致

## 缓存不更新



* `cache()` 的键名里拼了控制器 / 方法名（`$isSuper`），换个方法名就是另一个键

* 更新数据后要显式 `removeCache('键名')`

* 调试期 `define('FP_CLOSE_CACHE', true)`

## `headers already sent`

在 `header()` 之前有输出（包括 BOM、空行、`echo`）。检查 PHP 文件开头是否有 BOM，`?>` 后是否有空行。

## 中文乱码



* 数据库、表、连接三处字符集统一 `utf8mb4`

* 页面 `header('Content-Type: text/html; charset=utf-8')`（框架已设置）

* 文件本身存为 UTF-8 无 BOM

## `Class 'Index' not found`

`require_once` 到了文件，但类名不对。文件名 `article.php` 里必须是 `class Index extends Controller`。

## 上传失败



* `php.ini` 的 `upload_max_filesize`、`post_max_size` 太小

* Nginx `client_max_body_size` 太小（默认 1M）

* 上传目录没有写权限

## 页面底部 trace 面板挡内容

上线把 `FP_ENV` 设为 `production` 即可；或者控制器里 `public $trace = false;`。

## 升级后老页面报「必须继承自 controller」

某个控制器没有继承基类，或者继承了一个不存在的类名。检查 `class Index extends Controller` 是否写对。



***
