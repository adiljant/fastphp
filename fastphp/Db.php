<?php
/**
 * Db 门面（对齐 ThinkPHP 的 Db）
 * ------------------------------------------------------------------
 * 用法：
 *     use fast\Db;
 *
 *     Db::name('user')->where('id', 1)->find();     // 等价 db('user')
 *     Db::table('fp_user')->select();
 *     Db::query('select * from fp_user where id = ?', array(1));
 *     Db::execute('update fp_user set name = ? where id = ?', array('a', 1));
 *     Db::transaction(function(){
 *         Db::name('user')->insert(array('name' => 'a'));
 *     });
 *
 * 连接配置读全局 config/db.php（应用 app/config/db.php 可覆盖），
 * 连接名 $name 默认 db，可传 'db2' 使用另一套配置。
 */
namespace fast;

class Db {

	/**
	 * 取连接对象（fast\tools\Connection）
	 */
	public static function connect($name = 'db'){
		$conf = \sc($name);
		if(empty($conf)){throw new \FastException("数据库配置 {$name} 不存在");}
		return \fast\tools\Connection::getInstance($conf, $name);
	}

	/**
	 * 取查询对象（链式），等价于 db($table)
	 */
	public static function name($table, $configName = 'db'){
		return \db($table, $configName);
	}

	/**
	 * 同 name()，ThinkPHP 里 table() 用于不带前缀的完整表名
	 */
	public static function table($table, $configName = 'db'){
		return \db($table, $configName);
	}

	public static function query($sql, $bind = array(), $name = 'db'){
		return self::connect($name)->query($sql, $bind);
	}

	public static function execute($sql, $bind = array(), $name = 'db'){
		return self::connect($name)->execute($sql, $bind);
	}

	public static function fetchAll($sql, $bind = array(), $name = 'db'){
		return self::connect($name)->fetchAll($sql, $bind);
	}

	public static function fetchOne($sql, $bind = array(), $name = 'db'){
		return self::connect($name)->fetchOne($sql, $bind);
	}

	/**
	 * 事务：回调抛异常自动回滚
	 */
	public static function transaction(\Closure $callback, $name = 'db'){
		return self::connect($name)->transaction($callback);
	}

	public static function startTrans($name = 'db'){
		return self::connect($name)->beginTransaction();
	}

	public static function commit($name = 'db'){
		return self::connect($name)->commit();
	}

	public static function rollback($name = 'db'){
		return self::connect($name)->rollback();
	}

	public static function lastInsertId($name = 'db'){
		return self::connect($name)->lastInsertId();
	}

	public static function getConfig($key = null, $name = 'db'){
		return self::connect($name)->getConfig($key);
	}

	public static function getTablePrefix($name = 'db'){
		return self::connect($name)->tablePrefix();
	}

	/**
	 * 其余方法透传到连接对象，例如 Db::pdo()
	 */
	public static function __callStatic($method, $args){
		$conn = self::connect('db');
		if(!method_exists($conn, $method)){
			throw new \FastException('Db 不支持的方法：'.$method);
		}
		return call_user_func_array(array($conn, $method), $args);
	}
}
