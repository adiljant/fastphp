---
title: 文件上传
sidebar_position: 30
---

`Upload` 接管 `$_FILES`，逐层校验后落盘，返回一个可以直接入库的数组。不依赖第三方组件。

## 最短用法

```php
class UploadDemo extends Controller{

	public function index(){
		$res = upload()->one('file');          // 处理字段 file
		if(!$res['result']){
			return $this->json(array('code' => 0, 'msg' => $res['error']));
		}
		$this->json(array('code' => 1, 'url' => $res['url'], 'name' => $res['name']));
	}
}
```

- `one($field)`：处理单个字段，返回单条结果
- `upload($field = null)`：处理所有字段，返回结果列表；`name[]` 这种多文件结构会自动展开成一条条
- `config($key = null)`：读当前配置

## 配置项

默认值在 `config/upload.php`（出厂版本在 `fastphp/config.php`）。整站改就改 `config/upload.php`，只改本站就写 `app/config/upload.php`：

```php
<?php
// config/upload.php —— 全站上传都放到 uploads/
return array('upload' => array('savePath' => 'uploads', 'urlPath' => '/uploads'));
```

| 键 | 默认 | 说明 |
| --- | --- | --- |
| `maxSize` | `2097152`（2M） | 单文件上限，`0` 不限 |
| `exts` | `jpg jpeg png gif webp` | 允许的扩展名，大小写不敏感，写 `'JPG'` 也行 |
| `savePath` | `public/upload` | 保存目录，相对项目根（`public/` 的上一级）；也可写绝对路径 |
| `urlPath` | `/upload` | 返回 url 的前缀，相对于站点根 `public/` |
| `autoSub` | `true` | 按 年/月/日 分子目录 |
| `autoName` | `true` | 随机文件名（时间 + md5 前 6 位） |
| `replace` | `true` | 同名文件是否覆盖 |
| `checkMime` | `true` | 用 finfo 校验真实 MIME |

优先级（高 → 低）：**构造时传入 > 应用 `config/` > 全局 `config/` > 出厂默认 > 类内兜底**。

```php
<?php
upload()->config('savePath');                 // 'public/upload'（相对项目根），读当前生效值
upload()->config();                           // 全部配置

upload(array('maxSize' => 5242880))->one('file');   // 这一次放宽到 5M
```

## 返回结构

成功：

```php
array(
	'result'    => true,
	'error'     => '',
	'path'      => 'public/upload/2026/12/13/20261213000754aac75f.png',  // 相对项目根
	'absolute'  => '/www/wwwroot/site/public/upload/...png',              // 绝对路径
	'url'       => '/upload/2026/12/13/20261213000754aac75f.png',  // 存这个
	'file_path' => '/public/upload/...png',                                // 与 url 相同，兼容旧字段
	'name'      => '20261213000754aac75f.png',
	'ext'       => 'png',
	'size'      => 2774,
	'mime'      => 'image/png',
	'md5'       => '0f5e233cade53f7755e10f882bdfd800'
);
```

失败时只有两个键：

```php
array('result' => false, 'error' => '不允许上传 .php 文件')
```

## 校验顺序

```
错误码 → 大小 → 扩展名 → 真实 MIME（图片再 getimagesize 一次）
      → 建目录 → 同名判断 → is_uploaded_file → move_uploaded_file
```

`is_uploaded_file()` 放在最后，是为了让「扩展名不对」「太大」这类问题先给出明确提示；伪造 `$_FILES` 的调用最终仍会被它挡下，安全性不受影响。

## 错误信息

| 情况 | error |
| --- | --- |
| `$_FILES` 自带错误码 | 超过 php.ini 允许的大小 / 文件上传不完整 / 没有选择文件 / 找不到临时目录 / 写文件到硬盘出错 等 |
| 超过 `maxSize` | 上传文件大小超过限制 |
| 扩展名不在白名单 | 不允许上传 .php 文件 |
| MIME 与扩展名不符 | 文件类型与扩展名不一致 |
| 伪造成图片的脚本 | 不是有效的图片文件 |
| 目录不可写 | 上传目录没有写权限 |
| 非 HTTP 上传的临时文件 | 上传文件错误 |

## 文件名处理

`autoName = false` 时用原文件名，但会先清洗：

- `basename()` 去掉路径，`../../shell.php.jpg` 不会带出目录
- 去掉 `<>:"|?*` 与控制字符，替换成 `_`
- 保留中文与 `-_.`，长度截到 80 字符
- 落盘扩展名一律用白名单识别出的那个，原名的后缀不参与

所以原名是 `photo.PHP` 时，扩展名识别为 `php`，直接拒绝，不会写成 `.php` 文件。

## 表单

```html
<form action="<?php echo u('upload', 'index'); ?>" method="post" enctype="multipart/form-data">
	<input type="file" name="file">
	<button type="submit">上传</button>
</form>
```

多文件：

```html
<input type="file" name="files[]" multiple>
```

```php
$list = upload()->upload('files');
foreach($list as $one){
	if($one['result']){ $urls[] = $one['url']; }
}
```

## 上传后处理图片

上传完顺手缩图，把 `absolute` 交给 `Image`：

```php
$res = upload()->one('cover');
if($res['result']){
	image($res['absolute'])->thumb(800, 800)->save($res['absolute'], 85);
}
```

## 与验证器的分工

- 文件本身能不能收（大小、类型、真假）：`Upload`
- 业务字段能不能填（标题必填、分类必须是数字）：验证器

两者不重叠，`Upload` 不负责业务字段，验证器不碰文件落盘。
