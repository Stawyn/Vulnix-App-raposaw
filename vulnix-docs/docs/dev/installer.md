# Instalador

O menu `I` chama o wrapper canônico `scripts/installer-build.bat`. A implementação atual ainda vive em `packaging/windows/Build-NsisInstaller.ps1`, porque esse fluxo usa o `installer.nsh` e a configuração existente do electron-builder.

## Pré-requisito

O fluxo `4` deve ter gerado:

```text
frontend/nativephp/electron/dist/win-unpacked/vulnix.exe
```

Depois, o instalador lê o app pré-compilado, usa os recursos de `packaging/windows/` e grava:

```text
dist/windows/Vulnix-1.0.0-setup.exe
```

```mermaid
flowchart LR
    A[4 NativePHP] --> B[win-unpacked]
    B --> C[scripts/installer-build.bat]
    C --> D[packaging/windows/Build-NsisInstaller.ps1]
    D --> E[NSIS setup.exe]
```

A camada `packaging/windows` está classificada como implementação legada necessária. Ela não deve ser removida enquanto o fluxo NSIS depender dela; uma migração futura precisa preservar o artefato, os ícones e o script de instalação.
