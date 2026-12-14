<?php
/**
 * 演示数据表（博客示例 + selftest 自检共用）
 * ------------------------------------------------------------------
 * 表：cate / user / article / comment / tag / article_tag
 * 表名前缀自动取自 config/db.php 的 pre；结构与 app/controller/selftest.php
 * 的测试数据一一对应。
 */
return array(
	'name' => '演示数据表（cate/user/article/comment/tag/article_tag）',
	'up'   => function ($conn) {
		$pre = $conn->tablePrefix();
		$conn->execute('CREATE TABLE IF NOT EXISTS `'.$pre.'cate` (
			`id` int unsigned NOT NULL AUTO_INCREMENT,
			`name` varchar(50) NOT NULL DEFAULT \'\',
			`sort` int NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		$conn->execute('CREATE TABLE IF NOT EXISTS `'.$pre.'user` (
			`id` int unsigned NOT NULL AUTO_INCREMENT,
			`nickname` varchar(50) NOT NULL DEFAULT \'\',
			`avatar` varchar(255) NOT NULL DEFAULT \'\',
			`status` tinyint NOT NULL DEFAULT 1,
			`create_time` int unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		$conn->execute('CREATE TABLE IF NOT EXISTS `'.$pre.'article` (
			`id` int unsigned NOT NULL AUTO_INCREMENT,
			`cate_id` int unsigned NOT NULL DEFAULT 0,
			`user_id` int unsigned NOT NULL DEFAULT 0,
			`title` varchar(200) NOT NULL DEFAULT \'\',
			`content` mediumtext,
			`views` int unsigned NOT NULL DEFAULT 0,
			`status` tinyint NOT NULL DEFAULT 0,
			`is_top` tinyint NOT NULL DEFAULT 0,
			`price` decimal(10,2) NOT NULL DEFAULT 0.00,
			`extra` varchar(1000) DEFAULT NULL,
			`images` varchar(1000) DEFAULT NULL,
			`create_time` int unsigned NOT NULL DEFAULT 0,
			`update_time` int unsigned NOT NULL DEFAULT 0,
			`delete_time` int unsigned DEFAULT NULL,
			PRIMARY KEY (`id`),
			KEY `idx_status` (`status`),
			KEY `idx_cate` (`cate_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		$conn->execute('CREATE TABLE IF NOT EXISTS `'.$pre.'comment` (
			`id` int unsigned NOT NULL AUTO_INCREMENT,
			`article_id` int unsigned NOT NULL DEFAULT 0,
			`user_id` int unsigned NOT NULL DEFAULT 0,
			`content` varchar(500) NOT NULL DEFAULT \'\',
			`create_time` int unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_article` (`article_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		$conn->execute('CREATE TABLE IF NOT EXISTS `'.$pre.'tag` (
			`id` int unsigned NOT NULL AUTO_INCREMENT,
			`name` varchar(50) NOT NULL DEFAULT \'\',
			PRIMARY KEY (`id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		$conn->execute('CREATE TABLE IF NOT EXISTS `'.$pre.'article_tag` (
			`id` int unsigned NOT NULL AUTO_INCREMENT,
			`article_id` int unsigned NOT NULL DEFAULT 0,
			`tag_id` int unsigned NOT NULL DEFAULT 0,
			`sort` int NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uk_article_tag` (`article_id`, `tag_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		return true;
	},
	'down' => function ($conn) {
		$pre = $conn->tablePrefix();
		foreach (array('article_tag', 'comment', 'tag', 'article', 'user', 'cate') as $t) {
			$conn->execute('DROP TABLE IF EXISTS `'.$pre.$t.'`');
		}
		return true;
	},
);
