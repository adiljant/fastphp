<?php
/**
 * 文件上传
 * ------------------------------------------------------------------
 * 只处理 $_FILES，不依赖任何第三方组件。默认落在 <项目根>/public/upload 下，
 * 按 年/月/日 自动分目录，随机文件名，返回可直接入库的结果数组。
 *
 * 用法：
 *   $up = new Upload();                         // 默认配置
 *   $res = $up->upload();                       // 处理全部上传字段，返回结果数组
 *   $one = $up->one('file');                    // 处理指定字段，返回单条结果
 *
 *   if($one['result']){
 *       $data['cover'] = $one['url'];           // 存 URL
 *   }else{
 *       return json(array('code' => 0, 'msg' => $one['error']));
 *   }
 *
 * 自定义：
 *   $up = new Upload(array(
 *       'maxSize'  => 5 * 1024 * 1024,
 *       'exts'     => array('jpg', 'png', 'pdf'),
 *       'savePath' => 'public/upload/attach',   // 相对项目根（Web 根 public/ 的上一级），也可写绝对路径
 *       'urlPath'  => '/upload/attach',
 *       'autoSub'  => true,                     // 年/月/日 子目录
 *       'autoName' => true,                     // 随机名；false 用原文件名
 *       'replace'  => true,                     // 同名文件是否覆盖
 *       'checkMime'=> true,                     // 校验真实 MIME 与扩展名是否一致
 *   ));
 *
 * 返回项：result / error / path / absolute / url / name / ext / size / mime / md5
 */

namespace fast\tools;

class Upload{
	// 兜底默认值；框架配置文件 fastphp/config.php 的 upload 段会覆盖它们
	protected $defaults = array(
		'maxSize'   => 2097152,                                  // 2M
		'exts'      => array('jpg', 'jpeg', 'png', 'gif', 'webp'),
		'savePath'  => 'public/upload',
		'urlPath'   => '/upload',
		'autoSub'   => true,
		'autoName'  => true,
		'replace'   => true,
		'checkMime' => true,
		'field'     => null
	);

	protected $config = array();

	private static $errorMap = array(
		UPLOAD_ERR_INI_SIZE   => '超过 php.ini 允许的大小',
		UPLOAD_ERR_FORM_SIZE  => '超过表单允许的大小',
		UPLOAD_ERR_PARTIAL    => '文件上传不完整',
		UPLOAD_ERR_NO_FILE    => '没有选择文件',
		UPLOAD_ERR_NO_TMP_DIR => '找不到临时目录',
		UPLOAD_ERR_CANT_WRITE => '写文件到硬盘出错',
		UPLOAD_ERR_EXTENSION  => '文件上传被扩展中断'
	);

	// 扩展名 => 允许的 MIME（只用于一致性校验，不做白名单之外的推断）
	private static $mimeMap = array(
		'jpg'  => array('image/jpeg', 'image/pjpeg'),
		'jpeg' => array('image/jpeg', 'image/pjpeg'),
		'png'  => array('image/png', 'image/x-png'),
		'gif'  => array('image/gif'),
		'webp' => array('image/webp'),
		'bmp'  => array('image/bmp', 'image/x-ms-bmp'),
		'pdf'  => array('application/pdf'),
		'txt'  => array('text/plain'),
		'zip'  => array('application/zip', 'application/x-zip-compressed'),
		'doc'  => array('application/msword'),
		'docx' => array('application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
		'xls'  => array('application/vnd.ms-excel'),
		'xlsx' => array('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
		'mp3'  => array('audio/mpeg'),
		'mp4'  => array('video/mp4')
	);

	public function __construct(array $config = array()){
		// 优先级：调用方传入 > 框架配置文件（app/config.php 可覆盖）> 类内兜底
		$this->config = array_merge($this->defaults, self::frameworkConfig(), $config);
		$this->config['exts'] = array_map(function($v){ return strtolower(ltrim($v, '.')); }, (array)$this->config['exts']);
	}

	/** 读框架配置（CLI 或未加载配置时返回空数组） */
	private static function frameworkConfig(){
		if(!function_exists('sc')){return array();}
		try{
			$conf = sc('upload');
			return is_array($conf) ? $conf : array();
		}catch(\Throwable $e){
			return array();
		}
	}

	/** 读取配置 */
	public function config($key = null){
		if(is_null($key)){return $this->config;}
		return array_key_exists($key, $this->config) ? $this->config[$key] : null;
	}

	/** 处理全部上传字段（含多文件），返回结果列表 */
	public function upload($field = null){
		$results = array();
		$files   = $_FILES;
		if($field !== null || $this->config['field'] !== null){
			$name  = $field !== null ? $field : $this->config['field'];
			$files = isset($_FILES[$name]) ? array($name => $_FILES[$name]) : array();
		}
		foreach($files as $file){
			foreach($this->normalize($file) as $one){
				$results[] = $this->handle($one);
			}
		}
		return $results;
	}

	/** 处理单个字段，返回单条结果（多文件时只取第一个） */
	public function one($field){
		$list = $this->upload($field);
		return isset($list[0]) ? $list[0] : array('result' => false, 'error' => '没有选择文件');
	}

	/** 把 $_FILES 的单文件/多文件结构统一成 [ ['name'=>..,'tmp_name'=>..], ... ] */
	private function normalize($file){
		if(!isset($file['name'])){return array();}
		if(!is_array($file['name'])){return array($file);}
		$list = array();
		foreach(array_keys($file['name']) as $i){
			$one = array();
			foreach($file as $k => $v){
				$one[$k] = is_array($v) ? (isset($v[$i]) ? $v[$i] : null) : $v;
			}
			$list[] = $one;
		}
		return $list;
	}

	private function handle($file){
		if(isset($file['error']) && (int)$file['error'] !== UPLOAD_ERR_OK){
			$err = (int)$file['error'];
			return array('result' => false, 'error' => isset(self::$errorMap[$err]) ? self::$errorMap[$err] : '未知错误');
		}
		if(!isset($file['tmp_name']) || $file['tmp_name'] === '' || !is_file($file['tmp_name'])){
			return array('result' => false, 'error' => '上传文件错误');
		}
		// 大小以磁盘上的真实字节为准：$_FILES['size'] 来自请求头，客户端可以伪造
		$size  = (int)filesize($file['tmp_name']);
		$limit = (int)$this->config['maxSize'];
		if($limit > 0 && $size > $limit){
			return array('result' => false, 'error' => '上传文件大小超过限制');
		}
		// 客户端上报值若比真实值还大，同样拒绝（说明请求被伪造）
		if($limit > 0 && isset($file['size']) && (int)$file['size'] > $limit){
			return array('result' => false, 'error' => '上传文件大小超过限制');
		}
		$ext = $this->extension($file['name']);
		if($ext === ''){
			return array('result' => false, 'error' => '无法识别文件扩展名');
		}
		if(!in_array($ext, $this->config['exts'], true)){
			return array('result' => false, 'error' => '不允许上传 .'.$ext.' 文件');
		}
		if($this->config['checkMime']){
			$mime = $this->mime($file['tmp_name']);
			if($mime !== '' && isset(self::$mimeMap[$ext]) && !in_array($mime, self::$mimeMap[$ext], true)){
				return array('result' => false, 'error' => '文件类型与扩展名不一致');
			}
			// 图片再确认一次真实尺寸，挡住伪造后缀的脚本文件
			if(isset(self::$mimeMap[$ext][0]) && strpos(self::$mimeMap[$ext][0], 'image/') === 0){
				$info = @getimagesize($file['tmp_name']);
				if($info === false){
					return array('result' => false, 'error' => '不是有效的图片文件');
				}
			}
		}

		$sub   = $this->config['autoSub'] ? date('Y').'/'.date('m').'/'.date('d').'/' : '';
		$save  = rtrim($this->absolute($this->config['savePath']), '/\\').FP_DS.str_replace('/', FP_DS, $sub);
		if(!$this->makeDir($save)){
			return array('result' => false, 'error' => '上传目录没有写权限');
		}
		if($this->config['autoName']){
			$name = date('YmdHis').substr(md5(uniqid('', true)), 0, 6).'.'.$ext;
		}else{
			$name = $this->safeName($file['name'], $ext);
		}
		$target = $save.$name;
		if(!$this->config['replace'] && is_file($target)){
			return array('result' => false, 'error' => '文件已存在');
		}
		// 最终把关：只接受 HTTP POST 上传的临时文件，挡住伪造 $_FILES 的调用
		if(!is_uploaded_file($file['tmp_name'])){
			return array('result' => false, 'error' => '上传文件错误');
		}
		if(!move_uploaded_file($file['tmp_name'], $target)){
			return array('result' => false, 'error' => '上传失败');
		}
		@chmod($target, 0644);

		$relative = ltrim(str_replace('\\', '/', $this->config['savePath']), '/').'/'.$sub.$name;
		$url      = rtrim($this->config['urlPath'], '/').'/'.$sub.$name;
		return array(
			'result'   => true,
			'error'    => '',
			'path'     => $relative,
			'file_path'=> $url,
			'absolute' => $target,
			'url'      => $url,
			'name'     => $name,
			'ext'      => $ext,
			'size'     => $size,
			'mime'     => $this->mime($target),
			'md5'      => md5_file($target)
		);
	}

	private function extension($name){
		$name = strtolower(trim($name));
		$pos  = strrpos($name, '.');
		if($pos === false){return '';}
		$ext = substr($name, $pos + 1);
		return preg_match('/^[a-z0-9]{1,10}$/', $ext) ? $ext : '';
	}

	/**
	 * 去掉路径分隔符、控制字符与危险符号，保留扩展名
	 *
	 * 基名里的点号也必须去掉：保留文件名时，原先 shell.php.jpg 会落地成 shell.php.jpg
	 * （扩展名白名单校验的是最后一个点之后的 jpg，通过），
	 * 在 Apache mod_mime 多扩展名解析下仍会被当作 PHP 执行。
	 * 现在基名只允许字母数字下划线连字符，全名里有且只有扩展名那一个点。
	 */
	private function safeName($name, $ext){
		$base = basename(str_replace('\\', '/', $name));
		$pos  = strrpos($base, '.');
		$base = $pos === false ? $base : substr($base, 0, $pos);
		$base = preg_replace('/[^\p{L}\p{N}_\-]+/u', '_', $base);
		$base = trim($base, '_-');
		if($base === ''){$base = date('YmdHis');}
		$short = function_exists('mb_substr') ? mb_substr($base, 0, 80, 'UTF-8') : substr($base, 0, 80);
		return $short.'.'.$ext;
	}

	private function mime($path){
		if(!is_file($path)){return '';}
		if(class_exists('finfo')){
			$fi = new \finfo(FILEINFO_MIME_TYPE);
			$m  = $fi->file($path);
			return is_string($m) ? strtolower($m) : '';
		}
		if(function_exists('mime_content_type')){
			$m = mime_content_type($path);
			return is_string($m) ? strtolower($m) : '';
		}
		return '';
	}

	/** 相对站点根的路径转绝对路径；已写绝对路径则原样返回 */
	private function absolute($path){
		$path = str_replace('\\', '/', $path);
		// Windows 盘符（D:/xxx）与类 Unix 绝对路径（/var/www/xxx）都视为绝对路径原样返回（2.7.2 M-4）
		if(preg_match('/^[A-Za-z]:\//', $path)){return $path;}
		if($path !== '' && $path[0] === '/'){return $path;}
		return rtrim(str_replace('/', FP_DS, FP_ROOT), '/\\').FP_DS.ltrim($path, '/');
	}

	private function makeDir($dir){
		if(is_dir($dir)){return is_writable($dir);}
		if(!@mkdir($dir, 0755, true)){return false;}
		return is_writable($dir);
	}
}
