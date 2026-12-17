---
title: 安装与第一个页面
sidebar_position: 13
---

## 环境要求



* PHP >= 7.3，开启 `pdo_mysql`、`mbstring`；用到验证码 / 图片处理时开 `gd`

* Web 服务器：Nginx / Apache / IIS 均可；本地可用 `php -S`

* 数据库：MySQL 5.5+ / MariaDB 10+

## 三步跑起来

**第一步**，把框架包解压到**项目根**（不是站点根，站点根是里面的 `public/`），结构如下：

```text
项目根/
├── public/           ← Web 服务器站点根指到这里
│   ├── index.php     入口
│   ├── admin/        后台入口
│   ├── api/          接口入口
│   ├── static/       静态资源
│   └── upload/       上传落盘
├── fastphp/          框架核心
├── config/           全局配置
├── cli.php           命令行入口
└── app/              ← 第一次访问会自动创建
```

**第二步**，改 `public/index.php`（一般不用改，只确认路径）：



```php
<?php
define('FP_ENV',       'development');  // 开发期；上线改 'production'
define('FP_VIEW_TYPE', 'dir');  // 模板用目录形式：views/控制器/方法.php
include __DIR__.'/../fastphp/FastPHP.php';
```

**第三步**，把站点根指到 `public/`，浏览器访问站点地址。框架检测到没有 `app/` 会自动生成骨架，然后看到 FastPHP 欢迎页。

接着填数据库。全局默认在 `config/db.php`，只改本站就写 `app/config/db.php`：



```php
<?php
// app/config/db.php —— 只写要覆盖全局的项，没写的自动继承 config/db.php
return array(
	'host'         => '127.0.0.1',
	'port'         => 3306,
	'dbname'       => 'myapp',
	'user'         => 'root',
	'pwd'          => '你的密码',
	'charset'      => 'utf8mb4',
	'pre'          => 'fp_',        // 表前缀，没有就留空
	'databaseType' => 'mysql',
);
```

配好库之后执行数据库迁移（建表结构，含仓库自带的演示表）：

```bash
php cli.php migrate          # 执行全部待执行迁移（详见「附录 → 数据库迁移」）
```

## 写第一个控制器

`app/controller/index.php`：



```php
<?php
class Index extends Controller {
	public function index(){
		$list = db('article')->where('status', 1)->order('id', 'desc')->limit(10)->select();
		$this->assign('list', $list);
		$this->assign('title', '最新文章');
		// 不需要手动 display()，FP_AUTO_DISPLAY 为 true 时框架自动渲染
	}
}
```

`app/views/index/index.php`：



```php
<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="utf-8"><title><?php echo e($this->title); ?></title></head>
<body>
	<h1><?php echo e($this->title); ?></h1>
	<ul>
	<?php foreach($this->list as $row){ ?>
		<li><a href="<?php echo u('article', 'detail', $row['id']); ?>"><?php echo e($row['title']); ?></a></li>
	<?php } ?>
	</ul>
</body>
</html>
```

访问 `http://你的域名/`，列表就出来了。

> 模板里所有变量都挂在
> `$this->`
> 上，这是 FastPHP 一贯的约定，2.0 没有改。

## 用内置服务器快速验证（不装 Nginx 也能测）



```bash
cd /path/to/项目根
php -S 127.0.0.1:8899 -t public
# 访问 http://127.0.0.1:8899/index.php?pathInfo=index/index
```

`-t public` 让内置服务器以 `public/` 为站点根，和线上行为一致。内置服务器不读 `.htaccess`，所以要带上 `?pathInfo=`。想用「干净 URL」，见[部署上线](/docs/deploy)的伪静态一节。



***

## 可选：与 Composer 共存

框架本身零依赖，不需要 Composer。如果项目里要引第三方包（比如支付 SDK），入口文件会在进入框架之前自动加载它：

```php
if(is_file(__DIR__.'/../vendor/autoload.php')){require_once __DIR__.'/../vendor/autoload.php';}
include __DIR__.'/../fastphp/FastPHP.php';
```

`public/index.php`、`public/admin/index.php`、`public/api/index.php` 三个入口都已内置这段判断：没有 `vendor/` 就跳过，有就加载，两套 autoload 互不干扰。

想让 Composer 也认识 `fast\` 命名空间（框架仍放在项目根、不进 `vendor/`），在项目根加一份 `composer.json`：

```json
{
    "autoload": {
        "psr-4": { "fast\\": "fastphp/" }
    }
}
```

```bash
composer dump-autoload -o
```

之后 `require 'vendor/autoload.php'` 就能 `class_exists('fast\Controller')`、`new \fast\tools\Page(...)`；框架自带的 autoload 仍会先注册，两者不冲突。

仓库根的 `composer.json` 声明包名 `adiljant/fastphp`、`type: project`，运行依赖只有 `php >= 7.3`、`ext-json`、`ext-pdo`。仓库未登记 Packagist，整包引入请用 VCS 仓库（已打 `v2.7.0` 标签，`^2.7` 可用），或直接下载 zip。
