# Cache offline

`vulnix.bat` → `7` chama `scripts/lib/Export-OfflineTools.ps1`. O script copia os downloads já obtidos para `scripts/offline`, incluindo o ZIP pinado do Glow, wheels Python e DLLs do runtime.

## Relação entre cache e instalação

```mermaid
flowchart LR
    A[.build/tools/downloads] --> B[7 Exportar]
    B --> C[scripts/offline]
    C --> D[1 Bootstrap]
    D --> E[.build/tools]
```

O cache offline não é uma pasta de código e pode ser grande. Ele deve conter apenas arquivos identificáveis, com versão e, quando aplicável, checksum. A exportação não deve copiar segredos, banco operacional ou logs.

Para o Glow, o arquivo esperado é `glow_2.1.2_Windows_x86_64.zip`. O bootstrap procura primeiro esse arquivo em `scripts/offline`, depois no cache local de downloads e somente então usa a origem oficial configurada em `Ensure-Glow.ps1`.
