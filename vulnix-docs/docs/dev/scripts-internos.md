---
id: scripts-internos
title: Scripts Internos
sidebar_label: "📜 Scripts Internos"
sidebar_position: 8
slug: /dev/scripts-internos
---

# Scripts Internos

<span class="badge-dev">Para Desenvolvedores</span>

O único ponto de entrada necessário para uso diário é `vulnix.bat`. Os demais
scripts ficam separados por função para que bootstrap, desenvolvimento,
compilação, empacotamento e limpeza possam ser testados individualmente.

## Hierarquia atual

```text
vulnix.bat
└─ scripts/vulnix-menu.ps1                 menu e atalhos
   ├─ scripts/bootstrap-build.bat         prepara/restaura runtimes
   │  └─ scripts/lib/Bootstrap-BuildTools.ps1
   ├─ scripts/check-build.bat             valida ferramentas
   │  └─ scripts/lib/Check-BuildPrereqs.ps1
   ├─ scripts/desktop-dev.bat             modo desktop dev
   │  └─ scripts/lib/Desktop-Dev.ps1
   ├─ scripts/native-build.bat            build NativePHP/Electron
   │  ├─ scripts/lib/Prepare-NativeBackend.ps1
   │  │  ├─ scripts/lib/Build-Backend.ps1 + vulnix-api.spec
   │  │  └─ scripts/test-packaged-backend-resources.ps1
   │  ├─ scripts/lib/NativePHP-Prepare.ps1
   │  └─ scripts/lib/Patch-NativeElectronBuilder.ps1
   ├─ scripts/package-portable.bat        ZIP amplo do projeto
   │  └─ scripts/lib/Package-Portable.ps1
   ├─ scripts/build-runtime.bat           .build como arquivo único
   │  └─ scripts/lib/BuildRuntimeBundle.ps1
   │     └─ scripts/lib/BuildRuntime.ps1  funções de ZIP/manifesto
   └─ scripts/clean-cache.bat             limpeza controlada
      └─ scripts/lib/Clean-Cache.ps1
```

`scripts/lib/` é a camada de implementação atual. `packaging/windows/` contém
o instalador NSIS e rotinas antigas ainda usadas por compatibilidade. Os
arquivos em `scripts/windows/` também são compatibilidade; novos fluxos devem
usar os wrappers em `scripts/` e as bibliotecas em `scripts/lib/`.

## Tabela rápida

| Arquivo | Função |
|---|---|
| `vulnix.bat` | Entrada única do usuário |
| `scripts/bootstrap-build.bat` | Baixa ou restaura PHP, Node, Python e Composer |
| `scripts/check-build.bat` | Verifica versões, extensões e arquivos essenciais |
| `scripts/desktop-dev.bat` | Inicia backend, Vite e NativePHP/Electron em dev |
| `scripts/native-build.bat` | Gera o aplicativo desktop portátil |
| `scripts/installer-build.bat` | Encaminha para o instalador NSIS legado |
| `scripts/package-portable.bat` | Gera um ZIP amplo do projeto de desenvolvimento |
| `scripts/build-runtime.bat` | Cria, valida ou restaura `.build-runtime.zip` |
| `scripts/docs-menu.bat` | Lê os mesmos Markdown no terminal com Glow/fallback |
| `scripts/clean-cache.bat` | Remove apenas áreas regeneráveis conforme o modo escolhido |
| `scripts/lib/Build-Backend.ps1` | Compila API e SAST com PyInstaller |
| `scripts/lib/vulnix-api.spec` | Declara módulos e os três recursos runtime do catálogo |
| `scripts/test-packaged-backend-resources.ps1` | Compara hashes e testa `/health` do onedir |
| `scripts/lib/Prepare-NativeBackend.ps1` | Copia o backend compilado para o staging NativePHP |
| `scripts/lib/NativePHP-Prepare.ps1` | Instala NativePHP e dependências Electron |
| `packaging/windows/Build-NsisInstaller.ps1` | Gera o instalador NSIS a partir do `win-unpacked` |

## Fluxo da opção [1]

```text
bootstrap-build.bat
    │
    ├─ se .build estiver ausente/incompleto e .build-runtime.zip existir:
    │     restaura o arquivo compacto
    │
    ├─ verifica PHP, Node, Python e Composer
    ├─ baixa somente o que ainda faltar
    ├─ instala dependências Python do Backend
    ├─ prepara .env, migrations e dependências do Laravel
    └─ deixa o ambiente pronto para dev/build
```

O bundle compacto não é usado diretamente pelo Windows como executável. Os
processos precisam de uma pasta `.build` extraída, por isso a restauração é
automática antes das verificações.

## Fluxo da opção [3]

```text
desktop-dev.bat
    └─ Desktop-Dev.ps1
       ├─ garante runtimes e dependências
       ├─ inicia FastAPI em 127.0.0.1:8001
       ├─ inicia Vite em 127.0.0.1:5173
       └─ executa artisan native:run para abrir Electron
```

## Fluxo da opção [4]

```text
native-build.bat
    ├─ bootstrap-build.bat
    ├─ npm run build
    ├─ Prepare-NativeBackend.ps1
    │  └─ Build-Backend.ps1 → spec → PyInstaller → teste → dist/backend/
    ├─ NativePHP-Prepare.ps1, se vendor/Electron faltar
    ├─ Patch-NativeElectronBuilder.ps1
    ├─ php artisan native:build win x64
    └─ New-ZipArchive.ps1 → dist/windows/Vulnix-1.0.0-portable.zip
```

## Runtime compacto

```bat
scripts\build-runtime.bat status
scripts\build-runtime.bat pack
scripts\build-runtime.bat pack --core
scripts\build-runtime.bat restore
```

O script grava um `runtime-manifest.json` dentro do ZIP. O manifesto registra
perfil, raízes incluídas, quantidade de arquivos e caminhos obrigatórios. A
validação não se limita a verificar se o ZIP existe: ela procura os executáveis
essenciais dentro do arquivo.

`pack` inclui os navegadores do Playwright quando eles estão presentes.
`pack --core` inclui somente o toolchain; é menor, mas pode exigir a instalação
posterior do navegador para recursos que fazem captura ou análise web.

## Logs e áreas regeneráveis

| Área | Uso | Pode ser recriada? |
|---|---|---|
| `.build/tools/` | runtimes portáteis | sim, pelo bootstrap ou bundle |
| `.build/playwright-browsers/` | navegadores de automação | sim, pelo instalador do Playwright |
| `.build/logs/` | diagnóstico de execução | sim |
| `.build/composer-cache/` | cache de downloads Composer | sim |
| `.build/npm-cache/` | cache de downloads npm | sim |
| `.build/pip-cache/` | cache de downloads pip | sim |
| `.build/backend/` | workpath do PyInstaller | sim |
| `.build-runtime.zip` | representação compacta do runtime | preserve se quiser restauração offline |

## Regras para alterar scripts

1. Mantenha `vulnix.bat` como entrada pública.
2. Coloque apenas encaminhamento simples nos `.bat`.
3. Coloque lógica de validação e cópia no PowerShell.
4. Atualize o manifesto e a documentação quando mudar o conteúdo essencial do
   runtime compacto.
5. Depois de alterar build, execute `scripts/check-build.bat` e pelo menos um
   teste real do artefato produzido. Para o backend, use
   `scripts/test-packaged-backend-resources.ps1`.
