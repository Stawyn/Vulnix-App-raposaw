# Build NativePHP

O entrypoint canônico é `scripts/native-build.bat`. Ele compila os assets, prepara o backend Python compilado, garante o ambiente Laravel/NativePHP e chama `artisan native:build win x64`.

## Sequência

1. `scripts/bootstrap-build.bat` garante as ferramentas.
2. `scripts/ensure-laravel-env.bat` prepara `.env`, storage e chave.
3. `npm run build` gera `frontend/public/build/manifest.json`.
4. `Prepare-NativeBackend.ps1` coloca os executáveis em `frontend/extras/backend`.
5. NativePHP prepara o Electron quando necessário.
6. O patch do electron-builder é aplicado.
7. `artisan native:build win x64` cria `win-unpacked`.
8. `New-ZipArchive.ps1` cria o ZIP portátil em `dist/windows`.

```mermaid
flowchart LR
    A[bootstrap] --> B[Laravel env]
    B --> C[npm run build]
    C --> D[Prepare-NativeBackend]
    D --> E[NativePHP prepare]
    E --> F[artisan native:build]
    F --> G[win-unpacked]
    G --> H[ZIP portátil]
```

`frontend/nativephp/`, `frontend/extras/backend/` e `frontend/public/build/` são saídas regeneráveis. Não editar arquivos gerados como se fossem fonte.
