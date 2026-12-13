---
title: 日志
sidebar_position: 32
---

# 日志

框架自带文件日志，零依赖。日志按天写入 `storage/logs/2026-12-13.log`，一条日志一行，方便 `grep` 和按天归档。

## 写日志

```php
\fast\Log::info('用户登录', array('uid' => 12, 'ip' => request()->ip()));
\fast\Log::warning('库存不足', array('sku' => 'A1001'));
\fast\Log::error('支付回调失败', array('order' => 'A1001'));
```

也可以用助手函数，效果一样：

```php
log_info('用户登录', array('uid' => 12));
log_warning('库存不足');
log_error('支付回调失败');
```

记录异常会附带异常类、文件行号和前 5 层调用栈：

```php
try {
    $order->pay();
} catch (\Throwable $e) {
    \fast\Log::exception($e, array('order_id' => $order->id));
}
```

## 日志格式

```
[2026-12-13 23:50:47.217] [error] 支付回调失败 {"request_id":"R20261213235047cdd98265","exception":"RuntimeException","file":"...","line":37}
```

四段内容依次是：

1. 时间，精确到毫秒
2. 级别
3. 消息（消息里的换行会转成字面 `\n`，保证一条日志只占一行）
4. JSON 上下文

## 配置

`config/log.php`：

```php
return array(
    'enabled'  => true,            // 总开关
    'level'    => 'debug',         // 最低记录级别
    'path'     => 'storage/logs',  // 相对路径按站点根目录解析
    'file'     => '',              // 留空按日期分文件；填 app.log 则写单文件
    'keepDays' => 30,              // 保留天数，0 表示不清理
);
```

级别从低到高：`debug < info < notice < warning < error < critical`。生产环境建议把 `level` 设成 `warning`，只留问题和告警。

应用要单独配置时，在 `app/config/log.php` 里写同名键即可，只影响当前应用。

## 和错误处理的关系

- 生产模式（`FP_ENV=production`）：PHP 错误、未捕获异常、致命错误全部写日志，页面只显示统一 500 页。
- 500 页上的请求编号就是日志里的 `request_id`，用户报障时报这个编号，直接 `grep` 就能找到整条记录。
- 开发模式（`FP_ENV=development`）：错误页、调试页照常输出，同时也会写日志。
- 同一位置、同一消息只记一次，不会因为错误处理器和 shutdown 重复落盘。

## 清理

```php
\fast\Log::clean(7);      // 删除 7 天前的日志，返回删除数量
\fast\Log::clean();       // 按 config/log.php 的 keepDays 清理
```

写入时也会随机触发一次清理，正常项目不需要手动调用。

## 注意

- `storage/logs` 目录需要可写。
- 不要记录密码、身份证号、完整手机号这类敏感信息。
- 日志量大的项目建议把 `level` 调高，并定期归档到独立存储。
