// @ts-check
const { themes } = require('prism-react-renderer');

/** @type {import('@docusaurus/types').Config} */
const config = {
  title: 'FastPHP',
  tagline: '轻快的实力派 · 零依赖 PHP MVC 框架',
  favicon: 'img/logo.svg',

  url: 'https://fastphp.hawaskar.com',
  baseUrl: '/',
  organizationName: 'adiljan',
  projectName: 'fastphp',
  trailingSlash: false,

  onBrokenLinks: 'warn',
  onBrokenMarkdownLinks: 'warn',

  i18n: {
    defaultLocale: 'zh-Hans',
    locales: ['zh-Hans'],
  },

  markdown: {
    format: 'detect',
  },

  presets: [
    [
      'classic',
      /** @type {import('@docusaurus/preset-classic').Options} */
      ({
        docs: {
          sidebarPath: require.resolve('./sidebars.js'),
          routeBasePath: 'docs',
          showLastUpdateTime: false,
        },
        blog: false,
        theme: {
          customCss: require.resolve('./src/css/custom.css'),
        },
      }),
    ],
  ],

  themeConfig:
    /** @type {import('@docusaurus/preset-classic').ThemeConfig} */
    ({
      image: 'img/logo.svg',
      colorMode: {
        defaultMode: 'light',
        respectPrefersColorScheme: true,
      },
      navbar: {
        title: 'FastPHP',
        logo: {
          alt: 'FastPHP',
          src: 'img/logo.svg',
        },
        items: [
          {
            to: '/docs/download',
            position: 'left',
            label: '下载',
          },
          {
            type: 'docSidebar',
            sidebarId: 'docs',
            position: 'left',
            label: '文档',
          },
          {
            to: '/docs/reference/query',
            position: 'left',
            label: 'API',
          },
          {
            to: '/docs/appendix/helpers',
            position: 'left',
            label: '助手函数',
          },
          {
            href: 'https://github.com/adiljant/fastphp',
            label: 'GitHub',
            position: 'right',
          },
          {
            href: 'https://gitee.com/adiljant/fastphp',
            label: 'Gitee',
            position: 'right',
          },
        ],
      },
      footer: {
        style: 'dark',
        links: [
          {
            title: '文档',
            items: [
              { label: '下载 FastPHP', to: '/docs/download' },
              { label: '快速开始', to: '/docs/getting-started/install' },
              { label: '模型', to: '/docs/basics/model' },
              { label: '查询构造器 API', to: '/docs/reference/query' },
            ],
          },
          {
            title: '进阶',
            items: [
              { label: '关联查询', to: '/docs/basics/relation' },
              { label: '权限控制', to: '/docs/advanced/access' },
              { label: '部署上线', to: '/docs/deploy' },
            ],
          },
          {
            title: '更多',
            items: [
              { label: '排错手册', to: '/docs/appendix/troubleshooting' },
              { label: '助手函数', to: '/docs/appendix/helpers' },
              { label: 'GitHub', href: 'https://github.com/adiljant/fastphp' },
              { label: 'Gitee', href: 'https://gitee.com/adiljant/fastphp' },
            ],
          },
        ],
        copyright: `Copyright © ${new Date().getFullYear()} adiljan · FastPHP 2.0 · Apache-2.0`,
      },
      prism: {
        theme: themes.github,
        darkTheme: themes.dracula,
        additionalLanguages: ['php', 'bash', 'json', 'sql', 'nginx', 'apacheconf'],
      },
      tableOfContents: {
        minHeadingLevel: 2,
        maxHeadingLevel: 3,
      },
      docs: {
        sidebar: {
          hideable: true,
          autoCollapseCategories: false,
        },
      },
    }),
};

module.exports = config;