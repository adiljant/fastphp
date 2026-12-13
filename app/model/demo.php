<?php
namespace app\model;

use fast\Model;
/*
 * FastPHP 2.x 示例模型
 * 2.0：模型统一继承 Model
 *
 * 说明：不声明 $tableName 时不会连接数据库，可作为纯数据处理模型使用；
 *       声明 $tableName / $table 后即具备完整 CRUD、关联、软删除等能力。
 */
class Demo extends Model{

	// 需要操作数据表时打开下面一行（表名会自动加配置里的前缀）
	// protected $tableName = 'demo';

	/**
	 * 2.0 继承关系自检
	 */
	public function summary(){
		return array(
			'class'      => get_class($this),
			'parent'     => get_parent_class($this),
			'isModel'    => $this instanceof model ? 'yes' : 'no',
			'virtual'    => $this->isVirtual() ? 'yes' : 'no',
			'pk'         => $this->getPk(),
			'table'      => $this->getTableName(),
		);
	}
}