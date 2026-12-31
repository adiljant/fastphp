---
title: 更新日志
sidebar_position: 73
---

本页记录每个版本的公开变更，格式参考 [Keep a Changelog](https://keepachangelog.com/zh-CN/1.1.0/)，版本号遵循[语义化版本](https://semver.org/lang/zh-CN/)。

- **新增**：新能力、新类、新方法
- **变更**：行为调整、命名调整、默认值调整
- **修复**：缺陷修复
- **移除**：删掉的东西（含 1.x 遗留别名）

## 2.7.4 (2026-12-31) — 审计修复

### 安全与高危修复
- 修复 `fastphp/FastPHP.php` 提前定义 `FP_FORCE_HTTPS = false` 导致 `config/app.php` 的 `forceHttps` 静默失效的问题。
- 修复 `FastPHP.php` 的 `$baseMethods` 与 `Guard::initAuth()` 的 `$authRules` 区分大小写导致的绕过问题（统一 `strtolower()` 归一化）。
- 修复 `fast\tools\Throttle::hit()` 读改写无锁竞态问题（改用 `fopen('c+')` + `flock(LOCK_EX)`），修正窗口边界为 `>= $window`，并新增 `Throttle::gc()`。
- 修复 `Access::checkToken()` 未检查令牌过期时间的问题。
- 修复 `RedisCacher` 在 phpredis 5+/6+ 下调用已移除 `delete()` 的问题（改用 `del()`），补齐 `scan()` 返回 `false` 保护及 `timeout` / `database` 配置支持。
- 将 `Access::ensureSession()` 与 `init_config()` 的目录权限从 `0777` 收敛为 `0750` / `0700`，且 `ensureSession()` 不再覆盖非 `file` 类型的 `FP_SESSION_TYPE`。

### 兼容性与一致性修复
- `FileCacher::get()` 增加 `allowed_classes => false`；放宽缓存文件入口守卫以兼容仅定义 `FP_CACHE_DIR` 的独立测试。
- `Upload` 与 `Markdown` 为 `mb_substr()` / `mb_strlen()` / `mb_strtolower()` 增加 `function_exists` 回退。
- `Captcha` 与 `Access::sessionSet()` 仅在调用前会话非活跃时执行 `session_write_close()`。
- `Session::clear()` 配置 `prefix` 时仅清理当前前缀键与对应 flash 数据。
- `Respond::renderResult()` 保留传入的非 200 HTTP 状态码；`Respond::dataList()` 增加 `tableKey` 判空保护。
- `Query::offset()` 限制非负；`Request::json()` 支持 `DELETE`；`Request::header()` 限制非 `HTTP_` 键白名单；`Request::url()` 在 `FP_TRUST_PROXY` 下识别 `HTTP_X_FORWARDED_PROTO`。
- `lang()` 正则支持 `zh-CN` / `en_US` 等 locale 格式；`Migrate::ensureTable()` 适配 SQLite 建表语句；`MemcacheCacher::removeCache()` 返回删除结果。
- 统一 `Image.php` / `Captcha.php` / `helpers.php` 行尾为 LF；清理 `config/`、`fastphp/templates/config/` 与 `docs-site/docs/basics/facade.md` 中的旧命名空间 `FastPHP\tools\` 残留。

## 2.7.3 — 2026-12-30

### 新增

- **`access.sql`**（框架包根目录）：按 `fast\tools\Access` 的读取约定写的建表脚本，导入即用。包含 `usergroup` 表（`name` / `rights` / `allow_ip`，Access 的权限来源）与 `user` 表（`username` / `password` / `nickname` / `group` / `status` / `last_login_ip` / `last_login_time` 等登录字段），并预置 `guest` / `user` / `editor` / `admin` 四个组与默认管理员 `admin`（密码 `admin123` 的 bcrypt 哈希）。表名按 `config/db.php` 的 `pre = 'fp_'` 书写，前缀不同时整体替换或去掉 `fp_`；脚本幂等（`CREATE TABLE IF NOT EXISTS` + `INSERT IGNORE`），可重复执行。

### 文档

- 开发手册 16.8「权限存数据库」改为完整建表脚本 + 默认管理员改密 + 登录写 session 的示例，并说明与演示迁移 `fp_user` 表重名的处理；3.1 目录树补 `access.sql`。
- 权限控制文档 `advanced/access.md` 同步整段 SQL 与登录示例；`getting-started/structure.md` 目录树补 `access.sql`。

## 2.7.2 — 2026-12-27

对 2.7.1 的二轮审计整改。新增 `fast\tools\Url` 工具类统一收敛跳转与 Host 校验，其余为缺陷修复；无破坏性 API 变更。

### 新增

- **`fast\tools\Url`**（`fastphp/tools/Url.php`）：`Url::host()` 校验 `HTTP_HOST`（域名 / IPv4 / `[IPv6]` + 可选端口，非法返回空串）、`Url::trustedHosts()` 给出同源判断域名（优先 `FP_SITE_HOST` / `FP_DOMAIN` / `config/app.php` 的 `siteHost`，未配置才用校验过的 `HTTP_HOST`）、`Url::current()` 拼当前 URL、`Url::safeRedirect($url, $fallback = '/')` 跳转白名单。控制器跳转、`Response::redirect()`、`Access::deny()`、`Request::url()`、`forceHttps` 全部走这里。

### 修复（安全）

- **`\fast\FastException` 不存在**：`traits/Guard.php`、`traits/Cache.php` 里 4 处写成 `\fast\FastException`（该类不存在，会直接 fatal `Error: Class "fast\FastException" not found`），改为全局 `\FastException`；`tests/traits_namespace_test.php` 的正则同时检查裸写与 `fast\FastException` 两种错误写法，并全框架扫描。
- **`@` 抑制不再落日志**：`fp_log_error()` 的判断从 `error_reporting() === 0` 改为 `error_reporting() & $type`。PHP 8 起 `@` 抑制下 `error_reporting()` 返回 `4437` 而非 `0`，原判断失效，`@` 探测全部进日志。
- **`FP_SROOT` 路径信息 XSS**：`FP_SROOT` 改取 `$_SERVER['SCRIPT_NAME']`（不含 `PATH_INFO`）并做字符白名单清洗；原先取 `PHP_SELF`，`/index.php/"><script>` 这类路径会被 `u()` / 分页链接原样反射。
- **`Query` 函数 / 括号分支可注入**：新增 `safeFuncExpr()` / `safeOrderExpr()`，`field()`、`quoteField()`、`order()` 的函数表达式改走正例白名单（只允许 `函数名(标识符/数字/*/字面量/逗号/点)` + 可选 `AS 别名` / `asc|desc`），并拒绝 `UNION`、子查询、`sleep()`、`load_file()`、`information_schema` 等关键字；嵌套括号一律拒绝。`field('cate_id, count(*) as c')`、`field('COUNT(*) as fp_cnt')`、`order('id desc')`、`order('field(id,1,2) desc')`、`order('rand()')` 仍正常。表名 `quoteTable()` 的子查询只允许 `(SELECT ...)` 派生表，拒绝 `UNION` / `INTO OUTFILE`。复杂原生表达式请用 `orderRaw()` / `joinRaw()` / `whereRaw()`。
- **开放重定向 / Host 头注入**：
  - `safeRedirectUrl()` 与 `Url::safeRedirect()` 拦截 `/\evil.com`、`\\evil.com` 这类反斜杠变体（浏览器把 `\` 当 `/`），并去掉控制字符后再判断；
  - 同源判断不再直接信 `HTTP_HOST`：配置了 `siteHost` / `FP_SITE_HOST` 时只信配置值；
  - `forceHttps` 的 301：`X-Forwarded-Proto: https` 仅在 `define('FP_TRUST_PROXY', true)` 时采信（未开启时伪造该头无法绕过强制 HTTPS），`Host` 与 `REQUEST_URI` 都做校验 / 去控制字符；
  - `Request::url()` 校验 `HTTP_HOST`（非法回退 `localhost`）并去掉 `REQUEST_URI` 的控制字符；
  - **`Response::redirect()` 接入白名单**（2.7.1 变更日志已声明但未落实）：`javascript:` / `data:` / 外站地址 / `//evil.com` 一律降级为 `/`。
- **路由路径参数允许 `..`**：`router()` 额外拦截 `.`、`..` 以及含 `..` 的段（400），避免业务把 `gets` 拼进文件路径时目录穿越。
- **`Access::deny()` 跳转未过滤**：`loginUrl` / `denyUrl` 跳转前过同一白名单，非法回落 `/`。
- **`RedisCacher::get()` 裸 `unserialize`**：加 `allowed_classes => false`，防共享 / 未授权 Redis 上的 POP 链（缓存里存对象会得到 `__PHP_Incomplete_Class`，建议只缓存数组与标量）。
- **`remove_cookie()` 丢安全属性**：改用数组签名，`path` / `domain` / `secure` / `httponly` / `samesite` 与 `set_cookie()` 写入时一致（否则 `SameSite=None; Secure` 站点上删不掉 cookie）。

### 修复（功能）

- **500 页标题未使用 `$title`**：`templates/500.php` 的 `<title>` 与 `<h1>` 改为输出 `$title`；`fp_error_page()` 统一对标题做 HTML 转义（调用方传原始字符串即可，避免二次转义），`FastException::showBug()` 不再自行 `htmlspecialchars`；自定义 `<应用>/views/error/500.php` 模板可直接用 `$title`。
- **非 `FastException` 的错误在 JSON 请求下输出 HTML**：`fp_exception()` 与 shutdown handler 都加了 `fp_wants_json()` 内容协商，新增 `fp_json_error()` 统一输出 `{"code":500,"msg":..,"data":null}`。
- **`fast\tools\traits\Cache` 旧契约**：`getCacher()` 始终返回缓存对象（原实现首次和后续都返回 `null`）；`cache()` 改用 `has()` 判命中（`0` / `''` / `false` / `[]` 不再被当成未命中），`null` 结果不写入缓存——与 `fast\Model::cache()` 一致。
- **`Upload::absolute()` 不认类 Unix 绝对路径**：`/var/www/upload` 原样返回，不再被拼到站点根下。
- **`get_session()` 不启动会话**：与 `set_session()` 对齐，会话未启动时按同一套 cookie 参数启动、读完 `session_write_close()`。
- **固定文件名日志 `clean()` 语义冲突**：`log.file` 指定固定文件名时不参与 `keepDays` 按天清理（原来会把整个历史日志清空），请用运维 logrotate 按大小切分。
- **局部版本头 / branch-alias 过期**：`public/index.php`、`public/admin/index.php`、`public/api/index.php`、`fastphp/create.php`、`fastphp/templates/config.php`、`admin/app/controller/*`、`api/app/controller/index.php` 的 `@version` 与 `composer.json` 的 `branch-alias`（`2.7.x-dev`）同步到 2.7.2。
- **`create.php` 目录权限**：`mkdir(..., 0777)` 改 `0755`，与 `Upload::makeDir()` 一致。

### 测试

- 新增 `tests/security_272_test.php`（46 项）：`@` 抑制、`FP_SROOT`（含 HTTP 层 `<script>` 反射检查）、`Query` 正例 / 反例、`Url` 与 `Response::redirect()`、500 模板 `$title`、`remove_cookie` 属性、JSON 协商、Redis `allowed_classes`、路由 `..`、固定文件名日志、`Upload` 绝对路径、`traits\Cache` 契约。
- `tests/traits_namespace_test.php` 扩到 4 项（含全框架 `\fast\FastException` 扫描）。
- 全量 26 个测试文件通过；PHP 7.3 / 8.2 双版本 `php -l` 0 错误。

## 2.7.1 — 2026-12-27

全量安全与缺陷修复版本。基于 2.7.0 的完整审计整改，业务代码无需改动即可升级；涉及安全默认值与异常行为的变化见下文「变更」段。

### 修复（安全）

- **缓存路径穿越**：文件缓存键先做哈希、写入限定在缓存目录 `realpath` 边界内、读取校验 HMAC 签名；键名不再能跳出缓存目录读写任意文件。
- **PHP 对象注入**：缓存/会话反序列化入口收紧，不可信数据不再直接反序列化。
- **反射型 / 存储型 XSS**：`Page` 分页链接输出转义、`halt()` 默认转义、路由路径参数改字符白名单（非法字符 400）。
- **CSRF fail-closed**：令牌校验失败一律拒绝，不再存在「校验未通过仍放行」的路径。
- **会话固定**：`Access::login()` 登录成功前重新打开会话并 `session_regenerate_id()`，防止会话 ID 被固定。
- **开放重定向**：`Response::redirect()` 与跳转类助手新增 `safeRedirectUrl()`，仅放行相对路径与白名单同源地址；`javascript:` / `data:` / 控制字符 / 外部域名一律拦截。（`Response::redirect()` 的白名单实际在 2.7.2 才接入，见 2.7.2 一节。）
- **文件上传绕过**：`checkFileSize()` 与 `Upload` 改用真实 `filesize()` 判大小（此前可被请求头伪造）；文件名剥离点号；`checkImage()` 做真实图片校验。
- **Markdown XSS**：协议过滤补上 `svg` 的 `data:` URI 拦截。
- **zip 解压炸弹**：解压图片按像素上限校验，防止解压炸弹耗尽内存。
- **入口环境变量化**：`FP_ENV` 由环境变量注入，默认 `production`；未显式开启时 trace 面板、异常栈、兜底路由全部关闭。

### 修复（功能）

- **`FastException` 尊重 HTTP 状态码**：异常可携带状态码（`new FastException($msg, 404)`），`showBug()` 按状态码输出并做 JSON 内容协商（`Accept: application/json` 时返回 `{"code":..,"msg":..,"data":null}`）；此前 401/403/404 一律渲染为 500 HTML。
- **`FastPHP` 方法不存在返回 404**：与「控制器不存在」语义一致（此前返回 500）。
- **`BelongsToMany::loadCount` TypeError**：中间表查询返回的是数组行而非模型，`valueOf()` 误用导致类型错误，改为直接从数组行取键与计数。
- **`destroyRaw()` 软删除分支失效**：逃生舱软删除缺少 `whereIn` 条件触发「无条件 update 拒绝」，且缺 `withTrashed()` 查不到已删记录，软删除静默不生效；两处补齐。
- **关联 `withCount` 聚合下推**：`HasMany` / `BelongsToMany` 的计数改为 `COUNT(*) + GROUP BY` 一次查询聚合，不再逐行查询。
- **点语法嵌套预加载**：`with('comments.article')` 支持点语法嵌套关联批量预载。
- **软删除 `withTrashed` / `rowCount` 判定**：软删除记录的删除与行数判定修正。
- **模型静态 `update()` / `destroy()` 走模型路径**：补充 `updateRaw()` / `destroyRaw()` 作为无模型实例的逃生舱。
- **PDO 安全基线**：查询统一真实预处理，标识符（表名/字段名）走白名单校验，不再字符串拼接。
- **配置加载跳过 `*.local.php`**：本地敏感配置不随包覆盖。
- **嵌套事务 DDL 校验**：事务中执行 DDL 前校验，避免隐式提交导致事务状态错乱。
- **缓存契约统一**：`has()` / `get()` 分离、`remember()` 基于 `has()`，redis/memcache/file 三种驱动行为一致。
- **`Session` / `Cookie` / `Throttle` / `Log` / `Response` / `Captcha` / `Image` / `Page` / `Request` / `Query` 等十余项修正**：空值、时区、计数、类型转换等细节缺陷一并修复。

### 变更

- 异常默认行为变化：抛 `FastException` 时 HTTP 状态码随异常携带，页面与接口的响应形态按内容协商区分，升级后如自定义错误页需注意状态码。
- 入口未定义 `FP_ENV` 时按 `production` 处理：开发期请在入口或服务器环境显式注入 `development`，否则 trace / 异常详情不输出。

### 测试

- 新增 `tests/relation_db_test.php`：真实 MySQL 关联测试，26 项断言，覆盖预载入、点语法、`withCount`、挂载/同步、软删除、逃生舱。
- `tests/security_fix_test.php` 补 10 项开放重定向拦截用例，共 24 项。
- 站点端到端：selftest 120/120、鉴权链路 24/24 全通过；PHP 7.3 / 8.2 语法检查各 156 文件 0 错误。

## 2.7.0 — 2026-12-17

验证器支持图形验证码。纯新增规则，老项目不改代码也能升级。

### 新增

- **`captcha` 验证规则**：`'captcha' => 'require|captcha'` 直接比对 `Captcha` 写进 session 的答案，通过即销毁；大小写不敏感，按 `config/captcha.php` 的 `ttl` 判过期，答案缺失同样失败。
- **`captcha:login_captcha`**：用规则参数指定 session 键，一页多个验证码互不干扰；不传参时读 `config/captcha.php` 的 `session`（默认 `fp_captcha`）。
- **空值也执行**：与 `token` / `require` 一样，字段留空直接失败；再叠 `require` 不冲突。
- 默认文案 `:field 验证码错误或已失效`，可用 `captcha.captcha` 键覆盖。
- 新增测试 `tests/captcha_validate_test.php`（14 项断言）：通过 / 重复提交 / 错误 / 空值 / 大小写 / 自定义键 / 过期 / 多码共存 / 自定义文案。

### 说明

- 不在验证器流程里仍可用 `captcha()->check($code)`，语义一致。
- 示例见[验证器 · 图形验证码](./basics/validate.md#图形验证码)与[验证码](./basics/captcha.md#验证规则)。

## 2.6.0 — 2026-12-16

运行时配置。纯新增能力，配置文件与业务代码都不用改。

### 新增

- **`config_set($key, $value = null, $remove = false)`**：在内存里覆盖任意配置项，支持点语法（`view.jump`）与数组批量写入，返回写入前的有效值；`$remove = true` 撤销覆盖、回落文件值。
- **`config_reset($key = null)`**：清空运行时覆盖；不传参清全部，传键只撤销指定项。
- `sc()` / `c()` / `config()` 读取时自动合并运行时覆盖层，优先级：运行时 > 应用 `config/` > 全局 `config/` > `common/config/` > 出厂默认。没调用 `config_set()` 时不做合并，性能与 2.5.0 一致。
- **Composer 包描述**：[`composer.json`](https://github.com/adiljant/fastphp/blob/main/composer.json) 补全为可发布形态——`type: project`，`require` 只有 `php >= 7.3` / `ext-json` / `ext-pdo`，`suggest` 列出 `mbstring` / `fileinfo` / `gd` / `pdo_mysql` / `redis` / `memcache`，`autoload.psr-4` 映射 `fast\`，`exclude-from-classmap` 排除 `bootstrap.php` / `FastPHP.php`，`archive.exclude` 剔除测试与文档。`composer dump-autoload -o` 注册 40 个类、无 PSR-4 告警。

### 变更

- `config()` 不再只是「只读入口」：被 `config_set()` 覆盖后能读到新值。不调用 `config_set` 时结果与 2.5.0 完全相同。

### 说明

- 已实例化的 `Upload` / `Captcha` / `Image` 不会回溯，仍用构造参数覆盖。
- CLI 同一进程连跑多条命令会残留覆盖，命令结束应 `config_reset()`。

详见[配置](./basics/config.md#运行时覆盖配置)。

## 2.5.0 — 2026-12-15

安全加固 + 新增数据库迁移、关联存在查询、访问限流等能力。业务代码无需改动即可升级；涉及安全默认值的变化见下文「变更」段。

### 修复（安全）

- `lang()` 语言包路径注入：cookie `fastphp_lang` 改为字母白名单（`[A-Za-z]{2,8}`），非法值回落 `zh`，杜绝任意文件包含（CVE 级修复，配合上传可造成代码执行）。
- Session cookie 安全属性全入口生效：`start_session()`、`set_session()`、`Captcha`、`Access` 与 `fast\Session` 门面统一应用 `config/session.php` 的 `HttpOnly` / `SameSite` / `Secure`（此前只有门面路径生效）。
- `Request::ip()` 默认只信 `REMOTE_ADDR`，伪造 `X-Forwarded-For` 无法绕过 IP 白名单 / 黑名单；新增常量 `FP_TRUST_PROXY`，部署在可信代理后面时显式开启。
- 验证器 `filemime` / `accept` 规则改为**以文件真实类型为准**（finfo / mime_content_type），伪造 `Content-Type` 无法绕过；无检测手段时才回退客户端上报类型。
- Markdown 协议过滤补上 `blob:` / `filesystem:` / `file:`。
- 演示控制器 `selftest` / `acl` / `media` 的 `upload`、`thumb` 只在开发环境（`FP_DEBUG`）开放，生产环境一律 404。
- `Response::download()` 保留（大文件建议自行流式输出）。

### 修复（功能）

- 软删除模型的静态 `destroy()` 此前是**物理删除**，现改为置 `delete_time`（与实例 `delete()` 语义一致）。
- `Session::flash()` 键名带前缀后与 `get()` / `has()` / `pull()` 不一致的问题修复。
- 控制器 / 模板里 `$this->layout()` 无参调用不再报 `ArgumentCountError`，改为返回当前布局。
- 错误处理分级修正：`E_WARNING` 记为 `warning` 而非 `error`；`@` 抑制的错误不再落盘；开发模式错误页正确输出 HTTP 500。
- 缓存驱动语义统一：redis 缺键返回 `false`、`MemcacheCacher::set()` 返回布尔；redis 过期时间不再被强制截断到 30 天（memcache 受协议限制仍为 30 天）。
- `templates/config.php`（出厂配置模板）补齐 `view` / `captcha` / `upload` / `image` / `markdown` / `session` / `cookie` 段，与 `fastphp/config.php` 对齐。
- PHP 8.4 兼容：消除隐式 nullable 参数弃用；CI 矩阵扩展到 7.3–8.4。

### 新增

- **数据库迁移**：`php cli.php migrate [rollback|status|refresh]`，迁移文件放 `app/migrations/`、`common/migrations/`，版本记录在 `fp_migration` 表；仓库自带演示数据迁移（建 cate / user / article / comment / tag / article_tag）。
- **关联存在查询**：`Model::whereHas('关联', 闭包)` / `Model::has('关联')`，底层 `Query::whereExists()` / `whereNotExists()`（四种关联均支持）。
- **断线重连**：MySQL 2006 / 2013 自动重建连接并重试当前 SQL 一次（事务中不重连），`Connection` 文档里承诺的能力这次真正落地。
- **密码助手**：`hash_password()` / `check_password()`（password_hash 封装）。
- **访问限流**：`fast\tools\Throttle` 与 `throttle_hit()` / `throttle_attempts()` / `throttle_clear()` 助手（文件存储，登录 / 验证码防刷）。
- **强制 HTTPS**：config `forceHttps`（或常量 `FP_FORCE_HTTPS`），HTTP 请求 301 跳转。
- **路由请求方法限制**：`router.php` 第三项支持 `'method' => 'post'` / `array('get','post')`（不匹配返回 405）。
- composer.json 增加 `autoload.psr-4`（`fast\` → `fastphp/`），与框架自带 autoload 共存。
- `public/nginx.htaccess`：Nginx 伪静态参考配置随包分发。

### 文档

- `security/practice.md` 改为真正的安全实践（此前与 `advanced/performance.md` 标题内容互换），新增 session/cookie、可信代理、filemime、限流、HTTPS、密码哈希等章节。
- 新增「附录 → 数据库迁移」页；`relation.md` 修正「嵌套预载」的说法并新增 whereHas 章节；CLI、路由、安装、部署、助手速查等页面同步更新。
- 修正 README 标题（2.3 → 2.4.0）与过时的测试项数。

## 2.4.0 — 2026-12-14

提示页可换模板，`templates/` 目录下的页面模板统一成一套设计语言。

### 新增

- `$this->success()` / `$this->error()` 页面模式改为渲染 `fastphp/templates/jump.php`：成功绿色图标、失败红色图标、3 秒倒计时自动跳转、「立即前往」/「返回上一页」按钮；接口模式（AJAX / `Accept: application/json` / `FP_AUTO_DISPLAY = false`）行为与输出完全不变。
- 配置项 `view.jump`（`config/view.php`）：提示页模板路径，`null` 用内置模板，支持绝对路径与相对站点根的路径；模板文件不存在时回落到内置极简页，不会白屏。
- `fastphp/templates/_base.php`：页面模板公共设计令牌（浅灰底、白卡片、14px 圆角、细边线、统一字体栈、深色模式）。

### 变更

- `500.php`、`error.php`、`debug.php`、`trace.php` 统一到同一套视觉；`trace.php` 改为三列卡片 + 胶囊入口，窄屏自适应。
- `error.php` 不再裸输出：`systemErrors` 解析失败有兜底，消息、文件、SQL 全部 `htmlspecialchars`，并显示错误级别名称（如「警告 E_WARNING」）。
- `debug.php` 补上异常类名与调用栈（前 6 帧），消息与栈均转义。

## 2.3.0 — 2026-12-14

新增 `common/` 公共应用：多应用共用的控制器基类、模型、验证器、中间件、命令、语言包、配置与函数，放在 Web 根之外，不对应任何 URL。

### 新增

- **公共应用目录 `common/`**：`common/controller`（公共控制器基类）、`common/model`、`common/validate`、`common/middleware`、`common/command`、`common/lang`、`common/config`、`common/functions.php`（存在即自动载入）。
- 常量 `FP_COMMON`（默认 `<站点根>/common`，入口可预定义覆盖）。
- 自动加载支持 `common\controller\X`、`common\model\X`、`common\validate\X`、`common\middleware\X`、`common\command\X` 以及 `common\Xxx`。
- `model('X')`、`validate('X')` 在应用目录找不到时自动回落到 `common/model`、`common/validate`（应用同名优先）。
- `lang()` 合并公共语言包：先 `common/lang`，再应用 `lang/`，同键应用覆盖。
- 配置多一层：出厂默认 < `common/config` < 站点根 `config/` < 应用 `app/config/`。
- `php cli.php list` 同时扫描 `common/command`，与 `app/command` 同名时应用优先。
- `create_app()` 首次运行时同时生成 `common/` 骨架。

### 变更

- `common` 为路由保留名：访问 `/common`、`/common/index`、`/common/controller/base` 一律 404，开发环境也不会回退成首页。
- 文档新增「公共应用 common」页；配置章节的层级说明由三层改为四层。

### 兼容性

- 项目里没有 `common/` 时，自动加载、配置合并、语言包全部按 2.2.0 的行为运行，不需要改任何代码。

## 2.2.0 — 2026-12-14

Web 根目录改为 `public/`：入口、静态资源、上传目录全部收进去，框架、配置、应用目录移到 Web 根之外，浏览器访问不到。业务代码不用改，部署时把站点根指到 `public/` 即可。

### 变更（破坏性）

- **站点根改为 `public/`**：`index.php` → `public/index.php`，`admin/index.php` → `public/admin/index.php`，`api/index.php` → `public/api/index.php`；根 `.htaccess`、`favicon.ico` 一并移入。
- **`statics/` → `public/static/`**：模板里 `/statics/...` 的引用改成 `/static/...`，trace 面板已同步。
- **上传 URL 前缀**：`config/upload.php` 默认 `urlPath` 由 `/public/upload` 改为 `/upload`（文件仍落在 `<根>/public/upload`，`savePath` 仍是相对项目根的 `public/upload`）。
- **session 目录**：默认从 `./sessions` 改为 `<根>/storage/sessions`，不再落在 Web 根里。
- 入口里的 `include` 改为 `__DIR__.'/../fastphp/FastPHP.php'`，不再依赖当前工作目录。
- 三个入口的伪静态规则：`public/.htaccess` 先把 `/admin/*`、`/api/*` 分流到各自入口，再兜底到 `index.php`。

### 新增

- 常量 `FP_WEB_ROOT`（Web 根）、`FP_APP_NAME`（当前应用名）；`FP_ROOT` 提前到 `FP_IN` 之后定义，session 默认路径依赖它。
- 应用目录推导规则：`public/index.php` → `<根>/app`；`public/<应用名>/index.php` → `<根>/<应用名>/app`；入口仍在项目根的旧布局继续按入口同级 `app/` 处理。

### 修复

- 根入口注释里的版本还是 `2.0.0`、`@link` 还是 `http://www.FastPHP.com`；调试页与错误页的 "power by FastPHP.com" 链接改为官网。
- 常量表里 `FP_CONTROLLER` 的默认值误写成 `controllers`（实际是 `controller`）。
- 入口用相对路径 `include '../fastphp/FastPHP.php'`，换工作目录就失效。

### 清理

- 删除历史版本备份与运行产物：`legacy_1.2.2/`、`FastPHP-2.0.0-docs/`、`FastPHP-2.0.0-framework/`、旧版 zip、`sessions/`、`storage/`、`storage_php_server.*`。

## 2.1.2 — 2026-12-14

复核补丁：修掉多入口（`admin/`、`api/`）与错误页里残留的老问题，业务代码同样不需要改。

### 修复

- **多入口站点根取错**：控制台入口（如 `admin/index.php`）启动时把 `FP_ROOT` 定成了入口所在目录，
  导致读不到站点根 `config/`，`init_config()` 还会在 `admin/`、`api/` 里各生成一套 `config/`。
  改为 `FP_ROOT = dirname(FP_IN)`（框架目录的上级），全局配置、日志、session、上传目录在多入口下统一。
- **多应用目录还是 1.x 结构**：`admin/app/controllers/`（复数）与 `app/router.php` 占位文件在 2.x 没有对应机制，
  这两个入口实际访问是 404。改为 `controller/`（单数）+ `namespace app\controller;`，控制台入口可正常渲染示例页，接口入口正常返回 JSON。
- **全局配置登记了应用级中间件**：`config/app.php` 默认写 `app\middleware\Debug`，而该类的文件属于某个具体应用，
  其它应用（admin / api）启动即报「中间件不存在」。全局默认改为留空，中间件由各应用在 `应用目录/config/app.php` 里登记。
- **错误页与调试页残留 phpGrace 时期的类名**：`pg-title` / `pg-content` / `pg-wrap` / `pg-copy-right` 改为 `fp-*`，
  文档站首页卡片的 `pg-cards` / `pg-card` 同步改名。
- **CI 长期红灯**：`config_dir_test` 依赖未入库的 `app/config/` 夹具（CI 检出后为空）、`facade_test` 把表前缀写死成 `fp_`、
  `log_test` 里还留着 `D:/phpgrace/...` 绝对路径；测试改为自建临时夹具 / 与配置比对 / 用 `FP_IN`，CI 测试步骤也改为汇总全部失败而不是首个失败就退出。
- **`docs/README.md` 死链**：链接写成 `docs/FastPHP-2.x-*.md`，实际指向 `docs/docs/*`；根 `README.md` 文档表里 API 文档与升级计划两行挤在一行。

### 变更

- 源码注释里的 `@version` / `@link` 统一为 2.1.2 与 <https://fastphp.hawaskar.com>（`fastphp/FastPHP.php` 原为 1.2.2）。
- 三份手册改名为 `FastPHP-2.x-*.md`（内容早已是 2.x，文件名带 2.0 会误导），引用同步更新。

### 新增

- `tests/multi_app_test.php`：16 项断言，覆盖三入口共存、`FP_ROOT` 与入口位置无关、子应用不生成自带 `config/`、三个入口的页面/接口输出。

## 2.1.1 — 2026-12-13

上线运维补齐：出错查得到、环境一处切换、定时任务有入口。业务代码不需要改。

### 新增

- **日志器** `fast\Log`：`debug / info / notice / warning / error / critical` 六个级别，`Log::exception($e)` 记录异常类、文件行号与前 5 层调用栈；按天写 `storage/logs/日期.log`，一条日志一行，配置见 `config/log.php`（开关 / 最低级别 / 目录 / 单文件 / 保留天数）。配套助手函数 `log_info()`、`log_warning()`、`log_error()`。
- **生产 500 页** `fastphp/templates/500.php`：中性文案 + 请求编号，不暴露堆栈；可用 `app/views/error/500.php` 覆盖。
- **CLI 入口** `cli.php` + `fast\Cli`：`app/command/` 下的类自动发现，支持 `list`、`help`、`version` 与自定义命令，参数原样透传，退出码可用于 crontab / CI；示例命令 `app/command/Hello.php`。
- **`FP_ENV` 环境开关**：入口写 `define('FP_ENV', 'development')` 或 `'production'`，`FP_DEBUG`、`FP_SHOWERROR` 自动推导，仍可显式定义常量覆盖（老入口文件不用改）。

### 变更

- 三个入口文件不再硬编码 `FP_DEBUG` / `FP_SHOWERROR`，统一由 `FP_ENV` 推导。
- 生产环境 `routeFallback` 自动关闭：不存在的控制器/方法返回真 404；确需打开时在入口 `define('FP_ROUTE_FALLBACK', TRUE)`。
- `php index.php` 在命令行下执行会提示改用 `php cli.php`，不再输出欢迎页 HTML。
- CI 矩阵增加 PHP 7.3，与文档声明的版本下限一致。

### 修复

- `FP_SROOT` 读取 `$_SERVER['PHP_SELF']` 前增加 fallback，CLI 与精简环境不再出现未定义下标。
- Web 入口增加 `\Throwable` 捕获：`Error` 和其他非 `FastException` 异常也走统一 500 页与日志。
- 错误处理器与 shutdown 对同一位置、同一消息只记一次日志，避免重复落盘。
- `config_scaffold_test` 改为按模板目录计数，新增配置文件不再导致断言失败。

### 安全

- 生产模式下异常信息只进日志，页面仅展示请求编号；`request_id` 同时出现在 500 页与日志，便于对号排查。

## 2.1.0 — 2026-12-13

生产硬化版本：不新增语法糖，只补上「上线前必须有的东西」。

### 新增

- **中间件**：`middleware_pipeline()` / `middleware_resolve()`，支持全局、按控制器分组、按「控制器/方法」、`router.php` 第三项四种注册位置；中间件可返回 `Response` 或字符串直接短路，控制器与视图不再执行。
- **示例中间件** `app\middleware\Debug`：给响应加 `X-FastPHP-Time` 头，已在全局配置注册。
- **慢 SQL 日志**：`config/db.php` 的 `slowSql`（毫秒）超过阈值写 `storage/logs/slow.log`，含耗时、状态、SQL 与错误信息。
- **Composer 互操作**：三个入口文件在进入框架前按需加载 `vendor/autoload.php`，与框架自带 autoload 共存。
- **CI**：`.github/workflows/ci.yml`，PHP 7.4 / 8.0 / 8.2 矩阵，语法检查 + 全部单元测试。

### 变更

- `Cache::remember()` 增加防击穿锁：同一键同时只有一个进程回源，其余请求短等后复用结果，等待超时降级为阻塞抢锁（第 4 个参数 `$wait`，默认 2 秒）。
- `tests/config_scaffold_test.php` 补齐 `FP_MODEL` 常量断言；`tests/middleware_test.php`、`tests/cache_test.php`、`tests/slow_sql_test.php` 新增。

### 移除

- 旧命名空间 `FastPHP\*` 的自动重定向与 `class_alias`（`FastPHP\tools\Xxx` 不再可用）。
- 复数目录 `app/controllers`、`app/models`、`app/validators` 的查找路径，以及 `fastphp/models` 目录。
- 验证器解析里 `XxxValidate` 后缀候选：类名一律不带后缀，`class User extends Validate` 就是终态。

### 变更（架构）

- `fast\tools\Db` 更名为 `fast\tools\Table`：`fast\Db` 是静态门面，`Table` 是 `db()` 返回的单表查询实例，两个名字不再混淆。
- `functions.php`（971 行）拆为 `bootstrap.php` / `autoload.php` / `helpers.php`，原文件只保留聚合 `require`，对外行为不变。
- `Controller.php`（434 行）拆为 4 个 trait：`fast\tools\traits\Render`（display/assign/fetch）、`Respond`（json/success/error/redirect…）、`Cache`（cache/clearCache…）、`Guard`（validate/request/鉴权），基类只留状态与初始化。

### 修复

- `public/upload/` 目录补 `.htaccess` 与 `index.html`：禁止上传目录里的 PHP 等脚本被执行，禁止目录列举（Nginx 等价配置写在文件注释里）。
- `fastphp/Session.php` 启动会话前设置 Cookie 安全属性：`HttpOnly`、`SameSite=Lax`（可配）、`path=/`、`secure`（HTTPS 下自动开启），配置项在 `config/session.php`。
- `functions.php` 的 autoload 与 `create.php` 的目录常量改为按需回退，CLI 或精简测试环境下不再因 `Undefined constant` 直接 500。
- `.gitignore` 不再跟踪 `app/caches/` 与 `public/upload/` 的运行时产物（保留两个防护文件），测试结束自动清空缓存目录。

## 2.0.0 — 2026-12-12

FastPHP 的第一个独立版本，基于 phpGrace 1.2.2 重写。保留 1.x 的传统宗旨与风格（纯原生 PHP、零依赖、无 Composer、单文件入口），在此之上重建数据层、视图层与安全层。

### 新增

**数据层**

- `fast\tools\Connection`：PDO 连接池、事务、savepoint、断线重连。
- `fast\tools\Query`：链式查询构造器，全参数绑定，支持 `where` 数组 DSL、`field`、`join`、`group`、`having`、`order`、`limit`、子查询、`paginate`。
- `fast\tools\Database`：门面入口，`Database::table()` / `Database::transaction()`。
- `fast\tools\Model`：模型基类，自动识别表名与主键，`find` / `select` / `update` / `save` / 批量写入。
- 模型静态入口对齐 ThinkPHP：`create` / `get` / `all` / `destroy` / `saveAll`，`destroy` 对软删除模型自动改走软删除。
- 模型定义项补齐：`$name`（表名推导）、`$field`（字段中文名）、`$type`（类型转换，优先于 `$casts`）、`$append`（输出追加访问器字段）、`$allowWrite` 与 `allowField()`（写入白名单）、`$autoValidate`。
- 四种关联：`HasOne`、`HasMany`、`BelongsTo`、`BelongsToMany`，支持 `with` 预载入与 `withCount`。
- `fast\tools\Collection`：数据集对象，链式 `map` / `filter` / `pluck` / `toArray`。

**Markdown 解析**

- 新增 `fast\tools\Markdown`：纯原生 PHP，无第三方依赖，覆盖标题（含 `===`/`---` 式）、段落、强调、行内/围栏/缩进代码、引用（可嵌套）、有序/无序/任务列表（可嵌套）、表格对齐、链接与图片、自动链接、分割线、反斜杠转义。
- 默认把 HTML 全部转义，链接过滤 `javascript:` / `vbscript:` / `data:`（图片保留 `data:image/...`），数字实体伪装的协议同样拦截；`allowHtml` 显式开启才原样输出。
- 提供 `parse()` / `html()` / `toc()` / `excerpt()` / `plain()` / `option()` / `Markdown::css()`；`toc()` 复用 `parse()` 收集的标题，`excerpt()` 按 UTF-8 字符截断。
- 标题 id 支持 `slug`（默认，中文保留、重复加序号）/ `number` / `none`，可配前缀；代码块可带 `language-xxx`，`highlight` 开启时 PHP 走 `token_get_all()`，JS/TS/SQL/Python 走关键字表。
- 新增 `config/markdown.php`（全局）与 `app/config/markdown.php`（覆盖）、`markdown($config = array())` 助手；`init_config()` 首次生成时同步产出该模板。
- 新增博客示例 `Blog` 控制器 + `app/data/posts/*.md` + 列表/详情视图，`?pathInfo=blog` 可直接查看。

**配置系统**

- 改为 ThinkPHP 的目录约定：`config/`（站点根）每个文件管一段 —— `app` / `db` / `cache` / `view` / `access` / `captcha` / `upload` / `image`，对所有应用有效；应用 `<应用目录>/config/` 同名键覆盖全局。
- 合并顺序：`fastphp/config.php`（出厂兜底）→ `config/`（全局）→ `app/config/`（应用），逐层 `array_replace_recursive`。
- 新增 `config($key)` 助手，支持点语法：`config('db.host')`、`config('routeFallback')`；`sc()` / `c()` 保持原写法，三者读同一份结果。
- `init_config()` 在全局 `config/` 缺失时从 `fastphp/templates/config/` 生成；`create_app()` 改为生成 `app/config/` 目录。
- 兼容早期单文件 `app/config.php`：先读单文件，再读目录，目录同名键优先。

**媒体处理**

- `fast\tools\Captcha`：PNG 图形验证码，答案写 session，`check()` 默认校验即销毁，支持 `ttl` 过期、自定义字符集与字体；CLI 环境自动降级为进程内缓存。
- `fast\tools\Upload`：接管 `$_FILES`，按「错误码 → 大小 → 扩展名 → 真实 MIME → 图片二次校验 → 目录 → 同名 → is_uploaded_file」逐层校验后落盘，返回 `url` / `path` / `absolute` / `name` / `ext` / `size` / `mime` / `md5`。
- `fast\tools\Upload::one()` 单字段、`upload()` 全字段（含 `name[]` 多文件自动展开）。
- `fast\tools\Image`：缩放、裁剪、旋转、圆角/正圆、文字水印、图片水印，全部返回 `$this` 支持链式调用。
- 随框架字体 `fastphp/tools/fonts/auxin.otf`，验证码与水印共用，可自定义。
- 助手函数 `captcha()` / `upload()` / `image()`。
- 三个类的默认配置写进 `config/captcha.php` / `config/upload.php` / `config/image.php`，应用 `app/config/` 可覆盖；
  构造时传入的数组只覆盖本次，优先级 `传参 > 应用 config/ > 全局 config/ > 出厂默认`。
- `Captcha::option()` / `Upload::config()` / `Image::option()` 读取当前生效值。
- 示例控制器 `app/controller/media.php`：`media/captcha` 出图、`media/upload` 接收上传、`media/thumb` 图片处理。

**请求与校验**

- `fast\tools\Request`：单例，`param` / `get` / `post` / `file` / `header` / `ip` / `isAjax` / `isPost`。
- `fast\tools\Response`：`json` / `redirect` / `download` / 状态码与响应头。
- `fast\tools\Validate`：规则式验证器，中文环境按**字符**计长度，`scene` 场景、`message` 自定义消息。
- 验证器按 ThinkPHP 实现：`$rule` / `$message` / `$field` / `$scene` 四个属性，`$field` 支持 `:field` / `:attribute` 两个占位。
- 控制器与全局 `validate($data, 'User.add')` 点号语法：前半段验证器名，后半段场景名，失败抛 `ValidateException`（带 `getErrors()` / `getData()`）。
- 动态规则：`only()` / `remove()` / `append()`；`Validate::extend()` 注册自定义规则。
- 内置规则补齐到 ThinkPHP 全集：`requireIf` / `requireWith` / `accepted` / `activeurl` / `ipv4` / `ipv6` / `macaddr` / `dateFormat` / `chs` / `chsAlpha` / `chsAlphaNum` / `chsDash` / `lower` / `upper` / `space` / `graph` / `cntrl` / `xdigit` / `notIn` / `file` / `image` / `fileExt` / `fileSize` / `fileMime` / `accept` / `token`。
- 路由验证：`app/router.php` 的第三项支持 `'validate' => 'User.login'`，失败返回 422。
- 表单令牌：`token()` / `token_field()` / `Request::token()`，配合 `token` 规则使用，存 session 的 `__token__`。
- `ValidateException`：验证失败统一异常，`catch` 后取全部错误。
- 模型内验证：定义 `$rule` / `$message` / `$scene` 后，`save()` / `create()` 自动校验，`$autoValidate = false` 可关闭。

**安全**

- `fast\tools\Access`：基于用户组的权限控制，支持 `post.add`、`post.*`、`*` 通配，IP 白/黑名单（含 `10.0.0.0/8` 网段），CSRF token（有效期、一次性）。
- 字段名白名单 + `JSON_HEX_*` 转义，堵掉表格渲染处的存储型 XSS。

**视图层**

- `fast\tools\View`：纯原生 PHP 的布局与模板继承，`layout` / `section` / `start` / `stop` / `part`，逐层套布局（最多 10 层，防循环），`Closure::bind` 保持模板里 `$this` 仍是控制器。
- 布局可在 **全局配置与分组配置** 里开启（`view.layout`），四级优先级：模板 `$this->layout()` → 控制器 `$layout` → 应用 `config/view.php` → 全局 `config/view.php`。
- `fetch($tpl, $withLayout)`：第二参 `false` 可只渲染模板、不套布局，便于 AJAX 片段。

**命名空间与门面类**

- 框架统一 `fast\` 根命名空间：工具层 `fast\tools\*`；`fast\Controller`、`fast\Model` 是顶层实体类（`fastphp/Controller.php`、`fastphp/Model.php`），`FastPHP.php` 用 `class_exists + class_alias` 保留全局 `Controller` / `Model` 兼容。
- 新增四个门面类：`fast\Session`、`fast\Cookie`、`fast\Cache`、`fast\Db`，静态调用，分别读 `config/session.php`、`config/cookie.php`、`config/cache.php`、`config/db.php`。
- `Session` 支持 `set/get/has/delete/pull/flash/all/clear/regenerate/destroy/start/started`；`flash` 写入的数据在 `get()` 读到后自动清除（与 ThinkPHP 一致）。
- `Cookie` 支持 `set/forever/get/has/delete/clear`，`expire` 支持「0 会话级 / 秒数 / 时间戳」三种写法；`headers_sent()` 时跳过 `Set-Cookie` 但仍同步 `$_COOKIE`。
- `Cache` 支持 `store/get/set/has/delete/clear/inc/dec/remember`，键名自动加 `cache.pre` 前缀。
- `Db` 提供 `name/table/query/execute/fetchAll/fetchOne/transaction/startTrans/commit/rollback/lastInsertId/getConfig/getTablePrefix`，其余方法 `__callStatic` 透传到连接对象。
- 顶层别名：`fast\Validate`、`fast\Request`、`fast\Response`、`fast\View`、`fast\Image`、`fast\Captcha`、`fast\Markdown`、`fast\Upload` 等无需建文件即可使用；自动加载在顶层文件缺失时回退 `fast\tools\Xxx` 并注册别名。
- 应用目录统一单数：`app/controller`（`app\controller\*`）、`app/model`（`app\model\*`）、`app/validate`（`app\validate\*`）；新增 `app/controller/Base.php`（`extends fast\Controller`），业务控制器统一 `extends Base`。
- 自动加载兼容旧 `FastPHP\tools\Xxx` 前缀与旧复数目录 `controllers` / `models` / `validators`，老项目可直接跑。
- 新增 `config/session.php`（`prefix` / `autostart`）与 `config/cookie.php`（`prefix` / `expire` / `path` / `domain` / `secure` / `httponly`）；`create_app()` 生成的全局配置模板同步到 11 个文件。

**基础设施**

- 入口同级 `app` 目录，`app` / `admin` / `api` 三个入口各有一套配置与代码，天然隔离。
- `routeFallback` 开关：控制器/方法不存在时，可选择静默回退或老实 404。
- 自动加载改为三级回退（`类名.php` → 首字母小写 → 全小写），Linux 下也成立。
- 错误处理器分级：通知级只记日志、不打断渲染，致命级才出错误页。

### 变更

- **命名全面对齐 ThinkPHP**：类名驼峰首字母大写；函数全小写加下划线；方法小驼峰；常量全大写加下划线。
- **类名去掉后缀**：`Index extends Controller`、`Article extends Model`、`User extends Validate`，文件名与类名一致，不再带 `Controller` / `Model` / `Validate`。
- **基础类改名**：`FastException`、`Controller`、`Model`、`Validate`、`Query` 等统一到 ThinkPHP 风格。
- **常量前缀 `PG_` → `FP_`**，框架内不再出现 grace 字样。
- `c()` 与 `sc()` 行为统一：都返回「框架默认 + 入口配置」的合并结果（1.x 的 `c()` 只读应用配置）。
- `FP_POST_FILTER` 默认由 **开** 改为 **关**：不再对 `$_POST`/`$_GET` 做破坏性字符替换，改为输出时转义。
- `FP_PATH` 默认值改为**入口同级 `app`**（原为 `./app`，相对当前工作目录，多入口下会串）。
- `model()` 查找顺序改为 `app/model` **优先**，`fastphp/models` 回落，并支持传全限定类名。
- 命名空间根由 `FastPHP\` 改为 `fast\`：业务侧 `app\controller` / `app\model` / `app\validate`，框架侧 `fast\tools\`；`use fast\Validate; use fast\Model; use fast\Controller;` 等写法可直接使用。
- 应用目录 `controllers` / `models` / `validators` 单数化为 `controller` / `model` / `validate`。

### 修复

- `tools/db.php` 内 `FastException` 与 `Exception` 缺前导 `\`，异常路径直接 Fatal、`catch` 捕获不到。
- `tools/db.php` 构造函数写 `$this->pdo_obj` 与属性声明不一致，取不到 PDO。
- `tools/db.php` 聚合函数在无 `where` 时空指针。
- `tools/page.php` 把字符串 `'FP_SUFFIX'` 当布尔用，分页链接后缀永远走错分支。
- `FastPHP.php` 4 处「可选参数在必填参数之前」，PHP 8 报 Deprecated。
- `getDefaultVal()` 未转义直接拼 HTML，存在存储型 XSS。
- `redisCacher` 的 `$pre` 未声明（PHP 8.2 动态属性 Deprecated），`clearCache()` 用 `keys *` 阻塞，改 `scan` 迭代。
- `model()` 硬编码命名空间 `FastPHP\models`，`app/model` 下的模型找不到。
- `memcacheCacher` 单例漏 `return self::$cacher`，每次新建连接。
- `fileCacher` 非原子写，并发下可能读到半个文件，改为临时文件 + `rename()` + `LOCK_EX`。
- `setSession` / `removeSession` 缺 `session_status()` 守卫，CLI 或已输出场景报 warning。
- 脚手架会覆盖站点自己的 `.htaccess`。
- 中文长度校验按字节算，`max` 误判，改为按字符计。
- 接口入口的 JSON 被 trace 面板的 HTML 尾巴污染。

### 移除

- 1.x 的全部函数别名，不做双轨兼容。
- 全部旧框架缩写前缀命名：耗时统计、cookie 读写的四个函数统一为 `cost()`、`set_cookie()`、`get_cookie()`、`remove_cookie()`；入口目录变量改为 `$entryDir`；CSRF 的 session 键与查询构造器的子查询别名改用 `fp` 前缀。
- 控制器、模型、验证器类名上的 `Controller` / `Model` / `Validate` 后缀。

### 升级提示

从 1.2.2 升级请按[从 1.2.2 升级](./appendix/migrate.md)逐条核对，重点有三处会被忽略的语义变化：`FP_POST_FILTER` 默认值、`FP_PATH` 默认值、`model()` 查找顺序。

## 1.2.2 — 历史版本

上一代 phpGrace 的最后一个版本，仅作迁移基线保留，不再维护。差异与升级步骤见[从 1.2.2 升级](./appendix/migrate.md)。
