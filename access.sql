-- ============================================================
-- FastPHP Access 权限表建表脚本
-- 适用：MySQL 5.5+ / MariaDB 10+（InnoDB + utf8mb4）
-- 用法：在目标库中直接执行本文件；phpMyAdmin / Navicat 粘贴执行同样可以
--
-- 表前缀：以下按 config/db.php 的 pre = 'fp_' 书写；
--         若 pre 为其他值，请整体替换 fp_；若 pre 为空，去掉 fp_ 前缀。
-- 对应配置（config/access.php）：
--         'db' => 'usergroup',   // Access 读取 name / rights / allow_ip 三列
--
-- 注意：仓库自带的演示迁移（common/migrations/20261214000001_demo_tables.php）
--       也会建一张 fp_user 表（博客示例用，只有 id / nickname / avatar / status /
--       create_time）。如果你执行过 php cli.php migrate，fp_user 已存在，本脚本的
--       CREATE TABLE 会被跳过、缺少登录字段；请先 DROP TABLE `fp_user`; 再执行本
--       脚本，或自行 ALTER 补齐 username / password / group 等列。
-- ============================================================

-- ----------------------------
-- 用户组表：Access 的权限来源
-- ----------------------------
CREATE TABLE IF NOT EXISTS `fp_usergroup` (
  `id`          int unsigned NOT NULL AUTO_INCREMENT COMMENT '组 ID',
  `name`        varchar(32)  NOT NULL DEFAULT '' COMMENT '组名：guest / user / editor / admin',
  `rights`      text         COMMENT '权限列表，逗号或竖线分隔：post.add,post.edit,comment.* ；* 表示全部',
  `allow_ip`    varchar(255) NOT NULL DEFAULT '' COMMENT '该组允许的 IP，逗号分隔，支持 192.168.* 与 10.0.0.0/8',
  `sort`        int          NOT NULL DEFAULT 0  COMMENT '排序，越小越靠前（后台展示用）',
  `remark`      varchar(255) NOT NULL DEFAULT '' COMMENT '备注',
  `create_time` int unsigned NOT NULL DEFAULT 0  COMMENT '创建时间（时间戳）',
  `update_time` int unsigned NOT NULL DEFAULT 0  COMMENT '更新时间（时间戳）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='FastPHP 用户组（Access 权限来源）';

-- 默认四个组，与 config/access.php 出厂 groups 一致
INSERT IGNORE INTO `fp_usergroup`
  (`id`, `name`, `rights`, `allow_ip`, `sort`, `remark`) VALUES
  (1, 'guest',  '',                                   '',  0, '游客（未登录）'),
  (2, 'user',   'post.add,post.edit.own,comment.add', '', 10, '普通用户'),
  (3, 'editor', 'post.*,comment.*',                   '', 20, '编辑'),
  (4, 'admin',  '*',                                  '', 99, '超级管理员（拥有全部权限）');

-- ----------------------------
-- 用户表
-- ----------------------------
CREATE TABLE IF NOT EXISTS `fp_user` (
  `id`              int unsigned NOT NULL AUTO_INCREMENT COMMENT '用户 ID，登录后写入 session 的 uid',
  `username`        varchar(50)  NOT NULL DEFAULT '' COMMENT '登录名',
  `password`        varchar(255) NOT NULL DEFAULT '' COMMENT '密码哈希：hash_password() / password_hash() 的结果',
  `nickname`        varchar(50)  NOT NULL DEFAULT '' COMMENT '昵称',
  `email`           varchar(100) NOT NULL DEFAULT '' COMMENT '邮箱',
  `avatar`          varchar(255) NOT NULL DEFAULT '' COMMENT '头像地址',
  `group`           varchar(32)  NOT NULL DEFAULT 'user' COMMENT '所属用户组，对应 fp_usergroup.name（保留字，SQL 中需加反引号）',
  `status`          tinyint(1)   NOT NULL DEFAULT 1 COMMENT '状态：1 正常，0 禁用',
  `last_login_ip`   varchar(45)  NOT NULL DEFAULT '' COMMENT '最后登录 IP（长度兼容 IPv6）',
  `last_login_time` int unsigned NOT NULL DEFAULT 0  COMMENT '最后登录时间（时间戳）',
  `create_time`     int unsigned NOT NULL DEFAULT 0  COMMENT '注册时间（时间戳）',
  `update_time`     int unsigned NOT NULL DEFAULT 0  COMMENT '更新时间（时间戳）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`),
  KEY `idx_group` (`group`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='FastPHP 用户表';

-- 默认管理员：admin / admin123（bcrypt 哈希），上线前务必修改密码
INSERT IGNORE INTO `fp_user`
  (`id`, `username`, `password`, `nickname`, `group`, `status`, `create_time`) VALUES
  (1, 'admin', '$2y$10$Zzz3biLRI0IUVAdARtQTf.SCCMPG.ysNKLvDJIgRNhicstr5TDeRG', '管理员', 'admin', 1, UNIX_TIMESTAMP());
