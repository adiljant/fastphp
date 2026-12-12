---
title: 请求与响应
sidebar_position: 23
---

## Request



```php
$request = request();      // 单例
// 判断
$request->method();        // GET / POST / PUT ...
$request->isGet(); $request->isPost(); $request->isAjax(); $request->isJson();
$request->isMobile();
// 取值（param 的优先级：路由 > JSON > POST > GET）
$request->param('id', 0);
$request->get('page', 1);
$request->post('title');
$request->json('data.items.0.id');   // 支持点语法
$request->cookie('token');
$request->server('HTTP_HOST');
$request->header('X-Token');
$request->file('avatar');
// 过滤
$data = $request->only(array('title', 'content'));   // 只要这几个
$data = $request->except(array('csrf_token'));       // 排除这几个
$request->has('id');
// 环境
$request->ip();
$request->url();
$request->pathinfo();
```

统一过滤器（去掉所有首尾空格）：



```php
$request->setFilter(function($value){
	return is_string($value) ? trim($value) : $value;
});
```

## Response



```php
Response::json(array('code' => 0, 'data' => $list));   // 中文不转义
Response::html('<h1>hi</h1>');
Response::text('plain');
Response::redirect('/login', 302);
Response::download('/path/file.zip', '导出.zip');
// 链式
$r = Response::make('x', 201, array('X-Trace' => 'abc'))->header('X-Foo', 'bar');
$r->getCode(); $r->getHeaders(); $r->getContent();
$r->send();        // 输出并 exit
$r->send(false);   // 输出但不 exit
```

## 接口返回的统一格式

建议全站统一成：



```json
{"code":0,"msg":"ok","data":{...}}
```



```php
$this->success('ok', $data);          // {"code":0,"msg":"ok","data":...}
$this->error('参数错误');              // {"code":1,"msg":"参数错误","data":null}
```

前端只需要判断 `code === 0`，不用关心 HTTP 200 还是 500 混用。



***
