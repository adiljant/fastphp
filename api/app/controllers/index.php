<?php
/*
FastPHP.com 轻快的实力派！ 
*/
class Index extends Controller{
	
	//__init 函数会在控制器被创建时自动运行用于初始化工作，如果您要使用它，请按照以下格式编写代码即可：
	/*
	public function __init(){
		parent::__init();
		//your code ......
	}
	*/
	public function index(){
		//系统会自动调用视图 index_index.php
		$this->json('api start from here (:');
	}
	
}