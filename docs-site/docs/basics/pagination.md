---
title: 分页
sidebar_position: 30
---

分页由三块组成：**取数**（`paginate()` 或 `page()->select()`）、**分页对象**（`\fast\tools\Page`）、**模板拼 HTML**。取数和算页码框架都做完了，模板只需要把 URL 拿出来渲染，不用自己算偏移量。

## 1. 取数

### 1.1 `paginate()` —— 推荐

```php
<?php
$r = db('article')->where('status', 1)->order('id', 'desc')->paginate(12);

$r['data'];    // 当前页数据
$r['total'];   // 总条数
$r['page'];    // 当前页（已做过边界修正，最小 1）
$r['size'];    // 每页条数
$r['pages'];   // 总页数（数据为空时是 0）
$r['pager'];   // 分页对象，模板里用的是它
```

模型场景写法一样，`data` 是 `Collection`（元素是模型对象）；纯 `db()` 场景是二维数组：

```php
<?php
$r = Article::where('status', 1)->order('id', 'desc')->paginate(12);
```

页码默认取 URL 里的 `page_N`（路由阶段解析成常量 `FP_PAGE`），也可以显式指定：

```php
<?php
$q = db('article')->where('status', 1);

$q->paginate(12, 3);                            // 强制第 3 页
$q->paginate(12, (int)request()->get('p', 1));  // 用 ?p=3 这种自定义参数
```

### 1.2 `page()->select()`

```php
<?php
list($data, $pager) = db('article')->where('status', 1)->page(12)->select();
```

单参 `page(12)` 表示「每页 12 条」，`select()` 返回 `array(数据, 分页对象)`。

### 1.3 `dataList()` —— 老项目写法

控制器里 `$this->db` 已经指向某张表时：

```php
<?php
$this->db = db('article');
$list = $this->dataList(12);   // 返回当前页数据，分页对象自动放在 $this->pager
```

`dataList()` 默认按主键倒序，排序可用 `$this->order` 改。

## 2. 分页对象 `Page` 的属性

`$pager` 是 `\fast\tools\Page` 实例（别名 `page`），全部是 public 属性，模板里直接读：

| 属性 | 类型 | 含义 | 边界情况 |
| --- | --- | --- | --- |
| `totalRows` | int | 总记录数 | 空表为 `0` |
| `eachPage` | int | 每页条数 | 由 `paginate()` / `page()` 传入 |
| `maxPage` | int | 总页数 | 空表为 `0` |
| `currentPage` | int | 当前页 | 从 1 开始，超出范围会被修正 |
| `firstPage` | string | 第 1 页 URL | 始终有效 |
| `prePage` | string | 上一页 URL | **第 1 页时仍指向 `page_1`**，要自己判断禁用 |
| `nextPage` | string | 下一页 URL | **最后一页时仍指向末页**，要自己判断禁用 |
| `lastPage` | string | 最后一页 URL | 始终有效 |
| `listPage` | array | 页码窗口，`页码 => URL`，键是整数 | 最多 6 项：当前页 ≤3 时是 1–6，否则是 `当前-2` 到 `当前+3` |
| `skipPage` | string | 跳转下拉框 HTML | 用 `skipPager()` 取 |
| `currentUrl` | string | 分页基地址，如 `/article/list` | 由 `FP_SROOT` + 控制器/方法 + 额外路径段拼成 |

两个方法：

| 方法 | 返回 | 说明 |
| --- | --- | --- |
| `pager()` | array | `array(firstPage, prePage, listPage, nextPage, lastPage)`，**是数组不是 HTML** |
| `skipPager()` | string | `<select onchange="location.href=…">` 的 HTML 片段 |

## 3. 模板实例

下面例子都在视图文件里，`$pager` 来自控制器 `assign('pager', $r['pager'])`；用 `$this->pager` 也一样。

### 3.1 只要「上一页 / 下一页」

```php
<?php if($pager->maxPage > 1): ?>
<nav class="tc-pager" aria-label="分页">
  <?php if($pager->currentPage > 1): ?>
    <a class="tc-page-prev" href="<?= e($pager->prePage) ?>" rel="prev">‹ 上一页</a>
  <?php else: ?>
    <span class="tc-page-prev is-disabled">‹ 上一页</span>
  <?php endif; ?>

  <span class="tc-page-info"><?= $pager->currentPage ?> / <?= $pager->maxPage ?></span>

  <?php if($pager->currentPage < $pager->maxPage): ?>
    <a class="tc-page-next" href="<?= e($pager->nextPage) ?>" rel="next">下一页 ›</a>
  <?php else: ?>
    <span class="tc-page-next is-disabled">下一页 ›</span>
  <?php endif; ?>
</nav>
<?php endif; ?>
```

### 3.2 数字页码 + 边界禁用

```php
<?php if($pager->maxPage > 1): ?>
<nav class="tc-pager" aria-label="分页">
  <?php $hasPrev = $pager->currentPage > 1; ?>
  <?php $hasNext = $pager->currentPage < $pager->maxPage; ?>

  <a class="tc-page-prev<?= $hasPrev ? '' : ' is-disabled' ?>" rel="prev"
     href="<?= $hasPrev ? e($pager->prePage) : 'javascript:;' ?>">‹ 上一页</a>

  <?php foreach($pager->listPage as $page => $url): ?>
    <a class="tc-page-num<?= $page === $pager->currentPage ? ' is-active' : '' ?>"
       href="<?= e($url) ?>"><?= $page ?></a>
  <?php endforeach; ?>

  <a class="tc-page-next<?= $hasNext ? '' : ' is-disabled' ?>" rel="next"
     href="<?= $hasNext ? e($pager->nextPage) : 'javascript:;' ?>">下一页 ›</a>

  <span class="tc-page-info">共 <?= $pager->totalRows ?> 条 / <?= $pager->maxPage ?> 页</span>
</nav>
<?php endif; ?>
```

`$page === $pager->currentPage` 用严格比较：`listPage` 的键是整数，`currentPage` 也是整数。

### 3.3 首尾页 + 省略号

`listPage` 只是当前页附近的一个窗口，首尾要自己补：

```php
<?php if($pager->maxPage > 1): ?>
<nav class="tc-pager" aria-label="分页">
  <?php if($pager->currentPage > 3): ?>
    <a href="<?= e($pager->firstPage) ?>">1</a>
    <span class="tc-page-gap">…</span>
  <?php endif; ?>

  <?php foreach($pager->listPage as $page => $url): ?>
    <a href="<?= e($url) ?>" class="<?= $page === $pager->currentPage ? 'is-active' : '' ?>"><?= $page ?></a>
  <?php endforeach; ?>

  <?php if($pager->currentPage < $pager->maxPage - 2): ?>
    <span class="tc-page-gap">…</span>
    <a href="<?= e($pager->lastPage) ?>"><?= $pager->maxPage ?></a>
  <?php endif; ?>
</nav>
<?php endif; ?>
```

窗口从第 4 页起才需要补「1 …」，末页同理，所以判断条件是 `> 3` 和 `< maxPage - 2`。

### 3.4 Bootstrap 5 / RTL 整块

后台用 Bootstrap、页面是 RTL（维吾尔语、阿拉伯语、波斯语）时可直接用。箭头按 RTL 习惯给：上一页在右侧用 `›`，下一页在左侧用 `‹`。

```php
<?php if($pager->maxPage > 1): ?>
<nav aria-label="分页">
  <ul class="pagination pagination-sm justify-content-center mb-0">
    <?php $hasPrev = $pager->currentPage > 1; ?>
    <?php $hasNext = $pager->currentPage < $pager->maxPage; ?>

    <li class="page-item <?= $hasPrev ? '' : 'disabled' ?>">
      <a class="page-link" href="<?= $hasPrev ? e($pager->prePage) : '#' ?>" rel="prev" aria-label="上一页">›</a>
    </li>

    <?php foreach($pager->listPage as $page => $url): ?>
      <li class="page-item <?= $page === $pager->currentPage ? 'active' : '' ?>">
        <a class="page-link" href="<?= e($url) ?>"><?= $page ?></a>
      </li>
    <?php endforeach; ?>

    <li class="page-item <?= $hasNext ? '' : 'disabled' ?>">
      <a class="page-link" href="<?= $hasNext ? e($pager->nextPage) : '#' ?>" rel="next" aria-label="下一页">‹</a>
    </li>
  </ul>
</nav>
<?php endif; ?>
```

配合 `<html dir="rtl">`，Bootstrap 的 `.pagination` 会自动从右往左排列，不需要额外写 `flex-direction`。

### 3.5 跳转下拉框

```php
<?php if($pager->maxPage > 1): ?>
  <?= $pager->skipPager(); ?>
<?php endif; ?>
```

输出的是 `<select onchange="location.href=…">`，选项从 1 到总页数，当前页带 `selected`。想完全自己控制样式，就读 `$pager->listPage` 自己拼：

```php
<select onchange="if(this.value)location.href=this.value">
  <?php foreach($pager->listPage as $page => $url): ?>
    <option value="<?= e($url) ?>" <?= $page === $pager->currentPage ? 'selected' : '' ?>><?= $page ?></option>
  <?php endforeach; ?>
</select>
```

## 4. 分页链接长什么样

分页链接由 `currentUrl` + `page_N` + 后缀 + 查询串拼成：

```text
/article/list/page_3              # 默认（FP_SUFFIX 未设置）
/article/list/page_3.html         # 入口 define('FP_SUFFIX', '.html')
/article/list/page_3?cate=2       # 当前 GET 参数自动保留
```

- `currentUrl` 取 `FP_SROOT . FP_C . '/' . FP_M`，再拼上 `FP_URL` 的额外路径段，所以子目录部署、后台 `/admin/` 入口都不用改代码。
- `page_N` 由路由识别成 `FP_PAGE` 常量，不会进 `$this->gets`，方法里拿参数不会多出一段。
- 所有非数组形式的 GET 参数都会带进分页链接（`cate`、`kw` 这些筛选条件不会丢），`pathInfo` 在路由阶段已移除，不会污染 URL。
- 想手写某页链接，用 `u('article', 'list', '', 3)`，它同样会带上后缀。

需要给搜索引擎上一页/下一页信号，可以在 `<head>` 里加：

```php
<?php if($pager->currentPage > 1): ?>
  <link rel="prev" href="<?= e($pager->prePage) ?>">
<?php endif; ?>
<?php if($pager->currentPage < $pager->maxPage): ?>
  <link rel="next" href="<?= e($pager->nextPage) ?>">
<?php endif; ?>
```

## 5. GROUP BY 的总数

1.x 在 `group by` 时 `count()` 会算错行数。2.0 改成「包一层子查询再 count」，所以按分类分页能拿到正确的分类数：

```php
<?php
$r = db('article')->field('cate_id, count(*) as c')->group('cate_id')->paginate(10);
$r['total'];   // 分类数，正确
```

## 6. 常见坑

**`echo $pager->pager()` 是错的**：`pager()` 返回 `array(first, prev, listPage, next, last)`，直接 `echo` 只会输出 `Array` 并抛「Array to string conversion」。要取属性，或者 `list()` 拆：

```php
<?php
list($first, $prev, $listPage, $next, $last) = $pager->pager();
```

**第 1 页的 `prePage` 不会自动变空**：源码里是 `'page_'.max(1, $currentPage - 1)`，所以第 1 页仍指向 `page_1`；`nextPage` 在末页同理。禁用态必须按 `currentPage` 判断，不能只看 `prePage` 有没有值。

**空列表没有分页**：总数为 0 时 `maxPage` 是 `0`，模板先 `if($pager->maxPage > 1)` 再输出，否则会出现「0 / 0」或者把第 0 页渲染出来。

**`page(2, 15)` 不返回分页对象**：双参形态页码是你指定的，`select()` 直接返回行数组；要分页对象用单参 `page(15)` 或 `paginate()`。

**页大小别写死在两处**：控制器用 `paginate(12)`，模板里显示「每页 12 条」时用 `$pager->eachPage`，改一处就够。

**筛选条件用 GET 提交**：分页链接只带 GET 参数，POST 筛选的表单提交后，翻页会丢条件。筛选表单用 `method="get"`，或者把条件转成 GET 再跳转。

## 7. 完整可复制示例

控制器：

```php
<?php
namespace app\controller;

use fast\Controller;

class Article extends Controller {

    public function list(){
        $size = (int)config('site.perPage') ?: 12;
        $r = db('article')
            ->where('status', 1)
            ->order('id', 'desc')
            ->paginate($size);

        $this->assign('list',  $r['data']);
        $this->assign('pager', $r['pager']);
        $this->assign('total', $r['total']);
        // FP_AUTO_DISPLAY 打开时，方法结束会自动渲染 views/article/list.php
    }
}
```

视图 `app/views/article/list.php`：

```php
<ul class="tc-list">
  <?php foreach($list as $row): ?>
    <li>
      <a href="<?= u('article', 'show', $row['id']) ?>"><?= e($row['title']) ?></a>
    </li>
  <?php endforeach; ?>
  <?php if(empty($list)): ?>
    <li class="tc-empty">暂无内容</li>
  <?php endif; ?>
</ul>

<?php if($pager->maxPage > 1): ?>
<nav class="tc-pager" aria-label="分页">
  <?php $hasPrev = $pager->currentPage > 1; ?>
  <?php $hasNext = $pager->currentPage < $pager->maxPage; ?>

  <a class="tc-page-prev<?= $hasPrev ? '' : ' is-disabled' ?>" rel="prev"
     href="<?= $hasPrev ? e($pager->prePage) : 'javascript:;' ?>">‹ 上一页</a>

  <?php foreach($pager->listPage as $page => $url): ?>
    <a class="tc-page-num<?= $page === $pager->currentPage ? ' is-active' : '' ?>"
       href="<?= e($url) ?>"><?= $page ?></a>
  <?php endforeach; ?>

  <a class="tc-page-next<?= $hasNext ? '' : ' is-disabled' ?>" rel="next"
     href="<?= $hasNext ? e($pager->nextPage) : 'javascript:;' ?>">下一页 ›</a>

  <span class="tc-page-info">共 <?= $pager->totalRows ?> 条</span>
</nav>
<?php endif; ?>
```
