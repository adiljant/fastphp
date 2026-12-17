<?php
/**
 * 接口应用入口控制器
 * ------------------------------------------------------------------
 * 文件：api/app/controller/index.php     类名：Index（不加 Controller 后缀）
 * 该入口在 api/index.php 里设了 FP_API = true、FP_AUTO_DISPLAY = false，控制器自行输出 JSON。
 *
 * @link      https://fastphp.hawaskar.com
 * @copyright Copyright (c) 2010-2020 FastPHP.com
 * @license   https://fastphp.hawaskar.com/license
 * @package   FastPHP
 * @author    haijun liu mail:5213606@qq.com
 * @version   2.3.0
 */
namespace app\controller;

use fast\Controller;

class Index extends Controller {

	public function index(){
		$this->json(array('code' => 0, 'msg' => 'api start from here'));
	}

}
