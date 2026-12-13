---
title: 下载 FastPHP
sidebar_position: 11
---

# 下载 FastPHP

当前稳定版 **2.1.2**（2026-12-14）。要求 PHP 7.3 及以上；框架本身零依赖，用数据库时才需要 `pdo_mysql`。

## 1. 本地下载（立即可用）

| 文件 | 内容 | 大小 |
| --- | --- | --- |
| [FastPHP-2.1.2-framework.zip](/download/FastPHP-2.1.2-framework.zip) | 纯框架：`fastphp/` + 最小 `app` 骨架 + `admin`/`api` 多应用示例 + 入口 + `cli.php` | 175.5 KB / 124 个文件 |
| [FastPHP-2.1.2-docs.zip](/download/FastPHP-2.1.2-docs.zip) | 文档库 Markdown：开发手册 / API / 更新日志 / 变更记录 | 约 356.3 KB / 52 个文件 |

校验值（SHA256）：

```text
framework  4e809d46e7a8ee738bce2f7031848b7cf63e07a057c714f639708752d8d884eb
docs       c17bb88d35a3d83ad989f5834ad960e664864ee09a25c041467144862d425b08
```

下载后核对：

```bash
# Windows PowerShell
Get-FileHash .\FastPHP-2.1.2-framework.zip -Algorithm SHA256

# macOS / Linux
shasum -a 256 FastPHP-2.1.2-framework.zip
```

解压后就是这样：

```text
你的站点/
├── index.php        入口
├── cli.php          命令行入口（php cli.php list）
├── .htaccess        Apache 重写规则
├── fastphp/         框架核心（命名空间 fast\*）
├── config/          全局配置（db / app / cache / view / session …）
├── app/             应用目录：controller / model / validate / middleware / command / views / config
├── admin/           多应用示例：后台（自己的 app/，共用站点根 config/）
├── api/             多应用示例：接口（直接返回 JSON）
├── statics/         静态资源（CSS / JS / 图片）
└── public/upload/   上传目录（含禁执行防护文件）
```

把站点根目录指到这个文件夹，访问 `/?pathInfo=index` 就能看到欢迎页。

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

| 项目 | 2.1.2 |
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

从 1.2.2 升到 2.0 见 [从 1.2.2 迁移](/docs/appendix/migrate)。2.1.2 只补日志、500 页、CLI 与环境开关，业务代码不需要改；入口文件建议把 `FP_DEBUG` / `FP_SHOWERROR` 换成一行 `define('FP_ENV', 'development')`。2.0 不保留旧类名与旧函数别名：`class indexController`、`articleModel::find()`、`grace_post()` 这类写法会直接报错，必须改成 `class Index extends Controller`、`Article::find()`、`post()`。

## 关于仓库与官网

- 官网：<https://fastphp.hawaskar.com>
- GitHub：<https://github.com/adiljant/fastphp>
- Gitee：<https://gitee.com/adiljant/fastphp>（国内访问更快）
- 作者：adiljan
- Composer：包名以 Packagist 登记为准，未发布前请用上面的本地 zip 或 Git 方式。
