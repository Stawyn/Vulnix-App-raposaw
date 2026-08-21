// @ts-check
import { themes as prismThemes } from 'prism-react-renderer';

/** @type {import('@docusaurus/types').Config} */
const config = {
  title: 'Vulnix',
  tagline: 'Descubra as brechas antes que os invasores.',
  favicon: 'img/favicon.ico',

  url: 'https://docs.vulnix.com.br',
  baseUrl: '/',

  organizationName: 'vulnix',
  projectName: 'vulnix-docs',

  onBrokenLinks: 'warn',

  markdown: {
    hooks: {
      onBrokenMarkdownLinks: 'ignore',
    },
  },

  i18n: {
    defaultLocale: 'pt-BR',
    locales: ['pt-BR'],
  },

  presets: [
    [
      'classic',
      /** @type {import('@docusaurus/preset-classic').Options} */
      ({
        docs: {
          sidebarPath: './sidebars.js',
          routeBasePath: '/',
          showLastUpdateTime: false,
        },
        blog: {
          showReadingTime: true,
          blogTitle: 'Novidades',
          blogDescription: 'Atualizações e novos recursos do Vulnix',
          postsPerPage: 5,
          onInlineAuthors: 'ignore',
          onUntruncatedBlogPosts: 'ignore',
        },
        theme: {
          customCss: './src/css/custom.css',
        },
      }),
    ],
  ],

  themeConfig:
    /** @type {import('@docusaurus/preset-classic').ThemeConfig} */
    ({
      colorMode: {
        defaultMode: 'dark',
        disableSwitch: false,
        respectPrefersColorScheme: false,
      },
      image: 'img/vulnix-social.png',
      navbar: {
        title: 'Vulnix',
        logo: {
          alt: 'Vulnix',
          src: 'img/vulnix-logo.png',
          srcDark: 'img/vulnix-logo.png',
          style: { height: '28px', width: 'auto' },
        },
        style: 'dark',
        items: [
          {
            type: 'docSidebar',
            sidebarId: 'usuarioSidebar',
            position: 'left',
            label: 'Documentação',
          },
          {
            type: 'docSidebar',
            sidebarId: 'devSidebar',
            position: 'left',
            label: 'Dev interno',
          },
          { to: '/blog', label: 'Novidades', position: 'left' },
          {
            to: '/produto/planos',
            label: 'Planos',
            position: 'right',
          },
        ],
      },
      footer: {
        style: 'dark',
        links: [
          {
            title: 'Documentação',
            items: [
              { label: 'Como Funciona', to: '/inicio/como-funciona' },
              { label: 'Primeiros Passos', to: '/inicio/primeiros-passos' },
              { label: 'Análise de Portas', to: '/funcionalidades/analise-de-portas' },
            ],
          },
          {
            title: 'Produto',
            items: [
              { label: 'Planos e Preços', to: '/produto/planos' },
              { label: 'Roadmap', to: '/produto/roadmap' },
              { label: 'Novidades', to: '/blog' },
            ],
          },
          {
            title: 'Suporte',
            items: [
              { label: 'FAQ', to: '/produto/faq' },
              { label: 'Glossário', to: '/referencia/glossario' },
            ],
          },
        ],
        copyright: `© ${new Date().getFullYear()} Vulnix · Advanced Security Scanner`,
      },
      prism: {
        theme: prismThemes.oneDark,
        darkTheme: prismThemes.oneDark,
        additionalLanguages: ['powershell', 'json', 'bash'],
      },
    }),
};

export default config;
