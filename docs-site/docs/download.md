---
title: 下载 FastPHP
sidebar_position: 11
---

# 下载 FastPHP

当前稳定版 **2.4.0**（2026-12-14）。要求 PHP 7.3 及以上；框架本身零依赖，用数据库时才需要 `pdo_mysql`。

## 1. 本地下载（立即可用）

| 文件 | 内容 | 大小 |
| --- | --- | --- |
| [FastPHP-2.4.0-framework.zip](/download/FastPHP-2.4.0-framework.zip) | 纯框架：`public/`（入口 + 静态 + 上传）+ `fastphp/` + 公共应用 `common/` + 最小 `app` 骨架 + `admin`/`api` 多应用示例 + `cli.php` | 193.0 KB / 137 个文件 |
| [FastPHP-2.4.0-docs.zip](/download/FastPHP-2.4.0-docs.zip) | 文档库 Markdown：开发手册 / API / 更新日志 / 变更记录 | 367.7 KB / 52 个文件 |

校验值（SHA256）：

```text
framework  bef3996ce1b7752446714fcdb26064ce253b1133d0672ee6b1924949d28abe68
docs       894d4508b57ecade3c2599e3a96df7a9c9692a6eac23cdc2a3b1f610372890e9
```

下载后核对：

```bash
# Windows PowerShell
Get-FileHash .\FastPHP-2.4.0-framework.zip -Algorithm SHA256

# macOS / Linux
shasum -a 256 FastPHP-2.4.0-framework.zip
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

```bash
composer require fastphp/fastphp
```

框架零强制依赖，不用 Composer 也能完整运行；包名以 Packagist 上登记的为准。

## 版本与要求

| 项目 | 2.4.0 |
| --- | --- |
| 发布日期 | 2026-12-14 |
| PHP | >= 7.3，推荐 8.0+ |
| 必需扩展 | 无；使用数据库需 `pdo_mysql` |
| 可选扩展 | `mbstring`、`openssl`、`curl`、`fileinfo`、`gd`、`zip`、`exif`、`opcache` |
| 许可 | Apache-2.0 |

## 包里有什么

- `fastphp/`：引导与常量、路由、`Controller` 基类、`Query` / `Model` / `Relation` / `Collection` / `Request` / `Response` / `Validate` / `Access`、三种缓存驱动、分页、视图引擎（`View`：布局 / 区块 / 片段）、文件日志 `Log`、命令行分发 `Cli`
- `app/`：最小骨架，一个 `Index` 控制器、欢迎页、示例命令 `app/command/Hello.php`
- `cli.php`：命令行入口，定时任务、数据迁移走这里
- `config/log.php`：日志配置，错误与异常默认写 `storage/logs`
- `MANIFEST.txt`：逐文件记录 SHA256 前 16 位与字节数，可逐项核对

## 升级注意

从 1.2.2 升到 2.0 见 [从 1.2.2 迁移](/docs/appendix/migrate)。2.4.0 把提示页改成模板渲染：`success()` / `error()` 页面模式走 `fastphp/templates/jump.php`，可用 `config/view.php` 的 `jump` 键替换，接口模式行为不变，业务代码不需要改；2.3.0 只加了 `common/` 公共应用（没有该目录时行为与 2.2.0 完全一致）；2.2.0 补了日志、500 页、CLI 与环境开关，入口文件建议把 `FP_DEBUG` / `FP_SHOWERROR` 换成一行 `define('FP_ENV', 'development')`。2.0 不保留旧类名与旧函数别名：`class indexController`、`articleModel::find()`、`grace_post()` 这类写法会直接报错，必须改成 `class Index extends Controller`、`Article::find()`、`post()`。

## 关于仓库与官网

- 官网：<https://fastphp.hawaskar.com>
- GitHub：<https://github.com/adiljant/fastphp>
- Gitee：<https://gitee.com/adiljant/fastphp>（国内访问更快）
- 作者：adiljan
- Composer：包名以 Packagist 登记为准，未发布前请用上面的本地 zip 或 Git 方式。
