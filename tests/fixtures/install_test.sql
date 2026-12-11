-- FastPHP 2.0 真实数据库测试用表结构（MySQL 5.7 / utf8mb4 / InnoDB）
-- 表前缀 pg_，与 app/config.php 中 db.pre 保持一致

DROP DATABASE IF EXISTS fastphp_test;
CREATE DATABASE fastphp_test DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fastphp_test;

CREATE TABLE pg_cate (
  id int unsigned NOT NULL AUTO_INCREMENT,
  name varchar(50) NOT NULL DEFAULT '',
  sort int NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pg_user (
  id int unsigned NOT NULL AUTO_INCREMENT,
  nickname varchar(50) NOT NULL DEFAULT '',
  avatar varchar(255) NOT NULL DEFAULT '',
  status tinyint NOT NULL DEFAULT 1,
  create_time int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pg_article (
  id int unsigned NOT NULL AUTO_INCREMENT,
  cate_id int unsigned NOT NULL DEFAULT 0,
  user_id int unsigned NOT NULL DEFAULT 0,
  title varchar(200) NOT NULL DEFAULT '',
  content mediumtext,
  views int unsigned NOT NULL DEFAULT 0,
  status tinyint NOT NULL DEFAULT 0,
  is_top tinyint NOT NULL DEFAULT 0,
  price decimal(10,2) NOT NULL DEFAULT 0.00,
  extra varchar(1000) DEFAULT NULL,
  images varchar(1000) DEFAULT NULL,
  create_time int unsigned NOT NULL DEFAULT 0,
  update_time int unsigned NOT NULL DEFAULT 0,
  delete_time int unsigned DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_status (status),
  KEY idx_cate (cate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pg_comment (
  id int unsigned NOT NULL AUTO_INCREMENT,
  article_id int unsigned NOT NULL DEFAULT 0,
  user_id int unsigned NOT NULL DEFAULT 0,
  content varchar(500) NOT NULL DEFAULT '',
  create_time int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_article (article_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pg_tag (
  id int unsigned NOT NULL AUTO_INCREMENT,
  name varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pg_article_tag (
  id int unsigned NOT NULL AUTO_INCREMENT,
  article_id int unsigned NOT NULL DEFAULT 0,
  tag_id int unsigned NOT NULL DEFAULT 0,
  sort int NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uk_article_tag (article_id, tag_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO pg_cate (id, name, sort) VALUES (1, '框架', 10), (2, '数据库', 20), (3, '前端', 30);
INSERT INTO pg_user (id, nickname, avatar, status, create_time) VALUES
  (1, '张三', '/a.png', 1, 1700000000),
  (2, '李四', '/b.png', 1, 1700000100),
  (3, '王五', '/c.png', 0, 1700000200);
INSERT INTO pg_tag (id, name) VALUES (1, 'php'), (2, 'mysql'), (3, 'orm');