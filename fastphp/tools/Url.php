<?php
/**
 * URL / 跳转地址校验（2.7.2 新增）
 * ------------------------------------------------------------------
 * 统一收敛「开放重定向」「Host 头注入」两类问题的判断逻辑：
 *   Url::host()          校验并返回安全的 HTTP_HOST（非法返回空串）
 *   Url::safeRedirect()  只放行站内相对路径与同源绝对地址，其余回落到 $fallback
 *   Url::current()       由 scheme + host + REQUEST_URI 拼当前 URL（host 已校验）
 *
 * Respond trait（控制器 redirect()/success()/error()）、Response::redirect()、
 * Access::deny()、Request::url()、forceHttps 跳转都走这里，避免各处一套。
 *
 * 规则（2026-12-27 报告 H-5）：
 *   - `//evil.com`、`/\evil.com` 这类协议相对写法一律拦（浏览器把 `\` 当 `/`）
 *   - 控制字符 / 空白先去掉再判断，防 `java\tscript:` 绕过
 *   - 同源判断用校验过的 Host（或配置里显式指定的站点域名），不信任原始 HTTP_HOST
 */
namespace fast\tools;

class Url {

	/**
	 * 校验 Host 头：只允许域名 / IPv4 / [IPv6] 加可选端口
	 * @param string|null $host
	 * @return string 小写 host（不含 port），非法返回空串
	 */
	public static function host($host = null){
		if($host === null){
			$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
		}
		$host = strtolower(trim((string)$host));
		if($host === ''){return '';}
		if(!preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)*)(:\d{1,5})?$/', $host)){
			return '';
		}
		return $host;
	}

	/**
	 * 当前请求的 Host（已校验）；未通过校验时返回空串
	 */
	public static function currentHost(){
		return self::host();
	}

	/**
	 * 由 scheme + 已校验 host + REQUEST_URI 拼当前 URL；Host 非法时回退到配置域名或空串
	 */
	public static function current(){
		$scheme = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
		$host   = self::host();
		if($host === ''){
			foreach(array('FP_SITE_HOST', 'FP_DOMAIN') as $const){
				if(defined($const) && is_string(constant($const)) && constant($const) !== ''){
					$host = self::host(constant($const));
					if($host !== ''){break;}
				}
			}
		}
		$uri = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '/';
		// REQUEST_URI 里的换行会让 Location / 链接头被拆开，先去掉控制字符
		$uri = preg_replace('/[\x00-\x1F\x7F]/', '', $uri);
		return $host === '' ? $uri : $scheme.'://'.$host.$uri;
	}

	/**
	 * 可用于「同源」判断的域名列表
	 * 配置了站点域名（入口 define('FP_SITE_HOST', 'example.com') 或 config/app.php 的 siteHost）时
	 * 只信配置值；未配置时才回落到校验过的 HTTP_HOST。
	 * @return array
	 */
	public static function trustedHosts(){
		$hosts = array();
		$configured = '';
		if(defined('FP_SITE_HOST') && is_string(FP_SITE_HOST)){
			$configured = FP_SITE_HOST;
		}elseif(defined('FP_DOMAIN') && is_string(FP_DOMAIN)){
			$configured = FP_DOMAIN;
		}elseif(function_exists('sc')){
			$val = sc('siteHost');
			if(is_string($val)){$configured = $val;}
		}
		if($configured !== ''){
			$h = self::host($configured);
			if($h !== ''){$hosts[] = $h;}
			return $hosts;
		}
		$h = self::host();
		if($h !== ''){$hosts[] = $h;}
		return $hosts;
	}

	/**
	 * 跳转地址白名单
	 * @param mixed  $url      待校验地址
	 * @param string $fallback 校验失败时的回落地址
	 * @return string
	 */
	public static function safeRedirect($url, $fallback = '/'){
		if(!is_string($fallback) || $fallback === ''){$fallback = '/';}
		if(!is_string($url) || $url === ''){return $fallback;}
		$u = trim($url);
		// 去掉控制字符与空白，防止 "java\tscript:" 这类绕过
		$check = preg_replace('/[\x00-\x20\x7F]/', '', strtolower($u));
		if($check === ''){return $fallback;}
		// 协议相对地址与反斜杠变体都不放行：//evil.com、/\evil.com、\\evil.com
		if($check[0] === '/' || $check[0] === '\\'){
			if(strlen($check) > 1 && ($check[1] === '/' || $check[1] === '\\')){return $fallback;}
			if($check[0] === '\\'){return $fallback;}
			return $u; // 站内相对路径（含 query / hash）
		}
		if($check[0] === '?' || $check[0] === '#'){return $u;}
		// 同源绝对地址：优先用配置里显式指定的站点域名（config/app.php 的 siteHost），
		// 未配置时才用校验过的 HTTP_HOST（2.7.2 H-5：防止 Host: evil.com 把外站判成同源）
		$hosts = self::trustedHosts();
		foreach($hosts as $host){
			if(preg_match('#^https?://'.preg_quote($host, '#').'([/:?\#]|$)#i', $u)){
				return $u;
			}
		}
		// 其余一律视为不可信（javascript: / data: / 外站地址）
		return $fallback;
	}
}
