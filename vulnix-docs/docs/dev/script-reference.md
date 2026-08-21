# Referência de scripts

## Camada canônica

| Arquivo | Papel |
|---|---|
| `scripts/vulnix-menu.ps1` | menu e roteamento |
| `scripts/lib/Bootstrap-BuildTools.ps1` | runtimes, Laravel e Glow |
| `scripts/lib/Check-BuildPrereqs.ps1` | pré-requisitos |
| `scripts/lib/Desktop-Dev.ps1` | desenvolvimento desktop |
| `scripts/lib/Build-Backend.ps1` | PyInstaller e backend compilado |
| `scripts/lib/vulnix-api.spec` | módulos e recursos runtime do catálogo |
| `scripts/lib/Prepare-NativeBackend.ps1` | staging no frontend |
| `scripts/test-packaged-backend-resources.ps1` | teste funcional do backend onedir |
| `scripts/lib/Package-Portable.ps1` | ZIP completo |
| `scripts/lib/BuildRuntimeBundle.ps1` | bundle de `.build` |
| `scripts/lib/Clean-Cache.ps1` | limpeza controlada |
| `scripts/lib/Export-OfflineTools.ps1` | exportação offline |
| `scripts/lib/Show-Documentation.ps1` | leitura terminal |
| `scripts/check-build-docs.ps1` | validador estrutural |

## Wrappers

Os `.bat` em `scripts/` são pontos de entrada estáveis para Windows. Eles devem apenas normalizar diretório, argumentos e código de saída. `scripts/windows/` continua disponível para compatibilidade e `packaging/windows/` contém rotinas históricas ou específicas do instalador.

Quando um wrapper legado divergir da implementação atual, o caso deve ser classificado como `REQUIRES MIGRATION` ou `UNCERTAIN`; não apagar apenas porque o arquivo parece duplicado.

A comparação detalhada de parâmetros, ambiente, caminhos, erros, efeitos
colaterais e saídas está em [Matriz de migração do legado](./legacy-migration).
