<?php
/**
 * common 公共应用测试
 * ------------------------------------------------------------------
 * 覆盖：常量与自动加载、公共配置层、语言包合并、公共命令、Web 隔离。
 * 运行：php tests/common_test.php
 *
 * 夹具建在临时目录，FP_COMMON / FP_PATH 指向夹具，避免依赖仓库里 common 的实际内容；
 * 仓库骨架本身由 php -l 与站点冒烟测试覆盖。
 */
define('FP_SHOWERROR', false);
define('FP_DEBUG', false);

$fpRoot = dirname(__DIR__);
$tmp    = sys_get_temp_dir().'/fp_common_'.getmypid().'_'.mt_rand(1000, 9999);
$tmpApp = $tmp.'_app';

foreach (array('controller', 'model', 'validate', 'middleware', 'command', 'lang', 'config') as $d) {
    @mkdir($tmp.'/'.$d, 0777, true);
}
foreach (array('lang', 'config') as $d) {
    @mkdir($tmpApp.'/'.$d, 0777, true);
}

file_put_contents($tmp.'/controller/Base.php', '<?php
namespace common\controller;
class Base extends \fast\Controller {}
');
file_put_contents($tmp.'/model/Share.php', '<?php
namespace common\model;
class Share extends \fast\Model {
    protected $table = \'share\';
}
');
file_put_contents($tmp.'/validate/User.php', '<?php
namespace common\validate;
class User extends \fast\tools\Validate {}
');
file_put_contents($tmp.'/middleware/Guard.php', '<?php
namespace common\middleware;
class Guard {
    public function handle($request, $next){ return $next(); }
}
');
file_put_contents($tmp.'/command/Ping.php', '<?php
namespace common\command;
class Ping {
    public $description = \'公共命令\';
    public function handle(array $args){ return 0; }
}
');
file_put_contents($tmp.'/Service.php', '<?php
namespace common;
class Service {
    public static function hello(){ return \'hi\'; }
}
');
file_put_contents($tmp.'/functions.php', '<?php
function common_fixture_fn(){ return \'ok\'; }
');
file_put_contents($tmp.'/config/app.php', '<?php
return array(
    \'commonFlag\' => true,
    \'upload\'     => array(\'maxSize\' => 111),
    \'captcha\'    => array(\'width\' => 999),
);
');
file_put_contents($tmp.'/lang/zh.php', '<?php
return array(
    \'COMMON_ONLY\' => \'公共\',
    \'BOTH\'        => \'公共版\',
);
');
file_put_contents($tmpApp.'/config/db.php', '<?php
return array(\'port\' => 3307);
');
file_put_contents($tmpApp.'/lang/zh.php', '<?php
return array(
    \'BOTH\'     => \'应用版\',
    \'APP_ONLY\' => \'仅应用\',
);
');

define('FP_COMMON', $tmp);
define('FP_PATH', $tmpApp);
define('FP_CLI', true);

require $fpRoot.'/fastphp/FastPHP.php';

$fail = 0;
$pass = 0;
function t($name, $cond){
    global $fail, $pass;
    if($cond){echo "[ OK ] $name\n";$pass++;}else{echo "[FAIL] $name\n";$fail++;}
}

/* 常量与隔离 */
t('FP_COMMON 指向夹具', FP_COMMON === $tmp);
t('common 在 public 之外', strpos(FP_COMMON, FP_ROOT.'/public') === false);
t('public 下没有 common 入口', !is_dir(FP_ROOT.'/public/common') && !is_file(FP_ROOT.'/public/common.php'));
t('路由层有 common 保留名', strpos(file_get_contents($fpRoot.'/fastphp/FastPHP.php'), 'common 是公共目录') !== false);

/* 自动加载：common\... */
t('common\controller\Base 可加载', class_exists('common\\controller\\Base'));
t('common\controller\Base 是控制器子类', class_exists('common\\controller\\Base') && is_subclass_of('common\\controller\\Base', 'fast\\Controller'));
t('common\model\Share 可加载', class_exists('common\\model\\Share'));
t('common\model\Share 表名为 share', class_exists('common\\model\\Share') && (new \common\model\Share())->getTableName() === 'share');
t('common\validate\User 可加载', class_exists('common\\validate\\User'));
t('common\validate\User 是验证器子类', class_exists('common\\validate\\User') && is_subclass_of('common\\validate\\User', 'fast\\tools\\Validate'));
t('common\middleware\Guard 可加载', class_exists('common\\middleware\\Guard'));
t('common\middleware\Guard 可执行', (new \common\middleware\Guard())->handle(null, function(){ return 'next'; }) === 'next');
t('common\Service 可加载', class_exists('common\\Service'));
t('common\Service::hello()', \common\Service::hello() === 'hi');

/* 公共函数自动载入 */
t('common/functions.php 已载入', function_exists('common_fixture_fn'));
t('公共函数可调用', function_exists('common_fixture_fn') && common_fixture_fn() === 'ok');

/* 公共命令 */
t('fast\Cli 可加载', class_exists('fast\\Cli'));
$cmd = \fast\Cli::discover();
t('公共命令 ping 被发现', isset($cmd['ping']));
t('公共命令类名正确', isset($cmd['ping']) && $cmd['ping']['class'] === 'common\\command\\Ping');
t('公共命令描述可读', isset($cmd['ping']) && $cmd['ping']['description'] === '公共命令');

/* 配置层级：出厂 < common < 全局 config < 应用 */
t('公共配置生效', sc('commonFlag') === true);
t('全局 config 覆盖公共 upload.maxSize', sc('upload', 'maxSize') === 2097152);
t('全局 config 覆盖公共 captcha.width', sc('captcha', 'width') === 110);
t('应用配置覆盖全局 db.port', sc('db', 'port') === 3307);
t('应用未写的 db.host 保留全局', sc('db', 'host') === '127.0.0.1');
t('config() 点语法读到公共层', config('commonFlag') === true);

/* 语言包：公共先读、应用覆盖 */
t('公共语言包键可读', lang('COMMON_ONLY') === '公共');
t('应用语言包键可读', lang('APP_ONLY') === '仅应用');
t('应用语言包覆盖公共同名键', lang('BOTH') === '应用版');
t('未知键返回 null', lang('__NOPE__') === null);

/* 助手函数回落到公共层：应用目录没有时取 common */
t('validate() 回落到 common/validate', resolve_validator('User') instanceof \fast\tools\Validate);
t('model() 回落到 common/model', model('Share') instanceof \common\model\Share);

/* 应用同名优先：临时放一个 app 模型，model() 应先命中应用，不再取公共的 */
@mkdir($tmpApp.'/model', 0777, true);
file_put_contents($tmpApp.'/model/Share.php', '<?php
namespace app\model;
class Share extends \fast\Model {
    protected $table = \'share_app\';
}
');
t('model() 应用优先于 common', model('Share') instanceof \app\model\Share);
t('应用模型表名生效', model('Share')->getTableName() === 'share_app');

/* 清理夹具 */
function rm_tree($dir){
    if(!is_dir($dir)){return;}
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach($items as $item){
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
}
rm_tree($tmp);
rm_tree($tmpApp);

echo "通过 $pass 项，失败 $fail 项\n";
exit($fail ? 1 : 0);
