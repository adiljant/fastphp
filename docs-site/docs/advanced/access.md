---
title: 权限控制 Access
sidebar_position: 40
---

`fast\tools\Access`，全局别名 `Access`。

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
| 接口（`FP_API = true`）/ Ajax / JSON 请求 | JSON `{"code":403,"msg":"..."}`，HTTP 403 |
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

## 用了 Access，还需要在 AdminBase 里手写 isLogin() 吗

可以不写。`$authRules` 的检查时机和手写判断完全一样，都在 `Controller::__init()` 里，二选一即可。

**推荐写法：AdminBase 只声明规则，登录判断交给 Access**

```php
<?php
namespace app\controller;

use common\controller\Base;

class AdminBase extends Base {
    // 所有后台控制器默认必须登录；具体权限在子控制器里覆盖
    protected $authRules = array('*' => '*');
}
```

```php
<?php
namespace app\controller;

class Login extends AdminBase {
    // 登录相关页面整体放行，不用再维护 $noAuth 数组
    protected $authRules = array('*' => false);

    public function index(){ $this->display(); }
    public function captcha(){ captcha()->img(); exit; }
    public function dologin(){ /* ... */ }
}
```

再配合 `config/access.php`：

```php
'access' => array(
    'loginUrl' => '/admin/login/index.html',   // 未登录的页面请求跳这里
    'denyUrl'  => '/admin/index/index.html',   // 已登录但没权限跳这里
),
```

效果：
- 未登录访问任何后台页面 → 302 到 `loginUrl`
- 未登录调后台接口 / AJAX → HTTP 401 + `{"code":401,"msg":"请先登录"}`
- 已登录但没权限 → 页面跳 `denyUrl`，接口 403 JSON
- 登录控制器因为 `$authRules = false`，不会被拦

**什么时候仍然建议保留手写判断**

| 场景 | 建议 |
| --- | --- |
| 白名单是「控制器/方法」跨控制器共享 | 保留 AdminBase 的 `$noAuth`，集中一处好维护 |
| 登录检查前后还要加载站点配置、判断站点关闭 | 保留 `__init()`，顺序可控 |
| 未登录时要带 `redirect` 参数跳回原页面 | 手写 `redirect(u('login','index').'?redirect='.urlencode(...))` |
| 纯后台、每个控制器都继承 AdminBase | 用 `$authRules`，少写一段重复代码 |

两者不要叠加：AdminBase 里已经 `isLogin()` 拦过一次，再给同一个控制器设 `'*' => '*'` 只会多一次无意义的判断。

## 更多实战示例

### 1. 后台菜单按权限显示

```php
<?php if(auth('post.add')): ?>
    <a class="btn btn-primary" href="<?=u('article','add')?>">写文章</a>
<?php endif; ?>

<?php if(auth('post.delete')): ?>
    <button class="btn btn-danger" data-id="<?=$item['id']?>">删除</button>
<?php endif; ?>
```

`auth()` 只返回布尔，不会中断请求，适合模板里控制按钮、菜单、字段显隐。

### 2. 列表页：查看、编辑、删除三套权限

```php
class Article extends AdminBase {

    protected $authRules = array(
        '*'      => '*',            // 默认登录即可
        'index'  => 'post.view',    // 列表要查看权限
        'edit'   => 'post.edit',
        'delete' => 'post.delete',
    );

    public function index(){
        $list = ArticleModel::order('id desc')->paginate(15);
        $this->assign('list', $list);
        $this->display();
    }

    public function delete(){
        $this->access()->checkMethod('post');          // 只允许 POST
        $this->access()->checkToken('article_delete'); // CSRF

        $row = ArticleModel::get((int)$this->request()->post('id'));
        if(!$row){ $this->error('文章不存在', null, 404); }

        // 非超级管理员只能删自己的；拥有 post.edit.all 的组可以删全部
        $this->access()->checkOwner($row['user_id'], '不能删除他人的文章', 'post.edit');

        $row->delete();
        $this->success('删除成功');
    }
}
```

### 3. 组合权限：同时满足两个条件

```php
// 必须有发布权限，并且有编辑权限
$this->access()->check('post.edit&post.publish');

// 任意一个即可
$this->access()->check('post.edit|post.audit');

// 数组形式，等价于 a|b
$this->access()->check(array('post.edit', 'post.audit'));
```

### 4. 接口里主动返回 401 / 403

```php
class ApiBase extends Base {
    protected $authRules = array('*' => '*');

    public function __init(){
        parent::__init();
        // 额外要求：必须是 JSON 客户端、IP 在白名单
        $this->access()->checkIp();
    }
}
```

未登录时 `Access::deny()` 会自动判断：`FP_API = true`、`X-Requested-With`、`Accept: application/json` 任一成立就返回 JSON，否则跳 `loginUrl`。

```json
{"code":401,"msg":"请先登录","data":null}
```

### 5. CSRF：表单与 AJAX 两种提交

表单：

```php
<form method="post" action="<?=u('article','save')?>">
    <?=$this->access()->tokenField('article_save')?>
    ...
</form>
```

AJAX：

```php
<meta name="csrf-token" content="<?=$this->access()->token('article_save')?>">
<script>
fetch('<?=u('article','save')?>', {
    method: 'POST',
    headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': document.querySelector('meta[name=csrf-token]').content
    },
    body: JSON.stringify(data)
});
</script>
```

服务端：

```php
$this->access()->checkToken('article_save');
```

### 6. 按用户组从数据库读权限

```php
// config/access.php
'access' => array(
    'db'     => 'usergroup',   // 表名，会自动加前缀
    'groups' => array('admin' => array('*')), // 库里查不到时的兜底
),
```

`usergroup` 表至少要有 `name` / `rights` / `allow_ip` 三列，默认数据见下文「[权限存数据库](#权限存数据库)」一节的完整建表脚本。

登录时把组名写进 session：

```php
$this->access()->login(array(
    'uid'   => $user['id'],
    'name'  => $user['nickname'],
    'group' => $user['group_name'],   // editor / admin
));
```

之后 `auth('post.edit')`、`$this->checkAuth('post.edit')` 都会自动走库里的权限，不用改业务代码。

### 7. 退出登录

```php
public function logout(){
    $this->access()->logout();
    $this->redirect(u('login','index'));
}
```

`logout()` 会清空用户信息、重建 session id，并把该 session 里所有 CSRF token 一起清掉。

### 8. 常见坑

| 现象 | 原因 | 处理 |
| --- | --- | --- |
| 登录页也被拦 | Login 控制器继承了 AdminBase 的 `'*' => '*'` | 在 Login 里覆盖 `$authRules = array('*' => false)` |
| 未登录跳转到了 `/login` 而不是后台登录页 | `loginUrl` 没配或没带后缀 | 配成 `/admin/login/index.html` |
| 已登录仍提示没权限 | 组名和 `groups` 配置的键不一致 | 打印 `$this->access()->group()` 对照配置 |
| AJAX 收到 HTML 登录页 | 请求没有带 `X-Requested-With` 或 `Accept: application/json` | 前端加请求头，或入口 `define('FP_API', true)` |
| 超级管理员也被拦 | `super` 配置的组名与用户组不一致 | 检查 `'super' => 'admin'` 与登录时写入的 `group` |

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

权限多了以后写在配置里不好维护，可以建两张表：`usergroup`（用户组，存权限）和 `user`（用户，存登录名 / 密码 / 所属组）。

框架包根目录自带 `access.sql`，直接导入即可（表前缀按 `fp_` 写，`config/db.php` 的 `pre` 不是 `fp_` 时整体替换或去掉前缀）：

```bash
mysql -u root -p 你的库名 < access.sql
```

也可以把下面整段复制到 phpMyAdmin / Navicat 执行，内容与 `access.sql` 完全一致：

```sql
-- ============================================================
-- FastPHP Access 权限表建表脚本
-- 适用：MySQL 5.5+ / MariaDB 10+（InnoDB + utf8mb4）
-- 用法：在目标库中直接执行本文件；phpMyAdmin / Navicat 粘贴执行同样可以
--
-- 表前缀：以下按 config/db.php 的 pre = 'fp_' 书写；
--         若 pre 为其他值，请整体替换 fp_；若 pre 为空，去掉 fp_ 前缀。
-- 对应配置（config/access.php）：
--         'db' => 'usergroup',   // Access 读取 name / rights / allow_ip 三列
--
-- 注意：仓库自带的演示迁移（common/migrations/20261214000001_demo_tables.php）
--       也会建一张 fp_user 表（博客示例用，只有 id / nickname / avatar / status /
--       create_time）。如果你执行过 php cli.php migrate，fp_user 已存在，本脚本的
--       CREATE TABLE 会被跳过、缺少登录字段；请先 DROP TABLE `fp_user`; 再执行本
--       脚本，或自行 ALTER 补齐 username / password / group 等列。
-- ============================================================

-- ----------------------------
-- 用户组表：Access 的权限来源
-- ----------------------------
CREATE TABLE IF NOT EXISTS `fp_usergroup` (
  `id`          int unsigned NOT NULL AUTO_INCREMENT COMMENT '组 ID',
  `name`        varchar(32)  NOT NULL DEFAULT '' COMMENT '组名：guest / user / editor / admin',
  `rights`      text         COMMENT '权限列表，逗号或竖线分隔：post.add,post.edit,comment.* ；* 表示全部',
  `allow_ip`    varchar(255) NOT NULL DEFAULT '' COMMENT '该组允许的 IP，逗号分隔，支持 192.168.* 与 10.0.0.0/8',
  `sort`        int          NOT NULL DEFAULT 0  COMMENT '排序，越小越靠前（后台展示用）',
  `remark`      varchar(255) NOT NULL DEFAULT '' COMMENT '备注',
  `create_time` int unsigned NOT NULL DEFAULT 0  COMMENT '创建时间（时间戳）',
  `update_time` int unsigned NOT NULL DEFAULT 0  COMMENT '更新时间（时间戳）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='FastPHP 用户组（Access 权限来源）';

-- 默认四个组，与 config/access.php 出厂 groups 一致
INSERT IGNORE INTO `fp_usergroup`
  (`id`, `name`, `rights`, `allow_ip`, `sort`, `remark`) VALUES
  (1, 'guest',  '',                                   '',  0, '游客（未登录）'),
  (2, 'user',   'post.add,post.edit.own,comment.add', '', 10, '普通用户'),
  (3, 'editor', 'post.*,comment.*',                   '', 20, '编辑'),
  (4, 'admin',  '*',                                  '', 99, '超级管理员（拥有全部权限）');

-- ----------------------------
-- 用户表
-- ----------------------------
CREATE TABLE IF NOT EXISTS `fp_user` (
  `id`              int unsigned NOT NULL AUTO_INCREMENT COMMENT '用户 ID，登录后写入 session 的 uid',
  `username`        varchar(50)  NOT NULL DEFAULT '' COMMENT '登录名',
  `password`        varchar(255) NOT NULL DEFAULT '' COMMENT '密码哈希：hash_password() / password_hash() 的结果',
  `nickname`        varchar(50)  NOT NULL DEFAULT '' COMMENT '昵称',
  `email`           varchar(100) NOT NULL DEFAULT '' COMMENT '邮箱',
  `avatar`          varchar(255) NOT NULL DEFAULT '' COMMENT '头像地址',
  `group`           varchar(32)  NOT NULL DEFAULT 'user' COMMENT '所属用户组，对应 fp_usergroup.name（保留字，SQL 中需加反引号）',
  `status`          tinyint(1)   NOT NULL DEFAULT 1 COMMENT '状态：1 正常，0 禁用',
  `last_login_ip`   varchar(45)  NOT NULL DEFAULT '' COMMENT '最后登录 IP（长度兼容 IPv6）',
  `last_login_time` int unsigned NOT NULL DEFAULT 0  COMMENT '最后登录时间（时间戳）',
  `create_time`     int unsigned NOT NULL DEFAULT 0  COMMENT '注册时间（时间戳）',
  `update_time`     int unsigned NOT NULL DEFAULT 0  COMMENT '更新时间（时间戳）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`),
  KEY `idx_group` (`group`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='FastPHP 用户表';

-- 默认管理员：admin / admin123（bcrypt 哈希），上线前务必修改密码
INSERT IGNORE INTO `fp_user`
  (`id`, `username`, `password`, `nickname`, `group`, `status`, `create_time`) VALUES
  (1, 'admin', '$2y$10$Zzz3biLRI0IUVAdARtQTf.SCCMPG.ysNKLvDJIgRNhicstr5TDeRG', '管理员', 'admin', 1, UNIX_TIMESTAMP());
```

配置改成：

```php
'db' => 'usergroup',
```

读取顺序：先按组名查库，查到就用库里的 `rights`；查不到再回落 `groups` 配置。所以配置里的 `groups` 可以只留 `admin`，其余全部走库。

`rights` 字段用逗号或竖线分隔，支持 `post.*` 通配；`allow_ip` 用逗号分隔，会并入 IP 白名单。

默认管理员是 `admin` / `admin123`（脚本里存的是 bcrypt 哈希），上线前务必改密码。改法：

```php
$newHash = hash_password('你的新密码');
db('user')->where('id', 1)->update(array('password' => $newHash));
```

登录时把库里的用户写进 session，`group` 取 `user` 表的 `group` 列：

```php
$user = db('user')->where('username', $username)->find();
if(!$user || !check_password($password, $user['password'])){
	$this->error('账号或密码错误');
}
if((int)$user['status'] !== 1){
	$this->error('账号已被禁用');
}
$this->access()->login(array(
	'uid'   => $user['id'],
	'name'  => $user['nickname'],
	'group' => $user['group'],     // 对应 usergroup.name
));
```

> 注意：仓库自带的演示迁移 `common/migrations/20261214000001_demo_tables.php` 也会建一张 `user` 表（博客示例用，只有 `id` / `nickname` / `avatar` / `status` / `create_time`）。如果先执行过 `php cli.php migrate`，`user` 表已存在，`access.sql` 里的 `CREATE TABLE IF NOT EXISTS` 会被跳过、缺少 `username` / `password` / `group` 等列；请先 `DROP TABLE` 再导入，或按 `access.sql` 的字段自行 `ALTER TABLE` 补齐。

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
