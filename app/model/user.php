<?php
namespace app\model;

use fast\Model;
/**
 * 测试模型：用户
 */
class User extends Model {

	protected $table = 'user';
	protected $pk    = 'id';

	public function getStatusAttr($value, $data){
		return $value == 1 ? '正常' : '禁用';
	}

	public function articles(){
		return $this->hasMany('article', 'user_id', 'id');
	}
}