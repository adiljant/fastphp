<?php
/**
 * 图形验证码 / 文件上传 / 图片处理 测试
 * 运行：php tests\media_test.php
 */
define('FP_DS', DIRECTORY_SEPARATOR);
$base = dirname(__DIR__).FP_DS.'fastphp';
define('FP_IN', $base.FP_DS);
define('FP_ROOT', dirname(__DIR__));
define('FP_SHOWERROR', false);
define('FP_DEBUG', false);
require $base.FP_DS.'functions.php';
require $base.FP_DS.'tools'.FP_DS.'Captcha.php';
require $base.FP_DS.'tools'.FP_DS.'Upload.php';
require $base.FP_DS.'tools'.FP_DS.'Image.php';

use fast\tools\Captcha;
use fast\tools\Upload;
use fast\tools\Image;

$pass = 0; $fail = 0;
function ok($title, $cond, $extra = ''){
	global $pass, $fail;
	if($cond){$pass++; echo "[ OK ] {$title}\n";}
	else{$fail++; echo "[FAIL] {$title}".($extra !== '' ? "  -> {$extra}" : '')."\n";}
}

$tmp = __DIR__.FP_DS.'tmp_media';
if(!is_dir($tmp)){mkdir($tmp, 0777, true);}

/* ---------------- 1. 验证码 ---------------- */
$c = new Captcha(array('length' => 4, 'width' => 100, 'height' => 36, 'line' => 3, 'dot' => 20));
$img = $c->make();
ok('验证码生成图片资源', is_resource($img) || $img instanceof \GdImage);
ok('验证码尺寸正确', imagesx($img) === 100 && imagesy($img) === 36);
ok('验证码长度正确', strlen($c->code()) === 4);
ok('验证码字符取自字符集', strpbrk($c->code(), 'abcdefghkmnprstuvwxyzABCDEFGHKMNPRSTUVWXYZ23456789') === $c->code());
ok('验证码全小写', $c->code() === strtolower($c->code()));

$code = $c->code();
ok('check 正确通过', $c->check($code) === true);
ok('check 后已销毁', $c->check($code) === false);
$c->store();
ok('重新 store 后可再次校验', $c->check(strtoupper($code)) === true);

$c2 = new Captcha(5, 120, 30);
$c2->make();
ok('旧写法 new Captcha(5, 120, 30) 兼容', strlen($c2->code()) === 5);

$c3 = new Captcha(array('length' => 3, 'ttl' => 1, 'session' => 'unit_ttl'));
$c3->make();
ok('有效期内通过', $c3->check($c3->code()) === true);
$c3->store();
$saved = $_SESSION['unit_ttl'] ?? null;
if(is_array($saved)){$saved['time'] = time() - 10; $_SESSION['unit_ttl'] = $saved;}
ok('过期后拒绝', (new Captcha(array('session' => 'unit_ttl')))->check('abc') === false);

try{
	new Captcha(array('font' => FP_IN.'fonts'.FP_DS.'nope.otf'));
	ok('不存在字体抛异常', false);
}catch(\FastException $e){
	ok('不存在字体抛异常', true);
}
ok('字体文件存在', is_file(FP_IN.'tools'.FP_DS.'fonts'.FP_DS.'auxin.otf'));

$png = $tmp.FP_DS.'code.png';
imagepng($img, $png);
ok('验证码可保存为 PNG', is_file($png) && filesize($png) > 500);
imagedestroy($img);

/* ---------------- 2. 图片处理 ---------------- */
$src = $tmp.FP_DS.'src.png';
$im  = imagecreatetruecolor(400, 300);
$bg  = imagecolorallocate($im, 40, 120, 200);
imagefilledrectangle($im, 0, 0, 400, 300, $bg);
$white = imagecolorallocate($im, 255, 255, 255);
imagefilledrectangle($im, 50, 50, 150, 120, $white);
imagepng($im, $src);
imagedestroy($im);

$img = new Image($src);
ok('读取尺寸 400x300', $img->width() === 400 && $img->height() === 300);
ok('读取 MIME', $img->mime() === 'image/png');

$img2 = new Image($src);
$img2->thumb(200, 200);
ok('等比缩放到 200x200 以内', $img2->width() === 200 && $img2->height() === 150);

$img3 = new Image($src);
$img3->thumb(200, 200, false);
ok('强制尺寸 200x200', $img3->width() === 200 && $img3->height() === 200);

$img4 = new Image($src);
$img4->thumb(null, 100);
ok('只给高度等比', $img4->height() === 100 && $img4->width() === 133);

$img5 = new Image($src);
$img5->thumb(null, null, true, 0.5);
ok('按 50% 缩放', $img5->width() === 200 && $img5->height() === 150);

$img6 = new Image($src);
$img6->crop(50, 50, 100, 70);
ok('裁剪 100x70', $img6->width() === 100 && $img6->height() === 70);
$img7 = new Image($src);
$color = imagecolorat($img7->resource(), 70, 70);
ok('裁剪后内容仍在', (($color >> 16) & 0xFF) > 200);

$img8 = new Image($src);
$img8->crop(380, 280, 100, 100);
ok('裁剪越界自动截断', $img8->width() === 20 && $img8->height() === 20);

$img9 = new Image($src);
$img9->thumb(120)->round();
ok('圆角输出正方形 90x90', $img9->width() === 90 && $img9->height() === 90);
ok('圆角转 PNG', $img9->format() === 'png');
$corner = imagecolorat($img9->resource(), 1, 1);
ok('四角透明', (($corner >> 24) & 0x7F) >= 120);
$center = imagecolorat($img9->resource(), 60, 60);
ok('中心不透明', (($center >> 24) & 0x7F) <= 5);

$img10 = new Image($src);
$r = $img10->round(30);
ok('指定圆角半径仍输出正方形', $r->width() === 300);
ok('圆角半径较小处保留内容', ((imagecolorat($img10->resource(), 2, 150) >> 24) & 0x7F) <= 5);

$img11 = new Image($src);
ok('文字水印返回实例', $img11->textmark('fastphp') instanceof Image);
$mini = imagecreatetruecolor(60, 20);
imagepng($mini, $tmp.FP_DS.'small.png');
imagedestroy($mini);
$img12s = new Image($tmp.FP_DS.'small.png');
ok('图片太小不加文字水印返回 false', $img12s->textmark('很长很长的水印文字', 20) === false);

$img13 = new Image($src);
ok('图片水印返回实例', $img13->picmark($png) instanceof Image);
$img14 = new Image($src);
ok('图片水印半透明', $img14->picmark($png, 9, 40) instanceof Image);

$img15 = new Image($src);
$img15->rotate(90);
ok('旋转 90 度尺寸互换', $img15->width() === 300 && $img15->height() === 400);

$img16 = new Image($src);
$img16->rotate(45, 'transparent');
ok('透明旋转转 PNG', $img16->format() === 'png');

$out = $tmp.FP_DS.'out.jpg';
$img17 = new Image($src);
$img17->thumb(100, 100);
$okSave = $img17->save($out, 85);
ok('保存为 jpg', $okSave === true && is_file($out));
ok('保存后文件可读', Image::read($out)['width'] === 100);

$outPng = $tmp.FP_DS.'out.png';
$img18 = new Image($src);
$path = $img18->saveTo($outPng);
ok('saveTo 返回路径', $path === $outPng && is_file($path));

$str = (new Image($src))->thumb(50)->toString();
ok('toString 返回二进制', strlen($str) > 100 && substr($str, 1, 3) === 'PNG');

ok('read 未知文件返回 false', Image::read($tmp.FP_DS.'none.png') === false);
try{
	new Image($tmp.FP_DS.'none.png');
	ok('打开不存在图片抛异常', false);
}catch(\FastException $e){
	ok('打开不存在图片抛异常', true);
}

/* ---------------- 3. 上传 ---------------- */
$up = new Upload();
ok('默认最大 2M', $up->config('maxSize') === 2097152);
ok('默认扩展名列表', in_array('jpg', $up->config('exts')) && in_array('webp', $up->config('exts')));

$up2 = new Upload(array('exts' => array('.JPG', 'Pdf'), 'maxSize' => 100));
ok('扩展名归一化', in_array('jpg', $up2->config('exts')) && in_array('pdf', $up2->config('exts')));

$_FILES = array('avatar' => array(
	'name' => 'photo.PHP', 'type' => 'image/jpeg', 'tmp_name' => $src,
	'error' => 0, 'size' => 1000
));
$r1 = (new Upload(array('exts' => array('jpg', 'png'))))->one('avatar');
ok('拒绝 php 扩展名', $r1['result'] === false && strpos($r1['error'], '不允许') !== false);

$_FILES = array('avatar' => array(
	'name' => 'a.png', 'type' => 'image/png', 'tmp_name' => $src, 'error' => 0, 'size' => 999999
));
$r2 = (new Upload(array('maxSize' => 1000)))->one('avatar');
ok('超过大小限制拦截', $r2['result'] === false && strpos($r2['error'], '大小') !== false);

$_FILES = array('avatar' => array(
	'name' => 'a.png', 'type' => 'image/png', 'tmp_name' => $src, 'error' => 4, 'size' => 0
));
$r3 = (new Upload())->one('avatar');
ok('没有选择文件提示', $r3['result'] === false && $r3['error'] === '没有选择文件');

$_FILES = array('avatar' => array(
	'name' => 'evil.png', 'type' => 'image/png', 'tmp_name' => $src, 'error' => 0, 'size' => 100
));
$r4 = (new Upload())->one('avatar');
ok('非 HTTP 上传被拒绝', $r4['result'] === false && $r4['error'] === '上传文件错误');

$_FILES = array(
	'f1' => array('name' => array('a.jpg', 'b.jpg'), 'tmp_name' => array($src, $src), 'error' => array(0, 0), 'size' => array(1, 2), 'type' => array('image/jpeg', 'image/jpeg'))
);
$list = (new Upload())->upload();
ok('多文件结构展开为 2 条', count($list) === 2);
ok('多文件逐条有结果键', isset($list[0]['result']) && isset($list[1]['result']));

$_FILES = array();
ok('没有上传字段返回空数组', (new Upload())->upload() === array());
ok('one 无字段返回错误', (new Upload())->one('none')['result'] === false);

$safe = (new ReflectionClass('fast\tools\Upload'))->getMethod('safeName');
$safe->setAccessible(true);
$u = new Upload();
ok('文件名去掉路径分隔符', strpos($safe->invoke($u, '../../shell.php.jpg', 'jpg'), '/') === false);
ok('文件名去掉危险符号', strpos($safe->invoke($u, 'a<b>c|d.png', 'png'), '<') === false);
ok('文件名保留中文', strpos($safe->invoke($u, '头像.png', 'png'), '头像') !== false);
ok('文件名保留扩展名', substr($safe->invoke($u, 'x.png', 'png'), -4) === '.png');

$mime = (new ReflectionClass('fast\tools\Upload'))->getMethod('mime');
$mime->setAccessible(true);
ok('识别 PNG MIME', $mime->invoke($u, $src) === 'image/png');

/* ---------------- 4. 助手函数 ---------------- */
ok('captcha() 返回实例', captcha(array('length' => 4)) instanceof Captcha);
ok('upload() 返回实例', upload() instanceof Upload);
ok('image() 返回实例', image($src) instanceof Image);

/* ---------------- 5. 配置来源与优先级 ---------------- */
// 框架配置文件 fastphp/config.php 已含 captcha / upload / image 三段
ok('Captcha 默认值来自配置文件（宽 110）', (new Captcha())->option('width') === 110);
ok('Captcha 默认值来自配置文件（高 36）', (new Captcha())->option('height') === 36);
ok('Captcha session 键来自配置', (new Captcha())->option('session') === 'fp_captcha');
ok('Captcha 实时传参覆盖配置', captcha(array('width' => 200))->option('width') === 200);
ok('Captcha 实时传参不影响其它项', captcha(array('width' => 200))->option('height') === 36);
ok('Captcha 旧写法仍覆盖宽高', (new Captcha(4, 300, 80))->option('width') === 300 && (new Captcha(4, 300, 80))->option('height') === 80);
ok('Captcha 旧写法沿用配置的 session', (new Captcha(4, 300, 80))->option('session') === 'fp_captcha');

ok('Upload 默认值来自配置文件（savePath）', upload()->config('savePath') === 'public/upload');
ok('Upload 默认值来自配置文件（maxSize 2M）', upload()->config('maxSize') === 2097152);
ok('Upload 实时传参覆盖配置', upload(array('savePath' => 'public/up2'))->config('savePath') === 'public/up2');
ok('Upload 实时传参不影响其它项', upload(array('savePath' => 'public/up2'))->config('urlPath') === '/public/upload');
ok('Upload 未配置的键回落兜底', upload()->config('autoSub') === true);

ok('Image quality 来自配置文件', (new Image($src))->option('quality') === 90);
ok('Image quality 可在调用时覆盖', (function() use ($src, $tmp){
	$img = new Image($src);
	$out = $tmp.FP_DS.'q50.jpg';
	$img->thumb(50)->save($out, 50);
	$size50 = filesize($out);
	$img->thumb(50)->save($tmp.FP_DS.'q90.jpg', 90);
	$size90 = filesize($tmp.FP_DS.'q90.jpg');
	return $size90 > $size50;
})());
ok('Image font 路径来自配置兜底', (new Image($src))->option('font') === FP_IN.'tools'.FP_DS.'fonts'.FP_DS.'auxin.otf');

/* ---------------- 清理 ---------------- */
foreach(glob($tmp.FP_DS.'*') as $f){
	if(is_file($f)){unlink($f);}
}
@rmdir($tmp);

echo "\n通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail > 0 ? 1 : 0);
