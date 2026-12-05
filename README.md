# Vulnix — Scanner de Vulnerabilidades Desktop

Aplicativo desktop Windows para descoberta de ativos, varreduras autorizadas e acompanhamento de achados. O frontend é Laravel + Livewire + NativePHP/Electron; a API e os motores de varredura ficam em Python/FastAPI.

## Overview in English

Vulnix is a Windows desktop application for authorized security assessments. Its Python/FastAPI backend connects to a Laravel/Livewire interface for tracking findings and generating reports. NativePHP and Electron package the application for Windows.

[Python backend](Backend/) · [Reporting code](frontend/app/Services/Reports/)

## Dashboard

![Vulnix dashboard with an empty workspace and no assessment data](vulnix-docs/static/img/screenshot-dashboard.png)

The dashboard is part of the Laravel/Livewire interface. It gives operators a starting point to review activity and findings before opening the reporting workflow.

## Architecture and setup

| Layer | Source | Role |
| --- | --- | --- |
| Desktop shell | [Windows packaging](packaging/windows/) | Hosts the application locally through NativePHP/Electron. |
| Interface and reports | [Laravel frontend](frontend/) · [Report services](frontend/app/Services/Reports/) | Presents the dashboard, findings and report output. |
| API and catalog | [Python backend](Backend/) | Exposes application data and normalizes catalog descriptions used in reports. |

Start with the [Windows source setup](#início-rápido). From a clean Windows checkout, open `vulnix.bat`, prepare the development toolchain and run the build prerequisite check. The repository documents the subsequent local app and packaging steps. The desktop launch and NSIS packaging still need a clean Windows validation.

## Contribution evidence

The public history attributes [the repository structure sync](https://github.com/Stawyn/Vulnix-App-raposaw/commit/8e6841e2c5bc1e474af5d69d52042e62637b8795) and [the English overview and source navigation](https://github.com/Stawyn/Vulnix-App-raposaw/commit/34e8bc150c6c2b75ebf61ac70187209713b7c4f4) to Stawyn. These commits establish the public repository and documentation contributions. The implementation is presented as project work.

## Offline catalog checks

The backend's catalog regression tests cover the expected descriptions for known service categories and the repair of legacy text encoding. Run these tests when changing how catalog entries appear in assessment reports.

From the repository root, use a clean Python 3.12 environment with the backend dependencies installed, then run:

```sh
cd Backend
python -m unittest discover -s tests -p test_catalog_regressions.py -v
```

These three tests use local catalog resources. They ran successfully in a network-isolated container. The check covers the catalog used by the reporting workflow; it does not validate the Windows package or the full application.

## Mapa do projeto

| Pasta | Papel |
|---|---|
| `Backend/` | API, scanners, catálogo offline e dados graváveis em `Backend/var/` |
| `frontend/` | interface Laravel/Livewire, assets e empacotamento desktop |
| `scripts/` | entrypoints Windows e implementações atuais em `scripts/lib/` |
| `packaging/windows/` | camada legada/específica do instalador NSIS |
| `vulnix-docs/` | documentação Docusaurus e Markdown compartilhado |
| `.build/` | runtime/cache portátil regenerável |
| `dist/` | artefatos de distribuição gerados |

O entrypoint canônico é `vulnix.bat` → `scripts/vulnix-menu.ps1`.

## Início rápido

```bat
.\vulnix.bat
```

No menu:

1. **[1] Preparar ferramentas** — prepara PHP, Node, Python, Composer e o Glow opcional em `.build/`.
2. **[2] Checar build** — valida os pré-requisitos.
3. **[3] Abrir Vulnix completo** — inicia o ambiente local.
4. **[4] Gerar pacote portátil** — compila backend, assets e NativePHP.
5. **[I] Gerar instalador** — cria o instalador NSIS depois do [4].
6. **[R] Compactar runtime de build** — cria `.build-runtime.zip`, um backup restaurável do runtime core.
7. **[9] Documentação web** ou **[D] Documentação no terminal** — usam os mesmos Markdown.

## Fluxos e governança

O catálogo completo de entradas, chamadas, leituras, escritas, saídas e condições está em [`packaging/build-flows.yaml`](packaging/build-flows.yaml). A documentação interna está em `vulnix-docs/docs/dev/`.

Para validar a estrutura depois de alterar scripts, menu, artefatos ou documentação:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/check-build-docs.ps1
```

Use somente contra alvos para os quais você tem autorização explícita. A existência de um motor ou de um executável local não substitui validação de escopo nem comprova o resultado de um scan real.
