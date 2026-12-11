<?php
/**
 * 数据库入口（门面）
 * FastPHP 2.0
 */
namespace FastPHP\tools;

class Database {

	/**
	 * 获取连接
	 */
	public static function connection($name = 'db'){
		$conf = self::config($name);
		return Connection::getInstance($conf, $name);
	}

	protected static function config($name){
		if(function_exists('sc')){
			$conf = sc($name);
			if(!empty($conf)){return $conf;}
		}
		throw new \FastException('数据库配置不存在：'.$name);
	}

	/**
	 * 获取查询对象
	 * @param string $table 表名（自动加前缀）
	 * @param string $alias 别名
	 * @param string $name  连接配置名
	 */
	public static function table($table, $alias = null, $name = 'db'){
		$q = new Query($table, $alias, self::connection($name));
		return $q;
	}

	/**
	 * 闭包事务
	 * Database::transaction(function($conn){ ... });
	 */
	public static function transaction(\Closure $callback, $name = 'db'){
		return self::connection($name)->transaction($callback);
	}

	/**
	 * 原生查询
	 */
	public static function query($sql, $bind = array(), $name = 'db'){
		return self::connection($name)->fetchAll($sql, $bind);
	}
}