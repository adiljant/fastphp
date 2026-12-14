---
title: 安全实践
sidebar_position: 50
---

## 框架自带的防护

FastPHP 的默认安全模型是「**输入不过滤，输出转义；值绑定，标识符白名单**」：

* SQL：所有值走 `?` 绑定（`EMULATE_PREPARES = false` 真预处理）；字段名、表名、`order` 字段、`raw` 片段过白名单，含 `;`、`--`、`/*`、`#` 直接抛 `FastException`；`update()` / `delete()` 不带条件直接抛异常
* XSS：模板输出用 `e()`（`htmlspecialchars` + `ENT_QUOTES`）
* 上传：扩展名白名单 + 真实 MIME 与扩展名一致性 + 图片二次 `getimagesize` + `is_uploaded_file`，`public/upload/.htaccess` 禁执行脚本
* Markdown：默认全部转义 HTML，`javascript:` / `vbscript:` / `data:`（图片除外）/ `blob:` / `filesystem:` / `file:` 协议链接一律拦截
* Session / Cookie：`HttpOnly`、`SameSite=Lax` 默认开启（config/session.php、config/cookie.php），HTTPS 请求下自动加 `Secure`

## SQL 注入

**不要**这样写：

```php
db('article')->whereRaw("id = ".$_GET['id']);      // 错
```

**要**这样写：

```php
db('article')->where('id', (int)$_GET['id']);
db('article')->whereRaw('id = ?', array((int)$_GET['id']));
```

## XSS

输出到 HTML 一律 `e()`：

```php
<?php echo e($row['title']); ?>
```

不要把 1.x 的 `FP_POST_FILTER` 当成主要防线 —— 它会破坏数据（把引号删掉），只在遗留项目里开。

## CSRF

框架提供两套 CSRF 机制，任选其一：

**方案一：Access 内置（推荐）**——config/access.php 里 `'token' => true` 后：

```php
// 表单里（action 可区分不同表单）
<?php echo access()->tokenField('login'); ?>
// 控制器里校验（一次性 token）
$this->access()->checkToken('login');
```

**方案二：token 助手**：

```php
// 表单里
<input type="hidden" name="__token__" value="<?php echo token(); ?>">
// 验证器规则里
'__token__' => 'require|token'
```

## 上传

直接用框架的 `Upload` 类，不要手写 `move_uploaded_file`：

```php
$res = upload(array(
	'maxSize'  => 2 * 1024 * 1024,
	'exts'     => array('jpg', 'png', 'webp'),
	'checkMime' => true,
))->one('file');
if(!$res['result']){$this->error($res['error']);}
```

要点：**白名单扩展名**、**大小上限**、**真实 MIME 校验**、**随机重命名**、**上传目录禁止执行 PHP**（包内 `.htaccess` 已带；Nginx 参考部署章节）。

验证器里的 `filemime` / `accept` 规则同样以**文件真实类型**为准，伪造 `Content-Type` 无法绕过。

## 越权

用模型的 `$readonly` 挡住批量赋值里的敏感字段：

```php
protected $readonly = array('user_id', 'is_admin', 'create_time');
```

再加一层业务校验：

```php
$article = model('article')->find($id);
if($article->user_id != $_SESSION['uid']){$this->error('无权操作');}
```

资源归属判断也可用 `Access::checkOwner($ownerId)`。

## IP 白名单 / 黑名单

`Access::checkIp()` 默认只信 `REMOTE_ADDR`（**伪造 `X-Forwarded-For` 无效**）。部署在可信代理（nginx / CDN）后面时，在入口文件写：

```php
define('FP_TRUST_PROXY', true);   // 之后才读取 X-Forwarded-For / X-Real-IP
```

## 登录与暴力破解

* 密码永远用框架封装好的哈希函数，不要自己 `md5`：

```php
$hash = hash_password($pwd);                 // password_hash 自动加盐
if(check_password($input, $row['pwd'])){...} // 校验（防时序攻击）
```

* 登录 / 验证码发送加限流，超限直接拒绝：

```php
$ip = request()->ip();
if(!throttle_hit('login:'.$ip, 5, 60)){
	$this->error('尝试次数过多，请 1 分钟后再试', null, 429);
}
```

## 强制 HTTPS

config/app.php 里：

```php
'forceHttps' => true,   // HTTP 请求 301 跳转 https
```

或入口文件 `define('FP_FORCE_HTTPS', true)`。

## 上线前必做

* 入口 `FP_ENV` 改为 `'production'`（调试面板、错误详情、404 兜底自动关闭）
* **删除演示/测试控制器**：`selftest`、`acl`、`media` 的 `upload`/`thumb` 等带副作用或有提权能力的示例，只在开发环境（`FP_DEBUG`）开放，上线务必从应用目录删除
* 数据库账号用最小权限，表前缀与库一致
* 上传目录与 `storage/` 之外都不要给 Web 写权限

***

