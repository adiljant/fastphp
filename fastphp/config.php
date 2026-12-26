<?php
/**
 * FastPHP 全局配置文件
 * @link      https://fastphp.hawaskar.com
 * @copyright Copyright (c) 2010-2020 FastPHP.com
 * @license   https://fastphp.hawaskar.com/license
 * @package   FastPHP
 * @author    haijun liu mail:5213606@qq.com
 * @version   2.7.2
 */
return array(
	//数据库配置
	'db'                 => array(
		'databaseType'   =>    'mysql',     // 数据库类型
    	'host'           =>    '127.0.0.1', // 数据库主机地址
    	'port'           =>    '3306',      // 数据库端口
		'user'           =>    'root',      // 数据库账户
		'pwd'            =>    'root',      // 数据库密码 
		'dbname'         =>    'test',      // 数据库名称
		'charset'        =>    'utf8mb4',  // 字符集（utf8 只有 3 字节，emoji / 生僻字会截断）
		'pre'            =>    ''           // 数据表统一前缀
	),
	// 缓存类型
	'allowCacheType'     => array('file', 'memcache', 'redis'),
	// 路由兜底：控制器/方法不存在时是否静默回退到 index（1.x 行为）
	// 默认 false：不存在的 URL 老实返回 404，避免 404 探测失效与错误 URL 被当成首页内容。
	// 开发环境想保留 1.x 的静默兜底，在入口 define('FP_ROUTE_FALLBACK', true)。
	'routeFallback'      => false,
	// 强制 HTTPS：true 时 HTTP 请求 301 跳转到 https（入口 define('FP_FORCE_HTTPS', true) 也可）
	'forceHttps'         => false,
	// 视图（布局在这里统一开启；控制器 $layout 属性、模板 $this->layout() 可逐级覆盖）
	// layout : 默认布局名，对应 views/layouts/{name}.php；null / '' / false 都表示不套布局
	// 分组隔离：app / admin / api 三个入口各有自己的 app/config.php，改各自的这一项互不影响
	'view'              => array(
		'layout'        => null,
	),
	// 验证码（fast\tools\Captcha 的默认值；构造时传数组只覆盖对应键）
	// font 为 null 时用随框架的 fastphp/tools/fonts/auxin.otf
	'captcha'           => array(
		'length'        => 4,             // 字符个数
		'width'         => 110,           // 宽
		'height'        => 36,            // 高
		'charset'       => 'abcdefghkmnprstuvwxyzABCDEFGHKMNPRSTUVWXYZ23456789',
		'fontsize'      => 16,            // 字号
		'font'          => null,          // 字体文件，null 用框架自带
		'line'          => 6,             // 干扰线
		'dot'           => 80,            // 干扰点
		'angle'         => 30,            // 单字最大倾斜角度
		'session'       => 'fp_captcha',  // session 键名
		'ttl'           => 300            // 有效期（秒）
	),
	// 文件上传（fast\tools\Upload 的默认值；构造时传数组只覆盖对应键）
	// savePath 相对项目根（Web 根 public/ 的上一级），写绝对路径也认；urlPath 是对外访问前缀
	'upload'            => array(
		'maxSize'       => 2097152,       // 2M，0 表示不限
		'exts'          => array('jpg', 'jpeg', 'png', 'gif', 'webp'),
		'savePath'      => 'public/upload',
		'urlPath'       => '/upload',
		'autoSub'       => true,           // 按 年/月/日 分目录
		'autoName'      => true,           // 随机文件名
		'replace'       => true,           // 同名覆盖
		'checkMime'     => true            // 校验真实 MIME
	),
	// 图片处理（fast\tools\Image 的默认值）
	// quality 小于 100 时 jpg/webp 按质量压缩，png 换算成压缩级别
	'image'             => array(
		'quality'       => 90,
		'font'          => null,           // 水印字体，null 用框架自带
		'maxPixels'     => 16777216        // 像素总量上限（4096×4096），防解压炸弹耗尽内存
	),
	// Markdown 解析（fast\tools\Markdown 的默认值；config/markdown.php 可覆盖）
	// allowHtml 打开后正文 HTML 原样输出，只对「作者自己写的内容」开启
	'markdown'          => array(
		'allowHtml'     => false,   // 是否允许正文 HTML 原样输出
		'breaks'        => true,    // 单个换行转 <br>
		'headingId'     => 'slug',  // 标题 id：slug | number | none
		'headingPrefix' => '',      // 标题 id 前缀
		'toc'           => true,    // 收集标题供 toc() 使用
		'autoLink'      => true,    // 裸 URL 自动成链接
		'highlight'     => false,   // 代码块轻量着色（php/js/sql/python）
		'xhtml'         => false    // 自闭合标签输出 <br />
	),
	// 缓存设置
	'cache'             => array(
		'type'          => 'file',
		'host'          => '127.0.0.1', // 主机地址 [ 'memcache', 'redis' 需要设置 ]
		'password'      => '', // 对应各类服务的密码, 为空代表不需要密码
		'port'          => '6379', // 对应服务的端口
		'pre'           => 'fastphp_'
	),
	// 权限控制（对应 fast\tools\Access，详见开发手册「权限控制」一章）
	// 不配置时权限类照常可用，只是没有任何权限来源，check() 一律不通过
	'access'            => array(
		'session'   => 'user',      // 登录用户保存在 session 里的键名
		'uid'       => 'uid',       // 用户数组里的主键字段
		'group'     => 'group',     // 用户数组里的用户组字段
		'guest'     => 'guest',     // 未登录时视为的组
		'super'     => 'admin',     // 超级组，默认拥有全部权限
		'groups'    => array(       // 组名 => 权限列表（支持 post.add、post.*、*）
			'guest'  => array(),
			'user'   => array('post.add', 'post.edit.own', 'comment.add'),
			'editor' => array('post.*', 'comment.*'),
			'admin'  => array('*'),
		),
		'db'        => null,        // 可选：用户组表名，字段 name / rights / allow_ip
		'loginUrl'  => null,        // 未登录且是页面请求时的跳转地址
		'denyUrl'   => null,        // 无权限且是页面请求时的跳转地址
		'token'     => false,       // 是否启用 CSRF，开启后表单需要带 _token
		'tokenKey'  => '_token',
		'tokenTtl'  => 7200,
		'tokenOnce' => true,        // token 是否一次性
		'ipAllow'   => array(),     // IP 白名单，支持 192.168.* 与 10.0.0.0/8
		'ipDeny'    => array()      // IP 黑名单
	),
	// session 设置（对应 fast\Session 门面）
	'session'           => array(
		'prefix'    => '',      // 键名前缀（仅 fast\Session 门面生效；Access/Captcha/token() 用各自键名）
		'autostart' => false,   // 首次读写时是否自动 session_start（常量 FP_SESSION_START 也能开启）
		'lifetime'  => 0,       // Cookie 有效期（秒），0 表示关闭浏览器即失效
		'path'      => '/',     // Cookie 作用路径
		'domain'    => '',      // Cookie 作用域，空表示当前域名
		'secure'    => false,   // true 只走 HTTPS；留 false 时框架会在 HTTPS 请求下自动置 true
		'httponly'  => true,    // 禁止 JS 读取 session cookie（防 XSS 窃取）
		'samesite'  => 'Lax'    // Lax / Strict / None（None 必须同时 secure=true）
	),
	// cookie 设置（对应 fast\Cookie 门面）
	'cookie'            => array(
		'prefix'   => '',       // 键名前缀
		'expire'   => 0,        // 0 表示会话级，其它值为秒数
		'path'     => '/',
		'domain'   => '',
		'secure'   => false,    // 仅 https 传输
		'httponly' => true,     // 禁止 JS 读取
		'samesite' => 'Lax'     // Lax / Strict / None（None 必须同时 secure=true）
	)
);