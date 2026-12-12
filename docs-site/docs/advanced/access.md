---
title: 权限控制 Access
sidebar_position: 40
---

`FastPHP\tools\Access`，全局别名 `Access`。

它管四件事：谁登录了、这个用户能不能做这件事、表单是不是本站发的、这个 IP 让不让进。设计上参考了 Typecho 的 `Typecho_Access`，但实现是独立的，没有引入任何依赖。

## 配置

`config/access.php`（全局，所有应用共用）；只改某个应用就写 `<应用目录>/config/access.php`：

```php
'access' => array(
	'session'   => 'user',      // 登录用户放在 session 的哪个键
	'uid'       => 'uid',       // 用户数组里的主键字段
	'group'     => 'group',     // 用户数组里的用户组字段
	'guest'     => 'guest',     // 未登录时算哪个组
	'super'     => 'admin',     // 超级组，默认拥有全部权限
	'groups'    => array(       // 组名 => 权限列表
		'guest'  => array(),
		'user'   => array('post.add', 'post.edit.own', 'comment.add'),
		'editor' => array('post.*', 'comment.*'),
		'admin'  => array('*'),
	),
	'db'        => null,        // 可选：用户组表名，权限改从库里读
	'loginUrl'  => '/login',    // 页面请求未登录时跳这里
	'denyUrl'   => null,        // 页面请求无权限时跳这里
	'token'     => false,       // 是否开启 CSRF
	'tokenKey'  => '_token',    // 表单 / 参数里的 token 字段名
	'tokenTtl'  => 7200,        // token 有效期（秒）
	'tokenOnce' => true,        // token 是否一次性
	'ipAllow'   => array(),     // IP 白名单，非空时只有名单内可进
	'ipDeny'    => array(),     // IP 黑名单
),
```

完整默认值在 `config/access.php` 里（出厂版本在 `fastphp/config.php` 的 `access` 段）。应用自己的 `app/config/access.php` 只写要改的部分即可（会递归合并）。

## 登录与退出

```php
$access = access();          // 函数形式
$access = $this->access();   // 控制器里的写法，同一个单例
```

登录：

```php
$access->login(array(
	'uid'   => $user['id'],
	'name'  => $user['nickname'],
	'group' => $user['group'],      // user / editor / admin
));
```

退出：

```php
$access->logout();
```

`login()` 会重建 session id（防会话固定攻击），`logout()` 会清掉用户信息和全部 token。

读取状态：

```php
$access->isLogin();   // bool
$access->uid();       // 未登录返回 0
$access->group();     // 未登录返回 guest
$access->user();      // 整个用户数组
$access->rights();    // 当前组的权限数组
$access->isSuper();   // 是否超级组
```

## 权限判断

规则语法：

| 写法 | 含义 |
| --- | --- |
| `post.add` | 精确匹配 |
| `post.*` | 前缀通配，命中 `post.add`、`post.edit.own` |
| `*` | 只要登录就行 |
| `a\|b` | 任意一个 |
| `a&b` | 必须都有 |
| `array('a', 'b')` | 任意一个，等价于 `a\|b` |

```php
// 不通过就终止请求
$this->checkAuth('post.add');
$this->access()->check('post.add', '你没有发帖权限');

// 只返回布尔，不终止（模板、菜单里用）
if(auth('post.add')){ ... }
if($this->access()->can('post.add')){ ... }
```

拒绝时的行为：

| 场景 | 结果 |
| --- | --- |
| 接口 / Ajax / `FP_AUTO_DISPLAY = false` | JSON `{"code":403,"msg":"..."}`，HTTP 403 |
| 未登录，且规则是 `*` | HTTP 401 |
| 普通页面请求 | 跳 `loginUrl` / `denyUrl`；都没配就抛 FastException 走错误页 |

## 控制器自动鉴权

不想在每个方法里写 check，就在控制器顶部声明 `$authRules`：

```php
class Article extends Controller {

	protected $authRules = array(
		'*'      => '*',              // 默认：所有方法都要登录
		'index'  => false,            // 首页放行
		'add'    => 'post.add',       // 发帖要权限
		'edit'   => 'post.edit',
		'delete' => 'post.delete',
	);
}
```

匹配顺序：方法名 → `'*'` → 都不匹配就放行。`false` 表示这个方法跳过鉴权。`$authRules = '*'` 是简写，等价于 `array('*' => '*')`。

鉴权在 `__init()` 里执行。覆写 `__init()` 时要先写自己的逻辑再 `parent::__init()`，否则自己的代码会跑在鉴权之前。

## CSRF token

开启 `'token' => true` 后，POST 请求都要带 token。

表单里：

```php
<form method="post">
	<?php echo $this->access()->tokenField('article_add'); ?>
	...
</form>
```

或者自己取：

```php
$token = $this->access()->token('article_add');
```

校验：

```php
public function save(){
	$this->access()->checkToken('article_add');   // 不通过直接 403 终止
	...
}
```

token 存在 session 里，**按 action 隔离**（不同表单互不干扰），默认一次性，有效期 `tokenTtl`。Ajax 不方便放表单字段时，改用请求头：

```text
X-CSRF-Token: <token>
X-Token:      <token>
```

## 资源归属

改别人的文章、删别人的评论，这类判断用 `checkOwner()`：

```php
$row = model('article')->find($id);
$this->access()->checkOwner($row['user_id'], '不能编辑他人的文章');
```

超级组直接放行；普通用户的 uid 与 `$row['user_id']` 不一致就拒绝。

想让某些用户能操作全部，给它加一个 `.all` 权限，第三个参数传权限前缀：

```php
// 用户拥有 post.edit.all 时，checkOwner(..., 'post.edit') 直接放行
$this->access()->checkOwner($row['user_id'], null, 'post.edit');
```

## IP 限制

```php
'ipDeny'  => array('1.2.3.4', '9.9.*'),
'ipAllow' => array(),        // 非空时，只有名单内的 IP 能进
```

支持三种写法：精确 IP `1.2.3.4`、通配 `192.168.*`、CIDR `10.0.0.0/8`。

```php
$this->access()->checkIp();   // 不通过直接 403
```

注意 `ipAllow` 非空就等于「只允许这些网段」，适合后台、内网接口；它和 `ipDeny` 是先后两道关，先查黑名单，再查白名单。

## 权限存数据库

权限多了以后写在配置里不好维护，可以建一张用户组表：

```sql
CREATE TABLE fp_usergroup (
	id       int unsigned primary key auto_increment,
	name     varchar(32)  not null,          -- user / editor / admin
	rights   text,                           -- post.add,post.edit,comment.*
	allow_ip varchar(255) default ''         -- 可选：该组限定的 IP
);
```

配置改成：

```php
'db' => 'usergroup',
```

读取顺序：先按组名查库，查到就用库里的 `rights`；查不到再回落 `groups` 配置。所以配置里的 `groups` 可以只留 `admin`，其余全部走库。

`rights` 字段用逗号或竖线分隔，支持 `post.*` 通配；`allow_ip` 用逗号分隔，会并入 IP 白名单。

## 和 set_token() 的关系

框架另有一对单 cookie token 函数 `set_token()` / `get_token()`：不分动作、不设有效期、用完即删，适合简单表单。需要按动作隔离、带有效期、可一次性消费时用 `Access` 的 `token()` / `checkToken()`。

## 一个完整的登录控制器

```php
class Login extends Controller {

	protected $authRules = array('*' => false);   // 登录页本身不需要鉴权

	public function index(){
		$this->display();
	}

	public function submit(){
		$data = $this->request()->post();

		$validator = $this->validate(array(
			'username' => 'require|length:3,20',
			'password' => 'require|length:6,32',
		));
		if(!$validator->check($data)){
			$this->error($validator->getError());
		}

		$user = db('user')->where('username = ?', array($data['username']))->find();
		if(empty($user) || !password_verify($data['password'], $user['password'])){
			$this->error('账号或密码错误');
		}

		$this->access()->login(array(
			'uid'   => $user['id'],
			'name'  => $user['nickname'],
			'group' => $user['group'],
		));
		$this->success('登录成功', null, u('index', 'index'));
	}
}
```

***
