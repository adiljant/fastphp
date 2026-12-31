---
title: 下载 FastPHP
sidebar_position: 11
---

# 下载 FastPHP

当前稳定版 **2.7.4**（2026-12-31）。要求 PHP 7.3 及以上；框架本身零依赖，用数据库时才需要 `pdo_mysql`。

## 1. 本地下载（立即可用）

| 文件 | 内容 | 大小 |
| --- | --- | --- |
| [FastPHP-2.7.4-framework.zip](/download/FastPHP-2.7.4-framework.zip) | 纯框架（审计修复版）：`public/`（入口 + 静态 + 上传）+ `fastphp/` + 公共应用 `common/`（含 `migrate` 命令与演示迁移）+ 最小 `app` 骨架 + `admin`/`api` 多应用示例 + `cli.php` | 234.4 KB / 143 个文件 |
| [FastPHP-2.7.4-docs.zip](/download/FastPHP-2.7.4-docs.zip) | 文档库 Markdown：开发手册 / API / 更新日志 / 变更记录（已同步 2.7.4 修复说明） | 434.7 KB / 54 个文件 |

校验值（SHA256）：

```text
framework  940fe2bad60ac4e2997e86dfee1cbeb52dad939544191b2816e5ba4161cd0f50
docs       f221ab64eb6f8102b56985fd32388448fd0c3727e2375ad7bd6b4f178a7bb0b6
```

下载后核对：

```bash
# Windows PowerShell
Get-FileHash .\FastPHP-2.7.4-framework.zip -Algorithm SHA256

# macOS / Linux
shasum -a 256 FastPHP-2.7.4-framework.zip
```

解压后就是这样：

```text
你的站点/
├── public/          Web 根目录（站点只指到这里）
│   ├── index.php    入口
│   ├── admin/       后台入口（/admin/）
│   ├── api/         接口入口（/api/）
│   ├── static/      静态资源
│   └── upload/      上传目录（含禁执行防护）
├── cli.php          命令行入口（php cli.php list）
├── common/          公共应用：控制器基类 / 模型 / 验证器 / 命令 / 语言包 / 配置（不对外访问）
├── fastphp/         框架核心（命名空间 fast\*）
├── config/          全局配置（db / app / cache / view / session …）
├── app/             主应用：controller / model / validate / middleware / command / views / config
├── admin/app/       后台应用
└── api/app/         接口应用
```

把站点根目录指到 `public/`，访问 `/` 就能看到欢迎页，后台 `/admin/`，接口 `/api/`。

## 2. GitHub

```bash
git clone https://github.com/adiljant/fastphp.git
```

## 3. Gitee（国内更快）

```bash
git clone https://gitee.com/adiljant/fastphp.git
```

## 4. Composer

框架零强制依赖，正常使用不需要 Composer。仓库根的 `composer.json` 声明包名 `adiljant/fastphp`、`type: project`，运行依赖只有 `php >= 7.3`、`ext-json`、`ext-pdo`。

只用 Composer 管第三方包时，入口文件会自动加载 `vendor/autoload.php`（见[安装](/docs/getting-started/install)）。想让 Composer 也认识 `fast\` 命名空间，框架仍放项目根：

```json
{
    "autoload": {
        "psr-4": { "fast\\": "fastphp/" }
    }
}
```

```bash
composer dump-autoload -o
```

整包引入（未登记 Packagist，用 VCS 仓库；已打 `v2.7.0` 标签，可直接写 `^2.7`）：

```bash
composer config repositories.fastphp vcs https://github.com/adiljant/fastphp
composer require adiljant/fastphp:^2.7
```

## 版本与要求

| 项目 | 2.7.4 |
| --- | --- |
| 发布日期 | 2026-12-31 |
| PHP | >= 7.3，推荐 8.0+ |
| 必需扩展 | `ext-json`、`ext-pdo`（PHP 8 默认开启）；数据库另需 `pdo_mysql` |
| 可选扩展 | `mbstring`（多字节截取）、`gd`（验证码 / 水印缩略）、`fileinfo`（上传真实 MIME）、`redis` / `memcache`（对应缓存驱动） |
| 许可 | Apache-2.0 |

## 包里有什么

- `fastphp/`：引导与常量、路由、`Controller` 基类、`Query` / `Model` / `Relation` / `Collection` / `Request` / `Response` / `Validate` / `Access`、三种缓存驱动、分页、视图引擎（`View`：布局 / 区块 / 片段）、文件日志 `Log`、命令行分发 `Cli`
- `app/`：最小骨架，一个 `Index` 控制器、欢迎页、示例命令 `app/command/Hello.php`
- `cli.php`：命令行入口，定时任务、数据迁移走这里
- `access.sql`：Access 权限表建表脚本（`user` / `usergroup` 两张表 + 默认组与管理员），直接导入即用
- `config/log.php`：日志配置，错误与异常默认写 `storage/logs`
- `MANIFEST.txt`：逐文件记录 SHA256 前 16 位与字节数，可逐项核对

## 升级注意

从 1.2.2 升到 2.0 见 [从 1.2.2 迁移](/docs/appendix/migrate)。2.7.4 为审计修复版：修复 `forceHttps` 配置失效、`$baseMethods`/`$authRules` 大小写绕过、`Throttle` 并发竞态、CSRF 过期校验、`RedisCacher::del()` 兼容、`0777` 目录权限等 6 项高危与 13 项中危问题（升级只需替换 `fastphp/` 与 `common/command/Migrate.php`，详见[更新日志](/docs/changelog)）。2.7.3 新增根目录 `access.sql`（`usergroup` / `user` 建表与初始数据，导入即用），文档补完整建表与登录示例；升级只需替换 `fastphp/`，业务代码不用动。2.7.2 是二轮审计整改版：新增 `fast\tools\Url` 统一收敛跳转与 Host 校验（同源判断优先认 `siteHost` / `FP_SITE_HOST`），修复 `@` 抑制仍进日志、`FP_SROOT` 路径信息 XSS、`Query` 函数 / 括号分支注入、`Response::redirect()` 漏接白名单、`forceHttps` 伪造 `X-Forwarded-Proto` 绕过、`traits\Cache` 旧契约、`remove_cookie()` 丢 `SameSite` / `Secure`、固定文件名日志被 `clean()` 清空、500 模板不认 `$title`、JSON 请求下非 `FastException` 错误输出 HTML 等问题；升级只需替换 `fastphp/`，业务代码不用动。2.7.1 是全量安全与缺陷修复版：缓存路径穿越、开放重定向、上传大小伪造、会话固定、Markdown SVG XSS、解压炸弹等安全项全部加固，`FastException` 现在携带真实 HTTP 状态码，「方法不存在」改返回 404，关联 `withCount` 与软删除逃生舱修复；升级只需替换 `fastphp/`，业务代码不用动，但需注意异常状态码与 `FP_ENV` 默认值两处行为变化（详见[更新日志](/docs/changelog)与[安全实践](/docs/security/practice)）。2.7.0 只给验证器加了 `captcha` 规则：`'captcha' => 'require|captcha'` 直接校验图形验证码，升级只需替换 `fastphp/`，已有验证器与业务代码不用动。2.6.0 只新增运行时配置 `config_set()` / `config_reset()`：不改配置文件、在当前请求内临时覆盖配置，`sc()` / `config()` 立即读到新值；升级只需替换 `fastphp/`，`config/` 与业务代码不用动。2.5.0 是安全加固版：`lang()` / `filemime` / `Request::ip()` / Markdown 协议过滤都收紧了默认行为（详见「安全实践」），并新增 `php cli.php migrate` 数据库迁移、`has()` / `whereHas()` 关联存在查询、`Throttle` 限流；老项目升级只需注意「可信代理」与「自定义 language cookie」两处。2.4.0 把提示页改成模板渲染：`success()` / `error()` 页面模式走 `fastphp/templates/jump.php`，可用 `config/view.php` 的 `jump` 键替换，接口模式行为不变，业务代码不需要改；2.3.0 只加了 `common/` 公共应用（没有该目录时行为与 2.2.0 完全一致）；2.2.0 补了日志、500 页、CLI 与环境开关，入口文件建议把 `FP_DEBUG` / `FP_SHOWERROR` 换成一行 `define('FP_ENV', 'development')`。2.0 不保留旧类名与旧函数别名：`class indexController`、`articleModel::find()`、`grace_post()` 这类写法会直接报错，必须改成 `class Index extends Controller`、`Article::find()`、`post()`。

## 关于仓库与官网

- 官网：<https://fastphp.hawaskar.com>
- GitHub：<https://github.com/adiljant/fastphp>
- Gitee：<https://gitee.com/adiljant/fastphp>（国内访问更快）
- 作者：adiljan
- Composer：包名 `adiljant/fastphp`，未登记 Packagist；见上文第 4 节，或直接用 zip / Git 方式。
