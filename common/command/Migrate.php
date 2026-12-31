<?php
/**
 * 数据库迁移命令（零依赖）
 * ------------------------------------------------------------------
 * 迁移文件放在 <应用目录>/migrations/ 与 common/migrations/ 下，
 * 文件名即版本号（建议 YYYYMMDDHHMMSS_描述），内容 return 数组：
 *
 *   return array(
 *       'name' => '建演示数据表',
 *       'up'   => function($conn){ $conn->execute('CREATE TABLE ...'); return true; },
 *       'down' => function($conn){ $conn->execute('DROP TABLE ...'); return true; },
 *   );
 *
 * $conn 是 fast\tools\Connection 实例（配置来自 config/db.php）。
 * 已执行的版本记录在 fp_migration 表里。
 *
 * 用法：
 *   php cli.php migrate              执行所有待执行的迁移（每个迁移一个事务）
 *   php cli.php migrate rollback     回滚最近一次迁移
 *   php cli.php migrate status       查看已执行 / 待执行
 *   php cli.php migrate refresh      全部回滚后重新执行
 */
namespace common\command;

class Migrate
{
	public $description = '数据库迁移：migrate / rollback / status / refresh';

	public function handle(array $args)
	{
		$action = isset($args[0]) ? strtolower($args[0]) : 'up';
		switch ($action) {
			case 'up':
			case 'run':
			case 'migrate':
				return $this->up();
			case 'rollback':
			case 'down':
				return $this->rollback();
			case 'status':
			case 'list':
				return $this->status();
			case 'refresh':
				return $this->refresh();
		}
		fwrite(STDERR, '未知动作：' . $action . '（支持 migrate / rollback / status / refresh）' . PHP_EOL);
		return 1;
	}

	public function help()
	{
		return '用法：php cli.php migrate [rollback|status|refresh]' . PHP_EOL
			. '  迁移文件放 app/migrations/ 或 common/migrations/，文件名即版本号。';
	}

	/* ---------------- 基础 ---------------- */

	protected function conn()
	{
		return \fast\tools\Connection::getInstance(\sc('db'), 'db');
	}

	protected function ensureTable()
	{
		$conn = $this->conn();
		$pre  = $conn->tablePrefix();
		$type = strtolower((string)$conn->getConfig('databaseType'));
		if ($type === 'sqlite') {
			$sql = 'CREATE TABLE IF NOT EXISTS `'.$pre.'fp_migration` ('
				.'`version` TEXT NOT NULL PRIMARY KEY,'
				.'`name` TEXT NOT NULL DEFAULT \'\','
				.'`applied_at` INTEGER NOT NULL DEFAULT 0'
				.')';
		} else {
			$sql = 'CREATE TABLE IF NOT EXISTS `'.$pre.'fp_migration` ('
				.'`version` varchar(64) NOT NULL,'
				.'`name` varchar(200) NOT NULL DEFAULT \'\','
				.'`applied_at` int unsigned NOT NULL DEFAULT 0,'
				.'PRIMARY KEY (`version`)'
				.') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
		}
		$conn->execute($sql);
		return $pre;
	}

	/**
	 * 收集全部迁移文件：应用目录优先于 common，同名版本以应用目录为准
	 * @return array 版本 => array('file' => 绝对路径, 'name' => 迁移名)
	 */
	protected function files()
	{
		$map  = array();
		$dirs = array();
		if (defined('FP_PATH')) {
			$dirs[] = FP_PATH . '/migrations';
		}
		if (defined('FP_COMMON')) {
			$dirs[] = FP_COMMON . '/migrations';
		}
		foreach (array_reverse($dirs) as $dir) {   // 先 common 后应用，应用同名覆盖
			if (!is_dir($dir)) {
				continue;
			}
			foreach (glob($dir . '/*.php') as $file) {
				$version = basename($file, '.php');
				if ($version === '' || $version === 'index') {
					continue;
				}
				$map[$version] = array('file' => $file, 'name' => '');
			}
		}
		ksort($map);
		return $map;
	}

	protected function loadDef($file)
	{
		$def = include $file;
		if (!is_array($def) || !isset($def['up']) || !is_callable($def['up'])) {
			throw new \FastException('迁移文件格式错误（需要 return array(name, up, down)）：' . $file);
		}
		return $def;
	}

	protected function applied()
	{
		$pre  = $this->ensureTable();
		$rows = $this->conn()->fetchAll('SELECT version, name FROM `'.$pre.'fp_migration` ORDER BY version ASC');
		$map  = array();
		if (is_array($rows)) {
			foreach ($rows as $row) {
				$map[$row['version']] = isset($row['name']) ? $row['name'] : '';
			}
		}
		return $map;
	}

	/* ---------------- 动作 ---------------- */

	protected function up()
	{
		$pre   = $this->ensureTable();
		$files = $this->files();
		$done  = $this->applied();
		$run   = 0;
		foreach ($files as $version => $info) {
			if (isset($done[$version])) {
				continue;
			}
			$def = $this->loadDef($info['file']);
			$name = isset($def['name']) && $def['name'] !== '' ? $def['name'] : $version;
			$conn = $this->conn();
			try {
				$conn->transaction(function ($c) use ($def) {
					call_user_func($def['up'], $c);
				});
				$conn->execute(
					'INSERT INTO `'.$pre.'fp_migration` (version, name, applied_at) VALUES (?, ?, ?)',
					array($version, $name, time())
				);
				echo '  已执行 ' . $version . '  ' . $name . PHP_EOL;
				$run++;
			} catch (\Throwable $e) {
				fwrite(STDERR, '  迁移失败 ' . $version . '：' . $e->getMessage() . PHP_EOL);
				return 1;
			}
		}
		echo $run > 0 ? '迁移完成：' . $run . ' 个' . PHP_EOL : '没有待执行的迁移' . PHP_EOL;
		return 0;
	}

	protected function rollback()
	{
		$pre    = $this->ensureTable();
		$files  = $this->files();
		$rows   = $this->conn()->fetchAll('SELECT version FROM `'.$pre.'fp_migration` ORDER BY version DESC LIMIT 1');
		$last   = (is_array($rows) && isset($rows[0]['version'])) ? $rows[0]['version'] : null;
		if ($last === null) {
			echo '没有已执行的迁移' . PHP_EOL;
			return 0;
		}
		if (!isset($files[$last])) {
			fwrite(STDERR, '找不到版本 ' . $last . ' 的迁移文件，无法回滚' . PHP_EOL);
			return 1;
		}
		$def  = $this->loadDef($files[$last]['file']);
		$conn = $this->conn();
		try {
			$conn->transaction(function ($c) use ($def) {
				if (isset($def['down']) && is_callable($def['down'])) {
					call_user_func($def['down'], $c);
				}
			});
			$conn->execute('DELETE FROM `'.$pre.'fp_migration` WHERE version = ?', array($last));
			echo '  已回滚 ' . $last . PHP_EOL;
			return 0;
		} catch (\Throwable $e) {
			fwrite(STDERR, '  回滚失败 ' . $last . '：' . $e->getMessage() . PHP_EOL);
			return 1;
		}
	}

	protected function refresh()
	{
		while (true) {
			$pre = $this->ensureTable();
			$row = $this->conn()->fetchOne('SELECT COUNT(*) AS c FROM `'.$pre.'fp_migration`');
			if (empty($row['c'])) {
				break;
			}
			$code = $this->rollback();
			if ($code !== 0) {
				return $code;
			}
		}
		return $this->up();
	}

	protected function status()
	{
		$this->ensureTable();
		$files = $this->files();
		$done  = $this->applied();
		echo '已执行 ' . count($done) . ' 个，待执行 ' . max(0, count($files) - count(array_intersect_key($files, $done))) . ' 个' . PHP_EOL . PHP_EOL;
		foreach ($files as $version => $info) {
			$mark = isset($done[$version]) ? '[已执行]' : '[待执行]';
			$name = isset($done[$version]) && $done[$version] !== '' ? $done[$version] : '';
			echo '  ' . str_pad($mark, 10) . ' ' . $version . '  ' . $name . PHP_EOL;
		}
		return 0;
	}
}
