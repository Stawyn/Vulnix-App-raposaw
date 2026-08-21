# Visão geral do build

O fluxo de build começa em `vulnix.bat`. O arquivo chama o menu PowerShell, e o menu encaminha cada opção para um único entrypoint em `scripts/`. O mapa durável de entradas, chamadas, leituras, escritas e saídas está em `packaging/build-flows.yaml`.

## Fluxo principal

Em texto: preparar o runtime → validar pré-requisitos → compilar backend/assets e
recursos offline → testar o backend compilado → preparar NativePHP → gerar
`win-unpacked` → produzir o ZIP portátil. O instalador NSIS é uma etapa
posterior opcional.

```mermaid
flowchart LR
    A[vulnix.bat] --> B[scripts/vulnix-menu.ps1]
    B --> C[1 Preparar ferramentas]
    C --> D[2 Checar build]
    D --> E[4 Gerar pacote portátil]
    E --> F[Build-Backend + vulnix-api.spec]
    F --> G[dist/backend/vulnix-api/_internal/app/resources]
    G --> H[Testar hash + /health]
    H --> I[frontend/extras/backend]
    I --> J[frontend/nativephp/electron/dist/win-unpacked]
    J --> K[dist/windows/Vulnix-1.0.0-portable.zip]
    J --> L[I Gerar instalador]
    L --> M[dist/windows/Vulnix-1.0.0-setup.exe]
```

## Regras importantes

- `scripts/lib/` é a implementação atual.
- `scripts/windows/` permanece como compatibilidade até que seus consumidores externos sejam confirmados.
- `packaging/windows/` ainda contém a implementação usada pelo instalador NSIS e outras rotinas antigas; não deve ganhar um novo caminho paralelo.
- `.build` é cache/runtime regenerável. O código-fonte fica em `Backend/`, `frontend/` e `scripts/`.
- `.build-runtime.zip` é uma cópia compacta restaurável do runtime, não o resultado final distribuível.
- `Backend/app/resources/catalog/` é fonte de dados offline; somente os três
  arquivos consumidos pelo backend entram no bundle PyInstaller. Consulte
  [Recursos do backend empacotado](./backend-resources) e a
  [Matriz de migração do legado](./legacy-migration).

## Validação

Depois de alterar o grafo, execute:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/check-build-docs.ps1
```

Esse comando verifica o manifesto, os entrypoints, os documentos e referências atuais de layout. Ele não substitui `scripts/check-build.bat`, os testes Laravel, o teste do backend ou `npm run build`.
