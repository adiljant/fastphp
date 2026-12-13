---
title: 图片处理
sidebar_position: 31
---

`Image` 打开一张图，做缩放、裁剪、旋转、圆角、文字水印、图片水印，然后输出或保存。只依赖 GD。

## 链式用法

```php
// 打开 → 缩放 → 圆角 → 保存
$out = image('public/upload/a.jpg')->thumb(200, 200)->round()->saveTo('public/upload/avatar.png');

// 缩略图，保持比例，不裁不拉伸
image('public/upload/a.jpg')->thumb(600, 600)->save('public/upload/thumb.jpg', 85);

// 强制尺寸（可能变形）
image('public/upload/a.jpg')->thumb(600, 400, false)->save('public/upload/thumb.jpg');

// 按比例缩
image('public/upload/a.jpg')->thumb(null, null, true, 0.5)->save('public/upload/half.jpg');

// 只给宽度，按宽度等比
image('public/upload/a.jpg')->thumb(300)->save('public/upload/w300.jpg');

// 裁剪
image('public/upload/a.jpg')->crop(100, 100, 300, 300)->save('public/upload/face.jpg');

// 旋转（逆时针为正），透明背景
image('public/upload/a.png')->rotate(45, 'transparent')->save('public/upload/rot.png');

// 文字水印
image('public/upload/a.jpg')->textmark('FastPHP')->save('public/upload/wm.jpg');

// 图片水印，右下角，40% 不透明度
image('public/upload/a.jpg')->picmark('public/upload/logo.png', 5, 40)->save('public/upload/wm.jpg');
```

除 `save()` / `output()` / `saveTo()` / `toString()` 外，所有变换方法都返回 `$this`，可以一直链下去。

## 配置项

默认值在 `config/image.php`（出厂版本在 `fastphp/config.php`）：

```php
<?php
// config/image.php
return array(
	'quality' => 90,      // jpg/webp 0-100；png 换算为 gzcompress 级别
	'font'    => null,    // 水印字体，null 用框架自带 auxin.otf
);
```

```php
<?php
// config/image.php —— 全站统一 85
return array('image' => array('quality' => 85));

// 单次调用可覆盖
image('a.jpg')->thumb(600)->save('a600.jpg', 95);

// 读当前生效值
image('a.jpg')->option('quality');  // 90
```

优先级（高 → 低）：**方法参数 > 应用 `config/` > 全局 `config/` > 出厂默认 > 类内兜底**。
`save()/saveTo()/output()/toString()` 的第二个参数留空即用配置的 `quality`。

## 方法

| 方法 | 说明 |
| --- | --- |
| `__construct($src, $font = null)` | 打开图片；不存在或格式不支持直接抛 `FastException` |
| `width()` / `height()` / `mime()` / `format()` / `info()` / `resource()` | 当前图片信息与 GD 资源 |
| `Image::read($src)` | 静态，不打开图片只读宽高与 MIME，失败返回 `false` |
| `thumb($w, $h, $flag = true, $scale = 0)` | 缩放。`$scale` 优先；`$flag = false` 强制尺寸；默认等比装进 `$w x $h` |
| `crop($x, $y, $w, $h)` | 裁剪，越界自动截断 |
| `rotate($angle, $bg = array(255,255,255))` | 旋转，`'transparent'` 输出透明 PNG |
| `round($radius = null)` | 圆角/正圆裁剪，取短边成正方形，输出 PNG |
| `textmark($text, $fontsize = 20, $color = array(255,255,255,50), $angle = 0, $point = 9)` | 文字水印，`$text` 传数组即多行 |
| `picmark($markimg, $point = 1, $opacity = 100)` | 图片水印 |
| `markLocation($outerbox, $innerbox, $point, $angle = 0, $padding = 20)` | 九宫格坐标计算，返回 `array('x','y')` |
| `output($quality = 90)` | 直接输出到浏览器 |
| `save($path = null, $quality = 90)` | 保存；`$path` 为空时存到 `public/upload/`（项目根下） |
| `saveTo($path = null, $quality = 90)` | 保存并返回路径 |
| `toString($quality = 90)` | 返回图片二进制字符串 |
| `destroy()` | 释放资源，析构时自动调用 |

## 缩放规则

`thumb()` 有四种行为，按参数组合决定：

| 调用 | 结果 |
| --- | --- |
| `thumb(600, 600)` | 等比装进 600x600，不裁不拉伸，实际可能是 600x400 |
| `thumb(600, 400, false)` | 强制 600x400，比例不对就变形 |
| `thumb(600)` | 宽固定 600，高按比例算 |
| `thumb(null, 200)` | 高固定 200，宽按比例算 |
| `thumb(null, null, true, 0.5)` | 按 50% 缩放 |
| `thumb()` | 不处理，原样返回 |

## 九宫格位置

`textmark()` 与 `picmark()` 的 `$point`：

```
1 左上   2 上中   3 右上
4 左中   9 居中   5 右中
7 左下   6 下中   8 右下
```

默认边距 20px。旋转水印会按角度做垂直补偿，避免倾斜后被裁掉。

## 文字水印细节

```php
// 多行 + 指定颜色与透明度
image('a.jpg')->textmark(
	array('FastPHP', '轻量框架'),
	18,
	array(255, 255, 255, 40),   // rgb + alpha（0 不透明，127 全透明）
	0,                          // 0 表示按图片对角线角度
	9                           // 居中
);
```

- 图片装不下水印时 `textmark()` 返回 `false`，不硬加，避免水印盖满整张图
- 字体默认 `fastphp/tools/fonts/auxin.otf`，可换 `.ttf/.otf`：`image('a.jpg', 'my.ttf')->textmark('x')`
- 需要 FreeType 支持，检查 `function_exists('imagettftext')`

## 圆角与透明

```php
image('a.jpg')->thumb(200)->round()->save('avatar.png');     // 正圆
image('a.jpg')->thumb(200)->round(40)->save('card.png');     // 40px 圆角
```

- 取短边切成正方形，居中裁
- 输出格式强制为 PNG，因为只有 PNG 有 alpha 通道
- 之后再 `save('x.jpg')` 会丢透明，圆角变白底
- **先缩后圆**：`round()` 逐像素处理，400px 以内很快；原图直接圆要几百毫秒。常规写法就是 `thumb(200)->round()`

## 保存与输出

```php
// 保存，jpeg 质量 85
image('a.jpg')->thumb(600)->save('public/upload/thumb.jpg', 85);

// 自动命名，返回路径
$path = image('a.jpg')->thumb(600)->saveTo();

// 输出到浏览器（做图片接口时用）
image('a.jpg')->thumb(300)->output();

// 转二进制，写缓存或返回 base64
$bin = image('a.jpg')->thumb(300)->toString();
```

`$quality` 对 jpeg/webp 是压缩质量（0-100），对 png 会换算成压缩级别（0-9）。

## 注意

- 构造函数会校验格式白名单（jpg/jpeg/png/gif/webp/bmp），不认识的格式抛异常，不会静默返回空图
- 批量处理时，循环里每张结束 `unset($img)` 或显式 `destroy()`，避免内存堆积
- 图片处理失败抛 `FastException`，控制器里可以统一 catch 后返回错误 JSON
