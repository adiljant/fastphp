---
title: 简介
sidebar_position: 10
slug: /
---

# FastPHP 2.x

**轻快的实力派** —— 一个单文件入口、零强制依赖的 PHP MVC 框架。2.0 在保留原有目录约定与调用习惯的基础上，重建了数据库层、模型层与请求响应层。

## 三个不变

- **入口不变**：`index.php` 一行启动，`?pathInfo=控制器/方法/参数` 就是路由。
- **依赖不变**：只用 PDO，不需要 Composer，删掉 vendor 照样跑。
- **结构不变**：`app/{controllers,models,views,lang,config.php,router.php}`。

## 三处重写

| 层 | 2.0 的做法 |
| --- | --- |
| 数据库 | `Connection` 连接与事务 → `Query` 构造器 → `Model` 模型，三层拆开，值全部走 PDO 预处理 |
| 模型 | 获取器 / 修改器 / 搜索器 / 字段映射 / 自动时间戳 / 软删除 / 模型事件 / 查询范围 / 数据集 / JSON 字段 / 延迟写入 |
| 请求响应 | `Request` / `Response` / `Validate` 三个对象，替代直接读超全局 |

## 命名规范

| 类型 | 规则 | 示例 |
| --- | --- | --- |
| 类 | 驼峰，首字母大写 | `Controller`、`Model`、`Article` |
| 函数 | 全小写 + 下划线 | `get_client_ip`、`router` |
| 方法 / 属性 | 驼峰，首字母小写 | `getUserName`、`tableName` |
| 控制器 / 模型 / 验证器 | 类名等于文件名，不加后缀 | 文件 `article.php` → `class Article` |

## 从哪开始

- 第一次用：看 [安装与第一个页面](/docs/getting-started/install)
- 只要查方法：看 [查询构造器 API](/docs/reference/query)
- 要搭后台权限：看 [权限控制 Access](/docs/advanced/access)
