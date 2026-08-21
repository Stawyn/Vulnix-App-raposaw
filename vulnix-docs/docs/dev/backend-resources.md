---
id: backend-resources
title: Recursos do backend empacotado
sidebar_label: "🧱 Recursos do backend"
sidebar_position: 9
slug: /dev/backend-resources
---

# Recursos do backend empacotado

<span class="badge-dev">Para Desenvolvedores</span>

Esta página registra o caminho dos dados offline desde o checkout até o
executável PyInstaller. O catálogo não é parte do `.build`: ele é fonte do
backend e precisa viajar dentro do artefato compilado.

## O que é realmente runtime

| Arquivo fonte | Consumidor | Destino no pacote | Classificação |
|---|---|---|---|
| `Backend/app/resources/catalog/nmap/curated_profiles.json` | `Backend/app/catalog.py` | `app/resources/catalog/nmap/` | obrigatório |
| `Backend/app/resources/catalog/nmap/nmap-services` | `Backend/app/catalog.py` | `app/resources/catalog/nmap/` | obrigatório |
| `Backend/app/resources/catalog/nuclei/curated_narratives.json` | `Backend/app/catalog.py` | `app/resources/catalog/nuclei/` | obrigatório |
| `Backend/app/resources/catalog/README.md` | documentação | — | não empacotar |
| `Backend/app/resources/catalog/nmap/README.md` | documentação | — | não empacotar |
| `Backend/app/resources/catalog/nuclei/README.md` | documentação | — | não empacotar |
| `Backend/app/resources/catalog/nuclei/index.json` | índice/demo, sem consumidor runtime encontrado | — | não empacotar |
| `Backend/app/resources/catalog/nuclei/examples/scan-local-demo.json` | demonstração | — | não empacotar |

O Nmap importa o mapa oficial e aplica as narrativas curadas. A preparação
offline é iniciada no startup da API; o Nuclei importa as narrativas curadas
para o SQLite. Se um dos três arquivos obrigatórios faltar, o build deve
falhar ou o teste funcional do pacote deve acusar a ausência.

## Fluxo source → `.build` → pacote

```mermaid
flowchart LR
    A[vulnix.bat] --> B[scripts/vulnix-menu.ps1]
    B --> C[[4] Gerar pacote portátil]
    C --> D[scripts/lib/Prepare-NativeBackend.ps1]
    D --> E[scripts/lib/Build-Backend.ps1]
    E --> F[scripts/lib/vulnix-api.spec]
    F --> G[PyInstaller onedir]
    G --> H[dist/backend/vulnix-api/_internal/app/resources]
    H --> I[scripts/test-packaged-backend-resources.ps1]
    I --> J[frontend/extras/backend]
    J --> K[NativePHP/Electron]
```

Em texto:

1. `vulnix.bat` encaminha a opção **4** para o menu canônico.
2. `Prepare-NativeBackend.ps1` chama `Build-Backend.ps1` quando o backend
   compilado está ausente ou desatualizado.
3. Os dois specs (`scripts/lib/` e a compatibilidade em `packaging/windows/`)
   calculam a raiz pelo próprio arquivo, localizam `Backend/` e declaram os
   três dados em `datas`.
4. O PyInstaller cria o diretório onedir em `dist/backend/vulnix-api/`.
5. O teste compara SHA-256 fonte/bundle, confirma que documentação/demo não
   foi incluída e inicia o executável em uma pasta de dados temporária.
6. Somente depois da validação a pasta é copiada para o staging NativePHP.

## Estrutura esperada

```text
Backend/app/resources/                         # fonte versionável
└── catalog/
    ├── nmap/
    │   ├── curated_profiles.json              # runtime
    │   └── nmap-services                       # runtime
    └── nuclei/
        └── curated_narratives.json            # runtime

dist/backend/vulnix-api/                       # gerado
├── vulnix-api.exe
└── _internal/app/resources/catalog/
    ├── nmap/
    │   ├── curated_profiles.json
    │   └── nmap-services
    └── nuclei/
        └── curated_narratives.json
```

O bootloader pode colocar os recursos em um diretório equivalente ao `_internal`
em versões diferentes do PyInstaller; o teste aceita as duas formas. O
backend empacotado resolve os módulos e recursos relativos ao próprio bundle,
enquanto `VULNIX_DATA_DIR` continua reservado para o SQLite e outros dados
graváveis.

## Validação reproduzível

Depois de gerar somente o backend:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/lib/Build-Backend.ps1 `
  -Python .build/tools/python/python.exe

powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test-packaged-backend-resources.ps1
```

O teste usa apenas `127.0.0.1`, não inicia descoberta nem scan e remove a
pasta SQLite temporária ao terminar. `catalog.state=ready` ou `skipped` prova
que o executável encontrou o fluxo de catálogo; não prova um scan autorizado
com cada motor externo nem um build NativePHP completo.

## O que não deve ser confundido

- `.build/` contém runtimes e workdirs de desenvolvimento; não fornece os
  dados do catálogo ao aplicativo final.
- `frontend/extras/backend/` é staging gerado e pode ser recriado a partir de
  `dist/backend/vulnix-api/`.
- `dist/backend/` é intermediário, não o ZIP final para o usuário.
- `index.json`, exemplos e READMEs continuam úteis no checkout, mas não são
  dependências do processo de startup comprovado nesta auditoria.

