---
id: product-validation-baseline
title: Baseline técnica de validação do produto
sidebar_label: Baseline de validação
---

# Baseline técnica de validação do produto

Fotografia: **21/08/2026**. Registro factual do checkout e das validações anteriores; não é certificação de release. Item sem execução/evidência: **NOT VERIFIED**. Nesta rodada houve somente leitura e criação deste documento: nenhum build NativePHP/Electron, instalador, ZIP final, limpeza, scan, descoberta ou crawler foi executado. A raiz não tem `.git`; branch, commit, status e `git diff` não estão disponíveis.

## Current Architecture

O Vulnix combina Laravel 13 + Livewire + Vite no desktop NativePHP/Electron, API FastAPI/Python em `Backend/app` e SQLite compartilhado. A janela NativePHP abre em 1360×820, mínimo 1280×720. O backend PyInstaller é `onedir` (`vulnix-api.exe`, `_internal` e ferramentas) e escuta somente `127.0.0.1:8001`. Nmap, Subfinder, Nuclei e runtime de auditoria web acompanham o backend; os catálogos Nmap/Nuclei são locais.

`NativeAppServiceProvider` configura o SQLite comum, abre a janela, tenta iniciar o backend se `/health` estiver offline e inicia scheduler Laravel. O backend cria schema/log, prepara catálogo assíncrono e tenta aquecer auditoria web. `scripts/windows/` são wrappers de compatibilidade; `packaging/windows/` é legado e contém o instalador NSIS. `Vulnix/` é cópia histórica sem `.git`, sem chamada ativa encontrada, mas `UNCERTAIN_KEEP`.

## Canonical Entrypoints

`vulnix.bat` chama `scripts/vulnix-menu.ps1`; só usa `scripts/windows/vulnix-menu.ps1` se o canônico faltar.

| Menu | Entry point | Implementação/efeito |
|---|---|---|
| `1` | `scripts/bootstrap-build.bat` | `Bootstrap-BuildTools.ps1`; `.build`, dependências e ambiente |
| `2` | `scripts/check-build.bat` | `Check-BuildPrereqs.ps1`; diagnóstico |
| `3` / `B` | `desktop-dev.bat` / `backend-dev.bat` | desktop dev / Uvicorn |
| `4` | `scripts/native-build.bat` | backend, NativePHP e ZIP Windows |
| `I` / `P` | `installer-build.bat` / `package-portable.bat` | setup NSIS / ZIP portátil |
| `R` | `build-runtime.bat pack` | `.build-runtime.zip` |
| `5` / `Q` / `6` | `clean-cache.bat` | limpeza normal, rápida, profunda |
| `7`, `E`, `S`, `C` | wrappers/scripts `lib` | cache offline e instalação de motores |
| `8`, `9`, `D` | benchmark/docs | diagnóstico, Docusaurus ou Glow |

`packaging/build-flows.yaml` descreve os 14 fluxos, entradas, saídas e legado. Ordem de autoridade: **implementação → manifesto → documentação**.

## Complete Build Pipeline

```text
vulnix.bat -> menu -> [1] Bootstrap -> .build/tools
                     -> [4] native-build -> Vite -> Build-Backend/PyInstaller
                                           -> dist/backend/vulnix-api/
                                           -> teste de recursos + /health
                                           -> frontend/extras/backend/
                                           -> artisan native:build win x64
                                           -> win-unpacked + ZIP Windows
                     -> [I] electron-builder --prepackaged -> setup NSIS
```

`Build-Backend.ps1` instala requisitos/PyInstaller no Python portátil, produz `vulnix-api.exe` e `vulnix-sast.exe`, copia ferramentas fora de `_internal` para evitar conflito de DLLs e filtra itens Nmap não usados. `test-packaged-backend-resources.ps1` confirma hashes de três recursos, sobe o `.exe` com porta/dados temporários, aguarda `/health` e catálogo pronto e encerra apenas o processo criado. Não testa scan, desktop ou instalador. O setup requer `win-unpacked` prévio; não recompila o app.

## Runtime Architecture

`BackendMotorStarter` consulta `/health`; se preciso, localiza `vulnix-api.exe` nos recursos NativePHP, `dist/backend` ou staging, cria diretório de dados e inicia o sidecar persistente. Em dev, usa o Python de `.build` e cria launcher `.cmd` em `frontend/storage/logs`. Lock em `storage/framework/cache` reduz partidas duplicadas. Frontend/backend usam HTTP local e comparam o caminho SQLite. CORS é amplo, mas `main.py` faz bind em loopback.

| Porta | Papel | Estado observado |
|---|---|---|
| 8001 | FastAPI | sem listener |
| 1337 | auditoria web | `BurpSuiteCore.exe` em `%TEMP%`; vínculo com esta sessão: **NOT VERIFIED** |
| 3443 | compatibilidade web antiga | sem listener |
| 3003 | Docusaurus | sem listener |

O backend grava em `Backend/var` em dev e ao lado do `.exe` se `VULNIX_DATA_DIR` faltar. Desktop usa `VULNIX_DATA_DIR`, `DB_PATH` e opcionalmente `BURP_EXECUTABLE_PATH`. O startup calcula `Path(BASE_DIR).parent/.build/playwright-browsers` sem `PLAYWRIGHT_BROWSERS_PATH`; permissão/destino no app instalado: **NOT VERIFIED**. Shutdown completo do desktop e todos subprocessos: **NOT VERIFIED**. Valores de `.env` e `assistant.env` não foram expostos.

## Managed Tools

| Capacidade | Runtime | Evidência | Limite |
|---|---|---|---|
| API | `vulnix-api.exe` | `/health` e catálogo passaram | UI/scan não testados |
| Rede | Nmap | binário e versão consultados | scan real **NOT VERIFIED** |
| Descoberta | Subfinder | binário e versão consultados | rede real **NOT VERIFIED** |
| Web/CVE | Nuclei | binário e versão consultados | templates/scan **NOT VERIFIED** |
| Auditoria web | `BurpSuiteAPI.exe`/CLI | arquivo/launcher presentes | start/API/scan **NOT VERIFIED** |
| SAST | `vulnix-sast.exe`/Python | exe produzido | execução empacotada **NOT VERIFIED** |
| Screenshots | Playwright | browsers em `.build` | instalação final **NOT VERIFIED** |
| Docs | Glow | executável presente | fallback `more.com` |

O menu testa sobretudo presença de arquivos; não prova início, DLLs, requisitos do SO ou resultado de cada motor.

## Global Dependency Risks

| Caso | Fallback observado | Risco |
|---|---|---|
| Nmap | `NMAP_PATH=nmap`, `shutil.which` | PATH mascara ausência |
| Subfinder/Nuclei | nome de comando sem `Tools_bin` | host muda motor efetivo |
| SAST | `python` e `where.exe` | Python global pode entrar |
| Build backend | padrão `python` | chamada direta usa host diferente |
| Npcap | `System32`/`SysWOW64` | requisito do SO |
| Instalador | `rcedit` no cache local | ícone/metadados variam |
| Runtime web | override por ambiente | binário externo pode entrar |

`Backend/_flatten_app.py` e o exemplo de `scripts/find-antigravity-cli.ps1` usam caminhos relativos/portáveis. Esses auxiliares não são parte do fluxo canônico e seu uso real continua **NOT VERIFIED**.

## .build Structure

`.build` é cache de desenvolvimento/build, não produto distribuível.

```text
.build/tools/                ~533,1 MB  PHP, Node, Python, Composer, Glow
.build/playwright-browsers/  ~701,0 MB  browsers de screenshots
.build/backend/               ~93,4 MB  workdir/intermediários PyInstaller
.build/logs/                   ~0 MB    logs
```

Contrato mínimo: `tools/php/php.exe`, `tools/node/node.exe`, `tools/node/npm.cmd`, `tools/python/python.exe`, `tools/composer/composer.phar`. Downloads, logs, caches e `.build/backend` são regeneráveis; Playwright é opcional no bundle core.

## Packaging

`.build-runtime.zip` representa runtime de build, não o aplicativo. Está válido: **181 MB**, **13.799 entradas**, perfil `core`, manifesto de 21/08/2026 02:28 -03:00, somente `tools`. Com `.build` ausente, o bootstrap extrai em staging, valida os cinco caminhos mínimos e só então substitui `.build`; o perfil core não restaura Playwright nem distribuição.

| Artefato | Estado |
|---|---|
| `dist/backend/vulnix-api/vulnix-api.exe` | presente, 21/08 02:58, backend validado |
| `frontend/extras/backend/` | presente, mas 09/08: staging obsoleto |
| `frontend/nativephp/.../win-unpacked/` | ausente |
| `dist/windows/Vulnix-1.0.0-portable.zip` | ausente |
| `dist/windows/Vulnix-1.0.0-setup.exe` | ausente |
| `dist/Vulnix-portable-20260809-211617.zip` | histórico, não revalidado |

Conclusão: backend compilado válido, mas **não existe distribuição NativePHP/Electron atual validada como release**.

## Validation Already Completed

| Verificação | Resultado registrado | Limite |
|---|---|---|
| Pré-requisitos | Python 3.12.10, Node 24.15.0, npm 11.12.1, PHP 8.4.24, Composer 2.9.7 | não E2E |
| Python | 11 testes passaram | sem desktop |
| Laravel | 112 testes, 309 assertions passaram | sem Electron |
| Vite | `npm.cmd run build` passou (Vite 8.0.10) | sem NativePHP |
| Docs estrutural | 15 documentos, 14 fluxos válidos | sem Docusaurus renderizado |
| Docs JS | config/sidebar passaram sintaxe Node | sem build web |
| PyInstaller | backend/SAST produzidos (PyInstaller 6.22.2) | imports opcionais ainda risco |
| Recursos | três hashes fonte/bundle iguais | não cobre runtime todo |
| Backend compilado | `/health=ok`, catálogo `ready` | sem scan/UI/setup |
| Diagnóstico | 22 passes, 3 avisos esperados | não é scan real |
| Runtime ZIP | `.build` pronta e ZIP válido | sem máquina limpa |

Houve um primeiro timeout de 120 s do teste backend; passagens posteriores concluíram em ~25–28 s. A causa não foi comprovada.

## Validation Still Missing

**NOT VERIFIED:** `native:dev`; `native:build win x64`; sidecar no layout final; ZIP portátil; setup NSIS; primeira execução instalada; updater/autenticação; Docusaurus `npm run build`; máquina limpa online/offline; permissões de banco/log/Playwright; shutdown; cada motor em laboratório; imports PyInstaller opcionais; DLLs/arquitetura no destino.

## Legacy Status

Matriz `legacy-migration.md`, contando linhas auditadas:

| Estado | Quantidade | Regra |
|---|---:|---|
| `CAN_MIGRATE_NOW` | 3 | validar consumidor antes de migrar |
| `KEEP_COMPAT` | 6 | manter wrapper/entrada |
| `REQUIRES_BEHAVIOR_ALIGNMENT` | 11 | não substituir por aparência |
| `UNCERTAIN_KEEP` | 4 | preservar até haver prova |

Os specs estão alinhados para os três recursos de catálogo, mas bootstrap, limpeza, desktop dev, `.env`, cache offline e NativePHP ainda divergem. `Publish-Dist.ps1` não tem chamada interna ativa encontrada e segue `UNCERTAIN_KEEP`.

## Host-Specific Risks

- Sem Git: artefatos não podem ser ligados a commit imutável.
- Node/Python globais foram observados, sem relação provada com Vulnix.
- 1337 estava ocupada por processo em `%TEMP%`; propriedade **NOT VERIFIED**.
- Npcap e cache electron-builder são dependências do host.
- Outro caminho de projeto não foi testado.
- `.env`, `assistant.env`, SQLite, logs e caches são estado local.

## Remaining Concrete Risks

1. Staging `frontend/extras/backend` obsoleto frente ao backend de 21/08.
2. Não há `win-unpacked`, ZIP Windows ou setup atuais.
3. Playwright pode gravar em local não permissivo na instalação.
4. PATH pode trocar motor efetivo.
5. Runtime web presente não prova API, scan ou shutdown.
6. SQLite concorrente/recuperação não recebeu E2E.
7. Updater/autenticação não foram exercitados.
8. Docusaurus está sem `node_modules`.
9. Há 11 itens de legado com divergência.
10. `.tmp_nmap_catalog_test` contém `.db`, `.db-shm`, `.db-wal` (~16,5 MB), sem consumo fonte ativo encontrado; não removido.

## Recommended Validation Sequence

1. Rodar pré-requisitos, testes Python/Laravel, Vite e docs estrutural.
2. Regerar backend e rodar teste empacotado.
3. Confirmar recópia de `frontend/extras/backend` a partir do backend novo.
4. Gerar NativePHP, iniciar `win-unpacked` sem scan e verificar health/DB/log.
5. Testar ZIP portátil isolado e setup NSIS em instalação limpa.
6. Testar porta ocupada, reinício, shutdown e SQLite.
7. Testar motores somente em laboratório autorizado.
8. Repetir em VM limpa antes de release.

Hash, check ou screenshot não substituem as etapas 4–8.

## Clean Machine Validation Plan

Pré-condições: VM Windows x64 limpa/reversível, espaço livre, sem runtimes de desenvolvimento quando possível e alvo de laboratório autorizado.

| Fase | Ação | Aprovação | Falha a registrar |
|---|---|---|---|
| A | Copiar só o artefato | hash/tamanho | dependência do checkout |
| B | Abrir offline | janela, DB/log, health | download/DLL/permissão |
| C | Reabrir | sem motor duplicado | lock/porta/zombie |
| D | Fechar | portas/processos encerram | residual |
| E | Laboratório | resultado persistido | motor/PATH/Npcap/timeout |
| F | Updater se habilitado | fluxo/erro seguro | provider/chave |
| G | Repetir online | rede explícita/recuperável | offline inconsistente |

Validar bootstrap separado com Internet e com `scripts/offline`/`.build-runtime.zip`; ZIP core não inclui Playwright nem produto final por desenho.

## Canonical Commands

```powershell
.\vulnix.bat 2
powershell.exe -NoProfile -ExecutionPolicy Bypass -File scripts\test-packaged-backend-resources.ps1 -Port 18084
.\.build\tools\composer\composer.bat test
.\.build\tools\python\python.exe -m unittest discover -s Backend\tests
Set-Location frontend
npm.cmd run build
Set-Location ..
powershell.exe -NoProfile -ExecutionPolicy Bypass -File scripts\check-build-docs.ps1
.\scripts\build-runtime.bat status
```

`vulnix.bat 1`, `4`, `I`, `P`, `R`, `5` e `6` alteram artefatos. `P`/limpeza podem interromper processos/remover cache; motores e scans exigem autorização/escopo.

## Files to Read Before Changing Build

1. `AGENTS.md`, `packaging/build-flows.yaml`, `vulnix.bat`, `scripts/vulnix-menu.ps1`.
2. `Bootstrap-BuildTools.ps1`, `BuildRuntime.ps1`, `BuildRuntimeBundle.ps1`.
3. `Build-Backend.ps1`, `vulnix-api.spec`, `test-packaged-backend-resources.ps1`.
4. `Prepare-NativeBackend.ps1`, `Package-Portable.ps1`, `Build-NsisInstaller.ps1`, `installer.nsh`.
5. `Backend/app/core/config.py`, `main.py`, `catalog.py`, `scanners.py`.
6. `NativeAppServiceProvider.php`, `BackendMotorStarter.php`, `BackendPortReclaimer.php`.
7. `frontend/config/nativephp.php`, `frontend/config/vulnix.php`, Composer/npm manifests.
8. `backend-resources.md`, `legacy-migration.md`, `build-overview.md`, `auditoria-governanca.md`.

## Questions That Still Cannot Be Answered

- ZIP/setup final atual funciona? **Não existe artefato atual.**
- App instalado inicia `extras/backend` e grava em local seguro? **NOT VERIFIED.**
- Runtime web executa/encerra auditoria corretamente? **NOT VERIFIED.**
- Fallback PATH ocorre em produção? **NOT VERIFIED em execução.**
- Updater/autenticação têm credenciais/permissões corretas? **NOT VERIFIED.**
- Quais consumidores externos usam legado ou `Vulnix/`? **Sem prova suficiente.**
- Por que houve primeiro timeout do backend? **Causa não comprovada.**
- Playwright é gravável/persistente no app instalado? **NOT VERIFIED.**
- Máquina limpa usa todos os motores sem este host? **NOT VERIFIED.**
