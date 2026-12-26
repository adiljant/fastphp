<?php
/**
 * 数据库
 *
 * 某个应用连别的库时，在 应用目录/config/db.php 里覆盖同名键即可。
 * 本机真实凭据建议放同目录的 db.local.php（已在 .gitignore），
 * 它只覆盖这里写到的键，仓库里永远保持下面这份模板值。
 */
$conf = array(
	'databaseType' => 'mysql',      // 数据库类型
	'host'         => '127.0.0.1',  // 主机地址
	'port'         => '3306',       // 端口
	'user'         => 'root',       // 账户
	'pwd'          => 'root',       // 密码
	'dbname'       => 'test',       // 库名
	'charset'      => 'utf8mb4',   // 字符集（utf8 只有 3 字节，中文 emoji / 生僻字会截断）
	'pre'          => '',           // 表前缀：pre 为 fp_ 时 db('article') 查 fp_article
	'slowSql'      => 500,          // 慢 SQL 阈值（毫秒），超过写 storage/logs/slow.log；0 关闭
);

$local = __DIR__ . '/db.local.php';
if (is_file($local)) {
	$override = include $local;
	if (is_array($override)) {
		$conf = array_merge($conf, $override);
	}
}

return $conf;
