<?php
namespace app\model;

use fast\Model;
/**
 * 测试模型：文章（覆盖 2.0 大部分模型特性）
 */
class Article extends Model {

	protected $table              = 'article';
	protected $pk                 = 'id';
	protected $autoWriteTimestamp = true;          // 自动时间戳
	protected $timestampType      = 'int';
	protected $softDelete         = true;          // 软删除
	protected $deleteTime         = 'delete_time';
	protected $readonly           = array('user_id');   // 只读字段
	protected $casts              = array(
		'views'  => 'int',
		'price'  => 'float',
		'is_top' => 'bool',
		'status' => 'int',
	);
	protected $json   = array('extra', 'images');  // JSON 字段
	protected $type   = array('cate_id' => 'int');   // 类型转换（ThinkPHP 写法）
	protected $append = array('url');                // 输出追加访问器字段
	protected $map    = array('cate_id' => 'category_id');  // 字段映射
	protected $hidden = array('content');
	protected $event  = array('before_insert' => 'onBeforeInsert');

	public static $events = array();
	public static $initialized = false;

	// 字段自动完成：仅新增时写入
	protected $insert = array('is_top' => 1);

	/* ---------------- 初始化 ---------------- */

	protected function initialize(){
		self::$initialized = true;
	}

	/* ---------------- 事件 ---------------- */

	protected function onBeforeInsert($model){
		self::$events[] = 'before_insert';
	}

	/* ---------------- 获取器 ---------------- */

	public function getStatusAttr($value, $data){
		$map = array(0 => '草稿', 1 => '已发布', 2 => '已下线');
		return isset($map[$value]) ? $map[$value] : $value;
	}

	public function getUrlAttr($value, $data){
		return '/article/'.(isset($data['id']) ? $data['id'] : 0).'.html';
	}

	/* ---------------- 修改器 ---------------- */

	public function setTitleAttr($value, $data){
		return trim((string)$value);
	}

	/* ---------------- 搜索器 ---------------- */

	public function searchTitleAttr($query, $value, $data){
		if($value !== '' && !is_null($value)){
			$query->where('title', 'like', '%'.$value.'%');
		}
	}

	public function searchStatusAttr($query, $value, $data){
		if($value !== '' && !is_null($value)){
			$query->where('status', $value);
		}
	}

	/* ---------------- 查询范围 ---------------- */

	protected function scopePublished($query){
		$query->where('status', 1);
	}

	protected function scopeCate($query, $cateId){
		$query->where('cate_id', $cateId);
	}

	/* ---------------- 关联 ---------------- */

	public function user(){
		return $this->belongsTo('user', 'user_id', 'id');
	}

	public function comments(){
		return $this->hasMany('comment', 'article_id', 'id');
	}

	public function tags(){
		return $this->belongsToMany('tag', 'article_tag', 'article_id', 'tag_id');
	}
}