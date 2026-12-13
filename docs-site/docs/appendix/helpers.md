---
title: 助手函数与常量速查
sidebar_position: 70
---

## 助手函数



| 函数                                                     | 说明                                                       |
| ------------------------------------------------------ | -------------------------------------------------------- |
| `db($table, $conf = 'db')`                             | 取查询对象                                                    |
| `model($name)`                                         | 取模型实例：`model('article')` → `app/models/article.php` 里的 `class Article` |
| `request()`                                            | Request 单例                                               |
| `response($data, $code)`                               | 新建 Response                                              |
| `validate($rules, $messages)`                          | 新建 Validate                                              |
| `collect($items)`                                      | 包装成 Collection                                           |
| `e($str)`                                              | HTML 转义                                                  |
| `u($c, $m, $params, $page)`                            | 生成 URL                                                   |
| `config($key)`                                         | 读配置，支持点语法：`config('db.host')`                            |
| `c($key1, $key2)`                                      | 读配置，与 `sc()` 等价                                        |
| `sc($key1, $key2)`                                     | 读配置（出厂 + 全局 `config/` + 应用 `config/` 合并结果）                |
| `p($var)`                                              | 打印调试                                                     |
| `lang($key)`                                           | 语言包                                                      |
| `set_token()` / `get_token()`                            | CSRF token                                               |
| `set_session()` / `get_session()` / `remove_session()`    | session 读写                                               |
| `set_cookie()` / `get_cookie()` / `remove_cookie()` | cookie 读写                                                |
| `cost()`                                             | 当前耗时与内存                                                  |
| `post($name, $value)`                             | POST 参数兜底                                            |
| `trim_all($str)`                                        | 递归去空格                                                    |
| `data_to_option($data, $currentId)`                      | 生成 `<option>`                                            |
| `is_selected($a, $b)`                                   | 输出 `selected`                                            |
| `captcha($config = array())` | 验证码实例，`captcha()->img()` 一行出图 |
| `upload($config = array())` | 上传实例，`upload()->one('file')` |
| `image($src, $font = null)` | 图片处理实例，`image($src)->thumb(200)->save()` |
| `markdown($config = array())` | Markdown 实例，`markdown()->parse($text)` / `->html()` / `->toc()` |

## 常量



| 常量                 | 默认            | 说明                            |
| ------------------ | ------------- | ----------------------------- |
| `FP_VERSION`       | `2.0.0`       | 框架版本                          |
| `FP_DEBUG`         | `false`       | 调试模式（trace 面板）                |
| `FP_SHOWERROR`     | `false`       | 是否显示错误详情                      |
| `FP_VIEW_TYPE`     | `file`        | `file` / `dir` 模板布局           |
| `FP_AUTO_DISPLAY`  | `true`        | 方法结束后是否自动渲染模板                 |
| `FP_ROUTE`         | `false`       | 是否启用 `app/router.php`         |
| `FP_POST_FILTER`   | `false`       | 是否对 POST/GET 做删引号过滤           |
| `FP_CLOSE_CACHE`   | `false`       | 是否停用缓存                        |
| `FP_SESSION_START` | `false`       | 是否自动 `session_start()`        |
| `FP_SESSION_TYPE`  | `file`        | `file` / `memcache` / `redis` |
| `FP_SESSION_DIR`   | `./sessions`  | 文件型 session 目录                |
| `FP_PATH`          | 入口同级 `app`    | 应用目录                          |
| `FP_CONTROLLER`    | `controllers` | 控制器目录名                        |
| `FP_VIEW`          | `views`       | 模板目录名                         |
| `FP_PAGE`          | 路由解析          | 当前页码                          |
| `FP_C`             | 路由解析          | 当前控制器名                        |
| `FP_M`             | 路由解析          | 当前方法名                         |
| `FP_URL`           | 路由解析          | 当前 URL 段                      |

## 工具类一览



| 类                                                                    | 作用                                                    |
| -------------------------------------------------------------------- | ----------------------------------------------------- |
| `\FastPHP\tools\Connection`                                         | PDO 连接池、事务、savepoint                                  |
| `\FastPHP\tools\Query`                                              | 查询构造器                                                 |
| `\FastPHP\tools\Database`                                           | 静态入口（`Database::table()` / `Database::transaction()`） |
| `\FastPHP\tools\Model`                                              | 模型基类                                                  |
| `\FastPHP\tools\Relation`                                           | 关联基类                                                  |
| `\FastPHP\tools\HasOne` / `HasMany` / `BelongsTo` / `BelongsToMany` | 四种关联                                                  |
| `\FastPHP\tools\Collection`                                         | 数据集                                                   |
| `\FastPHP\tools\Request`                                            | 请求                                                    |
| `\FastPHP\tools\Response`                                           | 响应                                                    |
| `\FastPHP\tools\Validate`                                           | 验证器                                                   |
| `\FastPHP\tools\page`                                               | 分页渲染                                                  |
| `\FastPHP\tools\dataChecker`                                        | 1.x 表单检查器（保留）                                         |
| `\FastPHP\tools\caches\*`                                           | file /redis/memcache 缓存                               |

## 代码风格建议

框架本身用 Tab 缩进、`array()` 语法（兼容 PHP 5 风格），你的业务代码可以用 `[]`，只要不混着来。命名上：



* 控制器 `class Index extends Controller`（`controllers/index.php`）、模型 `class Article extends Model`（`models/article.php`）、验证器 `class User extends Validate`（`validators/user.php`）；类名与文件名一致，一律不加 `Controller` / `Model` / `Validate` 后缀

* 方法名小驼峰 `getList()`

* 数据库字段蛇形 `create_time`

* 表名单数 `article`，不要 `articles`

## 三份文档怎么配合看



| 文档         | 什么时候看                  |
| ---------- | ---------------------- |
| 《开发手册》（本文） | 上手、写业务、部署、排错           |
| 《API 文档》   | 查某个方法的确切签名和行为          |
| 《变更记录》     | 从 1.2.2 升级、确认某处行为为什么变了 |



***

**版本 2.0.0・保持轻量，不保持停滞。**
