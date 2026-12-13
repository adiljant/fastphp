<?php
namespace app\controller;
/**
 * 验证码 / 上传 / 图片处理 示例控制器
 * ------------------------------------------------------------------
 * 访问地址（站点根为 8088 时）：
 *   /index.php?pathInfo=media/captcha                 输出验证码图片
 *   /index.php?pathInfo=media/check&code=abcd         校验验证码，返回 JSON
 *   POST /index.php?pathInfo=media/upload  字段名 file  接收上传，返回 JSON
 *   /index.php?pathInfo=media/thumb                   生成一张缩略图，返回 JSON
 *
 * 这三个方法本身就是可直接照抄的用法示例。
 */
class Media extends Base{

	/** 输出验证码图片，答案写进 session（键名 login_captcha） */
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

	/** 校验验证码 */
	public function check(){
		$code = isset($_GET['code']) ? $_GET['code'] : '';
		$ok   = captcha(array('session' => 'login_captcha'))->check($code);
		$this->json(array('code' => $ok ? 1 : 0, 'msg' => $ok ? '验证通过' : '验证码错误或已过期'));
	}

	/** 接收上传文件，字段名 file */
	public function upload(){
		$res = upload(array(
			'maxSize'  => 2 * 1024 * 1024,
			'exts'     => array('jpg', 'jpeg', 'png', 'gif', 'webp'),
			'savePath' => 'public/upload/demo',
			'urlPath'  => '/public/upload/demo'
		))->one('file');
		$this->json($res);
	}

	/** 图片处理示例：缩放 + 圆角，演示链式调用 */
	public function thumb(){
		$src = FP_ROOT.FP_DS.'public'.FP_DS.'upload'.FP_DS.'demo'.FP_DS.'src.png';
		$dir = dirname($src);
		if(!is_dir($dir)){mkdir($dir, 0755, true);}
		if(!is_file($src)){
			$im = imagecreatetruecolor(400, 300);
			imagefilledrectangle($im, 0, 0, 400, 300, imagecolorallocate($im, 47, 111, 235));
			imagefilledrectangle($im, 40, 40, 200, 140, imagecolorallocate($im, 255, 255, 255));
			imagepng($im, $src);
			imagedestroy($im);
		}
		$out = image($src)->thumb(200, 200)->round(60)->saveTo($dir.FP_DS.'thumb_'.date('His').'.png');
		$this->json(array(
			'result' => true,
			'source' => array('width' => \fast\tools\Image::read($src)['width'], 'height' => \fast\tools\Image::read($src)['height']),
			'output' => str_replace(FP_ROOT, '', $out),
			'url'    => '/'.ltrim(str_replace('\\', '/', str_replace(FP_ROOT, '', $out)), '/')
		));
	}
}
