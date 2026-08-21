# Ferramentas e motores

O aplicativo resolve runtimes e motores a partir da estrutura do projeto. O desktop distribuído não deve depender de uma pasta de desenvolvimento externa.

## Runtimes do projeto

Os runtimes de desenvolvimento ficam em `.build/tools` e são preparados pelo bootstrap. Eles são diferentes dos motores de varredura que ficam em `Backend/Tools_bin`.

Os dados offline usados para explicar resultados ficam em
`Backend/app/resources/catalog/`. Eles não são baixados durante o resultado:
o backend carrega os três arquivos runtime do próprio pacote compilado. A
validação do caminho source → PyInstaller → `/health` está em
[Recursos do backend empacotado](./backend-resources).

## Motores

| Componente | Destino | Menu |
|---|---|---|
| Nmap | `Backend/Tools_bin/nmap` | preparado pelo ambiente |
| Nuclei | `Backend/Tools_bin/nuclei` | `E` |
| Subfinder | `Backend/Tools_bin/subfinder` | `S` |
| Auditoria web | `Backend/Tools_bin/owaspr` | `C` |

Os instaladores de motores estão em `scripts/lib/Install-*.ps1`. Eles devem registrar versão, manter o destino dentro de `Backend/Tools_bin` e respeitar escopo autorizado.

```mermaid
flowchart TB
    A[Bootstrap de runtimes] --> B[.build/tools]
    C[Instaladores de motores] --> D[Backend/Tools_bin]
    B --> E[API e build]
    D --> F[scanners autorizados]
    E --> F
```

Uma checagem de versão ou existência é evidência de instalação local; não prova que um scan real produzirá resultado correto. Para isso, use testes e uma execução autorizada controlada.
