---
id: legacy-migration
title: Matriz de migração do legado
sidebar_label: "🧭 Migração do legado"
sidebar_position: 10
slug: /dev/legacy-migration
---

# Matriz de migração do legado

<span class="badge-dev">Para Desenvolvedores</span>

O projeto tem uma entrada canônica (`vulnix.bat` → `scripts/`) e duas camadas
históricas: `scripts/windows/` e `packaging/windows/`. A aparência de
duplicação não é prova de que um arquivo pode ser apagado. Esta matriz compara
parâmetros, ambiente, caminhos, erros, efeitos colaterais e saídas antes de
qualquer migração.

## Legenda de decisão

| Status | Significado |
|---|---|
| `CAN_MIGRATE_NOW` | comportamento comprovadamente equivalente; migrar o consumidor é seguro após uma validação curta |
| `KEEP_COMPAT` | wrapper ou entrypoint que ainda pode ser usado externamente; manter sem adicionar lógica |
| `REQUIRES_BEHAVIOR_ALIGNMENT` | há divergência de caminho, ambiente ou efeito colateral; não substituir por aparência |
| `UNCERTAIN_KEEP` | não há prova suficiente de abandono; preservar |

## `scripts/windows/`

| Arquivo/caminho | Parâmetros | Env/caminhos | Erros | Efeitos e saída | Decisão |
|---|---|---|---|---|---|
| `vulnix-menu.bat` + `vulnix-menu.ps1` | `-Opcao` encaminhada | resolve `scripts/vulnix-menu.ps1` | devolve `$LASTEXITCODE` | nenhum efeito próprio; mesma tela do menu | `KEEP_COMPAT` |
| `bootstrap-build.bat`, `check-build.bat`, `ensure-laravel-env.bat`, `export-offline-tools.bat`, `nativephp-prepare.bat` | `%*` | apontam para `packaging/windows/*.ps1` | pass-through do PowerShell | reproduzem os efeitos dos scripts legados | `KEEP_COMPAT` |
| `desktop-dev.bat` | `-ProjectRoot` | prepara `packaging/windows/Desktop-Dev.ps1` | código do PowerShell | pode iniciar backend/Vite/Electron | `REQUIRES_BEHAVIOR_ALIGNMENT` |
| `clean-cache.bat` | `--deep`, `--dry-run` e aliases | traduz para `-Deep`/`-DryRun` no script legado | uso inválido retorna `1` antes de executar | pode apagar áreas regeneráveis; saída de limpeza | `REQUIRES_BEHAVIOR_ALIGNMENT` |
| `docs-dev.bat` | nenhum | `.build/tools/node`, `vulnix-docs`, cache npm | falha explícita se Node/npm/Docusaurus faltar | instala dependências e inicia servidor local | `KEEP_COMPAT` |
| `backend-dev.bat` | nenhum | `.build/tools/python`, `Backend/` | falha pip/uvicorn propaga | instala requirements quando necessário e inicia API dev | `KEEP_COMPAT` |
| `native-build.bat` | nenhum | usa wrappers e PowerShell de `packaging/windows/` | checa cada etapa e encerra com código | recompila assets, backend, NativePHP e ZIP | `REQUIRES_BEHAVIOR_ALIGNMENT` |
| `installer-build.bat` | nenhum | `packaging/windows/Build-NsisInstaller.ps1` | valida script e build NSIS | pode criar instalador e abrir Explorer | `KEEP_COMPAT` |

Esses arquivos são consumidores internos conhecidos ou pontos de entrada que
podem ter consumidores externos. A migração segura é apontar um consumidor de
cada vez para `scripts/`, executar o fluxo correspondente e manter o wrapper
antigo durante uma janela de compatibilidade.

## `packaging/windows/` versus `scripts/lib/`

| Área | Diferença comprovada | Parâmetros/env/caminhos relevantes | Efeito/saída | Decisão |
|---|---|---|---|---|
| `Build-Backend.ps1` | spec e cópia de motores historicamente divergiam; o spec agora declara os três recursos de catálogo, mas a lógica de ferramentas/offline ainda difere | ambos aceitam `-Python` e `-OutputDir`; caminhos de VC++ offline e motores não são idênticos | pip, PyInstaller e cópia de `Tools_bin` podem produzir pacotes diferentes | `REQUIRES_BEHAVIOR_ALIGNMENT` |
| `vulnix-api.spec` | o legado tinha `datas=[]`; agora está alinhado ao spec canônico | ambos usam `Backend/`, calculam raiz pelo spec e empacotam os três JSON/mapas | mesmo backend onedir, sujeito ao caller | `CAN_MIGRATE_NOW` para o contrato de recursos; manter arquivo por compatibilidade |
| `Prepare-NativeBackend.ps1` | comportamento textual agora alinhado e ambos executam o teste do backend empacotado | `-ProjectRoot`; `dist/backend/vulnix-api` → `frontend/extras/backend` | remove staging anterior e copia o onedir validado | `CAN_MIGRATE_NOW` após validar o caller |
| `Bootstrap-BuildTools.ps1` | offline legado usa `tools/offline`; canônico usa `scripts/offline`, além de diferenças de limpeza e `.env` | modifica `.build/tools`, PATH e runtimes portáteis | pode baixar, extrair e instalar dependências | `REQUIRES_BEHAVIOR_ALIGNMENT` |
| `Check-BuildPrereqs.ps1` | configuração do `php.ini` e tratamento de erro diferem | extensão PHP relativa versus caminho absoluto | pode alterar `php.ini` e o diagnóstico | `REQUIRES_BEHAVIOR_ALIGNMENT` |
| `Clean-Cache.ps1` | mensagens e conjunto de áreas removidas diferem | `-Deep`, `-DryRun`; escopo inclui `dist`, staging e workdirs | ação destrutiva, embora regenerável | `REQUIRES_BEHAVIOR_ALIGNMENT` |
| `Desktop-Dev.ps1` | legado aponta para wrappers antigos e mantém logs/assistente próprios | `-ProjectRoot`, processos e PATH local | inicia vários processos de desenvolvimento | `REQUIRES_BEHAVIOR_ALIGNMENT` |
| `Ensure-LaravelEnv.ps1` | drivers de sessão/fila/cache diferem (`database` versus `file/sync`) | altera `frontend/.env` | muda persistência do ambiente local | `REQUIRES_BEHAVIOR_ALIGNMENT` |
| `Export-OfflineTools.ps1` | destino legado `tools/offline`; canônico `scripts/offline` | copia downloads, wheels e runtimes | cria cache offline potencialmente grande | `REQUIRES_BEHAVIOR_ALIGNMENT` |
| `NativePHP-Prepare.ps1` | legado chama wrappers em `scripts/windows`; canônico chama `scripts/` | Composer/npm/NativePHP e caches `.build` | instala vendor/Electron e dependências | `REQUIRES_BEHAVIOR_ALIGNMENT` |
| `New-ZipArchive.ps1`, `Patch-NativeElectronBuilder.ps1`, `VulnixConsole.ps1` | hashes e conteúdo equivalentes nesta fotografia | mesmos parâmetros observados | mesma compactação, patch ou saída de console | `CAN_MIGRATE_NOW` após validação de consumidores |
| `Publish-Dist.ps1` | conteúdo textual equivalente; o hash diverge apenas porque `scripts/lib` tem BOM UTF-8; descrição cita `Nv/dist` embora o código use `dist/windows` | `-SkipBuild`, `-Version`; usa `.build/tools/php`, `frontend/nativephp/electron/dist` | roda NativePHP ou copia artefatos para versão/latest | `UNCERTAIN_KEEP` |
| `Build-NsisInstaller.ps1` e `installer.nsh` | não há implementação canônica em `scripts/lib` | dependem de `win-unpacked`, ícones e NSIS | geram o instalador Windows | `KEEP_COMPAT` |

## Outros itens auditados

| Item | Evidência | Decisão |
|---|---|---|
| `Vulnix/` | cópia histórica completa, sem `.git` próprio e sem referência ativa externa encontrada; ainda não há prova de que o usuário nunca a abra manualmente | `UNCERTAIN_KEEP` |
| `.tmp_nmap_catalog_test/` | contém somente `nmap_catalog_test.db` (~16,5 MB), com tabelas de teste; nenhum código fonte o consome | candidato a limpeza, mas remoção não executada nesta rodada |
| `scripts/lib/Publish-Dist.ps1` | auxiliar manual sem chamada interna encontrada; funcionalmente copia artefatos NativePHP | `UNCERTAIN_KEEP` |

## Migrações executadas nesta rodada

- Alinhado o contrato de recursos dos dois specs, sem apagar a camada legada.
- Alinhado o caminho canônico para `Backend/` em `Build-Backend.ps1` e
  `Prepare-NativeBackend.ps1`.
- Adicionado teste funcional ao preparo NativePHP.
- Nenhum wrapper, `Vulnix/`, `Publish-Dist.ps1` ou banco temporário foi apagado.

## Gate para uma remoção futura

1. confirmar os consumidores internos e externos do caminho antigo;
2. comparar os seis campos da matriz acima para o caso específico;
3. executar o teste do fluxo e conferir o artefato de saída;
4. em checkout sem Git, fazer backup somente dos arquivos da migração;
5. remover apenas depois de autorização explícita e registrar a decisão no
   manifesto/documentação.
