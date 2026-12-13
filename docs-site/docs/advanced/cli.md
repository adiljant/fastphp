---
title: 命令行
sidebar_position: 43
---

# 命令行

`php cli.php` 是框架的命令行入口，用来跑定时任务、数据迁移、队列消费、一次性脚本，不经过 Web 路由。

## 基本用法

```bash
php cli.php list            # 列出全部命令
php cli.php help hello      # 查看单个命令
php cli.php version         # 框架版本
php cli.php hello Tom       # 执行命令，后面是自定义参数
```

退出码：`0` 表示成功，非 0 表示失败，可以直接用于 crontab、CI 或监控判断。

## 写一个命令

在 `app/command/` 下新建 `Report.php`：

```php
<?php
namespace app\command;

class Report
{
    public $description = '生成昨日订单报表';

    public function handle(array $args)
    {
        $date = isset($args[0]) ? $args[0] : date('Y-m-d', strtotime('-1 day'));
        $count = db('order')->where('created_at', '>=', $date . ' 00:00:00')->count();
        \fast\Log::info('报表生成', array('date' => $date, 'count' => $count));
        echo $date . ' 订单数：' . $count . PHP_EOL;
        return 0;
    }
}
```

执行：

```bash
php cli.php report 2026-12-12
```

规则：

- 类名与文件名一致（大驼峰），命名空间 `app\command`（公共命令放 `common/command`，命名空间 `common\command`，与 `app/command` 一起被扫描，同名时应用优先）
- 命令名是类名的小写连字符形式：`Report` → `report`，`ClearCache` → `clear-cache`
- 也接受 `clear_cache`、`clear:cache` 两种写法
- `handle(array $args)` 返回退出码；返回非整数时按 0 处理
- 参数原样传进来，不做解析，需要选项自己从 `$args` 里取

## 定时任务

Linux crontab：

```bash
# 每天 01:00 跑报表
0 1 * * * cd /www/wwwroot/example.com && php cli.php report >> storage/logs/cron.log 2>&1
```

Windows 计划任务：程序填 `php.exe` 的完整路径，参数填 `cli.php report`，起始目录填项目根（`cli.php` 所在目录）。

## 约定与注意

- 命令里抛出的异常会写日志，并把异常信息打到 STDERR，退出码为 1
- 命令输出不要包含密码、密钥等敏感内容，输出可能进日志或邮件
- 长时间运行的任务自己在 `handle()` 里控制超时与内存上限
- `php index.php` 是 Web 入口，在命令行下执行会直接提示改用 `php cli.php`，不会再输出欢迎页
