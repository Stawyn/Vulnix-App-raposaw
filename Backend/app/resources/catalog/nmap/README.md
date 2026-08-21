# Catálogo offline de rede (Nmap) — dados

Esta pasta tem **só dados**. Código de import/lookup: `Backend/app/catalog.py`.

| Arquivo | Papel |
|---------|--------|
| `nmap-services` | Mapa porta/protocolo → **nome do serviço** (não vira copy do drawer) |
| `wikipedia_ports.json` | Snapshot das portas listadas na Wikipedia (opcional; enrich) |
| `curated_profiles.json` | Narrativas PT + severidade |

**Runtime:** import → SQLite `network_service_profiles`.

## Regra conhecido vs genérico

```text
porta aberta
  → perfil curado da porta?     → ficha PT específica
  → senão serviço nomeado?      → service_fallbacks
  → senão                       → generic_fallback (texto fixo)
```

## Enriquecimento (offline)

```text
cd Backend
python enrich_catalog_narratives.py --mode nmap-wiki
python enrich_catalog_narratives.py --mode import
```
