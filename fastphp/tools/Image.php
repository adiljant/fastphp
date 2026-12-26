<?php
/**
 * 图片处理
 * ------------------------------------------------------------------
 * 打开一张图，做缩放、裁剪、旋转、圆角、文字水印、图片水印，然后输出或保存。
 * 只依赖 GD，不引入 ImageMagick。
 *
 * 用法：
 *   $img = new Image('public/upload/a.jpg');
 *   $img->thumb(600, 600);              // 等比缩到 600x600 以内（不裁不拉伸）
 *   $img->thumb(600, 400, false);       // 强制 600x400，可能变形
 *   $img->thumb(null, null, true, 0.5); // 按 50% 缩放
 *   $img->crop(100, 100, 300, 300);     // 从 (100,100) 裁 300x300
 *   $img->round();                      // 圆形头像，输出 png
 *   $img->textmark('FastPHP');          // 右下角文字水印
 *   $img->picmark('logo.png');          // 左上角图片水印
 *   $img->save('public/upload/new.jpg', 85);
 *
 * 链式调用：$img->thumb(300)->round()->save('avatar.png');
 *
 * 注意顺序：先 thumb 再 round。圆角是逐像素处理，图越大越慢，
 * 200px 以内基本无感；先缩再圆是常规做法。
 */

namespace fast\tools;

class Image{
	private $info   = array();
	private $width  = 0;
	private $height = 0;
	private $mime   = 'image/png';
	private $format = 'png';
	private $image  = null;
	private $font   = null;
	private $ratio  = 0;
	private $quality = 90;

	private static $allow = array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp');

	public function __construct($src, $font = null){
		if(!is_file($src)){
			throw new \FastException('图片不存在：'.$src);
		}
		$info = @getimagesize($src);
		if($info === false){
			throw new \FastException('无法识别的图片：'.$src);
		}
		$this->info   = $info;
		$this->width  = (int)$info[0];
		$this->height = (int)$info[1];
		$this->mime   = strtolower($info['mime']);
		// 像素总量上限：一张 30000×30000 的 PNG 压缩后只有几十 KB，
		// 但 imagecreatetruecolor 会申请约 3.6 GB 内存（解压炸弹）。
		$maxPixels = self::maxPixels();
		if($this->width < 1 || $this->height < 1 || ($this->width * $this->height) > $maxPixels){
			throw new \FastException('图片尺寸超限：'.$this->width.'x'.$this->height.'（上限 '.$maxPixels.' 像素）');
		}
		// 格式以 getimagesize() 返回的权威 MIME 为准，扩展名只做兜底。
		// 原先只看扩展名，PNG 改名成 .jpg 会用 imagecreatefromjpeg 打开 → 失败或色彩错乱。
		$fromMime = self::mimeToFormat($this->mime);
		$parts    = explode('.', $src);
		$fromExt  = strtolower(end($parts));
		if($fromExt === 'jpeg'){$fromExt = 'jpg';}
		$this->format = $fromMime !== '' ? $fromMime : $fromExt;
		if(!in_array($this->format, self::$allow, true)){
			throw new \FastException('不支持的图片格式：'.$this->format);
		}
		$this->image = $this->open($src, $this->format);
		if(!(is_resource($this->image) || $this->image instanceof \GdImage)){
			throw new \FastException('图片打开失败：'.$src);
		}
		// ratio 是宽高比（height / width），不是角度。
		// 原先存的是对角线倾角（度），却被 textmark() 当成默认水印旋转角，
		// 1000×800 的图会算出 38.7°，不传 $angle 时水印被斜着旋转。
		$this->ratio = $this->width > 0 ? $this->height / $this->width : 0;

		// 默认值来自 fastphp/config.php 的 image 段（app/config.php 可覆盖）
		$conf = self::frameworkConfig();
		if(isset($conf['quality'])){$this->quality = (int)$conf['quality'];}
		if(is_null($font) && !empty($conf['font'])){$font = $conf['font'];}
		$this->font = $font ? $font : FP_IN.'tools'.FP_DS.'fonts'.FP_DS.'auxin.otf';
	}

	/** 像素总量上限（可在 config/image.php 用 maxPixels 覆盖，默认 4096×4096） */
	private static function maxPixels(){
		$conf = self::frameworkConfig();
		if(isset($conf['maxPixels']) && (int)$conf['maxPixels'] > 0){return (int)$conf['maxPixels'];}
		return 4096 * 4096;
	}

	/** MIME → 内部格式名 */
	private static function mimeToFormat($mime){
		$map = array(
			'image/jpeg' => 'jpg',
			'image/pjpeg'=> 'jpg',
			'image/png'  => 'png',
			'image/x-png'=> 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
			'image/bmp'  => 'bmp',
			'image/x-ms-bmp' => 'bmp',
		);
		return isset($map[$mime]) ? $map[$mime] : '';
	}

	/** 校验目标画布尺寸，防止 thumb()/crop() 被用户输入撑爆内存 */
	private static function assertCanvas($w, $h){
		$w = (int)$w; $h = (int)$h;
		if($w < 1 || $h < 1){
			throw new \FastException('目标尺寸非法：'.$w.'x'.$h);
		}
		$maxPixels = self::maxPixels();
		if(($w * $h) > $maxPixels){
			throw new \FastException('目标尺寸超限：'.$w.'x'.$h.'（上限 '.$maxPixels.' 像素）');
		}
	}

	/** 当前生效的默认值（$key 为空返回全部） */
	public function option($key = null){
		$all = array('quality' => $this->quality, 'font' => $this->font);
		if(is_null($key)){return $all;}
		return array_key_exists($key, $all) ? $all[$key] : null;
	}

	/** 读框架配置（CLI 或未加载配置时返回空数组） */
	private static function frameworkConfig(){
		if(!function_exists('sc')){return array();}
		try{
			$conf = sc('image');
			return is_array($conf) ? $conf : array();
		}catch(\Throwable $e){
			return array();
		}
	}

	/* ------------------------------------------------------------------ 基本信息 */

	public function width(){return $this->width;}
	public function height(){return $this->height;}
	public function mime(){return $this->mime;}
	public function format(){return $this->format;}
	public function info(){return $this->info;}
	public function resource(){return $this->image;}

	/** 不打开图片，只读基本信息 */
	public static function read($src){
		$info = @getimagesize($src);
		if($info === false){return false;}
		return array('width' => (int)$info[0], 'height' => (int)$info[1], 'mime' => $info['mime'], 'size' => @filesize($src));
	}

	/* ------------------------------------------------------------------ 变换 */

	/**
	 * 缩放
	 * @param int|null $width  目标宽
	 * @param int|null $height 目标高
	 * @param bool     $flag   true 等比（默认），false 强制拉伸到指定宽高
	 * @param float    $scale  0 以外时按比例缩放，优先级最高
	 */
	public function thumb($width = null, $height = null, $flag = true, $scale = 0){
		if($scale > 0){
			$dw = max(1, (int)floor($this->width * $scale));
			$dh = max(1, (int)floor($this->height * $scale));
		}elseif($width && $height && !$flag){
			$dw = max(1, (int)$width);
			$dh = max(1, (int)$height);
		}elseif($width && $height){
			$r  = min($width / $this->width, $height / $this->height);
			$dw = max(1, (int)floor($this->width * $r));
			$dh = max(1, (int)floor($this->height * $r));
		}elseif($width){
			$dw = max(1, (int)$width);
			$dh = max(1, (int)round($this->height * $width / $this->width));
		}elseif($height){
			$dh = max(1, (int)$height);
			$dw = max(1, (int)round($this->width * $height / $this->height));
		}else{
			return $this;
		}
		if($dw === $this->width && $dh === $this->height){return $this;}

		self::assertCanvas($dw, $dh);
		$dst = imagecreatetruecolor($dw, $dh);
		imagealphablending($dst, false);
		imagesavealpha($dst, true);
		imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
		imagecopyresampled($dst, $this->image, 0, 0, 0, 0, $dw, $dh, $this->width, $this->height);
		imagedestroy($this->image);
		$this->image  = $dst;
		$this->width  = $dw;
		$this->height = $dh;
		return $this;
	}

	/** 裁剪，超出边界的部分自动截断 */
	public function crop($x, $y, $width, $height){
		$x = max(0, (int)$x);
		$y = max(0, (int)$y);
		$w = min((int)$width, $this->width - $x);
		$h = min((int)$height, $this->height - $y);
		if($w <= 0 || $h <= 0){
			throw new \FastException('裁剪区域超出图片范围');
		}
		self::assertCanvas($w, $h);
		$dst = imagecreatetruecolor($w, $h);
		imagealphablending($dst, false);
		imagesavealpha($dst, true);
		imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
		imagecopy($dst, $this->image, 0, 0, $x, $y, $w, $h);
		imagedestroy($this->image);
		$this->image  = $dst;
		$this->width  = $w;
		$this->height = $h;
		return $this;
	}

	/** 旋转，逆时针为正（GD 语义）；空白处用 $bg 填充 */
	public function rotate($angle, $bg = array(255, 255, 255)){
		$angle = (float)$angle;
		if($angle == 0){return $this;}
		$transparent = is_string($bg) && strtolower($bg) === 'transparent';
		$color = $transparent ? 0 : imagecolorallocate($this->image, $bg[0], $bg[1], $bg[2]);
		$dst = imagerotate($this->image, $angle, $color);
		if($dst === false){
			throw new \FastException('图片旋转失败');
		}
		if($transparent){
			imagealphablending($dst, false);
			imagesavealpha($dst, true);
		}
		imagedestroy($this->image);
		$this->image  = $dst;
		$this->width  = imagesx($dst);
		$this->height = imagesy($dst);
		if($transparent){$this->mime = 'image/png'; $this->format = 'png';}
		return $this;
	}

	/**
	 * 圆角 / 圆形裁剪，输出带透明通道的 PNG
	 * @param int|null $radius 圆角半径，默认取短边的一半（正圆）
	 */
	public function round($radius = null){
		$size   = min($this->width, $this->height);
		$radius = is_null($radius) ? $size / 2 : max(0, min((float)$radius, $size / 2));
		$ox = (int)round(($this->width - $size) / 2);
		$oy = (int)round(($this->height - $size) / 2);

		self::assertCanvas($size, $size);
		$dst = imagecreatetruecolor($size, $size);
		imagealphablending($dst, false);
		imagesavealpha($dst, true);

		// 4 倍超采样画遮罩，缩小后边缘自然带抗锯齿。
		// 遮罩是 16 倍像素量，大图必须降级超采样倍数，否则会耗尽内存。
		$ss = 4;
		$maxPixels = self::maxPixels();
		while($ss > 1 && ($size * $ss) * ($size * $ss) > $maxPixels){$ss--;}
		$ms = $size * $ss;
		self::assertCanvas($ms, $ms);
		$mask   = imagecreatetruecolor($ms, $ms);
		$black  = imagecolorallocate($mask, 0, 0, 0);
		$white  = imagecolorallocate($mask, 255, 255, 255);
		imagefilledrectangle($mask, 0, 0, $ms, $ms, $black);
		$r = (int)round($radius * $ss);
		if($r >= (int)($ms / 2)){
			imagefilledellipse($mask, (int)($ms / 2), (int)($ms / 2), $ms, $ms, $white);
		}else{
			imagefilledrectangle($mask, $r, 0, $ms - $r - 1, $ms - 1, $white);
			imagefilledrectangle($mask, 0, $r, $ms - 1, $ms - $r - 1, $white);
			foreach(array(array($r, $r), array($ms - $r - 1, $r), array($r, $ms - $r - 1), array($ms - $r - 1, $ms - $r - 1)) as $c){
				imagefilledellipse($mask, $c[0], $c[1], $r * 2, $r * 2, $white);
			}
		}
		$maskSmall = imagecreatetruecolor($size, $size);
		imagecopyresampled($maskSmall, $mask, 0, 0, 0, 0, $size, $size, $ms, $ms);
		imagedestroy($mask);

		for($y = 0; $y < $size; $y++){
			for($x = 0; $x < $size; $x++){
				$m   = imagecolorat($maskSmall, $x, $y) & 0xFF;          // 遮罩灰度：255 保留
				$ma  = 127 - (int)round($m * 127 / 255);                 // 转成 GD alpha
				$rgb = imagecolorat($this->image, $ox + $x, $oy + $y);
				$a   = ($rgb >> 24) & 0x7F;
				if($ma > $a){$a = $ma;}
				imagesetpixel($dst, $x, $y, ($a << 24) | ($rgb & 0xFFFFFF));
			}
		}
		imagedestroy($maskSmall);
		imagedestroy($this->image);
		$this->image  = $dst;
		$this->width  = $size;
		$this->height = $size;
		$this->mime   = 'image/png';
		$this->format = 'png';
		return $this;
	}

	/* ------------------------------------------------------------------ 水印 */

	/**
	 * 文字水印
	 * @param string|array $text   多行时传数组
	 * @param int   $fontsize 字号
	 * @param array $color    array(r, g, b, alpha)，alpha 0 不透明、127 全透明
	 * @param float $angle    旋转角度，默认 0（不旋转）
	 * @param int   $point    1-9 九宫格位置，9 居中
	 */
	public function textmark($text, $fontsize = 20, $color = array(255, 255, 255, 50), $angle = 0, $point = 9){
		if(!is_file($this->font)){
			throw new \FastException('水印字体不存在：'.$this->font);
		}
		$lines = is_array($text) ? array_values($text) : array((string)$text);
		if(!$lines){return $this;}
		// 默认不旋转。原先 $angle 为 0 时会退到 $this->ratio，
		// 而 ratio 曾被赋成对角线倾角（度），1000×800 的图会算出 38.7°，水印被斜着旋转。
		$angle  = (float)$angle;
		$textColor = imagecolorallocatealpha($this->image, $color[0], $color[1], $color[2], isset($color[3]) ? $color[3] : 0);

		// 逐行测量，取最大宽度和统一行高
		$maxWidth = 0; $lineHeight = 0; $boxes = array();
		foreach($lines as $line){
			$box = imagettfbbox($fontsize, $angle, $this->font, $line);
			if($box === false){continue;}
			$w = max($box[2], $box[4]) - min($box[0], $box[6]);
			$h = max($box[1], $box[3]) - min($box[5], $box[7]);
			$boxes[] = array($w, $h);
			$maxWidth = max($maxWidth, $w);
			$lineHeight = max($lineHeight, $h);
		}
		if(!$boxes){return $this;}
		$gap  = 6;
		$totalHeight = $lineHeight * count($boxes) + $gap * (count($boxes) - 1);
		// 图片装不下就不加，避免水印盖满全图
		if($maxWidth + 40 > $this->width || $totalHeight + 40 > $this->height){
			return false;
		}
		$pos = $this->markLocation(
			array('width' => $this->width, 'height' => $this->height),
			array('width' => $maxWidth, 'height' => $totalHeight),
			$point, $angle
		);
		foreach($boxes as $i => $box){
			imagettftext($this->image, $fontsize, $angle,
				$pos['x'], $pos['y'] + $lineHeight * ($i + 1) + $gap * $i,
				$textColor, $this->font, $lines[$i]);
		}
		return $this;
	}

	/**
	 * 图片水印
	 * @param string $markimg 水印图路径
	 * @param int    $point   1-9 九宫格位置
	 * @param int    $opacity 0-100，100 完全不透明
	 */
	public function picmark($markimg, $point = 1, $opacity = 100){
		if(!is_file($markimg)){
			throw new \FastException('水印图片不存在：'.$markimg);
		}
		$info = @getimagesize($markimg);
		if($info === false){
			throw new \FastException('无法识别的图片：'.$markimg);
		}
		$parts  = explode('.', $markimg);
		$format = strtolower(end($parts));
		if($format === 'jpeg'){$format = 'jpg';}
		$src = $this->open($markimg, $format);
		if(!(is_resource($src) || $src instanceof \GdImage)){
			throw new \FastException('水印图片打开失败：'.$markimg);
		}
		imagealphablending($src, true);
		imagesavealpha($src, true);

		$mw = imagesx($src);
		$mh = imagesy($src);
		$pos = $this->markLocation(
			array('width' => $this->width, 'height' => $this->height),
			array('width' => $mw, 'height' => $mh), $point, 0
		);
		$opacity = max(0, min(100, (int)$opacity));
		if($opacity >= 100){
			imagecopy($this->image, $src, $pos['x'], $pos['y'], 0, 0, $mw, $mh);
		}else{
			imagecopymerge($this->image, $src, $pos['x'], $pos['y'], 0, 0, $mw, $mh, $opacity);
		}
		imagedestroy($src);
		return $this;
	}

	/**
	 * 九宫格位置计算
	 * @param array $outerbox 外框 array('width'=>, 'height'=>)
	 * @param array $innerbox 内容 array('width'=>, 'height'=>)
	 * @param int   $point    1 左上 2 上中 3 右上 4 右中 5 右下 6 下中 7 左下 8 左中 9 居中
	 * @param float $angle    旋转角度，用于补偿包围盒
	 * @param int   $padding  边距
	 */
	public function markLocation($outerbox, $innerbox, $point, $angle = 0, $padding = 20){
		if(!is_array($outerbox) || !is_array($innerbox)){return false;}
		$ow = (int)$outerbox['width'];  $oh = (int)$outerbox['height'];
		$iw = (int)$innerbox['width'];  $ih = (int)$innerbox['height'];
		$point = (int)$point;
		switch($point){
			case 1: $left = $padding; $top = $padding; break;
			case 2: $left = ($ow - $iw) / 2; $top = $padding; break;
			case 3: $left = $ow - $iw - $padding; $top = $padding; break;
			case 4: $left = $ow - $iw - $padding; $top = ($oh - $ih) / 2; break;
			case 5: $left = $ow - $iw - $padding; $top = $oh - $ih - $padding; break;
			case 6: $left = ($ow - $iw) / 2; $top = $oh - $ih - $padding; break;
			case 7: $left = $padding; $top = $oh - $ih - $padding; break;
			case 8: $left = $padding; $top = ($oh - $ih) / 2; break;
			case 9:
			default: $left = ($ow - $iw) / 2; $top = ($oh - $ih) / 2; break;
		}
		// 旋转后包围盒变高，锚点按角度做垂直补偿
		if($angle != 0){
			$rad  = abs($angle) * M_PI / 180;
			$diff = (int)ceil(sin($rad) * $iw);
			if(in_array($point, array(1, 2, 3))){
				$top += $diff;
			}elseif(in_array($point, array(5, 6, 7))){
				$top -= $diff;
			}else{
				$top += (int)round($diff / 2);
			}
			if(in_array($point, array(1, 4, 7))){$left = max($left, $padding);}
		}
		return array('x' => (int)$left, 'y' => (int)$top);
	}

	/* ------------------------------------------------------------------ 输出 */

	/** 直接输出到浏览器 */
	public function output($quality = null){
		if(!headers_sent()){
			header('Content-Type: '.$this->mime);
			header('Cache-Control: private, max-age=0');
		}
		return $this->render(null, $quality);
	}

	/**
	 * 保存到文件
	 * @param string|null $path 目标路径，为空时存到 public/upload/日期_随机.ext
	 */
	public function save($path = null, $quality = null){
		if(is_null($path)){
			$dir  = FP_ROOT.FP_DS.'public'.FP_DS.'upload'.FP_DS;
			$path = $dir.date('YmdHis').substr(md5(uniqid('', true)), 0, 6).'.'.$this->format;
		}
		$dir = dirname($path);
		if(!is_dir($dir) && !@mkdir($dir, 0755, true)){
			throw new \FastException('保存目录不可写：'.$dir);
		}
		return $this->render($path, $quality);
	}

	/** 保存并返回路径 */
	public function saveTo($path = null, $quality = null){
		if(is_null($path)){
			$path = FP_ROOT.FP_DS.'public'.FP_DS.'upload'.FP_DS.date('YmdHis').substr(md5(uniqid('', true)), 0, 6).'.'.$this->format;
		}
		$this->save($path, $quality);
		return $path;
	}

	/** 输出成字符串（可用于接口返回 base64 或写缓存） */
	public function toString($quality = null){
		ob_start();
		$this->render(null, $quality);
		return ob_get_clean();
	}

	/** 释放资源 */
	public function destroy(){
		if(is_resource($this->image) || $this->image instanceof \GdImage){
			imagedestroy($this->image);
		}
		$this->image = null;
	}

	public function __destruct(){
		$this->destroy();
	}

	/* ------------------------------------------------------------------ 内部 */

	private function open($src, $format){
		switch($format){
			case 'jpg':
			case 'jpeg': return @imagecreatefromjpeg($src);
			case 'png' : return @imagecreatefrompng($src);
			case 'gif' : return @imagecreatefromgif($src);
			case 'webp': return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : null;
			case 'bmp' : return function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($src) : null;
		}
		return null;
	}

	private function render($path, $quality = null){
		if(is_null($quality)){$quality = $this->quality;}
		$quality = max(0, min(100, (int)$quality));
		switch($this->format){
			case 'jpg':
			case 'jpeg': return imagejpeg($this->image, $path, $quality);
			case 'png' : return imagepng($this->image, $path, (int)round(9 - $quality / 100 * 9));
			case 'gif' : return imagegif($this->image, $path);
			case 'webp': return function_exists('imagewebp') ? imagewebp($this->image, $path, $quality) : false;
			case 'bmp' : return function_exists('imagebmp') ? imagebmp($this->image, $path) : false;
		}
		return false;
	}
}
