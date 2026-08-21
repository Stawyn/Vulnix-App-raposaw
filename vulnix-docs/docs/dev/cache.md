# Caches e limpeza

Há três níveis diferentes:

| Nível | Exemplo | Efeito |
|---|---|---|
| rápido | `Q` | remove caches leves e temporários |
| padrão | `5` | prepara o projeto para outro PC, preservando dependências úteis |
| profundo | `6` | remove `.build`, dependências e artefatos regeneráveis |

`Clean-Cache.ps1` usa funções de proteção de caminho e tenta encerrar processos que estejam usando o diretório do projeto. A limpeza profunda não deve ser usada durante um build.

```mermaid
flowchart TD
    A[Menu de manutenção] --> B{modo}
    B -->|Q| C[caches leves]
    B -->|5| D[temporários e preparação]
    B -->|6| E[.build + dependências regeneráveis]
    C --> F[código e histórico preservados]
    D --> F
    E --> G[bootstrap necessário depois]
```

Não confundir `.tmp_*`, snapshots em `backups/` e `dist/` com cache seguro. Eles foram mantidos nesta auditoria por falta de evidência suficiente para exclusão.
