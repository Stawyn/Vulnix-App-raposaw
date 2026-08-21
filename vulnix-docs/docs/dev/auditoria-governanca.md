# Auditoria, ghosting e governança

## Resultado resumido

A auditoria identificou `vulnix.bat` → `scripts/vulnix-menu.ps1` como cadeia canônica. As implementações atuais estão em `scripts/lib/`. `scripts/windows/` e `packaging/windows/` possuem caminhos antigos e divergências reais; por isso foram preservados como compatibilidade/legado, em vez de removidos por aparência de duplicação.

O duplicado `vulnix (1).bat` não tinha chamadas ativas nem papel diferente do entrypoint raiz. Ele foi removido com backup preservado em `backups/20260821-020621-auditoria-governanca/`.

## Fotografia do workspace

Os tamanhos abaixo são uma fotografia local da auditoria, não uma regra para apagar automaticamente:

| Área | Observação |
|---|---|
| `.build/` | aproximadamente 1,392 GB; runtime/cache regenerável |
| `.build-runtime.zip` | perfil `core`, aproximadamente 190 MB e 13.799 entradas |
| `.build-before-rebuild-20260821-001623/` | snapshot preservado, aproximadamente 1,373 GB |
| `.tmp_nmap_catalog_test/` | aproximadamente 17,3 MB; SQLite de teste, candidato a limpeza, preservado nesta rodada |
| `Backend/` | aproximadamente 2,070 GB, incluindo dados/motores locais |
| `dist/` | aproximadamente 5,203 GB de artefatos gerados |
| `Vulnix/` | aproximadamente 7,003 GB; cópia histórica completa |
| `Atualizacao.rar` | aproximadamente 16,035 GB; arquivo externo ao fluxo ativo |

O perfil core do bundle exclui downloads, logs, caches, workdirs do PyInstaller e Playwright. A pasta extraída continua sendo necessária para os processos que consomem os runtimes.

## Classificação

| Item | Classificação | Decisão |
|---|---|---|
| `vulnix (1).bat` | SAFE CLEANUP | removido; cópia no backup |
| `scripts/windows/` | REQUIRES MIGRATION | manter como compatibilidade |
| `packaging/windows/` | REQUIRES MIGRATION | manter pelo instalador NSIS e consumidores legados |
| `Vulnix/` | UNCERTAIN KEEP | cópia histórica sem prova de abandono |
| `backups/` | UNCERTAIN KEEP | histórico protegido, fora do grafo ativo |
| `dist/` | GENERATED KEEP | artefatos de distribuição, não fonte |
| `.build/` | GENERATED REGENERABLE | runtime/cache; pode ser recriado |
| `.tmp_nmap_catalog_test/` | GENERATED TEST ARTIFACT | nenhum consumidor fonte encontrado; remoção ainda não executada |
| `scripts/lib/Publish-Dist.ps1` | UNCERTAIN KEEP | auxiliar manual sem chamada interna encontrada |

## Ghosting encontrado

- Documentação antiga apontava para diretórios que não existem mais; as páginas vivas foram alinhadas para `Backend/`, `frontend/` e `vulnix-docs/`.
- O script auxiliar `tools/build-installer.ps1` tinha um caminho padrão antigo; ele foi alinhado para `frontend/nativephp/electron/dist/win-unpacked`.
- O fluxo de documentação web usava uma pasta inexistente; `scripts/docs-dev.bat` agora aponta para a raiz Docusaurus atual.
- `scripts/lib/Clean-Cache.ps1` e `Benchmark-Vulnix.ps1` tinham referências obsoletas da documentação; ambas foram alinhadas.

## O que ainda não é prova de correção

Existência de executáveis, hashes ou referências estruturais prova somente que o artefato está presente e o grafo local está coerente. Não prova uma varredura real, uma instalação em outro PC ou um build NativePHP completo. Essas verificações continuam separadas no relatório de validação da rodada.

O risco de empacotamento do catálogo foi tratado nesta rodada. O spec canônico e
o spec de compatibilidade agora declaram os três arquivos runtime em `datas`,
excluem documentação/demo e usam o mesmo teste funcional. O executável só deve
ser considerado validado quando `scripts/test-packaged-backend-resources.ps1`
passar; a existência do arquivo, sozinha, não prova o carregamento.

Os detalhes da cadeia source → spec → bundle estão em
`backend-resources.md`; as diferenças entre wrappers e implementações estão em
`legacy-migration.md`.

O manifesto `packaging/build-flows.yaml` e o validador `scripts/check-build-docs.ps1` tornam essa distinção repetível.
