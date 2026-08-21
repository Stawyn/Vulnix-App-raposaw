---
id: build-distribuicao
title: Build e Distribuição
sidebar_label: "📦 Build & Distribuição"
sidebar_position: 7
slug: /dev/build-distribuicao
---

# Build e Distribuição

<span class="badge-dev">Para Desenvolvedores</span>

Este documento descreve o fluxo atual para preparar o ambiente, compilar o
backend Python, gerar a aplicação NativePHP/Electron e produzir o pacote para
Windows.

## Regra principal

`.build` é um cache local de ferramentas de desenvolvimento. Ele contém PHP,
Node, Python, Composer e, quando instalado, os navegadores do Playwright. Não
é parte do aplicativo final e não deve ser copiado para o computador do
usuário.

O aplicativo final é gerado em `dist/windows/` ou em
`frontend/nativephp/electron/dist/`, dependendo do comando usado.

## Entrada oficial

Para uso humano, o ponto de entrada é sempre:

```bat
.\vulnix.bat
```

O menu chama `scripts/vulnix-menu.ps1`, que encaminha as ações para os
wrappers `.bat` em `scripts/`. A implementação PowerShell canônica fica em
`scripts/lib/`; `packaging/windows/` conserva o instalador e rotinas de
compatibilidade que ainda não foram migradas.

## Fluxo completo do build portátil

```text
.\vulnix.bat → [4] Gerar pacote portátil
        │
        ├─ 1. bootstrap-build.bat
        │     ├─ restaura .build-runtime.zip, se .build estiver ausente
        │     ├─ baixa/prepara PHP, Node, Python e Composer
        │     └─ instala dependências do Backend e do Laravel
        │
        ├─ 2. npm run build
        │     └─ frontend/public/build/manifest.json
        │
        ├─ 3. Prepare-NativeBackend.ps1
        │     ├─ Build-Backend.ps1 + scripts/lib/vulnix-api.spec
        │     │     ├─ PyInstaller → dist/backend/vulnix-api/
        │     │     └─ datas: três recursos offline de Backend/app/resources/
        │     ├─ test-packaged-backend-resources.ps1 (/health + SHA-256)
        │     └─ copia o backend validado para frontend/extras/backend/
        │
        ├─ 4. NativePHP-Prepare.ps1, se necessário
        │     ├─ composer install
        │     ├─ native:install
        │     └─ npm install dentro do Electron do NativePHP
        │
        ├─ 5. Patch-NativeElectronBuilder.ps1
        │
        ├─ 6. php artisan native:build win x64
        │     └─ frontend/nativephp/electron/dist/win-unpacked/
        │
        └─ 7. New-ZipArchive.ps1
              └─ dist/windows/Vulnix-1.0.0-portable.zip
```

### O que cada fase produz

| Fase | Saída | Finalidade |
|---|---|---|
| Bootstrap | `.build/tools/` | Runtimes portáteis usados pelos scripts |
| Frontend | `frontend/public/build/` | CSS/JS compilados pelo Vite |
| PyInstaller | `dist/backend/vulnix-api/` | API Python, módulos e três recursos offline |
| Staging NativePHP | `frontend/extras/backend/` | Backend que será levado para o pacote desktop |
| NativePHP/Electron | `frontend/nativephp/electron/dist/win-unpacked/` | Aplicativo Windows ainda não compactado |
| Distribuição | `dist/windows/*.zip` | Arquivo que pode ser enviado ao usuário |

## Como executar

### Preparar ou restaurar o ambiente

```bat
.\vulnix.bat
```

Escolha **[1] Preparar ferramentas**. Se o `.build` não existir e houver um
`.build-runtime.zip`, o bootstrap restaura o runtime antes de verificar os
downloads.

### Verificar antes de compilar

```bat
scripts\check-build.bat
```

### Gerar a aplicação desktop

```bat
scripts\native-build.bat
```

Ou escolha **[4]** no menu. O build usa NativePHP para preparar o Laravel e
Electron para gerar a janela e o executável Windows.

### Gerar somente o pacote amplo do projeto

```bat
scripts\package-portable.bat
```

Esse comando é diferente do pacote NativePHP: ele reúne o projeto de
desenvolvimento, dependências e dados permitidos pelas regras de exclusão do
empacotador. Para distribuição do aplicativo desktop, prefira o fluxo da
opção **[4]**.

## Representação compacta do `.build`

Uma pasta não pode ser substituída por um arquivo enquanto os processos ainda
precisam executar `php.exe`, `node.exe` ou `python.exe`. Por isso o projeto usa
duas formas bem definidas:

```text
.build-runtime.zip   ← representação compacta, um único arquivo
.build/              ← cópia extraída somente quando alguma ferramenta precisa rodar
```

O arquivo compacto contém o runtime funcional (`.build/tools/`) e inclui os
navegadores do Playwright quando eles já estiverem instalados. Ele não inclui
downloads originais, caches do npm/Composer/pip, logs nem a área temporária do
PyInstaller.

Comandos:

```bat
scripts\build-runtime.bat status
scripts\build-runtime.bat pack
scripts\build-runtime.bat pack --core
scripts\build-runtime.bat restore
```

- `status` mostra se a pasta extraída e o arquivo compacto estão válidos.
- `pack` cria ou atualiza `.build-runtime.zip`.
- `pack --core` exclui os navegadores do Playwright para produzir um arquivo
  menor; recursos que dependem de navegador poderão reinstalar esse componente.
- `restore` extrai o arquivo novamente para `.build`.
- A opção **[1] Preparar ferramentas** faz a restauração automaticamente quando
  a pasta está ausente ou incompleta.

Depois de confirmar que o arquivo compacto está válido, é possível fechar o
Vulnix e remover a pasta `.build` manualmente para deixar somente um arquivo
representando o runtime. A remoção não deve ser feita com o programa em uso.

O ZIP é um armazenamento, não um executável: em algum momento os arquivos
precisam ser extraídos para que o Windows possa executar os runtimes. Portanto
essa organização reduz a quantidade de arquivos visíveis quando o ambiente
está guardado, mas não elimina a extração durante o build ou o modo dev.

## O que não deve ir para o aplicativo final

Não copie estas áreas para a distribuição do usuário:

```text
.build/
.build-runtime.zip
dist/backend/                 # área intermediária de compilação
frontend/vendor/              # dependência de desenvolvimento
frontend/node_modules/        # dependência de desenvolvimento
```

O pacote NativePHP/Electron já leva apenas os recursos necessários para o
app, o backend staging e os motores explicitamente configurados.

## Validação pós-build

Antes de distribuir, confira:

```powershell
Test-Path "frontend\public\build\manifest.json"
Test-Path "dist\backend\vulnix-api\vulnix-api.exe"
Test-Path "frontend\extras\backend\vulnix-api.exe"
Test-Path "frontend\nativephp\electron\dist\win-unpacked\vulnix.exe"
Get-ChildItem "dist\windows" -Filter "*.zip"
```

Também é necessário iniciar o executável em uma pasta de teste e confirmar
que a interface abre, que a API local responde e que os motores previstos
estão presentes. Verificar apenas a existência do ZIP não prova que o pacote
está completo.

## Contrato atual de validação

O spec canônico e o spec de compatibilidade declaram explicitamente os três
recursos runtime do catálogo em `datas`. A validação reproduzível é:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test-packaged-backend-resources.ps1
```

Ela compara os hashes fonte/bundle, rejeita README/índice/exemplo no bundle
mínimo e inicia o executável isolado até `/health` confirmar `ready` ou
`skipped`. Isso prova o contrato do backend empacotado; ainda não prova o
build NativePHP completo nem uma varredura real com motores externos.

## Limpeza segura

Use o menu para limpar caches regeneráveis. Para liberar o espaço principal do
runtime, preserve primeiro `.build-runtime.zip`, feche os processos e só então
remova `.build`. Se o ZIP também for removido, a opção [1] precisará baixar as
ferramentas novamente.
