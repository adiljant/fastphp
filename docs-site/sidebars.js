/** @type {import('@docusaurus/plugin-content-docs').SidebarsConfig} */
// 章节顺序参照 ThinkPHP 官方文档的组织方式：
// 开始 → 基础（配置 / 路由 / 控制器 / 请求响应 / 数据库 / 模型 / 关联 / 视图 / 验证 / 缓存 / 分页）
//      → 进阶 → 安全与部署 → API 参考 → 附录（含更新日志）
const sidebars = {
  docs: [
    'intro',
    {
      type: 'category',
      label: '开始',
      collapsed: false,
      items: [
        'download',
        'getting-started/what-is',
        'getting-started/install',
        'getting-started/structure',
      ],
    },
    {
      type: 'category',
      label: '基础',
      collapsed: false,
      items: [
        'basics/config',
        'architecture/router',
        'basics/controller',
        'basics/common',
        'basics/request-response',
        'basics/database',
        'basics/model',
        'basics/relation',
        'basics/view',
        'basics/validate',
        'basics/captcha',
        'basics/upload',
        'basics/image',
        'basics/markdown',
        'basics/cache',
        'basics/log',
        'basics/facade',
        'basics/pagination',
      ],
    },
    {
      type: 'category',
      label: '进阶',
      collapsed: false,
      items: ['advanced/access', 'advanced/middleware', 'advanced/performance', 'advanced/cli'],
    },
    {
      type: 'category',
      label: '安全与部署',
      collapsed: false,
      items: ['security/practice', 'deploy/deploy'],
    },
    {
      type: 'category',
      label: 'API 参考',
      collapsed: false,
      items: ['reference/query', 'reference/model', 'reference/validate'],
    },
    {
      type: 'category',
      label: '附录',
      collapsed: true,
      items: [
        'appendix/helpers',
        'appendix/migrations',
        'appendix/troubleshooting',
        'appendix/migrate',
        'changelog',
      ],
    },
  ],
};

module.exports = sidebars;