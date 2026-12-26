<?php
/**
 * 数据库连接（PDO 封装）
 * FastPHP 2.x
 *
 * 职责：只负责连接、执行、事务、SQL 日志。
 * 不负责 SQL 拼装（交给 Query），不负责表映射（交给 Model）。
 */
namespace fast\tools;

class Connection {

	// 连接池：按配置名复用
	protected static $instances = array();

	protected $config;
	protected $name;
	protected $pdo;
	protected $transactions = 0;
	protected $log = true;
	protected $retryFlag = false;

	public function __construct($config, $name = 'db'){
		$this->config = is_array($config) ? $config : array();
		$this->name   = $name;
	}

	/**
	 * 获取连接实例
	 * @param array  $config 配置数组
	 * @param string $name   配置名称（同一次请求内同名复用同一个 PDO）
	 */
	public static function getInstance($config, $name = 'db'){
		if(empty(self::$instances[$name])){
			self::$instances[$name] = new self($config, $name);
		}
		return self::$instances[$name];
	}

	/**
	 * 关闭全部连接（测试或长驻进程使用）
	 */
	public static function reset(){
		self::$instances = array();
	}

	/**
	 * 获取 PDO 对象（懒连接）
	 */
	public function pdo(){
		if($this->pdo instanceof \PDO){return $this->pdo;}
		$conf    = $this->config;
		$type    = empty($conf['databaseType']) ? 'mysql' : strtolower($conf['databaseType']);
		$charset = empty($conf['charset']) ? 'utf8mb4' : $conf['charset'];
		// 字符集名会裸拼进 SET NAMES，加白名单（配置可信时无风险，但不应依赖这一点）
		if(!preg_match('/^[A-Za-z0-9_]+$/', (string)$charset)){
			throw new \FastException('非法的数据库字符集：'.$charset);
		}
		$host   = isset($conf['host'])   ? $conf['host']   : '127.0.0.1';
		$port   = isset($conf['port'])   ? $conf['port']   : '3306';
		$dbname = isset($conf['dbname']) ? $conf['dbname'] : '';
		$user   = isset($conf['user'])   ? $conf['user']   : '';
		$pwd    = isset($conf['pwd'])    ? $conf['pwd']    : '';
		$options = array(
			\PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
			\PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
			\PDO::ATTR_EMULATE_PREPARES   => false,
		);
		try{
			switch($type){
				case 'sqlsrv':
					$dsn = "sqlsrv:Server={$host},{$port};Database={$dbname}";
					break;
				case 'sqlite':
					// composer.json 的 suggest 里声明了 ext-pdo_sqlite，原先没有对应分支会按 MySQL 拼 DSN 直接失败
					$dsn = 'sqlite:'.$dbname;
					break;
				case 'mysql':
				default:
					$dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";
			}
			$this->pdo = new \PDO($dsn, $user, $pwd, $options);
			if($type == 'mysql'){
				// 与 DSN 保持一致，避免 SET NAMES 覆盖
				$this->pdo->exec('SET NAMES '.$charset);
			}
		}catch(\PDOException $e){
			throw new \FastException('数据库连接失败：'.$e->getMessage());
		}catch(\Throwable $e){
			throw new \FastException('数据库连接失败：'.$e->getMessage());
		}
		return $this->pdo;
	}

	/**
	 * 执行 SQL，返回 PDOStatement
	 * 断线重连：MySQL 2006（server has gone away）/ 2013（lost connection）时自动重建连接并重试一次；
	 * 事务中不重连（避免半提交状态），直接抛错。
	 * @param string $sql
	 * @param array  $bind 位置占位符参数
	 */
	public function query($sql, $bind = array()){
		$bind      = is_array($bind) ? array_values($bind) : array($bind);
		$startTime = microtime(true);
		try{
			return $this->runQuery($sql, $bind, $startTime);
		}catch(\PDOException $e){
			$info = $e->errorInfo;
			$code = isset($info[1]) ? (int)$info[1] : 0;
			$gone = in_array($code, array(2006, 2013), true)
				|| stripos($e->getMessage(), 'server has gone away') !== false
				|| stripos($e->getMessage(), 'lost connection') !== false;
			if($gone && $this->transactions == 0 && !$this->retryFlag){
				$this->retryFlag = true;
				$this->pdo       = null;   // 强制下次 pdo() 重新建连
				try{
					return $this->runQuery($sql, $bind, $startTime);
				}catch(\PDOException $e2){
					// 重连后仍然失败：按普通失败记录并转成框架异常
					$this->record($sql, false, $startTime, $e2->getMessage());
					throw new \FastException('SQL 执行失败：'.$e2->getMessage().' [ SQL ] '.$sql);
				}finally{
					$this->retryFlag = false;
				}
			}
			$this->record($sql, false, $startTime, $e->getMessage());
			throw new \FastException('SQL 执行失败：'.$e->getMessage().' [ SQL ] '.$sql);
		}
	}

	/**
	 * 单次执行：prepare → 绑定 → execute → 记录日志
	 */
	protected function runQuery($sql, array $bind, $startTime){
		$stmt = $this->pdo()->prepare($sql);
		foreach($bind as $k => $v){
			$type = \PDO::PARAM_STR;
			if(is_int($v)){$type = \PDO::PARAM_INT;}
			elseif(is_bool($v)){$type = \PDO::PARAM_BOOL;}
			elseif(is_null($v)){$type = \PDO::PARAM_NULL;}
			$stmt->bindValue($k + 1, $v, $type);
		}
		$stmt->execute();
		$this->record($sql, true, $startTime);
		return $stmt;
	}

	/**
	 * 执行写入类 SQL，返回影响行数
	 */
	public function execute($sql, $bind = array()){
		$stmt = $this->query($sql, $bind);
		return $stmt->rowCount();
	}

	/**
	 * 取单行
	 */
	public function fetchOne($sql, $bind = array()){
		$stmt = $this->query($sql, $bind);
		$row  = $stmt->fetch(\PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	/**
	 * 取多行
	 */
	public function fetchAll($sql, $bind = array()){
		$stmt = $this->query($sql, $bind);
		return $stmt->fetchAll(\PDO::FETCH_ASSOC);
	}

	/**
	 * 取单值
	 */
	public function fetchColumn($sql, $bind = array()){
		$stmt = $this->query($sql, $bind);
		return $stmt->fetchColumn();
	}

	public function lastInsertId(){
		return $this->pdo()->lastInsertId();
	}

	/* ---------------- 事务（支持嵌套保存点） ---------------- */

	public function beginTransaction(){
		$pdo = $this->pdo();
		if($this->transactions == 0){
			$pdo->beginTransaction();
		}else{
			$pdo->exec('SAVEPOINT fp_trans_'.$this->transactions);
		}
		$this->transactions++;
		return true;
	}

	public function commit(){
		if($this->transactions <= 0){return false;}
		$this->transactions--;
		if($this->transactions > 0){
			$this->pdo()->exec('RELEASE SAVEPOINT fp_trans_'.$this->transactions);
		}else{
			$this->pdo()->commit();
		}
		return true;
	}

	public function rollback(){
		if($this->transactions <= 0){return false;}
		$this->transactions--;
		if($this->transactions > 0){
			$this->pdo()->exec('ROLLBACK TO SAVEPOINT fp_trans_'.$this->transactions);
		}else{
			$this->pdo()->rollBack();
		}
		return true;
	}

	/**
	 * 闭包事务：异常自动回滚并继续抛出
	 *
	 * MySQL 的 DDL（CREATE/DROP TABLE 等）会隐式提交整个事务。
	 * 此时 commit 报 "no active transaction"：
	 *   - 处于最外层（entryDepth === 1）时，DDL 就是这个事务的全部内容，容忍并把计数归零；
	 *   - 处于嵌套层（entryDepth > 1）时，**外层事务已被静默丢弃**，
	 *     继续往下走会让调用方以为外层还在事务里。这里直接抛异常让问题暴露。
	 */
	public function transaction(\Closure $callback){
		$this->beginTransaction();
		$entryDepth = $this->transactions;
		try{
			$result = $callback($this);
			try{
				$this->commit();
			}catch(\PDOException $e){
				if(stripos($e->getMessage(), 'no active transaction') === false && stripos($e->getMessage(), 'no active') === false){
					throw $e;
				}
				if($entryDepth > 1){
					$this->transactions = 0;
					throw new \FastException('嵌套事务中的 DDL 隐式提交了外层事务，外层事务已失效（请勿在事务里执行 DDL）');
				}
				$this->transactions = 0;   // 最外层：DDL 已隐式提交，恢复初始状态
			}
			return $result;
		}catch(\Throwable $e){
			try{
				$this->rollback();
			}catch(\Throwable $e2){
				$this->transactions = 0;   // 同上：事务可能已被隐式提交
			}
			throw $e;
		}
	}

	public function inTransaction(){
		return $this->transactions > 0;
	}

	/* ---------------- 配置与日志 ---------------- */

	public function getConfig($key = null){
		if(is_null($key)){return $this->config;}
		return isset($this->config[$key]) ? $this->config[$key] : null;
	}

	public function getName(){return $this->name;}

	public function tablePrefix(){
		return empty($this->config['pre']) ? '' : $this->config['pre'];
	}

	public function setLog($flag){$this->log = (bool)$flag; return $this;}

	protected function record($sql, $ok, $startTime, $error = ''){
		// 内存里的 SQL 全量累积只在需要时开启（trace 面板 / 调试）。
		// 生产环境一个执行 5000 条 SQL 的请求会在内存里留 5000 条完整语句，而面板根本不会渲染。
		// 慢 SQL 落盘不受此开关影响，始终记录。
		$keep = $this->log;
		if($keep && !defined('FP_SQL_LOG')){
			// 未显式声明时跟随调试模式
			$keep = defined('FP_DEBUG') ? (bool)FP_DEBUG : false;
		}
		if($keep){
			if(!isset($GLOBALS['sql_log']) || !is_array($GLOBALS['sql_log'])){
				$GLOBALS['sql_log'] = array();
			}
			$ms = round((microtime(true) - $startTime) * 1000, 2);
			$GLOBALS['sql_log'][] = array(
				$ok ? '执行成功' : '执行失败',
				$sql,
				$ms,
				$error,
			);
		}
		$ms = round((microtime(true) - $startTime) * 1000, 2);
		$this->slowLog($sql, $ms, $ok, $error);
	}

	/**
	 * 慢 SQL 落盘：耗时超过 config/db.php 的 slowSql（毫秒）时写 storage/logs/slow.log
	 */
	protected function slowLog($sql, $ms, $ok, $error){
		$limit = isset($this->config['slowSql']) ? (int)$this->config['slowSql'] : 0;
		if($limit <= 0 || $ms < $limit){return;}
		$dir = defined('FP_ROOT') ? FP_ROOT.'/storage/logs' : dirname(dirname(dirname(__FILE__))).'/storage/logs';
		if(!is_dir($dir)){@mkdir($dir, 0750, true);}
		$line = '['.date('Y-m-d H:i:s').'] '.$ms.'ms '.($ok ? 'OK' : 'FAIL').' '.$sql.($error ? ' | '.$error : '')."\n";
		@file_put_contents($dir.'/slow.log', $line, FILE_APPEND | LOCK_EX);
	}
}