# Catálogo offline Nuclei — dados

Esta pasta tem **só dados** (JSON). Código: `Backend/app/catalog.py` (`import_nuclei_curated_narratives`).

| Arquivo | Papel |
|---------|--------|
| `curated_narratives.json` | Fichas PT (nome/descrição/impacto/remediação) |
| `index.json` | Índice leve |
| `examples/scan-local-demo.json` | Exemplos de demonstração |

**Runtime:** import → `vulnerability_types` (`nuclei:{template-id}`).

```text
cd Backend
python enrich_catalog_narratives.py --mode nuclei
python enrich_catalog_narratives.py --mode import
```

O drawer não chama IA — só lê o banco.
