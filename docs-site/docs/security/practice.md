---
title: 安全实践
sidebar_position: 50
---

## 框架自带的防护

FastPHP 的默认安全模型是「**输入不过滤，输出转义；值绑定，标识符白名单**」：

* SQL：所有值走 `?` 绑定（`EMULATE_PREPARES = false` 真预处理）；字段名、表名、`order` 字段、`raw` 片段过白名单，含 `;`、`--`、`/*`、`#` 直接抛 `FastException`；`update()` / `delete()` 不带条件直接抛异常
* XSS：模板输出用 `e()`（`htmlspecialchars` + `ENT_QUOTES`）；分页链接、`halt()` 消息默认转义；路由路径参数过字符白名单，非法字符返回 400
* 上传：扩展名白名单 + 真实 MIME 与扩展名一致性 + 图片二次 `getimagesize` + **真实 `filesize()` 判大小** + `is_uploaded_file`，文件名剥离点号，`public/upload/.htaccess` 禁执行脚本
* Markdown：默认全部转义 HTML，`javascript:` / `vbscript:` / `data:`（图片与 `svg` 一律拦截）/ `blob:` / `filesystem:` / `file:` 协议链接一律拦截
* Session / Cookie：`HttpOnly`、`SameSite=Lax` 默认开启（config/session.php、config/cookie.php），HTTPS 请求下自动加 `Secure`；登录成功自动 `session_regenerate_id()` 防会话固定
* 缓存：文件缓存键先哈希、写入限定在缓存目录 `realpath` 边界内、读取校验 HMAC 签名，键名无法跳出缓存目录读写任意文件
* 跳转：`Response::redirect()`、控制器 `redirect()/success()/error()`、`Access::deny()` 的跳转都走 `fast\tools\Url::safeRedirect()` 白名单（2.7.2 起统一收敛），仅放行站内相对路径与同源地址；`//evil.com`、`/\evil.com` 这类变体、`javascript:`、`data:`、控制字符、外部域名一律降级为站点根
* Host 头：`Url::host()` 校验 `HTTP_HOST`（只允许域名 / IPv4 / `[IPv6]` + 可选端口）；`Request::url()`、`forceHttps` 的 301 都先校验 Host 并去掉 `REQUEST_URI` 的控制字符；`X-Forwarded-Proto` 仅在 `FP_TRUST_PROXY=true` 时采信
* SQL 标识符：`Query` 的字段 / 排序函数表达式改走正例白名单（只允许 `函数名(标识符/数字/*/字面量/逗号/点)` + 可选别名 / `asc|desc`），`UNION`、子查询、`sleep()`、`load_file()`、`information_schema` 被拒绝；派生表只允许 `(SELECT ...)` 形态
* 解压：图片解压按像素上限校验，防 zip 解压炸弹

## 异常与 HTTP 状态码

`FastException` 支持携带 HTTP 状态码，抛出时按码输出，不再一律渲染成 500 HTML：

```php
throw new \FastException('文章不存在', 404);      // 页面返回 404
throw new \FastException('无权访问', 403);
```

框架内部已按语义传码：路由验证失败 422、请求方式不允许 405、非法路径参数 400、控制器/方法不存在 404、鉴权拒绝沿用 `Access::deny()` 传入的码。请求带 `Accept: application/json`（或 AJAX）时，异常输出 JSON：`{"code":..,"msg":..,"data":null}`；否则走开发调试页或生产错误页。2.7.2 起 **非 `FastException` 的错误（`Error` / 普通 `Exception` / 致命错误）在 JSON 请求下同样返回该结构**，不再输出 HTML 500 页。自定义错误页时注意读取异常携带的状态码，模板里可直接用 `$title`（框架已转义）。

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

令牌校验是 **fail-closed** 的：校验未通过（令牌缺失、过期、已使用）一律拒绝，不存在放行路径。

## 会话固定

登录成功前框架会重新打开会话并 `session_regenerate_id()`，旧会话 ID 立即失效，攻击者无法把已知会话 ID 固定给受害者。自定义登录流程时同样要保持这个顺序：

```php
$access = access();
$access->reopenSession();          // 先重开会话
$access->login($uid);              // 内部完成 session_regenerate_id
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

要点：**白名单扩展名**、**大小上限（按真实 `filesize()` 判定，伪造请求头无效）**、**真实 MIME 校验**、**随机重命名**、**上传目录禁止执行 PHP**（包内 `.htaccess` 已带；Nginx 参考部署章节）。

验证器里的 `filemime` / `accept` 规则同样以**文件真实类型**为准，伪造 `Content-Type` 无法绕过。

## 开放重定向

跳转外部地址前过白名单，防止用站点做跳板钓鱼：

```php
// 框架内部已自动校验：$this->redirect($target) / Response::redirect($target)
// 只放行相对路径（./、/xxx）与同源绝对地址
// //evil.com、/\evil.com、javascript:、data:、控制字符、外部域名一律降级为站点根
```

自行拼跳转目标时，不要直接把 `$_GET['url']` 丢给 `redirect()`，先用 `\fast\tools\Url::safeRedirect($url, '/')` 过滤。

**同源判断的域名**：推荐在入口或 `config/app.php` 显式指定站点域名，避免依赖可伪造的 `Host` 头：

```php
define('FP_SITE_HOST', 'example.com');   // 或在 config/app.php 写 'siteHost' => 'example.com'
```

配置后 `Url::safeRedirect()` 的同源比较只信配置值；未配置时才回落到校验过的 `HTTP_HOST`。

> 若业务确实需要跳转到外部域名（例如第三方登录回调），请用白名单显式判断后自行 `header('Location: ...')`，不要绕过白名单往 `redirect()` 里塞外部地址。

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

跳转地址用校验过的 `Host` 拼接（防 Host 头注入 / 缓存投毒），`REQUEST_URI` 会去掉控制字符。**`X-Forwarded-Proto: https` 仅在 `define('FP_TRUST_PROXY', true)` 时采信**（与 `Request::ip()` 一致）；未开启时任意客户端伪造该头无法绕过强制 HTTPS。

## 内容安全头

框架不主动输出安全响应头，请统一在 Nginx / Apache 层添加：

```nginx
add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "SAMEORIGIN" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header Content-Security-Policy "default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'" always;
```

## 上线前必做

* 入口 `FP_ENV` 设为 `'production'`（调试面板、错误详情、404 兜底自动关闭）。**未定义 `FP_ENV` 时按 `production` 处理**：推荐由服务器环境变量注入（nginx `fastcgi_param FP_ENV production`、Apache `SetEnv FP_ENV production`），避免入口文件漏写；开发环境显式注入 `development`
* **删除演示/测试控制器**：`selftest`、`acl`、`media` 的 `upload`/`thumb` 等带副作用或有提权能力的示例，只在开发环境（`FP_DEBUG`）开放，上线务必从应用目录删除
* 数据库账号用最小权限，表前缀与库一致
* 上传目录与 `storage/` 之外都不要给 Web 写权限
* 本地敏感配置用 `*.local.php` 命名（框架加载配置时自动跳过，不随包覆盖）

***

## 2.7.4 安全与可靠性修复说明

- **`forceHttps` 生效优先级**：不再预先定义 `FP_FORCE_HTTPS = false` 常量，仅当入口文件显式 `define('FP_FORCE_HTTPS', ...)` 时覆盖 `config/app.php` 的 `forceHttps` 配置。
- **大小写归一化鉴权**：路由分发层对 `$baseMethods`、控制器层 `Guard::initAuth()` 对 `$authRules` 均按小写归一化匹配，杜绝利用 PHP 方法名大小写不敏感绕过拦截或鉴权。
- **限流并发安全**：`fast\tools\Throttle::hit()` 改为单文件句柄 `flock(LOCK_EX)` 原子读改写，修正窗口边界为 `>= $window`，并加入过期限流文件 `gc()` 清理。
- **CSRF 令牌过期校验**：`Access::checkToken()` 现已显式检查 `$store[$key]['e'] <= time()`，过期令牌在清理前也无法通过校验。
- **目录最小权限**：`Access::ensureSession()` 与 `init_config()` 创建目录权限从 `0777` 收敛为 `0750`（系统临时回退目录为 `0700`），且 `ensureSession()` 仅在 `FP_SESSION_TYPE === 'file'` 时覆写 `session_save_path`。
- **反序列化纵深防御**：`FileCacher::get()` 使用 `unserialize(..., array('allowed_classes' => array('stdClass')))`（兼容 `stdClass` 缓存并阻断任意类反序列化），`RedisCacher::get()` 使用 `unserialize(..., array('allowed_classes' => false))`。
