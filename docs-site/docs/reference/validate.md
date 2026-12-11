---
title: 验证器 API
sidebar_position: 62
---

`validate()` 接受三种入参：

| 入参 | 说明 |
| --- | --- |
| 数组规则 | `validate(array('title' => 'require'))`，最轻量 |
| 验证器名 | `validate('article')`，加载 `app/validators/article.php` |
| 验证器名 + 场景 | `validate('article', 'edit')`，只校验该场景内的字段 |

验证器类名同样等于文件名、不带 `Validate` 后缀，三种写法：

1. **命名空间类（推荐；与模型同名时必须用）**：`namespace app\validators; class User extends \FastPHP\tools\Validate`，两个同名类靠命名空间隔离 —— ThinkPHP 的 `app\validate\User` 也是这样；
2. **全局类**：`class Goods extends Validate`（继承框架提供的全局别名 `Validate`），要求项目里没有同名类或同名模型；
3. **返回实例**：文件里 `return` 一个 Validate 实例或规则数组，不声明类。

若写了全局类名却没 `namespace`、而项目里已有同名模型，框架会在 include 之前抛 `FastException` 提示，不会白屏。完整示例见开发手册 1.1。

### 基本用法

```php
$validate = validate(array(
	'title'    => 'require|length:2,50',
	'email'    => 'require|email',
	'mobile'   => 'mobile',
	'status'   => 'require|in:0,1,2',
	'price'    => 'float|between:0,99999',
	'password' => 'require|min:6|confirm:password_confirm',
	'content'  => 'require|min:10',
));

if(!$validate->check($this->post)){
	// 第一条错误
	$this->json(array('code' => 1, 'msg' => $validate->getError()));
}

// 全部错误
$errors = $validate->getErrors();   // array('title' => '标题不能为空', ...)
```

### 规则一览

| 规则 | 说明 |
|---|---|
| `require` | 必填（`''`、`null` 视为空） |
| `number` | 数字（整数或小数） |
| `integer` | 整数 |
| `float` | 浮点数 |
| `boolean` | `0/1/true/false` |
| `email` | 邮箱 |
| `mobile` | 中国大陆手机号 `1[3-9]\d{9}` |
| `phone` | 固定电话 |
| `url` / `ip` | URL / IP |
| `date` | 可被 `strtotime` 解析 |
| `alpha` / `alphaNum` / `alphaDash` | 纯字母 / 字母数字 / 字母数字下划线横线 |
| `array` / `json` | 数组 / 合法 JSON 字符串 |
| `accepted` | 同意条款（`1/true/on/yes`） |
| `in:a,b,c` / `notIn:a,b` | 枚举 |
| `between:a,b` / `notBetween:a,b` | 数值区间（含端点） |
| `length:a,b` | 字符长度区间（**中文按字符算**） |
| `max:n` / `min:n` | 长度上限 / 下限（中文按字符数） |
| `confirm:field` / `same:field` / `different:field` | 两次输入一致 / 相同 / 不同 |
| `eq/gt/egt/lt/elt:n` | 与固定值比较 |
| `regex:/^\d+$/` | 自定义正则 |
| `unique:table,field,except_id` | 数据库唯一性（需 DB） |

### 场景验证

```php
$validate = validate(array(
	'title'    => 'require|length:2,50',
	'email'    => 'require|email',
	'password' => 'require|min:6',
))->scene('edit', array('title', 'email'));   // 编辑场景只校验这两个

$validate->check($data);
```

### 自定义消息

```php
$validate = validate(
	array(
		'title' => 'require|length:2,50',
		'email' => 'require|email',
	),
	array(
		'title.require'  => '标题必须填写',
		'title.length'   => '标题长度需在 2-50 个字符之间',
		'email'          => '邮箱格式不正确',
	)
);
```

支持 `field.rule` 两级消息，也支持 `field` 级别的通配；消息里可用 `:field`（字段名）、`:rule`（规则名）占位。

### 批量收集

```php
$validate->batch(true)->check($data);   // 不遇到第一个错误就停
$validate->getErrors();                 // 一次性拿到所有错误
```

### 闭包规则

```php
$validate = validate(array(
	'code' => array(function($value, $data){
		return $value === 'ABC' ? true : '邀请码不正确';
	}),
));
```

返回 `true` 通过；返回字符串即为错误提示。

---
