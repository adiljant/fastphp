<?php
/**
 * Table —— 单表查询对象（Query 的具名子类）
 * FastPHP 2.0
 *
 * db('article') 实际就是 new Table(配置, 'article', 'db')，
 * 它继承 Query，所以链式方法全部可用，且返回的仍是 Db 实例。
 *
 * 与 Query 的唯一差别：构造时自动绑定 Connection，调用方不必关心连接。
 */
namespace fast\tools;

class Table extends Query {

	public function __construct($conf = array(), $table = '', $name = 'db'){
		$conn = Connection::getInstance($conf, $name);
		parent::__construct($table, null, $conn);
	}

	/**
	 * 静态入口：Table::getInstance($conf, 'article', 'db')
	 * 每次返回独立实例，链式状态互不污染。
	 */
	public static function getInstance($conf, $tableName, $configName = 'db'){
		return new Table($conf, $tableName, $configName);
	}
}