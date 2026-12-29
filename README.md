# FastPHP 2.7

[![CI](https://github.com/adiljant/fastphp/actions/workflows/ci.yml/badge.svg)](https://github.com/adiljant/fastphp/actions/workflows/ci.yml)

**轻快的实力派 · 零依赖 PHP MVC 框架**

FastPHP 1.x 停更多年，2.0 是在保留「单入口 / 零依赖 / 目录即路由 / 函数式助手 / 轻量」这些传统风格的前提下，按 ThinkPHP 的现代工程实践重写的一版。它不是 1.x 的补丁包，API 命名与基类都对齐了 ThinkPHP，旧别名一律不再提供。

- 版本：2.7.3
- 环境：PHP 7.3+（推荐 8.1+），必需扩展 `ext-json`、`ext-pdo` + 对应数据库驱动；不用 Composer 也能跑
- Composer：`composer.json` 提供 `fast\` → `fastphp/` 的 PSR-4 映射与 `archive` 规则，可选集成
- 官网：<https://fastphp.hawaskar.com>
- GitHub：<https://github.com/adiljant/fastphp>
- Gitee：<https://gitee.com/adiljant/fastphp>
- 作者：adiljan
- 许可：Apache-2.0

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

**Markdown 解析**：`fast\tools\Markdown` 纯原生实现，覆盖标题、表格、任务列表、引用、目录与摘要；默认转义 HTML、过滤 `javascript:` 协议，博客正文可以直接用。

**权限控制**：`Access` 参考 Typecho 的权限设计，覆盖登录态、用户组权限（支持 `post.*` 通配）、CSRF token、IP 白黑名单、资源归属判断；权限表可写配置，也可直接读库。

**其它**：文件 / Memcache / Redis 三种缓存驱动、分页 `page()` / `paginate()`、语言包、trace 调试面板、脚手架 `create_app()`（首次访问自动生成 app 目录）、数据库迁移 `php cli.php migrate`、密码哈希助手、访问限流 `Throttle`。

**安全默认**：值绑定 + 标识符白名单防注入；`e()` 输出转义防 XSS；上传扩展名 / 真实 MIME / `is_uploaded_file` 三重校验；session / cookie 默认 `HttpOnly` + `SameSite=Lax`；`Request::ip()` 默认只信 `REMOTE_ADDR`；Markdown 拦截 `javascript:` / `data:` / `blob:` 等危险协议。

**公共应用 `common/`**：app / admin / api 共用的控制器基类、模型、验证器、中间件、命令、语言包、配置与函数集中在一处，命名空间 `common\*`；目录在 Web 根之外，访问 `/common/...` 一律 404。

**上线运维**：文件日志 `fast\Log`（按天落盘，错误与异常自动记录，`request_id` 与 500 页对号）、命令行入口 `cli.php`（`app/command` 下命令自动发现，退出码可用于 crontab）、`FP_ENV` 环境开关（`development` / `production` 一处切换，调试、报错、404 策略随之联动）。

---

## 快速开始

1. 把包解压到**项目根**，Web 服务器的站点根指到里面的 `public/`（框架、配置、应用目录都在它之外，浏览器访问不到）。
2. 配好伪静态：Apache 用包内 `public/.htaccess`；Nginx 在站点根指向 `public/` 的前提下，把 `/admin/*`、`/api/*` 分流到各自入口再兜底到 `index.php`（完整配置见文档「部署上线」）。
3. 浏览器访问站点地址。首次访问会自动生成 `app/` 骨架、`config/` 全局配置并显示欢迎页；后台在 `/admin/`，接口在 `/api/`。
4. 需要数据库时，改 `config/db.php`（全局）；只想改本站就写 `app/config/db.php`，然后 `php cli.php migrate` 建表（仓库自带一份演示迁移，可直接删掉换成自己的）。
5. 入口文件里写 `define('FP_ENV', 'development')`，上线时改成 `'production'`；定时任务用 `php cli.php <命令>`，日志在 `storage/logs/`。

配置按 ThinkPHP 目录约定：`config/` 一个文件管一段，对所有应用有效；`common/config/` 放多应用共享段（优先级低于全局 `config/`）；`app/config/` 同名键再覆盖。

> 从 Git 仓库 clone 时 `app/config/` 不在版本库里（本地库信息不入库），复制样例再改：
>
> ```bash
> cp -r app/config.sample app/config          # Windows: xcopy /E /I app\config.sample app\config
> ```
>
> 发行 zip 里已经带好 `config/` 与 `app/config.sample/`。

```php
// app/config/db.php —— 只写要覆盖全局的项
return array(
    'port'   => 3307,
    'dbname' => 'demo',
    'pwd'    => '',
    'pre'    => 'fp_',
);
```

URL 形如 `?pathInfo=控制器/方法/参数`，例如 `?pathInfo=article/detail/12`。

---

## 目录结构

```text
├── public/                    Web 根目录：站点只指到这里
│   ├── index.php              入口（前台，应用目录 app/）
│   ├── .htaccess              Apache 伪静态（/admin、/api 分流）
│   ├── admin/index.php        后台入口（应用目录 admin/app/）
│   ├── api/index.php          接口入口（应用目录 api/app/）
│   ├── static/                静态资源
│   └── upload/                上传落盘（含禁执行防护）
├── cli.php                    命令行入口
├── access.sql                 Access 权限表建表脚本（user / usergroup）
├── common/                    公共应用：三个应用共用，不对外访问
│   ├── controller/            common\controller\Base 公共基类
│   ├── model/ validate/       公共模型 / 公共验证器
│   ├── middleware/ command/   公共中间件 / 公共命令
│   ├── lang/ config/          公共语言包 / 公共配置
│   └── functions.php          公共函数（存在即自动载入）
├── fastphp/                   框架核心
│   ├── FastPHP.php           引导、路由分发
│   ├── Controller.php        fast\Controller 控制器基类
│   ├── Model.php             fast\Model 模型基类
│   ├── Session.php / Cookie.php / Db.php / Cache.php   四个门面类
│   ├── functions.php     助手函数与自动加载
│   ├── config.php             框架出厂默认（别改）
│   ├── templates/config/      config/ 目录模板
│   ├── create.php        app 骨架脚手架
│   ├── templates/             错误页、trace 面板
│   └── tools/                 Connection / Query / Model / Relation / Request / Response / Validate / Access / 缓存驱动
├── config/                    全局配置（一个文件管一段，所有应用共用）
│   ├── app.php                routeFallback、allowCacheType
│   ├── db.php                 数据库
│   ├── cache.php / view.php / access.php
│   └── captcha.php / upload.php / image.php
├── app/                       应用目录（首次访问自动生成）
│   ├── config/                应用配置（覆盖全局 config/）
│   ├── router.php             自定义路由
│   ├── controller/           控制器
│   ├── model/                模型
│   ├── validate/            验证器
│   ├── views/                 视图
│   └── lang/                  语言包
├── docs/                      五份文档（开发手册 / API / 更新日志 / 变更记录 / 升级计划）
├── docs-site/                 Docusaurus 文档站源码
├── tests/                     自检脚本
└── storage/                   运行时目录（日志、session，首次运行自动创建）
```

`admin/app/`、`api/app/` 是同一套框架的其它应用，各自有独立的 `app` 目录与 `app/config/`，互不影响；全局 `config/` 与 `storage/` 三者共用。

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
namespace app\controller;
class Article extends Base { }

// app/model/article.php
namespace app\model;
class Article extends \fast\Model { }

// app/validate/user.php  —— 与模型同名时用命名空间隔离
namespace app\validate;
class User extends \fast\Validate { }
```

`app/controller/Base.php` 里是 `namespace app\controller; class Base extends \fast\Controller { }`，登录校验、统一返回格式这类项目级逻辑放这里。

---

## 文档

| 文档 | 说明 |
|---|---|
| [开发手册](docs/FastPHP-2.x-开发手册.md) | 23 章，顺序对齐 ThinkPHP：配置 → 路由 → 控制器 → 请求响应 → 数据库 → 模型 → 关联 → 视图 → 验证 → 缓存 → 分页 |
| [API 文档](docs/FastPHP-2.x-API文档.md) | 查询构造器、模型、验证器、助手函数逐条 API |
| [升级计划](docs/FastPHP-2.x-升级计划.md) | 缺陷清单、设计方案、路线图 |
| [变更记录](docs/FastPHP-2.x-变更记录.md) | 逐版本改动与 1.2.2 迁移映射 |
| [文档站](docs-site/README.md) | Docusaurus 站点，`npm install && npm start` 本地预览 |

---

## 自检

```bash
php tests/sql_compile_test.php     # 14 项，SQL 构造与安全（含 EXISTS 子查询）
php tests/unit_test.php            # 40 项，模型 / 验证 / 请求响应
php tests/view_test.php            # 24 项，布局与模板继承
php tests/markdown_test.php        # 78 项，Markdown 解析与协议过滤
php tests/validate_tp_test.php     # 115 项，ThinkPHP 风格验证器
php tests/media_test.php           # 75 项，验证码 / 上传 / 图片
php tests/facade_test.php          # 34 项，Session / Cookie / Cache / Db 门面
php tests/config_dir_test.php      # 25 项，配置四层合并
php tests/common_test.php          # 34 项，common 公共应用
php tests/config_scaffold_test.php # 14 项，配置模板生成
php tests/cli_test.php             # 18 项，命令行入口
php tests/access_test.php          # 64 项，权限控制
php tests/security_fix_test.php    # 14 项，安全修复回归
php tests/slow_sql_test.php        # 5 项，需数据库（FP_TEST_DB_* 环境变量指定）
```

需要数据库的端到端自检：`php cli.php migrate` 建好演示表后访问 `?pathInfo=selftest`，116 项断言。

---

## 与 1.2.2 的关系

2.0 继承了 FastPHP 的设计宗旨与代码风格，但没有保留 1.x 的类名别名与方法别名。升级时的对应关系：

| 1.2.2 | 2.0 |
|---|---|
| `class indexController extends controller` | `namespace app\controller; class Index extends Base` |
| `class Article extends model` | `namespace app\model; class Article extends \fast\Model` |
| `$db->fetchAll()` | `$db->select()` |
| `$db->fetch()` | `$db->find()` |
| `$db->add()` | `$db->insert()` |
| `$this->tableName` | `$this->table` |

---

## 关于

FastPHP 由 adiljan（1394025288@qq.com）创建，官网 <https://fastphp.hawaskar.com>。2.x 在 1.x（1.2.2）的基础上重写，保留原有的传统风格与 Apache-2.0 许可。
