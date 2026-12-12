---
title: 从 1.2.2 升级
sidebar_position: 72
---

## 迁移步骤



1. **备份**整个站点，尤其是 `app/`

2. 用 2.0 的 `fastphp/` 整体替换旧的 `fastphp/`

3. 把旧的 `app/config.php` 拆进 `app/config/*.php`（框架也兼容单文件，不拆也能跑），并补上新增的 `routeFallback`、`allowCacheType`

4. 访问首页，看有没有报错

5. 逐个功能点回归：列表、详情、表单提交、上传、分页、后台登录

6. 把基类统一为 `extends Controller` / `extends Model`，类名去掉 `Controller`、`Model` 后缀

7. 把 `$_GET` / `$_POST` 逐步换成 `request()->param()`（可选）

## 必须知道的破坏性变更



| 变更                             | 影响                                                | 处理                                           |
| ------------------------------ | ------------------------------------------------- | -------------------------------------------- |
| `FP_POST_FILTER` 默认 `false`    | 提交数据里的引号不再被删                                      | 依赖旧行为的项目在入口 `define('FP_POST_FILTER', true)` |
| `limit($length, $offset)` 长度在前 | 1.x 是 `limit($offset, $length)`                   | 全项目搜 `limit(`，改参数顺序                          |
| `model()` 优先找 `app/models`     | 如果你在 `fastphp/models` 和 `app/models` 都有同名模型，行为会变 | 删掉重复的那个                                      |
| `page(2, 15)` 返回行数组            | 双参形态不再返回 `array(数据, 分页)`                          | 按新语义取值（返回行数组）         |
| 分组 `count()` 结果变准              | 原来算错的数字会变                                         | 如果代码依赖错误值做判断，需要复核                            |
| 找不到控制器返回 404（需手动开）             | 默认仍是回落首页                                          | 想开就设 `routeFallback = false`                 |

## 逐条替换对照



```php
class Index extends Controller {}
class Article extends Model {}
```



```php
// 1.x 直接读超全局
$id = $_GET['id'];
// 2.0
$id = request()->param('id');
```



```php
// 1.x 手写输出
header('Content-Type: application/json; charset=utf-8');
echo json_encode($data);
exit;
// 2.0
$this->json($data);
```



```php
// 1.x 六参 join 字符串
db('article')->where('a.id = 1')->join('left join fp_user u on u.id = a.user_id')->select();
// 2.0
db('article')->alias('a')->leftJoin('user u', 'a.user_id = u.id')->where('a.id', 1)->select();
```

## 迁移后建议做的三件事



1. 把查数据的代码从「字符串拼 SQL」改成「数组条件 + 绑定值」

2. 把重复的筛选逻辑收进模型的搜索器

3. 把列表页的 N+1 改成 `with()` 预载



***
