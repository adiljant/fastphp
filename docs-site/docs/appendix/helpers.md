---
title: 助手函数与常量速查
sidebar_position: 70
---

## 助手函数



| 函数                                                     | 说明                                                       |
| ------------------------------------------------------ | -------------------------------------------------------- |
| `db($table, $conf = 'db')`                             | 取查询对象                                                    |
| `model($name)`                                         | 取模型实例：`model('article')` → 先 `app/model/article.php`，没有再回落 `common/model/article.php` |
| `request()`                                            | Request 单例                                               |
| `response($data, $code)`                               | 新建 Response                                              |
| `validate($rules, $messages)`                          | 新建 Validate                                              |
| `collect($items)`                                      | 包装成 Collection                                           |
| `e($str)`                                              | HTML 转义                                                  |
| `u($c, $m, $params, $page)`                            | 生成 URL                                                   |
| `config($key)`                                         | 读配置，支持点语法：`config('db.host')`                            |
| `c($key1, $key2)`                                      | 读配置，与 `sc()` 等价                                        |
| `sc($key1, $key2)`                                     | 读配置（出厂 + `common/config` + 全局 `config/` + 应用 `config/` 合并结果）                |
| `config_set($key, $value, $remove)`                    | 运行时写配置（点语法；支持数组批量；`$remove=true` 撤销覆盖），返回旧值            |
| `config_reset($key)`                                   | 清空运行时覆盖（不传参清全部，传键只撤销该项）                                |
| `p($var)`                                              | 打印调试                                                     |
| `lang($key)`                                           | 语言包（先 `common/lang`，再应用 `lang/`，同键应用覆盖）                    |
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
| `hash_password($pwd)` | 生成密码哈希（`password_hash` 封装，自动加盐） |
| `check_password($pwd, $hash)` | 校验密码（`password_verify` + 防时序攻击） |
| `throttle_hit($key, $limit, $window)` | 访问限流：窗口内未超限返回 `true`，超限返回 `false` |
| `throttle_attempts($key)` / `throttle_clear($key)` | 限流计数查询 / 清除 |
| `token($name)` / `token_field($name)` | 表单令牌值 / 隐藏域（存 session） |
| `access()` / `auth($rule)` | 权限对象单例 / 只读权限判断 |
| `log_write($level, $msg, $ctx)` / `log_info` / `log_warning` / `log_error` | 写日志 |

## 常量



| 常量                 | 默认            | 说明                            |
| ------------------ | ------------- | ----------------------------- |
| `FP_VERSION`       | `2.7.0`       | 框架版本                          |
| `FP_COMMON`        | `<根>/common` | 公共应用目录（控制器基类 / 模型 / 验证器 / 命令 / 配置 / 函数） |
| `FP_ENV`           | `production`  | `development` / `production`，决定调试与报错 |
| `FP_DEBUG`         | 由 `FP_ENV` 推导 | 调试模式（trace 面板），显式 define 可覆盖 |
| `FP_SHOWERROR`     | 由 `FP_ENV` 推导 | 是否显示错误详情，显式 define 可覆盖 |
| `FP_VIEW_TYPE`     | `file`        | `file` / `dir` 模板布局           |
| `FP_AUTO_DISPLAY`  | `true`        | 方法结束后是否自动渲染模板                 |
| `FP_API`           | 未定义（兼容判断）     | `true` 时 `success()` / `error()` / 鉴权拒绝输出 JSON；`false` 输出页面 |
| `FP_ROUTE`         | `false`       | 是否启用 `app/router.php`         |
| `FP_POST_FILTER`   | `false`       | 是否对 POST/GET 做删引号过滤           |
| `FP_CLOSE_CACHE`   | `false`       | 是否停用缓存                        |
| `FP_SESSION_START` | `false`       | 是否自动 `session_start()`        |
| `FP_SESSION_TYPE`  | `file`        | `file` / `memcache` / `redis` |
| `FP_SESSION_DIR`   | `storage/sessions` | 文件型 session 目录（相对项目根）        |
| `FP_TRUST_PROXY`   | `false`       | 是否部署在可信代理后面（true 才读 `X-Forwarded-For`） |
| `FP_FORCE_HTTPS`   | `false`       | 是否强制 HTTPS（等价于 config 的 `forceHttps`） |
| `FP_ROOT`          | 框架目录的上级      | 项目根，日志 / session / 全局配置的基准     |
| `FP_WEB_ROOT`      | 项目根的 `public/` | Web 根目录（站点根）                   |
| `FP_APP_NAME`      | `app`         | 当前应用名：`app` / `admin` / `api`   |
| `FP_PATH`          | `<根>/<应用名>/app` | 应用目录（按入口所在位置推导）               |
| `FP_CONTROLLER`    | `controller`  | 控制器目录名                        |
| `FP_VIEW`          | `views`       | 模板目录名                         |
| `FP_PAGE`          | 路由解析          | 当前页码                          |
| `FP_C`             | 路由解析          | 当前控制器名                        |
| `FP_M`             | 路由解析          | 当前方法名                         |
| `FP_URL`           | 路由解析          | 当前 URL 段                      |

## 工具类一览



| 类                                                                    | 作用                                                    |
| -------------------------------------------------------------------- | ----------------------------------------------------- |
| `\fast\tools\Connection`                                         | PDO 连接池、事务、savepoint、断线重连                        |
| `\fast\tools\Query`                                              | 查询构造器（含 `whereExists` / `whereNotExists`）          |
| `\fast\tools\Database`                                           | 静态入口（`Database::table()` / `Database::transaction()`） |
| `\fast\tools\Model`                                              | 模型基类（含 `whereHas` / `has`）                          |
| `\fast\tools\Relation`                                           | 关联基类                                                  |
| `\fast\tools\HasOne` / `HasMany` / `BelongsTo` / `BelongsToMany` | 四种关联                                                  |
| `\fast\tools\Collection`                                         | 数据集                                                   |
| `\fast\tools\Request`                                            | 请求（`ip()` 默认只信 `REMOTE_ADDR`）                      |
| `\fast\tools\Response`                                           | 响应                                                    |
| `\fast\tools\Validate`                                           | 验证器（`filemime` 以真实文件类型为准）                         |
| `\fast\tools\Throttle`                                           | 访问限流                                                  |
| `\fast\tools\page`                                               | 分页渲染                                                  |
| `\fast\tools\dataChecker`                                        | 1.x 表单检查器（保留）                                         |
| `\fast\tools\caches\*`                                           | file /redis/memcache 缓存                               |

## 代码风格建议

框架本身用 Tab 缩进、`array()` 语法（兼容 PHP 5 风格），你的业务代码可以用 `[]`，只要不混着来。命名上：



* 控制器写 `namespace app\controller; class Index extends Base { }`（`app/controller/index.php`），模型写 `namespace app\model; class Article extends \fast\Model { }`（`app/model/article.php`），验证器写 `namespace app\validate; class User extends \fast\Validate { }`（`app/validate/user.php`）；类名与文件名一致，一律不加 `Controller` / `Model` / `Validate` 后缀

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

**版本 2.7.0・保持轻量，不保持停滞。**
