---
title: 图形验证码
sidebar_position: 29
---

`Captcha` 生成 PNG 验证码图片，答案自动写进 session，`check()` 校验。只依赖 GD，字体随框架提供。

## 一行出图

模板里最省事的写法：

```php
<?php captcha()->img(); ?>
```

`img()` 做三件事：生成图片、把答案（小写）写进 session、以 `image/png` 输出，然后应当结束请求。

## 控制器用法

```php
class Login extends Controller{

	// 验证码图片
	public function captcha(){
		captcha(array(
			'length'  => 4,
			'width'   => 110,
			'height'  => 36,
			'session' => 'login_captcha',
			'ttl'     => 180
		))->img();
		exit;
	}

	// 校验
	public function check(){
		$code = $this->request->get('code');
		$ok   = captcha(array('session' => 'login_captcha'))->check($code);
		$this->json(array('code' => $ok ? 1 : 0, 'msg' => $ok ? '通过' : '验证码错误'));
	}
}
```

`check()` 默认「校验通过即销毁」，同一张验证码不能提交第二次。需要允许多次尝试时传 `false`：

```php
captcha(array('session' => 'login_captcha'))->check($code, false);
```

## 配置项

默认值在 `config/captcha.php`（出厂版本在 `fastphp/config.php`）。整站改就改 `config/captcha.php`，只改本站就写 `app/config/captcha.php`：

```php
<?php
// config/captcha.php
return array('captcha' => array('length' => 4, 'width' => 110, 'height' => 36));
```

| 键 | 默认 | 说明 |
| --- | --- | --- |
| `length` | `4` | 字符个数，最少 2 |
| `width` / `height` | `110` / `36` | 图片尺寸，最小 60x20 |
| `charset` | 去掉了 o/l/i/0/1 | 随机因子 |
| `fontsize` | `16` | 字号 |
| `font` | `null` → 框架自带 `fastphp/tools/fonts/auxin.otf` | 字体文件，路径不存在直接抛 `FastException` |
| `line` | `6` | 干扰线条数 |
| `dot` | `80` | 干扰点数 |
| `angle` | `30` | 单个字符最大倾斜角度 |
| `session` | `fp_captcha` | session 键名，一页多个验证码时用它区分 |
| `ttl` | `300` | 有效期（秒），超时视为失效 |

取值的优先级（高 → 低）：**构造时传入 > 应用 `config/` > 全局 `config/` > 出厂默认 > 类内兜底**。

```php
<?php
// 整站配置已生效，这里只临时放宽宽度，其余键沿用配置
captcha(array('width' => 160))->img();

// 只读当前生效值
$c = captcha();
$c->option('width');    // 110
$c->option();           // 全部生效值

// 旧写法仍然可用：长度、宽、高（其余键照样读配置）
$c = new Captcha(4, 300, 80);
```

配置只在**构造时读取一次**，之后改 `sc()` 不会影响已创建的实例。

## 方法

| 方法 | 说明 |
| --- | --- |
| `img()` | 生成 + 写 session + 输出 PNG |
| `make()` | 只生成，返回 `GdImage`，自己输出 |
| `code()` | 当前验证码原文（小写） |
| `check($input, $clear = true)` | 校验，大小写不敏感 |
| `store()` | 手动把当前 code 写入 session |
| `clear()` | 删除当前 session 里的验证码 |
| `stored()` | 读已保存的答案，过期返回空串 |
| `destroy()` | 释放图片资源 |

## 注意

- 验证码依赖 session。`start_session()` 在 CLI 下不可用，`Captcha` 已做降级：CLI 只用进程内静态缓存，不会报错，方便写单测。
- `ttl` 在 `check()` 里判断，过期即错误并自动清除。
- 字符集去掉了 `o/l/i/0/1`，小字号下它们容易混。
- 输出前发 `Cache-Control: no-store`，避免浏览器缓存导致换了码还显示旧图。

## 模板里点击换图

```html
<img src="<?php echo u('user', 'captcha'); ?>"
     onclick="this.src='<?php echo u('user','captcha'); ?>?_='+Math.random()"
     width="110" height="36">
```

`?_=` 加随机数是为了绕开浏览器缓存。

## 完整示例：带验证码的登录

```php
class User extends Controller{

	public function login(){
		$this->display('login');
	}

	public function captcha(){
		captcha(array('length' => 4, 'session' => 'login_captcha', 'ttl' => 180))->img();
		exit;
	}

	public function doLogin(){
		if(!captcha(array('session' => 'login_captcha'))->check($this->request->post('code'))){
			return $this->error('验证码错误');
		}
		$data = $this->request->only(array('username', 'password'));
		$user = User::where('username', $data['username'])->find();
		if(!$user || $user['password'] !== md5($data['password'])){
			return $this->error('账号或密码错误');
		}
		set_session('user', $user);
		$this->success('登录成功', u('index', 'index'));
	}
}
```

```html
<form method="post" action="<?php echo u('user', 'doLogin'); ?>">
	<p><input name="username" placeholder="用户名"></p>
	<p><input name="password" type="password" placeholder="密码"></p>
	<p>
		<input name="code" maxlength="4" placeholder="验证码">
		<img src="<?php echo u('user','captcha'); ?>"
		     onclick="this.src='<?php echo u('user','captcha'); ?>?_='+Math.random()"
		     width="110" height="36">
	</p>
	<button type="submit">登录</button>
</form>
```

## 验证规则

验证器内置 `captcha` 规则，直接比对 session 里的答案，不用再手动 `check()`：

```php
$v = validate(array('captcha' => 'require|captcha'));
if(!$v->check($data)){
    return error($v->getError());
}
```

- 默认读 `config/captcha.php` 的 `session` 键（`fp_captcha`）；一页多个验证码用参数指定：`'captcha' => 'captcha:login_captcha'`。
- 大小写不敏感；超过 `ttl` 或从未生成都算失败，校验通过即销毁，不能重复提交。
- 不在验证器里时（手工拼数据、接口）仍可 `captcha()->check($code)`，语义一致。

规则细节见[验证器 · 图形验证码](/docs/basics/validate#图形验证码)。
