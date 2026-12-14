---
title: 数据库迁移
sidebar_position: 71
---

## 概念

迁移 = 一段「可执行、可回滚」的建表 / 改表脚本，按版本号排序执行，已执行的版本记录在 `fp_migration` 表里。多人协作、多环境部署时，用 `php cli.php migrate` 一条命令把库结构拉到最新，替代手工执行 SQL。

## 迁移文件

放在 `<应用目录>/migrations/` 或 `common/migrations/` 下（应用目录优先，同名版本以应用为准），文件名即版本号（建议 `YYYYMMDDHHMMSS_描述`）：

```php
// common/migrations/20261214000001_create_article.php
return array(
	'name' => '创建文章表',
	'up'   => function ($conn) {
		$pre = $conn->tablePrefix();   // 自动带 config/db.php 的表前缀
		$conn->execute('CREATE TABLE `'.$pre.'article` (
			`id` int unsigned NOT NULL AUTO_INCREMENT,
			`title` varchar(200) NOT NULL DEFAULT \'\',
			PRIMARY KEY (`id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		return true;
	},
	'down' => function ($conn) {
		$conn->execute('DROP TABLE `'.$conn->tablePrefix().'article`');
		return true;
	},
);
```

`$conn` 是 `fast\tools\Connection` 实例，`execute()` / `query()` / `fetchAll()` 都可用；需要数据迁移时也可以在闭包里用 `db('表名')`。

## 命令

```bash
php cli.php migrate               # 执行全部待执行迁移
php cli.php migrate rollback      # 回滚最近一次迁移
php cli.php migrate status        # 查看已执行 / 待执行
php cli.php migrate refresh       # 全部回滚后重新执行
```

> 说明：MySQL 的 DDL（建表 / 改表）会隐式提交事务，框架已对此做了容错；需要保证数据迁移原子性时，在闭包里自己用 `$conn->transaction()` 包住 DML 部分。

## 演示数据

仓库自带的 `common/migrations/20261214000001_demo_tables.php` 会创建博客示例与站点自检（`?pathInfo=selftest`）共用的 6 张表（cate / user / article / comment / tag / article_tag）。新环境配好 `config/db.php` 后执行：

```bash
php cli.php migrate
```

即可直接访问 `?pathInfo=selftest` 跑 100+ 项站点自检。

***

