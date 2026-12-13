<?php
namespace app\model;

use fast\Model;
/**
 * 测试模型：虚拟模型（无数据表）
 */
class Stat extends Model {

	protected $virtual = true;

	public function dashboard(){
		$m = new self();
		$m->setRawData(array(
			'user_total'    => 1234,
			'article_total' => 5600,
		));
		return $m;
	}

	public function getUserTotalAttr($value, $data){
		return number_format($value);
	}
}