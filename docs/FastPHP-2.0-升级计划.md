# FastPHP 2.0 升级计划

> 基线版本：1.2.2（`fastphp/FastPHP.php` 第 19 行），约 3.4k 行 PHP
> 评审方式：全量静态走查（本机未安装 PHP CLI，未做运行时验证）
> 定位：**继承 1.x 的轻量哲学（无强制依赖、单文件直连、零配置起步），只替换已经撑不住的骨架**

---

## 0. 结论先行

1.2.2 的"轻"是靠**把三件事塞进一个类**换来的：连接、查询构造、结果集全在 `tools/db.php` 里，而 `where()` 只接受裸 SQL 片段 + 数组绑定。这不是"少写点代码"的轻，而是**扩展性已经封顶**——任何新增能力（数组条件、关联、子查询、批量写）都要改造同一个 12KB 的类，改一处崩一片。

2.0 的方向不是"加功能"，而是**把 `db` 类拆成三层**：`Connection`（管连接/事务/日志）→ `Query`（管 SQL 生成，每次 new，无共享状态）→ `Model`（管表映射/关联/事件）。这样数组条件、关联查询、预加载才有地方落。

同时走查发现 **9 个会直接让 2.0 跑不起来的硬伤**（其中 3 个是 Fatal 级别，2 个是每个请求都刷告警），必须放在 P0 先修——它们和功能升级无关，是"改之前先让它别炸"。

**建议的最小可行范围（MVP）= P0 + P1 + P2，约 16 个工作日**，就能拿到"数组条件 + 关联查询 + 链式构造 + 模型特性"这一套，其它模块可以排到后面。

---

## 1. 现状体检

### 1.1 代码盘点

| 文件 | 行数 | 职责 | 评价 |
|---|---|---|---|
| `fastphp/FastPHP.php` | 377 | 常量、控制器基类、模型基类、`CacheBase`、启动流程 | 职责过载，启动逻辑写在文件末尾 |
| `fastphp/functions.php` | 429 | 自动加载、路由、配置、session/cookie、URL、缓存键 | 函数式全局污染，30+ 个全局函数 |
| `fastphp/tools/db.php` | 401 | PDO 封装 + 查询构造 + 分页 + 事务 | **核心痛点，必须重构** |
| `fastphp/tools/page.php` | 89 | 分页 | 强耦合 `FP_C`/`FP_M`/`FP_URL` 常量 |
| `fastphp/tools/dataChecker.php` | 155 | 表单验证 | 规则可用，正则过时 |
| `fastphp/tools/caches/*.php` | 3 个 | file / memcache / redis 缓存 | 实现各自为政，接口不一致 |

三个入口 `index.php` / `admin/index.php` / `api/index.php` 共用同一份框架，各自带 `app/` 目录 —— 这个"多入口单框架"的设计是它当年最实用的地方，2.0 **必须保留**。

### 1.2 P0 必修缺陷（不修就跑不起来 / 出错误数据）

| # | 位置 | 问题 | 后果 |
|---|---|---|---|
| 1 | `tools/db.php:131` | `throw new FastException(...)` 写在 `namespace FastPHP\tools` 内，未加 `\` | 未设 where 就 `update()` → **Fatal: Class not found** |
| 2 | `tools/db.php:41` | `catch(Exception $e)` 同样缺 `\`，实际匹配 `FastPHP\tools\Exception` | 数据库连不上时**捕获不到**，配置错误只看到白屏/500 |
| 3 | `tools/db.php:294` | `error()` 里用了从未定义的 `$this->pdo_obj` | 只要 `pretreatment` 为空，调 `error()` → **Fatal: on null** |
| 4 | `tools/db.php:318,328,338,348,358` | `count()/max()/min()/avg()/sum()` 里 `$where = $this->getWhere(); $this->sql .= $where[0]`，无 where 时 `$where` 是 `null` | 每个不带条件的聚合查询都刷 `Trying to access array offset on null` |
| 5 | `tools/page.php:42` | `$suffix = 'FP_SUFFIX' ? FP_SUFFIX : '/';` —— 条件是字符串字面量，永真 | `FP_SUFFIX = '.html'` 时，翻页链接全部丢失后缀；为 false 时拼出 `page_11` |
| 6 | `FastPHP.php:184,275,315,328` | `cache($name, $id = null, $queryMethod, ...)` —— 可选参数在必填参数之前 | PHP 8 每个请求一条 Deprecated，**JSON 接口会被污染** |
| 7 | `FastPHP.php:160-165` | `getDefaultVal()` 把 `json_encode` 结果直接 `echo` 进 `<script>`，字段名直接拼进 `$("input[name=xxx]")` | 表里存 `</script><script>...` 即存储型 XSS |
| 8 | `tools/caches/redisCacher.php:17` | `$this->pre` 未声明属性 | PHP 8.2+ 每次连接一条 Deprecated |
| 9 | `FastPHP.php:55` + `functions.php:96` | `FP_MODEL = FP_IN.'models'`（框架目录内），`model()` 硬编码 `\FastPHP\models\` | 应用模型被迫放进框架目录，**升级框架时会被覆盖丢失** |

> 1–6 是"改之前必须先修"的，改动量都在 1–5 行/处，一下午能全清。

### 1.3 结构性短板

**数据库层（核心痛点）**

- `where($where, $array)` 第二参必填，且只吃裸 SQL：`where('id = ?', [1])`。没有 `where(['id'=>1])`、没有 `whereIn`、没有 `whereNull`、没有 OR 分组。
- `getInstance()` 返回**同一个表共享的静态实例**，where/order/join 靠"取用后置 null"来自净（`getWhere()` 第 222 行）。一旦中途抛异常或提前 return，脏条件会带到下一条 SQL —— 同表嵌套查询、循环查询必踩。
- `join($sql)` 只收裸字符串，表前缀不参与拼接，关联表要手写前缀。
- `order()` / `group()` 直接拼字符串，无白名单校验（配合 `$_GET` 排序参数即为注入点）。
- 分页 count 用正则 `select .* from (.*)` 反推（第 175 行），字段里含子查询、字符串里含 ` from ` 就统计错。
- 缺 `value()` / `column()` / `cursor()` / `chunk()` / `exists()`，缺批量插入，缺 `increment/decrement` 的影响行数返回。
- 事务只有裸 `begin/commit/rollback`，无闭包封装、无嵌套（savepoint）。
- PDO 未设 `ERRMODE_EXCEPTION`，失败静默返回 `false`；`charset` 走 `set names`，默认 `utf8` 不是 `utf8mb4`（emoji 直接报错或变问号）。

**模型层**

- 旧模型基类只有 `findById/getSql/error/cache`，没有关联、没有时间戳、没有软删除、没有字段类型转换、没有 `toArray`、没有事件钩子。
- `model()` 每次 `new`，无单例，同一请求内重复实例化。
- 模型无法声明"我有哪些字段"，视图里全靠 `$data['x']` 裸拼。

**路由 / 请求 / 视图**

- 路由只支持 `/控制器/方法/参数...`，无 REST 动词、无中间件、无 `:id` 占位符、无控制器命名空间。
- 控制器名正则 `^([a-z]|[A-Z]|[0-9])+$` 不含下划线 —— `user_profile` 这类控制器**直接掉回 index**。
- 没有 Request / Response 抽象：`$_POST` 全局过滤（`str_replace` 把引号删了，JSON 提交直接损坏），`json()` 不带 `Content-Type`、不转 Unicode。
- 视图是裸 `include`，无布局、无区块、无片段、无自动转义。
- `trace` 在 `FP_AUTO_DISPLAY=false` 时仍会追加到输出末尾，**无 exit 的 API 会返回 HTML 尾巴**。

**安全 / 质量**

- 没有日志（只有调试页），线上出错无迹可查。
- session 先 `session_start()` 立刻 `session_write_close()`，之后写要重新 start，输出已发时告警。
- 文件缓存非原子写入（并发读到半截文件），且用 heredoc 包裹 serialize，数据里出现独占一行的 `EOF;` 即损坏。
- `dataChecker` 手机号正则停在 2011 年（无 166/198/199），无 `nullable`、无自定义消息。
- 无 PHP 版本下限声明、无 PSR-4、composer.json 没有 `autoload`、无测试、无迁移工具、无 CLI。

---

## 2. 目标与原则

**目标**

1. `where(['id'=>1])` 数组条件成为一等公民，覆盖 =、比较、IN、BETWEEN、LIKE、NULL、OR、嵌套组。
2. 模型支持 `hasOne / hasMany / belongsTo / belongsToMany` + `with()` 预加载，消灭 N+1。
3. 旧代码 100% 能跑：`where('id = ?', [1])`、`db('t')->fetchAll()`、`$this->db->page(20)` 全部保留。

**原则**

- **不引入强制依赖**：不要求 Composer 才能跑，不引 Laravel 组件。
- **状态不可变**：查询对象每次 `new`，不再靠"用完置 null"自净。
- **先修再改**：P0 缺陷与功能升级分开提交，便于回滚与定位。
- **多入口不变**：`app` / `admin/app` / `api/app` 三套目录结构、`FP_PATH` 覆盖机制原样保留。

---

## 3. 数据库层 2.0（核心）

### 3.1 三层拆分

```php
Db (facade)      DB::table('user')->where([...])->select();
 ├─ Connection   PDO 单例 / 事务 / 保存点 / SQL 日志 / 重连
 └─ Query        构造状态（每次 new）/ 编译 SQL / 绑定参数 / 取数
Model            表映射 + 关联 + 事件（持有 Query 工厂，不持有连接）
```

- 1.x 的 `db($table)` 继续存在，返回 `Query` 的实例（不再是共享静态对象）。
- 同一请求内对同一张表做嵌套查询，各用各的 `Query`，互不干扰。

### 3.2 数组条件 DSL

```php
// 等值（最常用）
db('article')->where(['status' => 1, 'cid' => 5])->select();

// 运算符
db('article')->where([
    'age'        => ['>=' => 18],
    'title'      => ['like' => '%PHP%'],
    'id'         => ['in' => [1,2,3]],
    'price'      => ['between' => [10, 99]],
    'deleted_at' => ['null' => true],
])->select();

// OR 分组
db('article')->where(['status' => 1])
            ->whereOr(['cid' => 5, 'uid' => 9])     // (status=1) AND (cid=5 OR uid=9)
            ->select();

// 嵌套子条件
db('article')->where(['status' => 1])
            ->whereGroup(function ($q) {
                $q->where(['cid' => 5])->whereOr(['cid' => 6]);
            })
            ->select();

// 原生 SQL + 占位符
db('article')->where('status = ? and cid in (?,?)', [1, 5, 6])->select();
```

支持的运算符别名：`= <> != > >= < <= like not like in not in between not between null not null`。

### 3.3 API 清单

| 分类 | 方法 |
|---|---|
| 表 | `table($name, $alias = null)`、`alias($a)`、`prefix($p)` |
| 字段 | `field('id,title')`、`select()`（取数）、`distinct()` |
| 条件 | `where()` 三种重载、`whereOr/orWhere`、`whereIn/whereNotIn`、`whereNull/whereNotNull`、`whereBetween`、`whereLike`、`whereRaw`、`whereGroup`、`when($cond, $cb)` |
| 关联 | `join/innerJoin/leftJoin/rightJoin($table,$a,$op,$b)`、`joinRaw($sql)` |
| 聚合 | `group()`、`having()` |
| 排序 | `order($field, 'desc')`、`orderRaw($sql)` |
| 分页 | `limit($n)`、`offset($n)`、`page($page, $size)`、`paginate($size)` |
| 取数 | `find()`、`select()`、`value($f)`、`column($f, $k = null)`、`cursor()`、`chunk($n, $cb)`、`first()` |
| 统计 | `count()/sum()/avg()/min()/max()/exists()` |
| 写 | `insert()`、`insertGetId()`、`insertAll()`、`update()`、`delete()`、`increment/decrement()`、`save()`（按主键 upsert） |
| 调试 | `toSql()`、`getBindings()`、`lastSql()`、`error()` |
| 事务 | `DB::transaction(callable)`、`begin/commit/rollback`、嵌套自动 savepoint |

> 取数统一用 `find()` / `select()`；`page($n)` 单参时每页 n 条，返回 `[数据, 分页对象]`。

### 3.4 关联查询（模型层）

```php
class Article extends Model {
    protected $table = 'article';
    protected $pk    = 'id';

    public function author() {
        return $this->belongsTo(User::class, 'uid', 'id');
    }
    public function comments() {
        return $this->hasMany(Comment::class, 'aid', 'id');
    }
    public function tags() {                       // 中间表
        return $this->belongsToMany(TagModel::class, 'article_tag', 'aid', 'tid');
    }
}

// 预加载：一次性 2 条 SQL，不是 N+1
Article::with(['author', 'comments' => function ($q) {
    $q->where(['status' => 1])->order('id', 'desc')->limit(5);
}])->where(['status' => 1])->page(1, 20)->select();

// 按关联筛选
Article::whereHas('comments', function ($q) { $q->where(['audit' => 1]); })->count();
```

实现要点：
- `with()` 收集主表主键 → 一次 `whereIn` 批量取关联 → PHP 端按外键归组回填，**与主表条数无关**。
- 返回结构统一为关联名做键的嵌套数组，`toArray()` 可直接 `json_encode` 给前端。
- 多对多 `sync()/attach()/detach()` 走中间表，自动补时间戳。

### 3.5 分页重构

废弃正则反推，改为：

```text
总数 = 克隆 Query（去掉 order / limit / offset）
     → 若存在 group|having|distinct，包一层 select count(*) from (子查询) t
     → 否则直接 count(*)
```

`paginate()` 返回对象，含 `data / total / page / size / pages / prev / next / links`，不再依赖 `FP_C`/`FP_M` 常量，可在模型、命令行、API 中通用。

### 3.6 与 1.2.2 的关系（不做兼容层）

- 2.0 是重写而不是打补丁：旧版控制器/模型基类、`fetch()`、`fetchAll()`、`add()`，以及 1.x 的驼峰函数名，一律不再提供，历史包袱不进新框架。
- 继承下来的只有宗旨与风格：单入口、零依赖、目录即路由、函数式助手、轻量。
- 迁移成本靠「同名同义的新 API」来压低，而不是靠别名：`fetchAll()` → `select()`、`fetch()` → `find()`、`add()` → `insert()`、`tableName` → `$table`，逐个对应，改一遍即可。
- 基础设施照旧提供：`$GLOBALS['sql_log']` 仍是 `[状态, SQL, 毫秒, 错误]`，`templates/trace.php` 无需改；`db::getInstance()`、`desc()`、`beginTransaction()` 仍在。
- `where('a = ?', [1])` 通过 `func_num_args() === 2 && is_array($arg2)` 识别为 raw 模式，这是语法层的自然延伸，不是别名。

### 3.7 关键实现骨架（可直接落地的部分）

```php
// 条件归一化：数组 → 条件树
protected function normalize($field, $op = null, $value = null)
{
    if (is_array($field)) {
        foreach ($field as $k => $v) { $this->push('AND', $k, $v); }
        return $this;
    }
    if (func_num_args() === 2 && is_array($op)) {      // raw 模式：where('id = ?', [1])
        $this->pushRaw('AND', $field, $op);
    } else {
        $this->push('AND', $field, $value, $op);       // where('id', '>', 5)
    }
    return $this;
}

// 单条件编译
protected function compileCond($field, $value, $op = null)
{
    $field = $this->quoteField($field);                // 白名单：/^[A-Za-z_]\w*(\.[A-Za-z_]\w*)?$/
    if ($op === null && is_array($value)) {
        if ($this->isList($value)) return ["{$field} IN (".$this->holders($value).")", $value];
        $k = strtolower(key($value)); $v = current($value);
        switch ($k) {
            case 'null':    return [($v ? "{$field} IS NULL" : "{$field} IS NOT NULL"), []];
            case 'between': return ["{$field} BETWEEN ? AND ?", array_values($v)];
            case 'like':    return ["{$field} LIKE ?", [$v]];
            default:        $op = $k; $value = $v;     // >= / in / <> ...
        }
    }
    if ($op === 'in' || $op === 'not in') {
        return ["{$field} ".strtoupper($op)." (".$this->holders($value).")", array_values($value)];
    }
    if ($value === null) return ["{$field} IS NULL", []];
    return ["{$field} {$this->op($op)} ?", [$value]];
}

// 条件树 → WHERE 片段
protected function compileWhere()
{
    if (!$this->wheres) return ['', []];
    $sql = ''; $bind = []; $first = true;
    foreach ($this->wheres as [$logic, $cond]) {
        if ($cond instanceof \Closure) {
            $sub = new static($this->conn);
            $cond($sub);
            [$w, $b] = $sub->compileWhere();
            if ($w === '') continue;
            $sql .= ($first ? '' : " {$logic} ").'( '.$w.' )';
            $bind = array_merge($bind, $b);
        } elseif (is_string($cond[0])) {               // raw
            $sql .= ($first ? '' : " {$logic} ").'( '.$cond[0].' )';
            $bind = array_merge($bind, $cond[1]);
        } else {
            [$w, $b] = $this->compileCond(...$cond);
            $sql .= ($first ? '' : " {$logic} ").$w;
            $bind = array_merge($bind, $b);
        }
        $first = false;
    }
    return [$sql, $bind];
}
```

---

## 4. 模型层 2.0

| 能力 | 1.x | 2.0 |
|---|---|---|
| 表名 | 属性 `$tableName` | 属性 `$table` + 自动 `snake_case` 推断（兼容旧属性） |
| 主键 | 手动 | `$pk`，插入后自动回填 |
| 时间戳 | 无 | `$timestamps`，自动 `created_at/updated_at`（int 或 datetime 可选） |
| 软删除 | 无 | `$softDelete`，`delete()` 置 `deleted_at`，查询自动过滤，`withTrashed()` 放开 |
| 类型转换 | 无 | `$casts = ['config'=>'json','status'=>'int']` |
| 隐藏字段 | 无 | `$hidden`，`toArray()` 生效（输出密码字段不再是靠人记得删） |
| 事件 | 无 | `beforeSave/afterSave/beforeDelete/afterDelete` |
| 关联 | 无 | 见 3.4 |
| 缓存 | `cache()` | 保留，键算法不变（`cache_name()`） |

模型文件位置改为 `app/models/`，同时**保留** `fastphp/models/` 作为兼容目录（`model()` 先找应用目录，再回落框架目录，并在调试模式下提示"建议迁移"）。

---

## 5. 其它模块补缺

| 模块 | 现状 | 2.0 做法 | 优先级 |
|---|---|---|---|
| 路由 | `/c/m/args` | 增加 `$route` 表支持 `REST` 动词、`:id` 占位、中间件链、控制器命名空间；**旧路由默认全兼容** | P3 |
| 控制器命名 | 禁止下划线 | 放开 `[a-z0-9_]+`，支持 `admin/user` 子目录 | P3 |
| 请求 | `$_POST` 全局 str_replace | `Request::post()/get()/json()/file()`，全局过滤默认关闭（改到输出转义） | P3 |
| 响应 | `exit(json_encode(...))` | `Response::json()` 带 `Content-Type`、`JSON_UNESCAPED_UNICODE` | P3 |
| 视图 | 裸 include | `layout/block/include` 三件套 + `e()` 自动转义函数 | P3 |
| 验证 | 正则硬编码 | 保留 `dataChecker`，增加 `nullable`、`unique`、`confirmed`、自定义消息、错误集合 | P3 |
| 日志 | 无 | `Log::write()`（文件按天切分，级别，可关） | P3 |
| 异常页 | 调试页/白屏 | 生产环境统一 500 页 + 日志落盘；调试环境保留现有 trace | P0 |
| 配置 | `fastphp/config.php` 单文件 | 支持 `config/{app,db,cache}.php` 合并，`.env` 可选 | P3 |
| 缓存 | 三套接口不一致 | 抽 `CacheInterface`，file 改原子写（临时文件 + rename），加锁防击穿 | P3 |
| Session | 先 start 后 write_close | 懒启动，`setSession` 不重复 start，支持 `samesite/strict` | P1 |
| CLI | 无 | `php fastphp` 入口：`migrate`、`seed`、`make:model`、`route:list` | P4 |
| 迁移 | 无 | 轻量迁移：`migrations/` 目录 + 版本表，纯 SQL 或 PHP 闭包 | P4 |
| 测试 | 无 | PHPUnit（dev-only），覆盖 Query 编译、关联回填、分页 count | P4 |
| 文档 | 官网已停更 | 仓库内 `docs/`：快速开始、数据库、模型、关联、升级指南 | P4 |

---

## 6. 兼容与迁移

**红线（不可破）**

1. 所有 `FP_*` 常量名、含义不变。
2. 基类统一为 `Controller` / `Model` / `CacheBase`，类名驼峰首字母大写、不带后缀。
3. `db()` / `model()` / `u()` / `lang()` / `p()` / `sc()` / `c()` 函数签名向后兼容，只做参数可选化。
4. 目录结构（`app/{controllers,views,lang,config.php,router.php}`）不变。
5. 模板文件里的 `$this->pager`、`$data`、`$pager->pager()` 结构不变。

**允许的破坏性变更（写进升级指南）**

- 全局 `$_POST` 过滤默认关闭（安全模型改为输出转义）。可能影响依赖"引号被删"的旧代码 —— 升级指南给出开关 `FP_POST_FILTER = true` 恢复旧行为。
- `model()` 优先查找 `app/models/`，若同名模型同时在框架目录与应用目录，以应用目录为准。
- `count()` 等在无 where 时不再告警（行为无变化，仅消音）。

**迁移路径**

1. 打 tag `v1.2.2-legacy`，建分支 `2.0`。
2. 在分支上先只做 P0（9 处小改），跑通现有三个入口 → 打 tag `v1.2.3`，**这个版本可以先发布出去**。
3. P1 落地时，`db` 类保持旧接口，新 Query 以并行类存在，两者共存一个版本。
4. P2 落地后，将旧接口标记 `@deprecated`，2.1 再移除。

---

## 7. 分阶段路线图

| 阶段 | 工期 | 交付物 | 出口标准（可验收） |
|---|---|---|---|
| **P0 止血** | 2 天 | 9 处缺陷修复、错误页/日志兜底、`v1.2.3` 标签 | 三个入口在 PHP 8.3 下无 Deprecated/告警；`count()`、`update()` 无 where、`page` 后缀三个场景有回归脚本 |
| **P1 数据库层** | 7 天 | `Connection`、`Query`、数组条件 DSL、事务封装、分页重构、迁移映射 | 3.2 节 4 组示例全部通过；同表嵌套查询结果正确；`toSql()` 输出可读；旧 `where('a = ?',[...])` 零改动通过 |
| **P2 模型层** | 7 天 | Model 基类、4 种关联、`with()` 预加载、软删除、时间戳、`toArray` | 20 条文章 + 关联作者/评论，SQL 条数 = 3（主表+2 关联），不是 41；`whereHas` 结果与手写 SQL 一致 |
| **P3 运行时** | 6 天 | Request/Response、路由增强、视图布局与转义、验证器升级、缓存接口统一、Session 修复 | API 返回纯 JSON（无 trace 尾巴）；模板 `e()` 覆盖所有输出点；文件缓存并发 20 写无坏文件 |
| **P4 工程化** | 5 天 | CLI、迁移、PHPUnit、docs/ | `composer test` 全绿；`php fastphp migrate` 可在空库建表；升级指南覆盖全部破坏性变更 |
| **P5 发布** | 2 天 | 2.0.0 版本、示例项目、官网/README 更新 | 用示例项目从零跑通"建表→模型→关联→分页→CRUD"全流程 |

合计 **29 个工作日（约 6 周）**；MVP（P0+P1+P2）**16 天**。

```text
P0 ██
P1   ███████
P2          ███████
P3                 ██████
P4                       █████
P5                            ██
```

---

## 8. 验收标准（整体）

1. **兼容**：现有 `app`/`admin`/`api` 三个入口，**一行业务代码不改**，在 2.0 上功能一致。
2. **性能**：单表 1 万行分页查询，2.0 与 1.2.2 的 SQL 耗时差 ≤ 5%（多一层对象，不允许有量级差）。
3. **关联**：`with()` 预加载的 SQL 条数与主表行数无关（固定 1+N，N = 关联种类数）。
4. **安全**：`getDefaultVal` 的 XSS 用例、`order($_GET['sort'])` 的注入用例，均被拦截。
5. **可维护**：`db.php` 从 401 行拆到单文件 ≤ 200 行，Query 编译逻辑有单元测试覆盖。

---

## 9. 风险与取舍

| 风险 | 影响 | 应对 |
|---|---|---|
| 拆 `db` 类期间新旧两套并存，状态互相污染 | 数据错乱，最难排查 | 新 Query 完全独立，旧 `db` 只做转发，**不共享任何属性** |
| 全局 `$_POST` 过滤关闭，存量项目出现 XSS | 安全倒退 | 默认保留 `FP_POST_FILTER=true` 一个版本，2.1 再切默认值 |
| 关联预加载的内存占用 | 大结果集 OOM | `with()` 支持 `limit` + 建议配合 `chunk()` |
| 模型目录迁移导致 `model('x')` 找不到 | 白屏 | 双目录查找 + 调试模式下明确报"请迁移到 app/models" |
| 29 天估算偏乐观（单人、且要兼容三个入口） | 延期 | 优先保 P0+P1+P2；P3/P4 可按需砍到"只做 Response + 日志 + 测试" |
| 无 PHP CLI 环境，无法本地跑测试 | 质量不可控 | P0 第一步先装 PHP 8.3 + 建最小回归脚本，**再动手改代码** |

---

## 10. 建议的第一步

不要先写 Query。先做这三件事，一天内能完成，且能立刻验证方向对不对：

1. `git init` + 打 `v1.2.2` 标签（现在没有版本控制，改坏了无法回退）。
2. 装 PHP 8.3 CLI，写 `tests/smoke.php`：连库 → `db('persons')->where('id = ?', [5])->find()` → `count()` → 分页，跑通即"环境基线成立"。
3. 按 1.2 节表格改 9 处，跑 smoke 通过，打 `v1.2.3`。

这三步做完，再进入 P1 才有意义 —— 否则数组条件写得再漂亮，底下的 Fatal 还在，等于在漏水的船上刷漆。