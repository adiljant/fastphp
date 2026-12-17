---
title: 控制器 Controller
sidebar_position: 22
---

## 最小控制器



```php
<?php
class Article extends Controller {
	public function index(){}
	public function detail(){}
}
```

文件名 = 控制器名 + `.php`，类名 = 控制器名 + `Controller`，两者大小写都要对上（Linux 区分大小写）。

## 生命周期



```text
入口 index.php
  → router() 解析 pathInfo
  → require app/controller/xxx.php
  → new Index()
  → __init()              公共初始化（登录校验、公共变量）
  → 目标方法()
  → display()             仅 FP_AUTO_DISPLAY = true
```

`__init()` 里必须调用 `parent::__init()`，否则 `$this->db`、`$this->templateDir` 不会初始化：



```php
public function __init(){
	parent::__init();
	if(empty($_SESSION['admin_id'])){$this->redirect(u('user', 'login'));}
}
```

## 输出与跳转



```php
$this->assign('list', $list);              // 模板变量
$html = $this->fetch();                    // 渲染成字符串（不输出）
$this->display();                          // 直接输出
$this->redirect('/login');                 // 302 跳转并 exit
$this->json($data);                        // {"status":"ok","data":...}
$this->json($data, 'error', 400);          // 2.0：自定义 type 和状态码
$this->success('保存成功', array('id' => 3), '/article');
$this->error('标题不能为空');               // 接口出 JSON，页面出提示页
```

`success()` / `error()` 会自动判断响应格式：`FP_API = true`、AJAX、`Accept: application/json`、JSON 请求体四种情况出 JSON，其余出带跳转的提示页。

`FP_API` 决定「响应格式」，`FP_AUTO_DISPLAY` 只决定「方法结束后要不要自动渲染模板」，两者互不影响：

```php
// public/api/index.php —— 接口应用
define('FP_API', true);
define('FP_AUTO_DISPLAY', false);

// public/admin/index.php —— 页面应用（控制器里手动 display() 也是页面）
define('FP_API', false);
define('FP_AUTO_DISPLAY', false);   // 关掉自动渲染，但 error() 仍出提示页
```

老入口没写 `FP_API` 时，框架继续用「`FP_AUTO_DISPLAY = false` 即接口」的旧规则判断，升级不会改变既有行为。

页面模式的提示页不是硬编码字符串，而是渲染 `fastphp/templates/jump.php`（成功绿色图标、失败红色图标、3 秒倒计时自动跳转 + 「立即前往」按钮）。想换成自己的页面，改 `config/view.php` 的 `jump` 键即可：

```php
// config/view.php
return array(
	'layout' => 'main',
	// null 用内置模板；也可以写绝对路径，或相对站点根的路径
	'jump'   => 'app/views/error/jump.php',
);
```

自定义模板里直接可用 `$status`（0 成功 / 1 失败）、`$msg`、`$url`、`$code`（HTTP 状态码）、`$data` 五个变量，不需要额外传参；模板文件不存在时自动回落到内置极简页，不会白屏。

## 请求类型（PHP 8 属性）

方法上直接标请求方法，URL 不变：

```php
use fast\tools\attribute\Post;
use fast\tools\attribute\Get;
use fast\tools\attribute\Method;

class Login extends Controller {

	#[Post]                     // 只允许 POST
	public function dologin(){
		// ...
	}

	#[Get]                      // 只允许 GET
	public function form(){}

	#[Method('POST', 'PUT')]    // 多方法
	public function save(){}
}
```

- 不匹配返回 **405**：接口应用出 JSON，页面应用出提示页；
- 在 `__init()` 之前拦截，不会执行鉴权、数据库等逻辑；
- 支持 `#[Get]`、`#[Post]`、`#[Put]`、`#[Delete]`、`#[Patch]`、`#[Options]`、`#[Head]` 和 `#[Method(...)]`；
- 表单里的 `_method` 同样生效（`<input type="hidden" name="_method" value="PUT">`）；
- PHP 7.3 下 `#[...]` 被当作 `#` 注释，方法不受限制，同一份代码不用改。

和路由表的 `method` 区别：属性贴在方法上、URL 不变；路由表是重写 URL。两者可以叠加。

## 常用属性



```php
class Article extends Controller {
	public $tableName = 'article';   // __init 后 $this->db 自动就绪
	public $tableKey  = 'id';
	public $order     = 'id desc';
	public function index(){
		$list = $this->dataList(15);        // 分页列表，分页对象在 $this->pager
		$this->pager;                       // 分页对象
		$row  = $this->getDataById();       // 用 $gets[0] 取一条
	}
}
```

## 基类方法不能被当成接口

下面这些是基类方法，URL 里写它们会被拦回 `index`，防止把内部方法暴露出去：



```text
__init display json dataList getDataById getDefaultVal skipToIndex
getCacher cache clearCache removeCache initVal intVal
assign fetch redirect success error request validate isPost isGet isAjax
```

所以你**不能**写 `?pathInfo=admin/success`。需要同名动作时换个方法名（如 `doSuccess`）。



***
