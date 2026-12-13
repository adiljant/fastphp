<?php
/**
 * 命令行入口
 * 用法：php cli.php <命令> [参数...]
 *
 * 命令放在 app/command/ 下，类名与文件名一致（大驼峰），参考 app/command/Hello.php。
 * 退出码：0 成功，非 0 失败（可直接用于 crontab / CI 判断）。
 */
define('FP_ENV', 'development'); // 脚本出错时直接打印到终端，方便排查
define('FP_CLI', TRUE);
define('FP_AUTO_DISPLAY', FALSE);
define('FP_SESSION_START', FALSE);

include __DIR__ . '/fastphp/FastPHP.php';

exit(\fast\Cli::run(isset($GLOBALS['argv']) ? $GLOBALS['argv'] : array()));
