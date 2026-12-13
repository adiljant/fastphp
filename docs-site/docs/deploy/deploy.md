---
title: 部署上线
sidebar_position: 51
---

## 上线前检查清单



* [ ] 入口文件里 `FP_ENV` 设为 `'production'`（调试与报错会自动关闭）

* [ ] `config/db.php`（或应用 `app/config/db.php`）里的数据库账号改成最小权限账号（不要用 root）

* [ ] 表前缀、字符集（`utf8mb4`）与库一致

* [ ] 确认 `routeFallback`：生产环境已自动关闭，错误 URL 返回真 404

* [ ] 上传目录、`sessions` 目录可写，且禁止执行 PHP

* [ ] `fastphp/` 目录不能被直接访问（框架目录里有 `.htaccess` 兜底，Nginx 需自己加规则）

* [ ] 开了 OPcache

* [ ] 数据库已建索引

* [ ] 备份策略就位

* [ ] `storage/logs` 可写，`config/log.php` 的 `level` 按需调到 `warning`

* [ ] `cli.php` 只放在站点根目录，确认 Web 无法直接执行（`.php` 会被解析，但入口本身不做业务，无需暴露）

## 环境切换

入口文件顶部只写一行环境声明：

```php
define('FP_ENV', 'production');   // 开发用 development
```

框架据此推导：

| FP_ENV | FP_DEBUG | FP_SHOWERROR | routeFallback |
| --- | --- | --- | --- |
| `development` | true | true | 按 `config/app.php`（默认 true） |
| `production` | false | false | 强制 false，错误 URL 返回 404 |

需要单独覆盖时仍然可以直接 `define('FP_DEBUG', true)`、`define('FP_SHOWERROR', true)` 或 `define('FP_ROUTE_FALLBACK', true)`，显式常量优先。

## 日志与排障

- 日志按天写在 `storage/logs/日期.log`，一条一行，`grep` 即可。
- 线上出 500 时，页面上有请求编号（`R2026...`），在日志里搜这个编号就能定位到异常、文件行号和调用栈。
- 日志级别在 `config/log.php` 调整，生产建议 `warning`；保留天数默认 30 天，写入时随机清理。
- 想把 500 页换成自己的品牌样式，放一个 `app/views/error/500.php` 即可，框架会自动优先使用它。

## Nginx 站点配置



```nginx
server {
    listen       80;
    server_name  example.com;
    root         /www/wwwroot/example.com;
    index        index.php index.html;
    # 干净 URL
    location / {
        if (!-e $request_filename){
            rewrite ^(.*)$ /index.php?pathInfo=$1 last;
        }
    }
    location ~ .php(.*)$ {
        fastcgi_pass   127.0.0.1:9000;
        fastcgi_index  index.php;
        fastcgi_split_path_info  ^((?U).+.php)(/?.+)$;
        fastcgi_param  SCRIPT_FILENAME  $document_root$fastcgi_script_name;
        fastcgi_param  PATH_INFO        $fastcgi_path_info;
        fastcgi_param  PATH_TRANSLATED  $document_root$fastcgi_path_info;
        include        fastcgi_params;
    }
    # 框架目录、备份目录、测试目录一律禁止访问
    location ~* ^/(FastPHP|legacy_1.2.2|tests|docs)/ { deny all; }
    location ~ /.(?!well-known) { deny all; }
    # 上传目录禁止执行脚本
    location ^~ /uploads/ {
        location ~ .php$ { deny all; }
    }
}
```

## Apache

根目录 `.htaccess`（框架包里已经带了）：



```text
<IfModule mod_rewrite.c>
RewriteEngine on
RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^(.*)$ ./index.php?pathInfo=$1 [QSA,PT,L]
</IfModule>
```

需要 `AllowOverride All` 且开启 `mod_rewrite`。

## phpStudy（Windows 本地 / 内网）



1. 把站点放到 `D:\phpstudy_pro\WWW\你的目录`

2. 面板「网站」→ 创建网站，根目录指过去，PHP 版本选 7.3 以上

3. 面板「网站」→「管理」→「伪静态」，填：



```nginx
if (!-e $request_filename){
    rewrite ^(.*)$ /index.php?pathInfo=$1 last;
}
```



1. 确认 `php.ini` 里 `extension=pdo_mysql` 已开启（phpStudy 有时给的是空 php.ini，这就是「明明装了 MySQL 却说 driver not found」的根因）

2. 访问 `http://localhost/你的目录/`

如果不想占用 80 端口做隔离，可以为测试站点单独起一套 Nginx 配置（独立端口 + 独立 vhost 目录），不影响已有站点。

## 用 CLI 跑自检与任务

```bash
php -l fastphp/FastPHP.php      # 语法检查
php tests/sql_compile_test.php  # SQL 编译测试
php tests/unit_test.php         # 单元测试
php cli.php list                # 查看可执行命令
php cli.php hello World         # 执行示例命令
```

命令写在 `app/command/` 下，定时任务用它做入口，退出码 0 成功、非 0 失败。

## 多入口部署

`admin/` 和 `api/` 是独立目录，Nginx 里不需要额外配置 —— 它们通过 `/admin/index.php`、`/api/index.php` 访问，各自用自己的 `app/`。

想给后台绑独立域名：



```nginx
server {
    listen 80;
    server_name admin.example.com;
    root /www/wwwroot/example.com/admin;
    # 其余同上
}
```

## HTTPS



```nginx
server {
    listen 443 ssl http2;
    server_name example.com;
    ssl_certificate     /path/fullchain.pem;
    ssl_certificate_key /path/privkey.pem;
    # location 部分同上
}
```

`Request::url()` 会读 `$_SERVER['HTTPS']` 自动判断协议，不用改代码。



***
