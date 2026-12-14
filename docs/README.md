# FastPHP 2.x

**轻快的实力派 · 零依赖 PHP MVC 框架**

FastPHP 1.x 停更多年，2.0 是在保留「单入口 / 零依赖 / 目录即路由 / 函数式助手 / 轻量」这些传统风格的前提下，按 ThinkPHP 的现代工程实践重写的一版。它不是 1.x 的补丁包，API 命名与基类都对齐了 ThinkPHP，旧别名一律不再提供。

- 版本：2.4.0
- 环境：PHP 7.3+（推荐 8.1+），只需 PDO 与对应数据库驱动，不需要 Composer
- 许可：见 `composer.json`

---

## 特性

**数据库三层**

| 层 | 类 | 职责 |
|---|---|---|
| 连接 | `fast\tools\Connection` | 建连、预处理、事务、断线重连 |
| 构造 | `fast\tools\Query` | 链式构造、条件 DSL、聚合、分页、`toSql()` |
| 门面 | `fast\tools\Table` | `db('article')` 的落地实现（查询实例），自动绑定连接 |
| 模型 | `fast\tools\Model` | 业务语义：获取器、关联、软删除、事件…… |

条件支持关联数组与运算符 DSL 混写，字段名走白名单，值全部走 PDO 预处理：

```php
db('article')
    ->where(array('status' => 1, 'views' => array('>=' => 100)))
    ->where('title', 'like', '%PHP%')
    ->order('id desc')
    ->limit(10)
    ->select();
```

**模型能力**：获取器、修改器、搜索器、字段映射、自动时间戳、虚拟模型、实体模型、模型事件、只读字段、查询范围、数据集 `Collection`、JSON 字段、延迟写入、软删除、关联（`hasOne` / `hasMany` / `belongsTo` / `belongsToMany`，支持 `with()` 预载、`withCount()`、`has()` / `whereHas()` 关联存在查询）。

**请求响应**：`Request` 支持点语法取参、参数合并、类型转换；`Response` 统一 JSON / 跳转 / 下载 / 状态码。

**验证器**：规则字符串（`require|max:25|unique:user`）、场景、批量验证、闭包规则、自定义消息与字段描述。

**权限控制**：`Access` 参考 Typecho 的权限设计，覆盖登录态、用户组权限（支持 `post.*` 通配）、CSRF token、IP 白黑名单、资源归属判断；权限表可写配置，也可直接读库。

**其它**：文件 / Memcache / Redis 三种缓存驱动、分页 `page()` / `paginate()`、语言包、trace 调试面板、脚手架 `create_app()`（首次访问自动生成 app 目录）、数据库迁移 `php cli.php migrate`、密码哈希助手、访问限流 `Throttle`、断线重连。

**安全默认**：值绑定 + 标识符白名单防注入；`e()` 输出转义防 XSS；上传扩展名 / 真实 MIME / `is_uploaded_file` 三重校验；session / cookie 默认 `HttpOnly` + `SameSite=Lax`；`Request::ip()` 默认只信 `REMOTE_ADDR`（`FP_TRUST_PROXY` 显式开启才读 XFF）；Markdown 拦截 `javascript:` / `data:` / `blob:` 等危险协议。

---

## 快速开始

1. 把包解压到**项目根**，Web 服务器的站点根指到里面的 `public/`（框架、配置、应用目录在它之外，浏览器访问不到）。
2. 配好伪静态：Apache 用包内 `public/.htaccess`；Nginx 站点根指向 `public/` 后，把 `/admin/*`、`/api/*` 分流到各自入口，再兜底到 `index.php`。
3. 浏览器访问站点。首次访问会自动生成 `app/` 骨架并显示欢迎页；后台 `/admin/`，接口 `/api/`。
4. 需要数据库时，改 `config/db.php`（全局），只改本站写 `app/config/db.php`；然后 `php cli.php migrate` 执行数据库迁移（含演示表）。

```php
// app/config.php
return array(
    'db' => array(
        'databaseType' => 'mysql',
        'host'         => '127.0.0.1',
        'port'         => 3306,
        'user'         => 'root',
        'pwd'          => '',
        'dbname'       => 'demo',
        'charset'      => 'utf8mb4',
        'pre'          => 'fp_',
    ),
);
```

URL 形如 `?pathInfo=控制器/方法/参数`，例如 `?pathInfo=article/detail/12`。

---

## 目录结构

```text
├── public/                    Web 根目录：站点只指到这里
│   ├── index.php              入口文件
│   ├── .htaccess              Apache 伪静态（/admin、/api 分流）
│   ├── admin/index.php        后台入口（应用目录 admin/app/）
│   ├── api/index.php          接口入口（应用目录 api/app/）
│   ├── static/                静态资源
│   └── upload/                上传落盘
├── cli.php                    命令行入口
├── fastphp/                  框架核心
│   ├── FastPHP.php           引导、路由、Controller 基类
│   ├── functions.php     助手函数与自动加载
│   ├── config.php             框架默认配置
│   ├── create.php        app 骨架脚手架
│   ├── templates/             错误页、trace 面板
│   └── tools/                 Connection / Query / Model / Relation / Request / Response / Validate / Access / 缓存驱动
├── app/                       应用目录（首次访问自动生成）
│   ├── config.php             应用配置（覆盖框架默认值）
│   ├── router.php             自定义路由
│   ├── controller/           控制器
│   ├── model/                模型
│   ├── validate/            验证器
│   ├── views/                 视图
│   └── lang/                  语言包
├── docs/                      四份文档（开发手册 / API / 变更记录 / 升级计划）
├── docs-site/                 Docusaurus 文档站源码
├── tests/                     自检脚本
└── storage/                   运行时目录（日志、session）
```

`admin/app/`、`api/app/` 是同一套框架的其它应用，各自有独立的 `app` 目录与配置，互不影响。

---

## 命名规范

| 对象 | 规则 | 例子 |
|---|---|---|
| 类 | 驼峰，首字母大写 | `Controller`、`Model`、`Article`、`Db` |
| 函数 | 小写 + 下划线 | `get_client_ip`、`router`、`set_session` |
| 方法与属性 | 小驼峰 | `getUserName`、`tableName`、`instance` |
| 魔术方法 | `__` 开头 | `__call`、`__get`、`__construct` |
| 文件名 | 小写 | `article.php`、`user.php` |

**控制器 / 模型 / 验证器的类名与文件名严格一致，且都不带 `Controller` / `Model` / `Validate` 后缀**：

```php
// app/controller/article.php
class Article extends Controller { }

// app/model/article.php
class Article extends Model { }

// app/validate/article.php  —— 与模型同名时用命名空间隔离
namespace app\validate;
class Article extends \fast\tools\Validate { }
```

---

## 文档

| 文档 | 说明 |
|---|---|
| [开发手册](FastPHP-2.x-开发手册.md) | 上手、路由、控制器、视图、数据库、模型、验证、部署、排错 |
| [API 文档](FastPHP-2.x-API文档.md) | 查询构造器、模型、验证器、助手函数逐条 API |
| [变更记录](FastPHP-2.x-变更记录.md) | 2.0 相对 1.2.2 的全部改动与迁移映射 |
| [升级计划](FastPHP-2.x-升级计划.md) | 缺陷清单、设计方案、路线图 |
| [文档站](docs-site/README.md) | Docusaurus 站点，`npm install && npm start` 本地预览 |

---

## 自检

```bash
php tests/sql_compile_test.php   # 14 项，SQL 构造与安全（含 EXISTS 子查询）
php tests/unit_test.php          # 40 项，模型 / 验证 / 请求响应
php tests/view_test.php          # 24 项，布局与模板继承
php tests/markdown_test.php      # 78 项，Markdown 解析与协议过滤
php tests/validate_tp_test.php   # 115 项，ThinkPHP 风格验证器
php tests/media_test.php         # 75 项，验证码 / 上传 / 图片
php tests/facade_test.php        # 34 项，Session / Cookie / Cache / Db 门面
php tests/config_dir_test.php    # 25 项，配置四层合并
php tests/common_test.php        # 34 项，common 公共应用
php tests/config_scaffold_test.php # 14 项，配置模板生成
php tests/cli_test.php           # 18 项，命令行入口
php tests/access_test.php        # 64 项，权限控制
php tests/access_http_test.php   # 24 项，需站点已运行（默认 http://testframework.com）
php tests/cache_test.php         # 13 项，缓存与防击穿
php tests/env_test.php           # 11 项，环境推导
php tests/log_test.php           # 21 项，日志
php tests/middleware_test.php    # 9 项，中间件管道
php tests/multi_app_test.php     # 25 项，多入口布局
php tests/security_fix_test.php  # 14 项，安全修复回归
php tests/slow_sql_test.php      # 5 项，需数据库（用 FP_TEST_DB_* 环境变量指定）
```

需要数据库的端到端自检：`php cli.php migrate` 建好演示表后访问 `?pathInfo=selftest&probe=yes`，116 项断言。

---

## 与 1.2.2 的关系

2.0 继承了 FastPHP 的设计宗旨与代码风格，但没有保留 1.x 的类名别名与方法别名。升级时的对应关系：

| 1.2.2 | 2.0 |
|---|---|
| `class indexController extends controller` | `class Index extends Controller` |
| `class Article extends model` | `class Article extends Model` |
| `$db->fetchAll()` | `$db->select()` |
| `$db->fetch()` | `$db->find()` |
| `$db->add()` | `$db->insert()` |
| `$this->tableName` | `$this->table` |

完整清单见[变更记录](FastPHP-2.x-变更记录.md)。

---

## 关于

FastPHP 由 haijun liu（5213606@qq.com）创建，官网 <https://fastphp.hawaskar.com>。2.0 在其 1.2.2 基础上重写，保留原有版权与许可声明。