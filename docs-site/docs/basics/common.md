---
title: 公共应用 common
sidebar_position: 21
---

app、admin、api 三个应用各有自己的 `controller/`、`model/`、`validate/`。登录检查、公共模型、公共验证器这类"与应用无关"的代码如果各写一份，改一处要改三处。

`common/` 就是放这些代码的地方：它**不属于任何入口，也不对应任何 URL**。

## 目录与命名空间

```text
common/
├── controller/     common\controller\Base       公共控制器基类
├── model/          common\model\User            公共模型
├── validate/       common\validate\User         公共验证器
├── middleware/     common\middleware\Auth       公共中间件
├── command/        common\command\Backup        公共命令（php cli.php list 可见）
├── lang/           公共语言包
├── config/         公共配置
└── functions.php   公共函数（文件存在即自动载入）
```

类名与文件名规则与其它目录一致：**只写类名、不带后缀**，大小写自动兼容。

| 类 | 文件 |
|---|---|
| `common\controller\Base` | `common/controller/Base.php` 或 `base.php` |
| `common\model\User` | `common/model/User.php` 或 `user.php` |
| `common\validate\User` | `common/validate/User.php` 或 `user.php` |
| `common\middleware\Auth` | `common/middleware/Auth.php` |
| `common\command\Backup` | `common/command/Backup.php` |
| `common\Service` | `common/Service.php` |

## 公共控制器基类

把多个应用都要用的方法写在 `common/controller/Base.php`：

```php
<?php
namespace common\controller;

use fast\Controller;

class Base extends Controller {

	// 三个应用共用的登录检查（redirect 内部已 exit）
	protected function requireLogin(){
		if(!get_session('uid')){
			$this->redirect(u('login', 'index'));
		}
	}
}
```

前台控制器直接继承它：

```php
<?php
namespace app\controller;

class Index extends \common\controller\Base {

	public function index(){
		$this->requireLogin();
		// ...
	}
}
```

想让某个应用再加一层专属逻辑，就让应用的 `Base` 继承公共 `Base`：

```php
<?php
// app/controller/Base.php
namespace app\controller;

class Base extends \common\controller\Base {
	// 只有前台用得到的公共方法
}
```

后台、接口同理：`admin\controller\Admin extends \common\controller\Base`、`api\controller\Base extends \common\controller\Base`。

## 公共模型

```php
<?php
namespace common\model;

use fast\Model;

class User extends Model {
	protected $table = 'user';
}
```

三种调用方式都通，**应用同名模型优先**（应用可以"覆盖"公共模型）：

```php
use common\model\User;

$user = (new User())->findById(1);   // 全名，最明确
$user = model('User');                // 先找 app/model，没有再回落 common/model
$user = model('common\model\User');   // 直接指定公共模型
```

## 公共验证器

```php
<?php
namespace common\validate;

use fast\tools\Validate;

class User extends Validate {
	protected $rule = array(
		'name'  => 'require|max:20',
		'email' => 'require|email',
	);
}
```

`validate('User')` 与控制器里的 `$this->validate($data, 'User')` 都会**先找 `app/validate/`，找不到再回落 `common/validate/`**，所以公共验证规则写一份，三个应用都能用。

## 公共函数

`common/functions.php` 只要存在，框架启动时就会载入（在 `fastphp/functions.php` 之后），Web 与 CLI 都可用：

```php
<?php
// common/functions.php
function price_format($value){
	return number_format((float)$value, 2, '.', ',');
}
```

## 公共配置与语言包

```text
优先级：出厂默认 < common/config < 站点根 config/ < 应用 app/config/
语言包：先读 common/lang/zh.php，再读应用 lang/zh.php，同键时应用覆盖
```

`common/config/app.php` 适合放三个应用都要用的公共段；某个应用要改，就在自己的 `app/config/` 里写同名键。

## 公共命令

`common/command/` 与 `app/command/` 一起被 `php cli.php list` 发现，同名时应用优先：

```php
<?php
namespace common\command;

class Backup {
	public $description = '备份数据库';
	public function handle(array $args){ /* ... */ return 0; }
}
```

## 为什么不对外访问

1. **物理隔离**：`common/` 在 Web 根 `public/` 的上一级，Web 服务器不会把它映射成 URL；
2. **路由封禁**：`common` 是保留名，访问 `/common/index`、`/common/controller/base` 一律直接 404，开发环境也不会回退成首页；
3. **无入口**：`public/` 下不存在 `common/` 目录或 `common.php`，没有第二个访问路径。

部署时站点根务必指向 `public/`（Nginx `root .../public`、Apache/宝塔站点目录选 `.../public`）。把站点根错指到项目根，才会把 `common`、`config`、`fastphp` 全部暴露出去。

## 常见问题

- **`new \common\model\User` 报找不到类**：确认文件在 `common/model/`，且类名与文件名一致；类里要写 `namespace common\model;`。
- **想在浏览器里访问公共控制器**：不行。`common` 不是应用，控制器只能被应用内的代码调用。要暴露成接口，就在 `api/app/controller/` 里写一个控制器去调公共模型。
- **公共模型改了表名**：`protected $table = 'user';`，不写则按类名转下划线（`User` → `user`）。
