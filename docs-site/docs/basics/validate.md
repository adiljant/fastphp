---
title: 验证器 Validate
sidebar_position: 25
---

## 基础用法


```php
$validate = validate(array(
	'title'    => 'require|length:2,50',
	'email'    => 'require|email',
	'mobile'   => 'mobile',
	'status'   => 'require|in:0,1,2',
	'price'    => 'float|between:0,99999',
));
if(!$validate->check($data)){
	$this->error($validate->getError());   // 第一条
}
print_r($validate->getErrors());           // 全部（需 batch）
```

## 规则表



| 规则                                                 | 说明                     |
| -------------------------------------------------- | ---------------------- |
| `require`                                          | 必填（`''`、`null` 视为空）    |
| `number` / `integer` / `float`                     | 数字 / 整数 / 浮点           |
| `boolean`                                          | `0/1/true/false`       |
| `email` / `mobile` / `phone` / `url` / `ip`        | 格式类                    |
| `date`                                             | 可被 `strtotime` 解析      |
| `alpha` / `alphaNum` / `alphaDash`                 | 纯字母 / 字母数字 / 字母数字下划线横线 |
| `array` / `json`                                   | 数组 / 合法 JSON           |
| `accepted`                                         | 同意条款（`1/true/on/yes`）  |
| `in:a,b,c` / `notIn:a,b`                           | 枚举                     |
| `between:a,b` / `notBetween:a,b`                   | 数值区间（含端点）              |
| `length:a,b`                                       | 字符长度（中文按字符算）           |
| `max:n` / `min:n`                                  | 长度上下限                  |
| `confirm:field` / `same:field` / `different:field` | 两次一致 / 相同 / 不同         |
| `eq/gt/egt/lt/elt:n`                               | 与固定值比较                 |
| `regex:/^\d+$/`                                    | 自定义正则                  |
| `unique:table,field,except_id`                     | 数据库唯一性                 |

## 场景验证



```php
$validate = validate(array(
	'title'    => 'require|length:2,50',
	'email'    => 'require|email',
	'password' => 'require|min:6',
))->scene('edit', array('title', 'email'));   // 编辑场景不校验密码
$validate->check($data);
```

## 自定义消息



```php
$validate = validate(
	array(
		'title' => 'require|length:2,50',
		'email' => 'require|email',
	),
	array(
		'title.require' => '标题必须填写',
		'title.length'  => '标题长度需在 2-50 个字符之间',
		'email'         => '邮箱格式不正确',
	)
);
```

支持 `字段.规则` 两级消息，也支持只写字段名做通配。

## 批量收集



```php
$validate->batch(true)->check($data);
$errors = $validate->getErrors();   // 一次性拿到所有错误
```

## 闭包规则



```php
$validate = validate(array(
	'code' => array(function($value, $data){
		return $value === 'ABC' ? true : '邀请码不正确';
	}),
));
```

返回 `true` 通过；返回字符串则作为错误提示（2.0 修了这里 ——1.x 会把字符串当 `true`）。

## 唯一性校验



```php
// 新增：用户名不能重复
'title' => 'unique:article,title'
// 编辑：排除自己
'title' => 'unique:article,title,'.$id.',id'
```

`unique:表名,字段名,排除值,排除字段`。表名写的是**去掉前缀**的逻辑名（前缀由配置自动补）。

## 实战：统一的表单验证方法



```php
class Base extends Controller {
	protected function check($rules, $messages = array()){
		$validate = $this->validate($rules, $messages);
		if(!$validate->batch(true)->check($this->request()->param())){
			$this->error(implode('；', $validate->getErrors()));
		}
		return $this->request()->param();
	}
}
```



```php
class Article extends Base {
	public function save(){
		$data = $this->check(array(
			'title'   => 'require|length:2,80',
			'content' => 'require|min:10',
			'cate_id' => 'require|integer|gt:0',
		));
		model('article')->create($data);
		$this->success('发布成功');
	}
}
```

> 1.x 的
> `dataChecker`
> 仍然保留，用于「表单字段批量过滤 / 拼接 SQL 条件」的老场景。新代码建议统一用
> `Validate`
> 。



***
