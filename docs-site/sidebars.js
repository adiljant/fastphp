/** @type {import('@docusaurus/plugin-content-docs').SidebarsConfig} */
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
      label: '架构',
      collapsed: false,
      items: ['architecture/router'],
    },
    {
      type: 'category',
      label: '基础',
      collapsed: false,
      items: [
        'basics/controller',
        'basics/request-response',
        'basics/view',
        'basics/database',
        'basics/model',
        'basics/relation',
        'basics/validate',
        'basics/cache',
        'basics/pagination',
      ],
    },
    {
      type: 'category',
      label: '进阶',
      collapsed: false,
      items: ['advanced/access', 'advanced/performance'],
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
        'appendix/troubleshooting',
        'appendix/migrate',
      ],
    },
  ],
};

module.exports = sidebars;