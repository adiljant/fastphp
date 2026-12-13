<?php
/**
 * 公共基础控制器
 * ------------------------------------------------------------------
 * 与具体应用无关、多个应用都要用的方法写在这里：统一 JSON 结构、
 * 公共登录检查、公共分页参数解析、公共返回码等。
 *
 * 各应用控制器继承它（app / admin / api 共用同一份）：
 *
 *     namespace app\controller;
 *     class Index extends \common\controller\Base {}
 *
 * common 目录在 Web 根之外，本身对应不了任何 URL，
 * 访问 /common/... 会直接 404，不能作为控制器使用。
 */
namespace common\controller;

use fast\Controller;

class Base extends Controller {

}
