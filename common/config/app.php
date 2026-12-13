<?php
/**
 * 公共配置
 * ------------------------------------------------------------------
 * 对所有应用生效，优先级低于站点根 config/，高的部分由应用 app/config/ 覆盖：
 *
 *     出厂默认 < common/config < 站点根 config/ < 应用 app/config/
 *
 * 例：
 *   return array(
 *       'upload' => array('maxSize' => 5242880),   // 公共上传上限 5MB
 *       'routeFallback' => false,
 *   );
 */
return array();
