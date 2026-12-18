---
title: 验证器 Validate
sidebar_position: 28
---

验证器负责在数据进入业务逻辑前做一次检查：字段是否必填、格式对不对、两次密码是否一致、表单令牌是否有效。FastPHP 的验证器按 ThinkPHP 的组织方式实现，写法、命名、报错口径都能直接对上。

## 验证器

验证器有两种用法：写在验证器类里，或者在控制器里临时给一组规则。

### 定义验证器

一个文件一个类，文件名与类名一致（小写文件名、首字母大写类名），放在 `app/validate/`；
也支持下划线命名，例如 `class UserAuth` 对应 `user_auth.php`，两种都能被自动找到。
三个应用共用的规则放 `common/validate/`，`validate('User')` 在应用目录找不到时会自动回落到公共目录。

```php
<?php
// 文件：app/validate/user.php
namespace app\validate;

class User extends \fast\tools\Validate
{
    // 验证规则
    protected $rule = array(
        'nickname'  => 'require|length:2,20',
        'email'     => 'email',
        'mobile'    => 'mobile',
        '__token__' => 'token',
    );

    // 说明：必填规则写 require（ThinkPHP 风格）；写成 required 也兼容，
    // 两者等价，任选一种即可。

    // 错误信息
    protected $message = array(
        'nickname.require' => '昵称不能为空',
        'nickname.length'  => '昵称长度必须是 2 ~ 20 个字符',
        'email.email'      => '邮箱格式不正确',
    );

    // 字段描述，供 :field 占位使用
    protected $field = array(
        'nickname' => '昵称',
        'email'    => '邮箱',
    );

    // 验证场景
    protected $scene = array(
        'add'  => array('nickname', 'email', 'mobile'),
        'edit' => array('nickname'),
        'api'  => array('nickname' => 'require|max:4'),
    );
}
```

四个属性各管一件事：`$rule` 是规则，`$message` 是提示语，`$field` 是字段中文名，`$scene` 是"哪一组场景只验哪些字段"。

### 在控制器里使用

```php
class User extends Controller
{
    public function add()
    {
        // 验证器 + 场景，失败直接抛 ValidateException
        $data = $this->validate($this->request()->post(), 'User.add');
        model('user')->create($data);
        $this->success('添加成功');
    }

    public function edit()
    {
        $data = $this->validate($this->request()->post(), 'User.edit');
        model('user')->save($data);
        $this->success('保存成功');
    }
}
```

`'User.add'` 的点号前半段是验证器名，后半段是场景名。不写场景时用全部规则：

```php
$this->validate($data, 'User');
```

不写验证器、只给规则数组时，返回的是验证器实例，由调用方自己决定怎么处理失败：

```php
$validate = $this->validate(array(
    'title'   => 'require|length:2,80',
    'content' => 'require|min:10',
));
if (!$validate->check($data)) {
    $this->error($validate->getError());
}
```

全局函数 `validate()` 用法一致：

```php
$validate = validate($data, 'User.edit');       // 直接验证，失败抛异常
$validate = validate(array('title' => 'require')); // 返回实例
```

### 捕获验证异常

```php
use fast\tools\ValidateException;

try {
    $data = $this->validate($post, 'User.add');
} catch (ValidateException $e) {
    $e->getMessage();   // 第一条错误
    $e->getError();     // 同上
    $e->getErrors();    // array('字段' => '提示')
    $e->getData();      // 被验证的数据
}
```

需要一次性返回全部错误时，第四个参数传 `true`（批量模式）：

```php
$this->validate($post, 'User.add', array(), true);
```

## 验证规则

### 三种写法

```php
// 字符串：用 | 分隔，用 : 传参
'title' => 'require|length:2,80'

// 数组：列表式
'title' => array('require', 'length:2,80')

// 数组：关联式（ThinkPHP 老写法）
'title' => array('require', 'length' => '2,80')
```

### 规则传参

冒号后面是参数，逗号分隔：

```php
'status' => 'in:0,1,2'          // 只能取 0 / 1 / 2
'price'  => 'between:0,99999'   // 数值区间
'name'   => 'length:2,20'       // 字符数区间
'tags'   => 'max:5'             // 数组元素个数或字符串长度
```

### 规则顺序

从左到右执行。字段为空且没有「必填类」规则时，后面的规则整组跳过 —— 这样可选字段留空不会被格式规则误伤。

### 动态调整规则

```php
$validate = validate(array(
    'title' => 'require|length:2,80',
    'email' => 'require|email',
));

$validate->only(array('title'));      // 只验 title
$validate->remove(array('email'));    // 排除 email
$validate->append('title', 'unique:article,title'); // 追加规则
```

### 自定义规则

```php
\fast\tools\Validate::extend('evennum', function ($value, $param, $data, $field) {
    return ((int)$value % 2 === 0) ? true : $field.' 必须是偶数';
});
```

注册后就能像内置规则一样写 `'n' => 'evennum'`。回调返回 `true` 通过，返回字符串作为错误信息。

闭包规则更直接，不必注册：

```php
'code' => array(function ($value, $data, $field) {
    return $value === 'ABC' ? true : '邀请码不正确';
})
```

## 错误信息

### 三个优先级

从高到低：`字段.规则` → 字段 → 内置默认文案。

```php
protected $message = array(
    'title.require' => '标题必须填写',   // 精确到规则
    'title'         => '标题不合法',     // 整个字段
);
```

### 三个占位符

```php
protected $message = array(
    'title.length' => ':field 长度必须在 2 ~ 80 个字符',
);
```

| 占位符 | 替换成 |
| --- | --- |
| `:field` | `$field` 里定义的中文名，没定义则用字段名 |
| `:attribute` | 同上 |
| `:rule` | 当前规则的参数部分 |

### 批量收集

```php
$validate->batch(true);
$validate->check($data);
print_r($validate->getErrors());   // array('name' => '...', 'email' => '...')
```

不开启批量时，遇到第一个错误就返回，`getError()` 拿第一条。

## 验证场景

场景的意思是"同一套规则，在不同动作下只验其中一部分"。

### 场景定义

```php
protected $scene = array(
    'add'  => array('nickname', 'email', 'mobile'),      // 列出字段
    'edit' => array('nickname'),
    'api'  => array('nickname' => 'require|max:4'),      // 顺便覆盖规则
);
```

列表写法只挑字段；`字段 => 规则` 写法在挑字段的同时替换规则。

### 场景切换

```php
$this->validate($data, 'User.add');       // 控制器里，点号语法

$validate = validate('User');              // 全局函数
$validate->scene('add');                   // 手动切场景
$validate->check($data);
```

也可以临时定义：

```php
$validate->scene('temp', array('title'));
```

### 没写场景时

用 `$rule` 里的全部规则。

## 验证分组

规则一多，一个验证器会变长。分组有两条路。

### 一个验证器，多组场景

同一个字段在不同入口下规则不同，用场景就够了：

```php
protected $scene = array(
    'add'    => array('title', 'content', 'cate_id'),
    'edit'   => array('title', 'content'),
    'status' => array('status' => 'require|in:0,1,2'),
);
```

### 多个验证器，按职责拆分

字段完全不同的两块业务，拆成两个验证器更清楚：

```text
app/validate/user.php        用户资料
app/validate/user_auth.php   登录、改密码、绑定手机
```

调用时按名字区分：

```php
$this->validate($data, 'UserAuth.login');
$this->validate($data, 'User.add');
```

### 分组内的公共规则

把公共部分放 `$rule`，场景里只列字段即可复用：

```php
protected $rule = array(
    'title'   => 'require|length:2,80',
    'content' => 'require',
    'status'  => 'in:0,1,2',
);

protected $scene = array(
    'add'  => array('title', 'content'),   // status 用默认值
    'edit' => array('title', 'content', 'status'),
);
```

## 路由验证

路由文件里可以直接挂验证器，请求进入控制器之前就把不合法数据挡掉。

```php
<?php
// 文件：app/router.php
return array(
    'login'  => array('User', 'login', array('validate' => 'UserAuth.login')),
    'signup' => array('User', 'signup', array('validate' => 'User.add')),
);
```

规则：

- 第三项是参数数组，`validate` 键是验证器描述（`验证器名.场景`）。
- 验证的数据是 `$_GET` 与 `$_POST` 合并结果。
- 失败时返回 HTTP 422 并抛出 `FastException`。
- `validate` 键会被剔除，不会混进控制器参数。

## 内置规则

### 必填与条件

| 规则 | 说明 |
| --- | --- |
| `require` | 必填，`''` / `null` / 空数组都算空 |
| `requireIf:field,value` | 当 `field` 等于 `value` 时必填 |
| `requireWith:field` | 当 `field` 有值时必填 |
| `accepted` | 同意条款，`1` / `true` / `on` / `yes` |
| `token` | 表单令牌校验 |
| `captcha` | 图形验证码，比对 Captcha 写进 session 的答案 |

### 类型

| 规则 | 说明 |
| --- | --- |
| `number` / `integer` / `float` | 数字 / 整数 / 浮点 |
| `boolean` | `0` / `1` / `true` / `false` |
| `array` / `json` | 数组 / 合法 JSON 字符串 |

### 格式

| 规则 | 说明 |
| --- | --- |
| `email` / `url` / `ip` | 邮箱 / 网址 / IP |
| `ipv4` / `ipv6` / `macaddr` | IPv4 / IPv6 / MAC 地址 |
| `mobile` / `phone` | 手机号 / 座机 |
| `date` / `dateFormat:Y-m-d` | 可解析日期 / 指定格式 |
| `activeurl` | 域名可解析（DNS 查询） |

### 字符集

| 规则 | 说明 |
| --- | --- |
| `alpha` / `alphaNum` / `alphaDash` | 字母 / 字母数字 / 字母数字下划线横线 |
| `chs` / `chsAlpha` / `chsAlphaNum` / `chsDash` | 中文 / 中文加字母 / 中文加字母数字 / 中文加下划线横线 |
| `lower` / `upper` | 全小写 / 全大写 |
| `xdigit` | 十六进制 |
| `cntrl` / `graph` / `space` | 控制字符 / 可打印字符 / 空白字符 |

> 字符集类规则判断的是「整个字符串是否由该类字符组成」，`abc1` 过 `alpha` 会失败。

### 数值与长度

| 规则 | 说明 |
| --- | --- |
| `in:a,b` / `notIn:a,b` | 枚举包含 / 不包含 |
| `between:a,b` / `notBetween:a,b` | 数值区间（含端点） |
| `length:a,b` | 字符长度区间，中文按字符算 |
| `max:n` / `min:n` | 长度上限 / 下限 |
| `eq/gt/egt/lt/elt:n` | 与固定值比较 |

### 字段关联

| 规则 | 说明 |
| --- | --- |
| `confirm:field` | 与另一字段完全相等（两次密码） |
| `same:field` / `different:field` | 相等 / 不等 |
| `unique:table,field,exceptId,pk` | 数据库唯一性，第四个参数用于编辑时排除自己 |

`unique` 的表名写逻辑名，不写前缀。

### 文件

`$value` 传 `$_FILES` 里的那一项。

| 规则 | 说明 |
| --- | --- |
| `file` | 上传成功 |
| `image` | 图片后缀 |
| `fileExt:jpg,png` | 后缀白名单 |
| `fileSize:2048` | 体积上限（KB） |
| `fileMime:image/png` / `accept:...` | MIME 白名单 |

```php
$validate = validate(array(
    'avatar' => 'file|image|fileExt:jpg,png|fileSize:2048',
));
$validate->check(array('avatar' => $_FILES['avatar']));
```

## 表单令牌

防止表单重复提交和跨站伪造。

### 页面里输出

```php
<form method="post" action="/user/add">
    <?php echo token_field(); ?>
    <input type="text" name="nickname">
    <button type="submit">提交</button>
</form>
```

`token_field()` 输出 `<input type="hidden" name="__token__" value="...">`。要自己拼隐藏域时用 `token()` 取值：

```php
<input type="hidden" name="__token__" value="<?php echo token(); ?>">
```

### 验证器里校验

```php
protected $rule = array(
    '__token__' => 'require|token',
);
```

令牌存在 session 里，键名默认 `__token__`。要换名字就带参数：

```php
<?php echo token_field('_csrf'); ?>
'__token__' => 'require|token:_csrf',
```

### 与 CSRF 的区别

`token()` / `token_field()` 管表单提交，`Access` 里的 `__fp_token` 管接口鉴权，两者独立，互不干扰。

## 图形验证码

`captcha` 规则直接比对 `Captcha` 写进 session 的答案，不用在控制器里再 `check()` 一次。

```php
protected $rule = array(
    'captcha' => 'require|captcha',
);
```

- 默认读 `config/captcha.php` 的 `session` 键（`fp_captcha`）；一页多个验证码时用参数区分：`'captcha' => 'captcha:login_captcha'`。
- 大小写不敏感，`AB3D` 与 `ab3d` 等价；超过 `ttl`（默认 300 秒）或从未生成都按失败处理。
- 校验通过即销毁 session 里的答案，同一个验证码不能重复提交；校验失败不清除，用户可以重填。
- `captcha` 属于「空值也要执行」的规则，字段留空直接报错，不用再叠 `require`（叠了也不冲突）。

控制器：

```php
<?php
namespace app\controller;

use fast\Controller;

class Login extends Controller {

    // 输出验证码图片（函数自己发 header）
    public function captcha(){
        captcha()->img();
    }

    public function doLogin(){
        $data = $this->request()->post();
        $v = validate(array(
            'username' => 'require|length:3,20',
            'password' => 'require|min:6',
            'captcha'  => 'require|captcha',
        ), array(
            'captcha.captcha' => '验证码不正确',
        ));
        if(!$v->check($data)){
            return $this->error($v->getError());
        }
        // 校验通过后 session 里的验证码已销毁
    }
}
```

模板：

```php
<form method="post" action="<?= u('login', 'doLogin') ?>">
    <input type="text" name="username" placeholder="用户名">
    <input type="password" name="password" placeholder="密码">
    <input type="text" name="captcha" autocomplete="off" placeholder="验证码">
    <img src="<?= u('login', 'captcha') ?>" alt="验证码"
         onclick="this.src='<?= u('login','captcha') ?>?t='+Date.now()">
    <button type="submit">登录</button>
</form>
```

> 改了 `config/captcha.php` 的 `session` 键名，规则参数要跟着写：`captcha:新键名`，否则会去默认 `fp_captcha` 里找答案、永远失败。

## 完整示例

```php
<?php
// 文件：app/controller/article.php
class Article extends Controller
{
    public function add()
    {
        if (!$this->request()->isPost()) {
            return $this->fetch();
        }

        try {
            $data = $this->validate($this->request()->post(), 'Article.add', array(), true);
        } catch (\fast\tools\ValidateException $e) {
            return $this->error(implode('；', $e->getErrors()));
        }

        $id = model('article')->create($data);
        $this->success('发布成功', url('article/index'));
    }
}
```

```php
<?php
// 文件：app/validate/article.php
namespace app\validate;

class Article extends \fast\tools\Validate
{
    protected $rule = array(
        'title'     => 'require|length:2,80',
        'content'   => 'require|min:10',
        'cate_id'   => 'require|integer|gt:0',
        'tags'      => 'array|max:5',
        '__token__' => 'require|token',
    );

    protected $message = array(
        'title.require'  => '标题不能为空',
        'title.length'   => '标题长度必须是 2 ~ 80 个字符',
        'content.min'    => '正文至少 10 个字',
        'cate_id.gt'     => '请选择分类',
    );

    protected $field = array(
        'title'   => '标题',
        'content' => '正文',
        'cate_id' => '分类',
    );

    protected $scene = array(
        'add'  => array('title', 'content', 'cate_id', 'tags', '__token__'),
        'edit' => array('title', 'content', 'cate_id', 'tags'),
    );
}
```