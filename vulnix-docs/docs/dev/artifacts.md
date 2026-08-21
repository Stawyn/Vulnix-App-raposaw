# Artefatos e `.build`

`.build` não é código-fonte nem um pacote final. É o runtime/cache de desenvolvimento e de empacotamento.

## Estrutura observada

```text
.build/
├── backend/                 # workdirs e saídas intermediárias do PyInstaller
├── logs/                    # logs regeneráveis
├── playwright-browsers/    # Chromium e auxiliares, quando instalados
└── tools/
    ├── composer/            # Composer portátil
    ├── downloads/           # ZIPs/instaladores em cache
    ├── glow/                # leitor Markdown opcional
    ├── node/                # Node/npm portátil
    ├── php/                 # PHP portátil
    └── python/              # Python embutido + dependências
```

O conteúdo pode passar de 1 GB quando Playwright, caches e workdirs estão presentes. O tamanho não indica que todos os arquivos sejam necessários em runtime.

O catálogo offline não pertence ao `.build`: ele nasce em
`Backend/app/resources/` e é copiado seletivamente pelo spec do PyInstaller
para `dist/backend/vulnix-api/_internal/app/resources/`. O bundle mínimo leva
somente `curated_profiles.json`, `nmap-services` e `curated_narratives.json`;
documentação, índice e exemplos permanecem no checkout.

## Bundle compacto

`vulnix.bat` → `R` cria `.build-runtime.zip`. O perfil core inclui os runtimes essenciais de `tools/`, mas exclui downloads, logs, caches, workdirs de backend e Playwright. Ao apagar `.build`, o bootstrap restaura esse ZIP quando ele está presente e válido.

```mermaid
flowchart LR
    A[.build/tools] --> B[R pack]
    B --> C[.build-runtime.zip]
    C --> D[.build ausente]
    D --> E[bootstrap restore]
    E --> A
```

Antes de remover `.build`, feche processos e confirme que o bundle core existe. O backup de runtime não substitui `Backend/`, `frontend/` ou `dist/`.

Para provar que o backend compilado encontrou seus dados, execute:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test-packaged-backend-resources.ps1
```
