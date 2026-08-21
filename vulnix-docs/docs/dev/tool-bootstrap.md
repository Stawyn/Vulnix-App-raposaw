# Bootstrap das ferramentas

`scripts/lib/Bootstrap-BuildTools.ps1` prepara um toolchain portátil dentro de `.build/tools`. Ele tenta usar primeiro `scripts/offline`, depois o cache de downloads e só então a origem remota configurada.

## Componentes

| Componente | Destino | Papel |
|---|---|---|
| PHP | `.build/tools/php` | Artisan e runtime Laravel |
| Node/npm | `.build/tools/node` | Vite, NativePHP e Docusaurus |
| Python/pip | `.build/tools/python` | FastAPI, PyInstaller e testes |
| Composer | `.build/tools/composer` | dependências PHP |
| Glow | `.build/tools/glow/glow.exe` | leitura de Markdown no terminal |

O Glow é opcional para o build do aplicativo. Quando não pode ser baixado, o menu `D` usa `more.com` para continuar lendo a documentação.

## Ordem de recuperação

Em texto: se `.build` estiver ausente e `.build-runtime.zip` for válido, o bootstrap restaura o runtime core; em seguida verifica cada ferramenta; arquivos ausentes são obtidos do cache offline ou baixados; por fim prepara Laravel e tenta preparar Glow.

```mermaid
flowchart TD
    A[Bootstrap] --> B{.build core pronto?}
    B -- não --> C{.build-runtime.zip válido?}
    C -- sim --> D[restaurar runtime core]
    C -- não --> E[buscar cache offline ou baixar]
    B -- sim --> F[validar ferramentas]
    D --> F
    E --> F
    F --> G[preparar frontend e Laravel]
    G --> H[Ensure-Glow opcional]
```

As versões e o SHA-256 do Glow ficam no próprio `Ensure-Glow.ps1`. O ZIP baixado é preservado em `.build/tools/downloads` para exportação posterior ao cache offline.
