# Desenvolvimento local

O projeto tem dois processos principais: o backend Python em `Backend/` e a interface Laravel/Livewire em `frontend/`. NativePHP/Electron é a camada desktop que empacota a interface.

## Iniciar

1. Execute `vulnix.bat` → `1` na primeira preparação.
2. Use `vulnix.bat` → `3` para iniciar o ambiente completo ou `B` para somente o backend.
3. Use `2` antes de investigar falhas de ambiente.

```mermaid
flowchart TB
    T[.build/tools] --> P[PHP + Composer]
    T --> N[Node + npm]
    T --> Y[Python + pip]
    P --> F[frontend Laravel]
    N --> V[Vite e assets]
    Y --> B[Backend FastAPI]
    B --> DB[Backend/var]
    F --> HTTP[API local]
    HTTP --> B
```

## Responsabilidades

- `Backend/app/`: API, scanners, modelos, catálogo e recursos offline.
- `Backend/var/`: dados graváveis do backend.
- `frontend/`: aplicação Laravel, Livewire, assets e integração NativePHP.
- `scripts/lib/`: automação operacional e de build.
- `vulnix-docs/`: documentação Docusaurus e fonte Markdown compartilhada.

Scans e descoberta só devem ser iniciados com autorização explícita, escopo validado e confirmação visível do que será executado.
