# FastPHP 2.0 文档站

基于 [Docusaurus 3](https://docusaurus.io/) 的文档站点，内容来自 `docs/` 目录下的四份原始 Markdown。

## 目录

```text
docs-site/
├── docs/                    # 站点内容（每篇一个 md）
│   ├── intro.md             # 简介（首页文档）
│   ├── getting-started/     # 开始：是什么、安装、目录结构
│   ├── architecture/        # 架构：路由
│   ├── basics/              # 基础：控制器、请求响应、视图、数据库、模型、关联、验证、缓存、分页
│   ├── advanced/            # 进阶：权限控制、性能
│   ├── security/            # 安全实践
│   ├── deploy/              # 部署上线
│   ├── reference/           # API 参考：查询构造器、模型、验证器
│   └── appendix/            # 附录：助手函数、排错、1.2.2 升级
├── src/
│   ├── css/custom.css       # 主题样式（青绿主色）
│   └── pages/index.js       # 自定义首页
├── static/img/logo.svg
├── docusaurus.config.js
├── sidebars.js
└── package.json
```

## 本地启动

```bash
cd docs-site
npm install
npm start          # http://localhost:3000
```

### 安装注意（两个坑）

```bash
# 1) 用官方源，淘宝镜像缺 @algolia/client-search@5.67.0，会报 ETARGET
npm install --registry=https://registry.npmjs.org
```

2) `package.json` 里的 `overrides.webpack = 5.95.0` 不要删。Docusaurus 3.7 默认带的 webpack 5.113 与 ProgressPlugin 的参数 schema 不兼容，构建会直接崩在
`ProgressPlugin ... unknown property 'name'`；锁到 5.95.0 才正常。

## 构建静态站点

```bash
npm run build      # 输出到 docs-site/build
npm run serve      # 本地预览构建结果
```

`build/` 是纯静态文件，直接扔到 Nginx / Apache / 对象存储的任意目录即可，不需要 PHP。

### Nginx 示例

```nginx
server {
    listen 80;
    server_name docs.yourdomain.com;
    root /www/wwwroot/docs.yourdomain.com;
    index index.html;

    location / {
        try_files $uri $uri/ /404.html;
    }
}
```

## 修改文档

- 改内容：直接编辑 `docs/` 下的 md 文件，Docusaurus 会热更新。
- 改侧边栏：编辑 `sidebars.js`，数组顺序就是左侧目录顺序。
- 改标题与排序：每篇 md 顶部的 frontmatter

```yaml
---
title: 模型 Model
sidebar_position: 23
---
```

- 新增一篇：在 `docs/` 下建文件，然后把它加进 `sidebars.js` 对应分类的 `items`。

## 说明

- 文档正文使用 Standard Markdown，`docusaurus.config.js` 里设了 `markdown.format = 'detect'`，所以 `.md` 不会被当作 MDX 解析，PHP 代码里的 `{}`、`<>` 不会报错。
- 站内链接形如 `/docs/basics/model`，与 `docs/` 下的路径一一对应。