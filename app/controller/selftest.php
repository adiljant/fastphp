<?php
namespace app\controller;
/**
 * FastPHP 2.x 站点自检
 * 访问：/index.php?pathInfo=selftest        HTML 报告
 *      /index.php?pathInfo=selftest/api    JSON 报告
 *
 * 说明：本控制器会重建测试数据（truncate + insert），只用于测试站点。
 */
class Selftest extends Base {

	private $results = array();
	private $pass    = 0;
	private $fail    = 0;
	public  $trace   = false;

	// 安全修复：自检会重建测试数据（truncate + insert），只在开发环境开放，生产环境一律 404
	public function __init(){
		parent::__init();
		if(!FP_DEBUG){
			http_response_code(404);
			$this->error('页面不存在', null, 404);
		}
	}

	public function index(){
		$this->run();
		$this->renderHtml();
		exit;
	}

	public function api(){
		$this->run();
		$this->json(array(
			'ok'      => $this->fail === 0,
			'pass'    => $this->pass,
			'fail'    => $this->fail,
			'total'   => $this->pass + $this->fail,
			'php'     => PHP_VERSION,
			'results' => $this->results,
		));
		exit;
	}

	/* ================== 断言工具 ================== */

	private function ok($name, $cond, $extra = ''){
		$cond = (bool)$cond;
		if($cond){$this->pass++;}else{$this->fail++;}
		$this->results[] = array(
			'name' => $name,
			'pass' => $cond,
			'extra'=> $cond ? '' : (string)$extra,
		);
		return $cond;
	}

	private function section($name){
		$this->results[] = array('name' => $name, 'section' => true, 'pass' => true);
	}

	private function attempt($name, \Closure $fn){
		try{
			$r = $fn();
			if($r === true){$this->ok($name, true);}
			elseif($r === null){$this->ok($name, true);}
			else{$this->ok($name, false, is_string($r) ? $r : json_encode($r, JSON_UNESCAPED_UNICODE));}
		}catch(\Throwable $e){
			$this->ok($name, false, get_class($e).': '.$e->getMessage());
		}
	}

	/* ================== 数据准备 ================== */

	private function resetData(){
		db('article')->truncate();
		db('comment')->truncate();
		db('article_tag')->truncate();
		db('user')->truncate();
		db('tag')->truncate();
		db('cate')->truncate();

		db('cate')->insertAll(array(
			array('id' => 1, 'name' => '框架', 'sort' => 10),
			array('id' => 2, 'name' => '数据库', 'sort' => 20),
			array('id' => 3, 'name' => '前端', 'sort' => 30),
		));
		db('user')->insertAll(array(
			array('id' => 1, 'nickname' => '张三', 'avatar' => '/a.png', 'status' => 1, 'create_time' => 1700000000),
			array('id' => 2, 'nickname' => '李四', 'avatar' => '/b.png', 'status' => 1, 'create_time' => 1700000100),
			array('id' => 3, 'nickname' => '王五', 'avatar' => '/c.png', 'status' => 0, 'create_time' => 1700000200),
		));
		db('tag')->insertAll(array(
			array('id' => 1, 'name' => 'php'),
			array('id' => 2, 'name' => 'mysql'),
			array('id' => 3, 'name' => 'orm'),
		));
		db('article')->insertAll(array(
			array('id' => 1, 'cate_id' => 1, 'user_id' => 1, 'title' => 'PHP 框架入门', 'content' => 'x', 'views' => 100, 'status' => 1, 'is_top' => 1, 'price' => 9.90, 'create_time' => 1700000000, 'update_time' => 1700000000),
			array('id' => 2, 'cate_id' => 1, 'user_id' => 2, 'title' => 'PHP 数组条件',   'content' => 'x', 'views' => 200, 'status' => 1, 'is_top' => 0, 'price' => 0,    'create_time' => 1700000010, 'update_time' => 1700000010),
			array('id' => 3, 'cate_id' => 2, 'user_id' => 1, 'title' => 'MySQL 索引优化', 'content' => 'x', 'views' => 300, 'status' => 1, 'is_top' => 0, 'price' => 0,    'create_time' => 1700000020, 'update_time' => 1700000020),
			array('id' => 4, 'cate_id' => 2, 'user_id' => 3, 'title' => 'ThinkPHP 对比',  'content' => 'x', 'views' => 50,  'status' => 0, 'is_top' => 0, 'price' => 0,    'create_time' => 1700000030, 'update_time' => 1700000030),
			array('id' => 5, 'cate_id' => 3, 'user_id' => 2, 'title' => 'CSS 布局',       'content' => 'x', 'views' => 80,  'status' => 2, 'is_top' => 0, 'price' => 0,    'create_time' => 1700000040, 'update_time' => 1700000040),
		));
		db('comment')->insertAll(array(
			array('id' => 1, 'article_id' => 1, 'user_id' => 2, 'content' => '写得好', 'create_time' => 1700000100),
			array('id' => 2, 'article_id' => 1, 'user_id' => 3, 'content' => '学习了', 'create_time' => 1700000200),
			array('id' => 3, 'article_id' => 2, 'user_id' => 1, 'content' => 'mark',   'create_time' => 1700000300),
		));
		db('article_tag')->insertAll(array(
			array('article_id' => 1, 'tag_id' => 1, 'sort' => 1),
			array('article_id' => 1, 'tag_id' => 2, 'sort' => 2),
			array('article_id' => 2, 'tag_id' => 2, 'sort' => 1),
		));
	}

	/* ================== 全部用例 ================== */

	private function run(){
		try{
			$this->resetData();
		}catch(\Throwable $e){
			$this->ok('测试数据初始化（连库）', false, get_class($e).': '.$e->getMessage());
			return;
		}

		$this->testQuery();
		$this->testModel();
		$this->testRelation();
		$this->testScopeSearch();
		$this->testPaginate();
		$this->testTransaction();
		$this->testLazy();
		$this->testValidate();
		$this->testRequestResponse();
		$this->testVirtualAndCollection();
		$this->testSecurity();
		$this->testMedia();
		$this->testConfigDir();
		$this->testMarkdown();
	}

	/* ---------- 查询构造器 ---------- */

	private function testQuery(){
		$this->section('查询构造器 Query');

		$this->attempt('where 字段/值', function(){
			return db('cate')->where('name', '框架')->count() === 1;
		});
		$this->attempt('where 运算符 >=', function(){
			return db('article')->where('views', '>=', 200)->count() === 2;
		});
		$this->attempt('数组条件：多运算符同字段', function(){
			$n = db('article')->where(array('views' => array('>=' => 100, '<=' => 250)))->count();
			return $n === 2 ? true : '实际 '.$n;
		});
		$this->attempt('数组条件：in', function(){
			return db('article')->where(array('id' => array('in' => array(1, 3, 5))))->count() === 3;
		});
		$this->attempt('数组条件：like', function(){
			// 命中：PHP 框架入门 / PHP 数组条件 / ThinkPHP 对比
			return db('article')->where(array('title' => array('like' => '%PHP%')))->count() === 3;
		});
		$this->attempt('数组条件：between', function(){
			return db('article')->where(array('views' => array('between' => array(80, 200))))->count() === 3;
		});
		$this->attempt('列表值自动 IN', function(){
			return db('article')->where(array('id' => array(1, 2)))->count() === 2;
		});
		$this->attempt('whereGroup 括号分组', function(){
			$n = db('article')->where('status', 1)->whereGroup(function($q){
				$q->where('user_id', 2)->orWhere('is_top', 1);
			})->count();
			return $n === 2 ? true : '实际 '.$n;
		});
		$this->attempt('whereRaw 占位符', function(){
			return db('article')->whereRaw('views > ? and status = ?', array(90, 1))->count() === 3;
		});
		$this->attempt('when 条件追加', function(){
			$n = db('article')->when(true, function($q){$q->where('status', 1);})->count();
			return $n === 3 ? true : '实际 '.$n;
		});
		$this->attempt('order / limit', function(){
			$rows = db('article')->order('views', 'desc')->limit(2)->select();
			return count($rows) === 2 && (int)$rows[0]['views'] === 300;
		});
		$this->attempt('field 指定字段', function(){
			$rows = db('article')->field('id, title')->limit(1)->select();
			return array_keys($rows[0]) === array('id', 'title');
		});
		$this->attempt('find / value / column', function(){
			$row  = db('article')->where('id', 1)->find();
			$v    = db('article')->where('id', 1)->value('title');
			$ids  = db('article')->order('id', 'asc')->column('id');
			return $row['id'] == 1 && $v === 'PHP 框架入门' && count($ids) === 5;
		});
		$this->attempt('聚合 count/sum/max/avg', function(){
			$q = db('article');
			return $q->count() === 5
				&& (int)$q->sum('views') === 730
				&& (int)$q->max('views') === 300
				&& (int)$q->avg('views') === 146;
		});
		$this->attempt('联表 leftJoin + 别名', function(){
			$rows = db('article')->alias('a')
				->leftJoin('user u', 'a.user_id = u.id')
				->field('a.id, u.nickname')
				->where('a.id', 1)
				->select();
			return isset($rows[0]['nickname']) && $rows[0]['nickname'] === '张三';
		});
		$this->attempt('insert 返回自增 ID', function(){
			$id = db('cate')->insert(array('name' => '临时分类', 'sort' => 99));
			if(!$id){return '未返回 ID';}
			$ok = db('cate')->where('id', $id)->count() === 1;
			db('cate')->where('id', $id)->delete();
			return $ok;
		});
		$this->attempt('increment 字段自增', function(){
			db('article')->where('id', 5)->increment('views', 5);
			return (int)db('article')->where('id', 5)->value('views') === 85;
		});
		$this->attempt('updateOrInsert', function(){
			db('cate')->updateOrInsert(array('id' => 1), array('sort' => 11));
			$sort = (int)db('cate')->where('id', 1)->value('sort');
			db('cate')->where('id', 1)->update(array('sort' => 10));
			return $sort === 11;
		});
	}

	/* ---------- 模型 ---------- */

	private function testModel(){
		$this->section('模型 Model');

		$newId = 0;
		$this->attempt('新增：修改器 trim + 自动时间戳', function() use (&$newId){
			$m = model('article');
			$m->title    = '   新文章标题   ';
			$m->cate_id  = 2;
			$m->user_id  = 1;
			$m->status   = 1;
			$m->content  = '正文';
			$m->extra    = array('a' => 1, 'b' => array(2, 3));
			$m->images   = array('/1.jpg', '/2.jpg');
			$m->price    = '12.5';
			$m->is_top   = true;
			$m->save();
			$newId = $m->id;
			if(!$newId){return '无主键';}
			$row = db('article')->where('id', $newId)->find();
			if($row['title'] !== '新文章标题'){return '标题未 trim：'.$row['title'];}
			if((int)$row['create_time'] <= 0 || (int)$row['update_time'] <= 0){return '时间戳未写入';}
			return true;
		});

		$this->attempt('获取器：status 转中文', function() use (&$newId){
			$m = model('article')->find($newId);
			return $m->status === '已发布' ? true : '实际 '.$m->status;
		});

		$this->attempt('获取器：跨字段虚拟属性 url', function() use (&$newId){
			$m = model('article')->find($newId);
			return $m->url === '/article/'.$newId.'.html' ? true : '实际 '.$m->url;
		});

		$this->attempt('字段映射：category_id -> cate_id', function() use (&$newId){
			$m = model('article')->find($newId);
			if((int)$m->category_id !== 2){return '读别名失败';}
			$arr = $m->toArray();
			if(!array_key_exists('category_id', $arr) || array_key_exists('cate_id', $arr)){return 'toArray 映射不对';}
			return true;
		});

		$this->attempt('JSON 字段：数组写入 / 读出', function() use (&$newId){
			$m = model('article')->find($newId);
			if(!is_array($m->extra) || $m->extra['b'][0] !== 2){return 'extra 解码失败';}
			if(!is_array($m->images) || count($m->images) !== 2){return 'images 解码失败';}
			$raw = db('article')->where('id', $newId)->value('extra');
			return strpos($raw, '"a":1') !== false ? true : '库里不是 JSON：'.$raw;
		});

		$this->attempt('类型转换：int / float / bool', function() use (&$newId){
			db('article')->where('id', $newId)->update(array('views' => 7, 'price' => 3.25, 'is_top' => 0));
			$m = model('article')->find($newId);
			return $m->views === 7 && abs($m->price - 3.25) < 0.001 && $m->is_top === false;
		});

		$this->attempt('hidden 字段不出现在 toArray', function() use (&$newId){
			$arr = model('article')->find($newId)->toArray();
			return !array_key_exists('content', $arr);
		});

		$this->attempt('只读字段：更新时被剔除', function() use (&$newId){
			$m = model('article')->find($newId);
			$before = (int)$m->user_id;
			$m->user_id = 999;
			$m->save();
			$after = (int)db('article')->where('id', $newId)->value('user_id');
			return $after === $before ? true : 'user_id 被改成 '.$after;
		});

		$this->attempt('更新：update_time 自动变化', function() use (&$newId){
			$old = (int)db('article')->where('id', $newId)->value('update_time');
			sleep(1);
			$m = model('article')->find($newId);
			$m->title = '改过的标题';
			$m->save();
			$new = (int)db('article')->where('id', $newId)->value('update_time');
			return $new > $old ? true : "旧 {$old} 新 {$new}";
		});

		$this->attempt('模型事件 before_insert 触发', function(){
			return in_array('before_insert', \app\model\Article::$events, true);
		});

		$this->attempt('exists() 状态', function() use (&$newId){
			$m = model('article')->find($newId);
			$n = model('article');
			return $m->exists() === true && $n->exists() === false;
		});

		$this->attempt('软删除：delete / 查询过滤 / withTrashed / onlyTrashed / restore', function() use (&$newId){
			$m = model('article')->find($newId);
			$m->delete();
			if(model('article')->where('id', $newId)->count() !== 0){return '删除后仍被查到';}
			if(model('article')->withTrashed()->where('id', $newId)->count() !== 1){return 'withTrashed 查不到';}
			if(model('article')->onlyTrashed()->where('id', $newId)->count() !== 1){return 'onlyTrashed 查不到';}
			$m->restore();
			return model('article')->where('id', $newId)->count() === 1;
		});

		$this->attempt('软删除：forceDelete 真删', function() use (&$newId){
			$m = model('article')->find($newId);
			$m->forceDelete();
			return model('article')->withTrashed()->where('id', $newId)->count() === 0;
		});

		$this->attempt('模型校验 validate + error', function(){
			$m = model('article');
			$ok = $m->validate(array('title' => 'require|length:2,50'));
			if($ok !== false){return '空标题竟然通过';}
			return !empty($m->error) ? true : 'error 为空';
		});

		$this->attempt('静态 create / find', function(){
			$m = \app\model\Article::create(array('title' => '静态创建', 'cate_id' => 1, 'user_id' => 1, 'status' => 1));
			$f = \app\model\Article::find($m->id);
			$ok = $f && $f->title === '静态创建';
			$f->forceDelete();
			return $ok;
		});

		$this->section('模型（ThinkPHP 风格）');

		$this->attempt('静态 get / all', function(){
			$a    = \app\model\Article::get(1);
			$list = \app\model\Article::all(array('status' => 1));
			return ($a && $a->id == 1 && $list->count() > 0) ? true : '未取到数据';
		});

		$this->attempt('静态 create / saveAll / destroy', function(){
			$m    = \app\model\Article::create(array('title' => 'TP 创建', 'cate_id' => 1, 'user_id' => 1, 'status' => 0));
			$rows = \app\model\Article::saveAll(array(
				array('title' => '批量一', 'cate_id' => 1, 'user_id' => 1, 'status' => 0),
				array('title' => '批量二', 'cate_id' => 1, 'user_id' => 1, 'status' => 0),
			));
			$n = \app\model\Article::destroy(array($m->id, $rows[0]->id, $rows[1]->id));
			foreach(array($m->id, $rows[0]->id, $rows[1]->id) as $id){
				$row = \app\model\Article::withTrashed()->where('id', $id)->find();
				if($row){$row->forceDelete();}
			}
			return $n == 3 ? true : 'destroy 影响行数='.$n;
		});

		$this->attempt('destroy 对软删除模型是软删除（withTrashed 仍可查）', function(){
			$m = \app\model\Article::create(array('title' => '软删语义', 'cate_id' => 1, 'user_id' => 1, 'status' => 0), false);
			\app\model\Article::destroy($m->id);
			$inDb  = \app\model\Article::withTrashed()->where('id', $m->id)->count() === 1;
			$hidden = \app\model\Article::where('id', $m->id)->count() === 0;
			$row = \app\model\Article::withTrashed()->where('id', $m->id)->find();
			if($row){$row->forceDelete();}
			return ($inDb && $hidden) ? true : 'inDb='.var_export($inDb, true).' hidden='.var_export($hidden, true);
		});

		$this->attempt('toArray 追加 append 字段 url', function(){
			$a   = \app\model\Article::get(1);
			$arr = $a->toArray();
			return (isset($arr['url']) && $arr['url'] === '/article/1.html') ? true : json_encode($arr, JSON_UNESCAPED_UNICODE);
		});

		$this->attempt('$type 类型转换（cate_id 转 int）', function(){
			$a = \app\model\Article::get(1);
			return is_int($a->cate_id) ? true : gettype($a->cate_id);
		});

		$this->attempt('allowField 写入白名单', function(){
			$m = model('article');
			$m->allowField('title');
			$m->save(array('title' => '白名单测试', 'cate_id' => 5));
			$row = \app\model\Article::withTrashed()->where('id', $m->id)->find();
			$cate = $row ? (int)$row->cate_id : -1;
			$row->forceDelete();
			return $cate === 0 ? true : '白名单外字段被写入：'.$cate;
		});

		$this->attempt('initialize() 初始化钩子在实例化时执行', function(){
			return \app\model\Article::$initialized === true ? true : 'initialize 未被调用';
		});

		$this->attempt('字段自动完成 $insert / $auto', function(){
			$m = \app\model\Article::create(array('title' => '自动完成', 'cate_id' => 1, 'user_id' => 1, 'status' => 0), false);
			$row = \app\model\Article::withTrashed()->where('id', $m->id)->find();
			$ok  = $row && (int)$row->is_top === 1;
			$row->forceDelete();
			return $ok ? true : 'insert 自动完成未生效';
		});

		$this->attempt('静态 update', function(){
			$m   = \app\model\Article::create(array('title' => '静态更新前', 'cate_id' => 1, 'user_id' => 1, 'status' => 0), false);
			$n   = \app\model\Article::update(array('title' => '静态更新后'), $m->id);
			$row = \app\model\Article::withTrashed()->where('id', $m->id)->find();
			$ok  = $n >= 0 && $row && $row->title === '静态更新后';
			$row->forceDelete();
			return $ok ? true : '影响行数='.$n;
		});

		$this->attempt('模型事务 commit / rollback', function(){
			$id = \app\model\Article::transaction(function(){
				$m = \app\model\Article::create(array('title' => '事务内', 'cate_id' => 1, 'user_id' => 1, 'status' => 0), false);
				return $m->id;
			});
			$ok1 = \app\model\Article::withTrashed()->where('id', $id)->count() === 1;
			try{
				\app\model\Article::transaction(function(){
					\app\model\Article::create(array('title' => '事务回滚', 'cate_id' => 1, 'user_id' => 1, 'status' => 0), false);
					throw new \FastException('rollback');
				});
			}catch(\FastException $e){}
			$ok2 = \app\model\Article::withTrashed()->where('title', '事务回滚')->count() === 0;
			$row = \app\model\Article::withTrashed()->where('id', $id)->find();
			if($row){$row->forceDelete();}
			return ($ok1 && $ok2) ? true : 'commit='.var_export($ok1, true).' rollback='.var_export($ok2, true);
		});

		$this->attempt('静态 chunk 分批', function(){
			$n = 0;
			\app\model\Article::chunk(2, function($rows) use (&$n){
				$n += count($rows);
				return $n < 6;   // 取够就停
			});
			return $n > 0 ? true : 'chunk 没拿到数据';
		});
	}

	/* ---------- 关联 ---------- */

	private function testRelation(){
		$this->section('关联查询 Relation');

		$this->attempt('belongsTo：文章 -> 作者', function(){
			$a = model('article')->find(1);
			return $a->user && $a->user->nickname === '张三' ? true : '取不到作者';
		});

		$this->attempt('hasMany：文章 -> 评论', function(){
			$a = model('article')->find(1);
			return $a->comments->count() === 2 ? true : '评论数 '.$a->comments->count();
		});

		$this->attempt('belongsToMany：文章 <-> 标签', function(){
			$a = model('article')->find(1);
			$names = $a->tags->column('name');
			sort($names);
			return $names === array('mysql', 'php') ? true : json_encode($names, JSON_UNESCAPED_UNICODE);
		});

		$this->attempt('多对多 attach / detach / sync', function(){
			$a = model('article')->find(1);
			$a->tags()->attach(3);
			if($a->tags()->getResults($a)->count() !== 3){return 'attach 失败';}
			$a->tags()->detach(3);
			if($a->tags()->getResults($a)->count() !== 2){return 'detach 失败';}
			$a->tags()->sync(array(1));
			$n = $a->tags()->getResults($a)->count();
			$a->tags()->sync(array(1, 2));
			return $n === 1 ? true : 'sync 后为 '.$n;
		});

		$this->attempt('with 预载：一次性取回关联', function(){
			$list = model('article')->with(array('user', 'comments'))->whereIn('id', array(1, 2))->select();
			if($list->count() !== 2){return '主表数量不对';}
			$first = $list->first();
			if(!isset($first->getRelations()['user'])){return 'user 未预载';}
			if($first->user->nickname !== '张三'){return '预载数据错';}
			return true;
		});

		$this->attempt('withCount 统计关联数量', function(){
			$list = model('article')->withCount(array('comments'))->whereIn('id', array(1, 2))->select();
			$map  = array();
			foreach($list as $row){$map[(int)$row->id] = (int)$row->comments_count;}
			return (isset($map[1]) && $map[1] === 2 && isset($map[2]) && $map[2] === 1)
				? true : json_encode($map);
		});

		$this->attempt('has：只取有评论的文章', function(){
			$ids = model('article')->has('comments')->order('id', 'asc')->column('id');
			return array_map('intval', $ids) === array(1, 2) ? true : json_encode($ids);
		});

		$this->attempt('whereHas：关联上追加条件', function(){
			// 评论里有「写得好」（id=1 的评论）的文章只有 1 号
			$ids = model('article')->whereHas('comments', function($q){
				$q->where('content', '写得好');
			})->order('id', 'asc')->column('id');
			return array_map('intval', $ids) === array(1) ? true : json_encode($ids);
		});

		$this->attempt('whereHas：多对多（有 php 标签的文章）', function(){
			$ids = model('article')->whereHas('tags', function($q){
				$q->where('name', 'php');
			})->order('id', 'asc')->column('id');
			return array_map('intval', $ids) === array(1) ? true : json_encode($ids);
		});
	}

	/* ---------- 范围 / 搜索器 ---------- */

	private function testScopeSearch(){
		$this->section('查询范围与搜索器');

		$this->attempt('scope() 显式调用', function(){
			return model('article')->scope('published')->count() === 3;
		});

		$this->attempt('静态魔法 scope：\app\model\Article::published()', function(){
			return \app\model\Article::published()->count() === 3;
		});

		$this->attempt('带参数 scope：cate(2)', function(){
			return \app\model\Article::cate(2)->count() === 2;
		});

		$this->attempt('withSearch 搜索器', function(){
			$q = \app\model\Article::withSearch(array('title'), array('title' => 'PHP'));
			// 命中 PHP 框架入门 / PHP 数组条件 / ThinkPHP 对比
			return $q->count() === 3;
		});

		$this->attempt('withSearch 空值不生效', function(){
			$q = \app\model\Article::withSearch(array('title', 'status'), array('title' => '', 'status' => ''));
			return $q->count() === 5;
		});
	}

	/* ---------- 分页 ---------- */

	private function testPaginate(){
		$this->section('分页');

		$this->attempt('paginate 基本结构', function(){
			$r = model('article')->order('id', 'asc')->paginate(2, 1);
			return $r['total'] === 5 && $r['pages'] === 3 && $r['page'] === 1 && count($r['data']) === 2;
		});

		$this->attempt('paginate 第二页数据偏移', function(){
			$r = model('article')->order('id', 'asc')->paginate(2, 2);
			$ids = array();
			foreach($r['data'] as $row){$ids[] = (int)$row->id;}
			return $ids === array(3, 4) ? true : json_encode($ids);
		});

		$this->attempt('group 场景 count 正确（子查询）', function(){
			$r = db('article')->field('cate_id, count(*) as c')->group('cate_id')->paginate(2, 1);
			return $r['total'] === 3 ? true : 'total='.$r['total'];
		});

		$this->attempt('page(2,2) 双参语义', function(){
			$rows = db('article')->order('id', 'asc')->page(2, 2)->select();
			$ids  = array();
			foreach($rows as $row){$ids[] = (int)$row['id'];}
			return $ids === array(3, 4) ? true : json_encode($ids);
		});
	}

	/* ---------- 事务 ---------- */

	private function testTransaction(){
		$this->section('事务');

		$this->attempt('闭包事务：异常回滚', function(){
			try{
				\fast\tools\Database::transaction(function($conn){
					db('cate')->insert(array('name' => '回滚分类', 'sort' => 1));
					throw new \Exception('force rollback');
				});
			}catch(\Throwable $e){}
			return db('cate')->where('name', '回滚分类')->count() === 0;
		});

		$this->attempt('闭包事务：正常提交', function(){
			\fast\tools\Database::transaction(function($conn){
				db('cate')->insert(array('name' => '提交分类', 'sort' => 2));
			});
			$n = db('cate')->where('name', '提交分类')->count();
			db('cate')->where('name', '提交分类')->delete();
			return $n === 1;
		});

		$this->attempt('嵌套事务：savepoint 回滚内层', function(){
			\fast\tools\Database::transaction(function($conn){
				db('cate')->insert(array('name' => '外层A', 'sort' => 3));
				try{
					\fast\tools\Database::transaction(function($conn2){
						db('cate')->insert(array('name' => '内层B', 'sort' => 4));
						throw new \Exception('inner fail');
					});
				}catch(\Throwable $e){}
				db('cate')->insert(array('name' => '外层C', 'sort' => 5));
			});
			$a = db('cate')->where('name', '外层A')->count();
			$b = db('cate')->where('name', '内层B')->count();
			$c = db('cate')->where('name', '外层C')->count();
			db('cate')->whereIn('name', array('外层A', '外层C'))->delete();
			if($a !== 1 || $c !== 1){return '外层未提交 A='.$a.' C='.$c;}
			return $b === 0 ? true : '内层未回滚';
		});
	}

	/* ---------- 延迟写入 ---------- */

	private function testLazy(){
		$this->section('延迟写入');

		$this->attempt('lazySave 入队，flush 后落库', function(){
			$m = model('article')->find(5);
			$m->views = 12345;
			$m->lazySave();
			$before = (int)db('article')->where('id', 5)->value('views');
			\fast\tools\Model::flushLazy();
			$after = (int)db('article')->where('id', 5)->value('views');
			return ($before !== 12345 && $after === 12345) ? true : "flush 前 {$before}，后 {$after}";
		});
	}

	/* ---------- 验证器 ---------- */

	private function testValidate(){
		$this->section('验证 Validate');

		$this->attempt('基础规则组合', function(){
			$v = validate(array(
				'title'    => 'require|length:2,50',
				'email'    => 'require|email',
				'mobile'   => 'mobile',
				'status'   => 'require|in:0,1,2',
				'price'    => 'float|between:0,99999',
			));
			$good = $v->check(array('title' => '标题', 'email' => 'a@b.com', 'mobile' => '13800138000', 'status' => 1, 'price' => 12.5));
			$bad  = $v->check(array('title' => '', 'email' => 'x', 'mobile' => '123', 'status' => 9, 'price' => 'abc'));
			if(!$good){return '合法数据未通过：'.$v->getError();}
			return $bad === false ? true : '非法数据竟然通过';
		});

		$this->attempt('长度规则按字符计（中文）', function(){
			$v = validate(array('title' => 'length:2,4'));
			return $v->check(array('title' => '中文三个')) ? true : $v->getError();
		});

		$this->attempt('unique 数据库唯一', function(){
			$v = validate(array('title' => 'unique:article,title'));
			$dup = $v->check(array('title' => 'PHP 框架入门'));
			$new = $v->check(array('title' => '不存在的标题'));
			return ($dup === false && $new === true) ? true : '重复='.var_export($dup, true);
		});

		$this->attempt('unique 排除自身', function(){
			$v = validate(array('title' => 'unique:article,title,1,id'));
			return $v->check(array('title' => 'PHP 框架入门')) ? true : $v->getError();
		});

		$this->attempt('场景 scene', function(){
			$v = validate(array(
				'title' => 'require',
				'email' => 'require|email',
			))->scene('edit', array('title'));
			return $v->check(array('title' => '只有标题')) ? true : $v->getError();
		});

		$this->attempt('自定义消息', function(){
			$v = validate(array('title' => 'require'), array('title.require' => '标题必须填写'));
			$v->check(array('title' => ''));
			return $v->getError() === '标题必须填写' ? true : $v->getError();
		});

		$this->attempt('闭包规则', function(){
			$v = validate(array('code' => array(function($value, $data){
				return $value === 'ABC' ? true : '邀请码不正确';
			})));
			$ok  = $v->check(array('code' => 'ABC'));
			$bad = $v->check(array('code' => 'XXX'));
			return ($ok && $bad === false) ? true : '闭包规则异常';
		});

		$this->attempt('batch 收集全部错误', function(){
			$v = validate(array('a' => 'require', 'b' => 'require'))->batch(true);
			$v->check(array());
			return count($v->getErrors()) === 2 ? true : json_encode($v->getErrors(), JSON_UNESCAPED_UNICODE);
		});

		$this->section('验证器（ThinkPHP 风格）');

		$this->attempt('验证器 + 点号场景 validate($data, "User.edit")', function(){
			$this->validate(array('nickname' => '合法昵称'), 'User.edit');
			try{
				$this->validate(array('nickname' => ''), 'User.edit');
			}catch(\fast\tools\ValidateException $e){
				return $e->getError() === '昵称不能为空' ? true : $e->getError();
			}
			return '空昵称未被拦截';
		});

		$this->attempt('验证场景 api 覆盖规则（max:4）', function(){
			$this->validate(array('nickname' => 'abcd'), 'User.api');
			try{
				$this->validate(array('nickname' => 'abcde'), 'User.api');
			}catch(\fast\tools\ValidateException $e){
				return true;
			}
			return '超长昵称未拦截';
		});

		$this->attempt('验证分组：add 场景校验邮箱与手机', function(){
			try{
				$this->validate(array('nickname' => '昵称', 'email' => 'bad', 'mobile' => '123'), 'User.add');
			}catch(\fast\tools\ValidateException $e){
				$errors = $e->getErrors();
				return isset($errors['email']) ? true : json_encode($errors, JSON_UNESCAPED_UNICODE);
			}
			return '非法数据未拦截';
		});

		$this->attempt('only / remove / append 动态规则', function(){
			$v = validate(array('a' => 'require', 'b' => 'require'))->only(array('a'));
			if(!$v->check(array('a' => 1))){return 'only 后仍校验 b';}
			$v2 = validate(array('a' => 'require'))->append('a', 'max:3');
			return $v2->check(array('a' => 'abcd')) === false ? true : 'append 未生效';
		});

		$this->attempt('表单令牌 token() / token_field()', function(){
			$value = token();
			if($value === ''){return 'token() 返回空';}
			$field = token_field();
			if(strpos($field, $value) === false){return '隐藏域中没有令牌值';}
			$v = validate(array('__token__' => 'require|token'));
			if(!$v->check(array('__token__' => $value))){return $v->getError();}
			return $v->check(array('__token__' => 'wrong')) === false ? true : '错误令牌竟然通过';
		});

		$this->attempt('extend 自定义规则', function(){
			\fast\tools\Validate::extend('evennum', function($value){
				return ((int)$value % 2 === 0) ? true : '必须是偶数';
			});
			$v = validate(array('n' => 'evennum'));
			return ($v->check(array('n' => 4)) && $v->check(array('n' => 5)) === false) ? true : '扩展规则异常';
		});

		$this->attempt('captcha 规则：正确通过并销毁', function(){
			$_SESSION['fp_captcha'] = array('code' => 'ab3d', 'time' => time());
			$v = validate(array('captcha' => 'require|captcha'));
			if(!$v->check(array('captcha' => 'ab3d'))){return '正确答案未通过：'.$v->getError();}
			return isset($_SESSION['fp_captcha']) ? '通过后未销毁' : true;
		});

		$this->attempt('captcha 规则：重复提交被拦', function(){
			$v = validate(array('captcha' => 'captcha'));
			return $v->check(array('captcha' => 'ab3d')) === false ? true : '同一个验证码可重复提交';
		});

		$this->attempt('captcha 规则：错误 / 空值 / 缺字段', function(){
			// 用 Captcha 实例按真实流程生成验证码（store() 会落盘），
			// 避免手动写 $_SESSION 未落盘、被 stored() 重新 start_session() 覆盖。
			$c = new \fast\tools\Captcha(array('session' => 'fp_captcha'));
			$c->make();
			$real = $c->code();
			$v = validate(array('captcha' => 'captcha'));
			if($v->check(array('captcha' => 'zzzz'))){return '错误答案竟然通过';}
			// 失败不销毁：正确答案仍有效
			if($c->stored() !== $real){return '失败时不应清除答案';}
			if($v->check(array('captcha' => ''))){return '空值竟然通过';}
			if($v->check(array())){return '缺字段竟然通过';}
			$c->clear();
			unset($_SESSION['fp_captcha']);
			return true;
		});

		$this->attempt('captcha 规则：captcha:键名 与过期', function(){
			$c = new \fast\tools\Captcha(array('session' => 'login_captcha'));
			$c->make();
			$real = $c->code();
			$v = validate(array('captcha' => 'captcha:login_captcha'));
			if(!$v->check(array('captcha' => strtoupper($real)))){return '自定义键或大小写未通过：'.$v->getError();}
			$c->clear();
			// 过期：直接写入一个超期的验证码并落盘
			\start_session(true);
			$_SESSION['fp_captcha'] = array('code' => 'ab3d', 'time' => time() - 400);
			@session_write_close();
			$v2 = validate(array('captcha' => 'captcha'));
			if($v2->check(array('captcha' => 'ab3d'))){return '过期验证码竟然通过';}
			unset($_SESSION['fp_captcha'], $_SESSION['login_captcha']);
			return true;
		});
	}

	/* ---------- 请求 / 响应 ---------- */

	private function testRequestResponse(){
		$this->section('请求与响应');

		$this->attempt('request() 取参数', function(){
			$r = request();
			return ($r->get('probe') === 'yes' && $r->param('probe') === 'yes') ? true : 'probe='.var_export($r->get('probe'), true);
		});

		$this->attempt('request() only / except', function(){
			$r = request();
			$only = $r->only(array('probe'));
			$ex   = $r->except(array('probe'));
			return (isset($only['probe']) && !isset($ex['probe'])) ? true : '过滤结果不对';
		});

		$this->attempt('request() 方法与 ip', function(){
			$r = request();
			return $r->isGet() && $r->method() === 'GET' && $r->ip() !== '';
		});

		$this->attempt('Response::json 中文不转义', function(){
			$res = \fast\tools\Response::json(array('msg' => '中文', 'n' => 1));
			$c   = $res->getContent();
			return (strpos($c, '中文') !== false && strpos($c, '\\u') === false) ? true : $c;
		});

		$this->attempt('Response 状态码与头', function(){
			$res = \fast\tools\Response::make('x', 201, array('X-Test' => '1'));
			return $res->getCode() === 201 && $res->getHeaders()['X-Test'] === '1';
		});
	}

	/* ---------- 虚拟模型 / 数据集 ---------- */

	private function testVirtualAndCollection(){
		$this->section('虚拟模型与数据集');

		$this->attempt('虚拟模型：无表、有获取器', function(){
			$s = (model('stat'))->dashboard();
			return $s->user_total === '1,234' ? true : '实际 '.$s->user_total;
		});

		$this->attempt('虚拟模型禁止查询数据库', function(){
			$s = model('stat');
			try{
				$s->newQuery();
			}catch(\Throwable $e){
				return true;
			}
			return '未抛异常';
		});

		$this->attempt('Collection 常用方法', function(){
			$c = collect(array(3, 1, 2));
			return count($c) === 3 && $c->sum() === 6 && $c->first() === 3
				&& $c->map(function($v){return $v * 2;})->all() === array(6, 2, 4)
				&& $c->filter(function($v){return $v > 1;})->all() === array(3, 2);
		});

		$this->attempt('模型集合 column / toArray', function(){
			$list = model('article')->order('id', 'asc')->limit(3)->select();
			return $list->column('id') === array(1, 2, 3) && count($list->toArray()) === 3;
		});
	}

	/* ---------- 安全边界 ---------- */

	private function testSecurity(){
		$this->section('安全边界');

		$this->attempt('order 注入被拒绝', function(){
			try{
				db('article')->order('id; drop table fp_article')->select();
			}catch(\Throwable $e){
				return true;
			}
			return '未拦截';
		});

		$this->attempt('无条件 update 被拒绝', function(){
			try{
				db('article')->update(array('title' => 'x'));
			}catch(\Throwable $e){
				return true;
			}
			return '未拦截';
		});

		$this->attempt('无条件 delete 被拒绝', function(){
			try{
				db('article')->delete();
			}catch(\Throwable $e){
				return true;
			}
			return '未拦截';
		});

		$this->attempt('字段名非法字符被拒绝', function(){
			try{
				db('article')->where('id`=1 -- ', 1)->select();
			}catch(\Throwable $e){
				return true;
			}
			return '未拦截';
		});
	}

	/* ================== 诊断 ================== */

	public function debug(){
		$out = array();
		$q = db('article')->where(array('title' => array('like' => '%PHP%')));
		$out['like_sql']   = $q->toSql();
		$out['like_bind']  = $q->getBindings();
		$out['like_count'] = $q->count();
		$out['titles']     = db('article')->column('title');

		$q2 = db('article')->field('cate_id, count(*) as c')->group('cate_id');
		$out['group_sql']   = $q2->toSql();
		$out['group_count'] = $q2->count();

		$out['page2'] = db('article')->order('id', 'asc')->page(2, 2)->select();

		$v = validate(array('code' => array(function($value, $data){
			return $value === 'ABC' ? true : '邀请码不正确';
		})));
		$out['closure_rule_result'] = $v->check(array('code' => 'XXX'));
		$out['closure_errors']      = $v->getErrors();

		$out['response_methods'] = get_class_methods('fast\\tools\\Response');

		echo '<pre>'.e(print_r($out, true)).'</pre>';
		exit;
	}

	/* ================== 渲染 ================== */


	/* ---------- 配置目录：全局 config/ + 应用 config/ 逐层覆盖 ---------- */
	private function testConfigDir(){
		$this->attempt('全局 config/ 生效（验证码宽 110）', function(){
			return config('captcha.width') === 110;
		});

		$this->attempt('应用 config 未覆盖时沿用全局（db 端口/库名）', function(){
			// app/config/db.php 留空 = 沿用全局 config/db.php + db.local.php，这里校验没有被应用层改动
			$global = config_file_value(FP_ROOT.'/config/db.php');
			return config('db.port') == $global['port'] && config('db.dbname') == $global['dbname'];
		});

		$this->attempt('应用 app.php 散键平铺覆盖', function(){
			return config('routeFallback') === false;
		});

		$this->attempt('未被应用覆盖的键仍取全局', function(){
			return config('cache.host') === '127.0.0.1' && config('upload.maxSize') === 2097152;
		});

		$this->attempt('config() 点语法与 sc() 一致', function(){
			return config('image.quality') === sc('image', 'quality');
		});

	}

	/* ---------- Markdown ---------- */

	private function testMarkdown(){
		$this->section('Markdown 解析');

		$this->attempt('标题与 slug 锚点', function(){
			$html = markdown()->parse('# 第一篇：安装');
			return strpos($html, '<h1 id="第一篇-安装">') === 0;
		});

		$this->attempt('表格、代码块、任务列表', function(){
			$md = markdown();
			$tb = $md->parse("| a | b |\n| --- | --- |\n| 1 | 2 |");
			$ck = $md->parse("```php\necho 1;\n```");
			$tk = $md->parse("- [x] 完成");
			return strpos($tb, '<thead>') !== false && strpos($ck, 'language-php') !== false && strpos($tk, 'checkbox') !== false;
		});

		$this->attempt('HTML 默认转义 + javascript 协议拦截', function(){
			$md = markdown();
			return strpos($md->parse('<script>x</script>'), '&lt;script&gt;') !== false
				&& strpos($md->parse('[x](javascript:alert(1))'), 'href="#"') !== false;
		});

		$this->attempt('目录与摘要', function(){
			$md = markdown();
			$md->parse("# 一\n\n## 二");
			$toc = $md->toc();
			$ex  = $md->excerpt("# 标题\n\n**正文** 内容", 4);
			return strpos($toc, 'href="#二"') !== false && mb_substr($ex, -1, 1, 'UTF-8') === '…';
		});

		$this->attempt('配置读 config/markdown.php', function(){
			return config('markdown.headingId') === 'slug' && markdown()->option('allowHtml') === false;
		});
	}

	private function testMedia(){
		$this->section('图形验证码 / 文件上传 / 图片处理');

		$this->attempt('验证码生成 100x36', function(){
			$c = new \fast\tools\Captcha(array('length' => 4, 'width' => 100, 'height' => 36));
			$img = $c->make();
			return ($img instanceof \GdImage) && imagesx($img) === 100 && imagesy($img) === 36 && strlen($c->code()) === 4;
		});

		$this->attempt('验证码校验与一次性', function(){
			$c = new \fast\tools\Captcha(array('length' => 4));
			$c->make();
			$code = $c->code();
			return $c->check($code) === true && $c->check($code) === false;
		});

		$this->attempt('验证码驼峰忽略大小写', function(){
			$c = new \fast\tools\Captcha(array('length' => 4));
			$c->make();
			return $c->check(strtoupper($c->code())) === true;
		});

		$this->attempt('图片等比缩放', function(){
			$tmp = FP_ROOT.FP_DS.'public'.FP_DS.'upload'.FP_DS.'_selftest_src.png';
			$im = imagecreatetruecolor(400, 300);
			imagefilledrectangle($im, 0, 0, 400, 300, imagecolorallocate($im, 40, 120, 200));
			imagepng($im, $tmp);
			imagedestroy($im);
			$img = new \fast\tools\Image($tmp);
			$img->thumb(200, 200);
			$ok = $img->width() === 200 && $img->height() === 150;
			$img->destroy();
			unlink($tmp);
			return $ok;
		});

		$this->attempt('图片圆角输出透明 PNG', function(){
			$tmp = FP_ROOT.FP_DS.'public'.FP_DS.'upload'.FP_DS.'_selftest_round.png';
			$im = imagecreatetruecolor(200, 200);
			imagefilledrectangle($im, 0, 0, 200, 200, imagecolorallocate($im, 200, 60, 60));
			imagepng($im, $tmp);
			imagedestroy($im);
			$img = new \fast\tools\Image($tmp);
			$img->round();
			$corner = imagecolorat($img->resource(), 1, 1);
			$center = imagecolorat($img->resource(), 100, 100);
			$ok = $img->format() === 'png'
				&& (($corner >> 24) & 0x7F) >= 120
				&& (($center >> 24) & 0x7F) <= 5;
			$img->destroy();
			unlink($tmp);
			return $ok;
		});

		$this->attempt('图片裁剪', function(){
			$tmp = FP_ROOT.FP_DS.'public'.FP_DS.'upload'.FP_DS.'_selftest_crop.png';
			$im = imagecreatetruecolor(300, 200);
			imagepng($im, $tmp);
			imagedestroy($im);
			$img = new \fast\tools\Image($tmp);
			$img->crop(50, 40, 100, 80);
			$ok = $img->width() === 100 && $img->height() === 80;
			$img->destroy();
			unlink($tmp);
			return $ok;
		});

		$this->attempt('上传拒绝 php 扩展名', function(){
			$_FILES = array('f' => array('name' => 'shell.php', 'type' => 'image/jpeg', 'tmp_name' => __FILE__, 'error' => 0, 'size' => 10));
			$r = upload(array('exts' => array('jpg', 'png')))->one('f');
			$_FILES = array();
			return $r['result'] === false && strpos($r['error'], '不允许') !== false;
		});

		$this->attempt('上传超过大小限制', function(){
			$_FILES = array('f' => array('name' => 'a.png', 'type' => 'image/png', 'tmp_name' => __FILE__, 'error' => 0, 'size' => 999999));
			$r = upload(array('maxSize' => 1024))->one('f');
			$_FILES = array();
			return $r['result'] === false && strpos($r['error'], '大小') !== false;
		});

		$this->attempt('上传非 HTTP 文件被挡', function(){
			$_FILES = array('f' => array('name' => 'a.png', 'type' => 'image/png', 'tmp_name' => __FILE__, 'error' => 0, 'size' => 10));
			$r = upload(array('exts' => array('png')))->one('f');
			$_FILES = array();
			return $r['result'] === false;
		});

		$this->attempt('验证码默认值来自配置文件', function(){
			$c = new \fast\tools\Captcha();
			return $c->option('width') === sc('captcha', 'width') && $c->option('height') === sc('captcha', 'height');
		});

		$this->attempt('验证码传参覆盖配置', function(){
			return captcha(array('width' => 200))->option('width') === 200
				&& captcha(array('width' => 200))->option('height') === sc('captcha', 'height');
		});

		$this->attempt('上传默认值来自配置文件', function(){
			return upload()->config('savePath') === sc('upload', 'savePath')
				&& upload()->config('maxSize') === sc('upload', 'maxSize');
		});

		$this->attempt('助手函数可用', function(){
			return captcha() instanceof \fast\tools\Captcha
				&& upload() instanceof \fast\tools\Upload
				&& function_exists('image');
		});
	}

	private function renderHtml(){
		$total = $this->pass + $this->fail;
		$allOk = $this->fail === 0;
		$rows  = '';
		foreach($this->results as $r){
			if(!empty($r['section'])){
				$rows .= '<tr class="sec"><td colspan="3">'.e($r['name']).'</td></tr>';
				continue;
			}
			$rows .= '<tr class="'.($r['pass'] ? 'ok' : 'no').'">'
				.'<td class="st">'.($r['pass'] ? 'PASS' : 'FAIL').'</td>'
				.'<td>'.e($r['name']).'</td>'
				.'<td class="ex">'.e($r['extra']).'</td></tr>';
		}
		$html = '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
			.'<meta name="viewport" content="width=device-width,initial-scale=1">'
			.'<title>FastPHP '.FP_VERSION.' 站点自检</title><style>'
			.'body{margin:0;padding:28px;background:#f6f7f9;color:#1f2328;font:14px/1.6 -apple-system,"Segoe UI","Microsoft YaHei",sans-serif;}'
			.'h1{font-size:20px;margin:0 0 6px;}'
			.'.sub{color:#6b7280;margin-bottom:18px;font-size:13px;}'
			.'.cards{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:18px;}'
			.'.card{background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:14px 18px;min-width:120px;}'
			.'.card b{display:block;font-size:24px;line-height:1.2;}'
			.'.card span{color:#6b7280;font-size:12px;}'
			.'.ok b{color:#0f7b3f;}.no b{color:#b42318;}'
			.'table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;}'
			.'td{padding:8px 12px;border-bottom:1px solid #f0f1f3;vertical-align:top;}'
			.'tr.sec td{background:#eef2f7;font-weight:600;color:#334155;}'
			.'td.st{width:64px;font-weight:700;font-size:12px;}'
			.'tr.ok td.st{color:#0f7b3f;}tr.no td.st{color:#b42318;}'
			.'td.ex{color:#b42318;font-family:Consolas,monospace;font-size:12px;}'
			.'.foot{margin-top:16px;color:#6b7280;font-size:12px;}'
			.'</style></head><body>'
			.'<h1>FastPHP '.FP_VERSION.' 站点自检</h1>'
			.'<div class="sub">PHP '.PHP_VERSION.' · 数据库 '.e(sc('db', 'dbname')).' · '.date('Y-m-d H:i:s').'</div>'
			.'<div class="cards">'
			.'<div class="card '.($allOk ? 'ok' : 'no').'"><b>'.($allOk ? '全部通过' : '存在失败').'</b><span>总体结果</span></div>'
			.'<div class="card ok"><b>'.$this->pass.'</b><span>通过</span></div>'
			.'<div class="card '.($this->fail ? 'no' : '').'"><b>'.$this->fail.'</b><span>失败</span></div>'
			.'<div class="card"><b>'.$total.'</b><span>用例总数</span></div>'
			.'</div><table>'.$rows.'</table>'
			.'<div class="foot">JSON 版本：<code>?pathInfo=selftest/api</code>（附 <code>&amp;probe=yes</code> 用于请求测试）</div>'
			.'</body></html>';
		echo $html;
	}
}