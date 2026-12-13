<?php
/**
 * 数据库
 *
 * 某个应用连别的库时，在 应用目录/config/db.php 里覆盖同名键即可。
 */
return array(
	'databaseType' => 'mysql',      // 数据库类型
	'host'         => '127.0.0.1',  // 主机地址
	'port'         => '3306',       // 端口
	'user'         => 'root',       // 账户
	'pwd'          => 'root',       // 密码
	'dbname'       => 'test',       // 库名
	'charset'      => 'utf8',       // 字符集
	'pre'          => '',           // 表前缀：pre 为 fp_ 时 db('article') 查 fp_article
	'slowSql'      => 500,          // 慢 SQL 阈值（毫秒），超过写 storage/logs/slow.log；0 关闭
);
