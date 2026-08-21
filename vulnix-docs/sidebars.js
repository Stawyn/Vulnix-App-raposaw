/** @type {import('@docusaurus/plugin-content-docs').SidebarsConfig} */
const sidebars = {
  // Sidebar PÚBLICA — documentação do produto
  usuarioSidebar: [
    {
      type: 'category',
      label: '🚀 Início',
      collapsed: false,
      items: [
        'inicio/o-que-e-vulnix',
        'inicio/como-funciona',
        'inicio/primeiros-passos',
      ],
    },
    {
      type: 'category',
      label: '⚡ Funcionalidades',
      collapsed: false,
      items: [
        'funcionalidades/analise-de-portas',
        'funcionalidades/discovery-de-ativos',
        'funcionalidades/inteligencia-de-ip',
        'funcionalidades/interpretando-resultados',
      ],
    },
    {
      type: 'category',
      label: '📖 Referência',
      items: [
        'referencia/niveis-de-severidade',
        'referencia/perfis-de-scan',
        'referencia/glossario',
      ],
    },
    {
      type: 'category',
      label: '💼 Produto',
      items: [
        'produto/planos',
        'produto/roadmap',
        'produto/faq',
      ],
    },
  ],

  // Sidebar INTERNA — documentação operacional e de desenvolvimento.
  // É exposta separadamente como "Dev interno" no navbar.
  devSidebar: [
    {
      type: 'category',
      label: '🛠️ Dev Interno',
      collapsed: false,
      items: [
        'dev/intro',
        'dev/build-overview',
        'dev/menu',
        'dev/development',
        'dev/tool-bootstrap',
        'dev/native-build',
        'dev/installer',
        'dev/tools',
        'dev/artifacts',
        'dev/script-reference',
        'dev/cache',
        'dev/offline-tools',
        'dev/documentation',
        'dev/auditoria-governanca',
        'dev/auditoria-ui-ux',
        'dev/arquitetura',
        'dev/setup-ambiente',
        'dev/backend-api',
        'dev/frontend-laravel',
        'dev/desktop-nativephp',
        'dev/build-distribuicao',
        'dev/backend-resources',
        'dev/legacy-migration',
        'dev/scripts-internos',
        'dev/sistema-de-logs',
        'dev/changelog',
      ],
    },
  ],
};

export default sidebars;
