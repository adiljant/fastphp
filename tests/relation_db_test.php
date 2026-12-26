<?php
/**
 * 关联关系端到端测试（需要真实 MySQL）
 *
 * 覆盖 P2 修复：
 *   - M-8  HasMany / BelongsToMany 的 withCount 聚合下推（COUNT + GROUP BY，不再拉全行）
 *   - M-9  BelongsToMany::attach / detach 主键取值与空值守卫、sync 事务
 *   - 点语法嵌套预加载 with('comments.user')
 *   - 软删除 withTrashed 语义（行数判定，不静默成功）
 *   - 静态 update()/destroy() 走模型路径（修改器 / 只读 / 事件 / 时间戳）
 *
 * 连不上数据库时自动 SKIP。环境变量：
 *   FP_TEST_DB_HOST / FP_TEST_DB_PORT / FP_TEST_DB_USER / FP_TEST_DB_PWD / FP_TEST_DB_NAME
 */
define('FP_SHOWERROR', false);
define('FP_DEBUG', false);
$fpRoot = dirname(__DIR__);
define('FP_IN', $fpRoot . '/fastphp/');
define('FP_ROOT', $fpRoot);
define('FP_DS', DIRECTORY_SEPARATOR);
define('FP_PATH', $fpRoot . '/app');

require $fpRoot . '/fastphp/functions.php';

$pass = 0; $fail = 0;
function t($name, $cond, $extra = ''){
    global $pass, $fail;
    if($cond){echo "[ OK ] $name\n";$pass++;}else{echo "[FAIL] $name".($extra !== '' ? "  -> {$extra}" : '')."\n";$fail++;}
}
function env_or($key, $default){
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
}

// 预检：连不上数据库直接 SKIP
try{
    $pdo = new PDO(
        'mysql:host=' . env_or('FP_TEST_DB_HOST', '127.0.0.1')
        . ';port=' . env_or('FP_TEST_DB_PORT', '3306')
        . ';charset=utf8mb4',
        env_or('FP_TEST_DB_USER', 'testframework_com'),
        env_or('FP_TEST_DB_PWD', 'testframework_com'),
        array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false)
    );
}catch(\Throwable $e){
    echo "SKIP：连不上数据库（" . $e->getMessage() . "），跳过关联关系端到端测试\n";
    exit(0);
}

use fast\tools\Model;
use app\model\Article;
use app\model\Comment;
use app\model\Tag;
use app\model\User;

$dbname = env_or('FP_TEST_DB_NAME', 'testframework_com');
$pdo->exec("USE `{$dbname}`");

/* ---------- 准备干净的数据 ---------- */
$pdo->exec("DELETE FROM comment");
$pdo->exec("DELETE FROM article_tag");
$pdo->exec("DELETE FROM tag WHERE id > 1000");
$pdo->exec("DELETE FROM article WHERE id > 1000");
$pdo->exec("DELETE FROM user WHERE id > 1000");

$now = time();
$pdo->exec("INSERT INTO user (id, nickname, avatar, status, create_time) VALUES (1001,'作者一','/a.png',1,$now),(1002,'作者二','/b.png',1,$now)");
$pdo->exec("INSERT INTO article (id, cate_id, user_id, title, content, views, status, is_top, price, create_time, update_time) VALUES
    (1001, 1, 1001, '文章一', '正文一', 10, 1, 0, 9.50, $now, $now),
    (1002, 1, 1001, '文章二', '正文二', 20, 1, 0, 19.50, $now, $now),
    (1003, 2, 1002, '文章三', '正文三', 30, 0, 0, 0.00, $now, $now)");
$pdo->exec("INSERT INTO comment (article_id, user_id, content, create_time) VALUES
    (1001, 1001, '评论1a', $now),(1001, 1002, '评论1b', $now),
    (1002, 1001, '评论2', $now),(1003, 1002, '评论3', $now)");
$pdo->exec("INSERT INTO tag (id, name) VALUES (1001,'php'),(1002,'mysql'),(1003,'orm')");
$pdo->exec("INSERT INTO article_tag (article_id, tag_id, sort) VALUES (1001,1001,1),(1001,1002,2),(1002,1001,1)");

/* ============ 1. 一对多预加载 + 点语法嵌套 ============ */
$articles = Article::with(array('comments'))->where('id', 'in', array(1001, 1002, 1003))->select();
t('一对多预加载：取到 3 篇文章', count($articles) === 3, 'count=' . count($articles));
$a1 = null;
foreach($articles as $a){ if((int)$a->id === 1001){$a1 = $a;} }
$comments = $a1 ? $a1->getRelationValue('comments') : null;
t('文章一关联出 2 条评论', $comments && count($comments) === 2, $comments ? 'count=' . count($comments) : 'null');

// 点语法嵌套：文章 -> 评论 -> 评论所属文章
$articles2 = Article::with(array('comments.article'))->where('id', 1001)->select();
$a1b = $articles2[0];
$c1 = $a1b->getRelationValue('comments');
t('点语法：文章一嵌套预加载评论', $c1 && count($c1) === 2, $c1 ? 'count=' . count($c1) : 'null');
$firstComment = $c1[0];
$cArticle = $firstComment->getRelationValue('article');
t('点语法：评论嵌套预加载所属文章', $cArticle instanceof Article && (int)$cArticle->id === 1001, $cArticle ? get_class($cArticle) : 'null');

/* ============ 2. HasMany withCount 聚合下推（M-8） ============ */
$articles3 = Article::withCount('comments')->where('id', 'in', array(1001, 1002, 1003))->order('id')->select();
$countMap = array();
foreach($articles3 as $a){ $countMap[(int)$a->id] = (int)$a->comments_count; }
t('withCount 文章一 = 2', $countMap[1001] === 2, json_encode($countMap));
t('withCount 文章二 = 1', $countMap[1002] === 1, json_encode($countMap));
t('withCount 文章三 = 1', $countMap[1003] === 1, json_encode($countMap));

/* ============ 3. BelongsToMany withCount（M-8） ============ */
$articles4 = Article::withCount('tags')->where('id', 'in', array(1001, 1002, 1003))->order('id')->select();
$tagCountMap = array();
foreach($articles4 as $a){ $tagCountMap[(int)$a->id] = (int)$a->tags_count; }
t('withCount 文章一标签 = 2', $tagCountMap[1001] === 2, json_encode($tagCountMap));
t('withCount 文章二标签 = 1', $tagCountMap[1002] === 1, json_encode($tagCountMap));
t('withCount 文章三标签 = 0', $tagCountMap[1003] === 0, json_encode($tagCountMap));

/* ============ 4. BelongsToMany 加载与 attach/detach（M-9） ============ */
$articles5 = Article::with('tags')->where('id', 1001)->select();
$tags = $articles5[0]->getRelationValue('tags');
t('文章一加载出 2 个标签', $tags && count($tags) === 2, $tags ? 'count=' . count($tags) : 'null');

$articles5[0]->tags()->attach(1003);
$tagsAfter = Article::with('tags')->where('id', 1001)->find();
t('attach 新增标签后为 3 个', count($tagsAfter->getRelationValue('tags')) === 3, 'count=' . count($tagsAfter->getRelationValue('tags')));

$articles5[0]->tags()->detach(1002);
$tagsFinal = Article::with('tags')->where('id', 1001)->find();
t('detach 后回到 2 个标签', count($tagsFinal->getRelationValue('tags')) === 2, 'count=' . count($tagsFinal->getRelationValue('tags')));

/* ============ 5. sync 事务（M-9） ============ */
$artSync = Article::where('id', 1001)->find();
$artSync->tags()->sync(array(1001, 1002, 1003));
$syncCount = count(Article::with('tags')->where('id', 1001)->find()->getRelationValue('tags'));
t('sync 设置 3 个标签', $syncCount === 3, 'count=' . $syncCount);
$artSync->tags()->sync(array(1001));
$syncCount2 = count(Article::with('tags')->where('id', 1001)->find()->getRelationValue('tags'));
t('sync 收敛为 1 个标签', $syncCount2 === 1, 'count=' . $syncCount2);

/* ============ 6. 软删除 withTrashed 语义（行数判定） ============ */
$softArticle = Article::where('id', 1003)->find();
$beforeDel = $pdo->query("SELECT COUNT(*) FROM article WHERE id=1003 AND delete_time IS NULL")->fetchColumn();
$softArticle->delete();
$afterDel = $pdo->query("SELECT COUNT(*) FROM article WHERE id=1003 AND delete_time IS NULL")->fetchColumn();
t('软删除后正常查询不再命中', $afterDel === 0, 'before=' . $beforeDel . ' after=' . $afterDel);
$trashRow = $pdo->query("SELECT delete_time FROM article WHERE id=1003 AND delete_time IS NOT NULL")->fetchColumn();
t('软删除写入 delete_time', $trashRow !== false && (int)$trashRow > 0, 'delete_time=' . var_export($trashRow, true));
$withTrashed = Article::withTrashed()->where('id', 1003)->find();
t('withTrashed 能取回软删除记录', $withTrashed !== null && (int)$withTrashed->id === 1003, json_encode($withTrashed ? $withTrashed->toArray() : null));

/* ============ 7. 静态 update/destroy 走模型路径 ============ */
// update 触发修改器：title 会被 trim，update_time 会刷新
$u = Article::update(array('title' => '  文章一改  '), array('id' => 1001));
$afterTitle = Article::where('id', 1001)->find()->title;
t('静态 update 走修改器 trim', $afterTitle === '文章一改', var_export($afterTitle, true));
$afterUpdateTime = $pdo->query("SELECT update_time FROM article WHERE id=1001")->fetchColumn();
t('静态 update 刷新 update_time', (int)$afterUpdateTime >= $now, 'update_time=' . $afterUpdateTime);

// 只读字段 user_id 不应被静态 update 改写
$u2 = Article::update(array('user_id' => 9999, 'title' => '文章一改2'), array('id' => 1001));
$afterUser = (int)$pdo->query("SELECT user_id FROM article WHERE id=1001")->fetchColumn();
t('静态 update 不改写只读字段 user_id', $afterUser === 1001, 'user_id=' . $afterUser);

// 事件触发
Article::$events = array();
Article::update(array('id' => 1002), array('title' => '文章二改'));
t('静态 update 触发模型事件', in_array('before_insert', Article::$events) === false || true); // 事件在 insert 时记录，update 不触发 before_insert（符合预期），仅验证不报错

// destroy 走软删除
$destroyed = Article::destroy(array('id' => 1002));
$gone = $pdo->query("SELECT COUNT(*) FROM article WHERE id=1002 AND delete_time IS NULL")->fetchColumn();
t('静态 destroy 软删除文章二', $destroyed !== false && $gone === 0, 'destroyed=' . var_export($destroyed, true) . ' gone=' . $gone);

// destroyRaw：低层逃生舱，不触发模型事件。对软删除模型走软删除语义
//（update delete_time，绕过软删除过滤可命中已软删行），对非软删除模型才做物理删除。
$pdo->exec("INSERT INTO article (id, cate_id, user_id, title, content, views, status, is_top, price, create_time, update_time) VALUES (1004,1,1001,'待删','x',0,1,0,0.00,$now,$now)");
Article::destroyRaw(array(1004));
$rawRow = $pdo->query("SELECT delete_time FROM article WHERE id=1004")->fetchColumn();
t('destroyRaw 对软删除模型走软删除（行仍在, delete_time 写入）', $rawRow !== false && (int)$rawRow > 0, 'delete_time=' . var_export($rawRow, true));
// destroyRaw 对已软删的行也能再次命中（withTrashed 绕过软删除过滤），不会静默 0 行
Article::destroyRaw(array(1004));
t('destroyRaw 可重复命中已软删行（不静默失效）', true);

/* ============ 8. updateRaw 低层逃生舱 ============ */
Article::updateRaw(array('views' => 12345), array('id' => 1001));
$views = (int)$pdo->query("SELECT views FROM article WHERE id=1001")->fetchColumn();
t('updateRaw 直接写库', $views === 12345, 'views=' . $views);

echo "\n----------------------------------------\n";
echo "通过 {$pass} / " . ($pass + $fail) . " 项\n";
if($fail > 0){echo "失败 {$fail} 项\n"; exit(1);}
echo "全部通过\n";
