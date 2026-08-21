# Documentação como produto

Os arquivos Markdown em `vulnix-docs/docs/` são a fonte única para dois leitores:

- Docusaurus, pelo fluxo `9`, no navegador.
- Glow, pelo fluxo `D`, no terminal; se Glow estiver indisponível, `more.com` mostra o mesmo arquivo.

```mermaid
flowchart TB
    M[Markdown em vulnix-docs/docs] --> W[Docusaurus]
    M --> T[Show-Documentation.ps1]
    T --> G[Glow]
    T --> F[more.com fallback]
```

Ao criar uma página:

1. coloque o arquivo na pasta correta;
2. adicione o ID à sidebar interna quando ele for documentação dev;
3. adicione o caminho ao catálogo terminal, se deve aparecer no menu `D`;
4. atualize `packaging/build-flows.yaml` quando o fluxo operacional mudar;
5. execute `scripts/check-build-docs.ps1`.

Diagramas Mermaid devem vir depois de uma explicação textual do fluxo. A documentação não deve inventar um entrypoint que não exista no código.
