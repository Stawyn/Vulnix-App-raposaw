# Menu e pontos de entrada

O menu canônico é `scripts/vulnix-menu.ps1`, chamado por `vulnix.bat`. As opções abaixo são a interface operacional do projeto.

| Tecla | Fluxo | Entry point |
|---|---|---|
| `1` | Preparar ferramentas | `scripts/bootstrap-build.bat` |
| `2` | Checar build | `scripts/check-build.bat` |
| `3` | Abrir Vulnix completo | `scripts/desktop-dev.bat` |
| `B` | Rodar só o backend | `scripts/backend-dev.bat` |
| `4` | Gerar pacote portátil | `scripts/native-build.bat` |
| `I` | Gerar instalador NSIS | `scripts/installer-build.bat` |
| `P` | Empacotar ZIP completo | `scripts/package-portable.bat` |
| `R` | Compactar runtime do build | `scripts/build-runtime.bat pack` |
| `5`, `Q`, `6` | Limpeza de cache | `scripts/clean-cache.bat` |
| `7` | Criar cache offline | `scripts/export-offline-tools.bat` |
| `E`, `S`, `C` | Instalar motores | `scripts/lib/Install-*.ps1` |
| `8` | Diagnóstico | `scripts/lib/Benchmark-Vulnix.ps1` |
| `9` | Documentação web | `scripts/docs-dev.bat` |
| `D` | Documentação no terminal | `scripts/docs-menu.bat` |

## Fluxo de chamada

O menu não deve conter a implementação do build. Ele apenas resolve a opção para um `.bat` ou PowerShell e propaga o código de saída.

```mermaid
sequenceDiagram
    participant U as Usuário
    participant M as vulnix-menu.ps1
    participant W as scripts/*.bat
    participant L as scripts/lib/*.ps1
    U->>M: tecla de ação
    M->>W: entrypoint canônico
    W->>L: implementação
    L-->>W: código de saída
    W-->>M: resultado
    M-->>U: status e retorno ao menu
```

Não adicionar uma opção que aponte diretamente para uma segunda implementação se já existir um entrypoint canônico. Para compatibilidade, o wrapper deve ser explícito no manifesto.
