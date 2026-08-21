---
id: backend-api
title: Referência da API Backend
sidebar_label: "⚡ Backend API"
sidebar_position: 4
slug: /dev/backend-api
---

# Referência da API Backend

<span class="badge-dev">Para Desenvolvedores</span>

O backend FastAPI roda em `http://127.0.0.1:8001`. A documentação interativa (Swagger) fica em `/docs`.

---

## Base URL

```
http://127.0.0.1:8001
```

---

## Health Check

### `GET /health`

Verifica se o backend e as ferramentas estão funcionando.

**Resposta:**
```json
{
  "status": "ok",
  "service": "vulnix-scanning-engine",
  "api_port": 8001,
  "database": "vulnix.db",
  "nmap_executable": "C:/...nmap.exe",
  "nmap_available": true,
  "npcap_available": false,
  "npcap_required": "Instale o Npcap em https://npcap.com/#download"
}
```

---

## Scans — `/api/v1/scans`

### `POST /api/v1/scans/{scan_id}/run`

Inicia um scan em background. Retorna imediatamente com `202 Accepted`.

**Path params:**
- `scan_id` (int) — ID do scan no banco de dados

**Resposta `202`:**
```json
{
  "message": "Scan enfileirado com sucesso",
  "scan_id": 42
}
```

**Erros:**
- `404` — Scan não encontrado
- `409` — Scan já está em progresso

---

### `GET /api/v1/scans/{scan_id}/status`

Retorna o status atual de um scan.

**Resposta:**
```json
{
  "id": 42,
  "target_id": 7,
  "tipo_scan": "nmap",
  "status": "em_progresso",
  "vulns": 3,
  "progress": {
    "scan_id": 42,
    "status": "em_progresso",
    "percent": 65.0,
    "phase": "running",
    "message": "Port discovery... 65.0%",
    "updated_at": "2026-05-11T05:00:00"
  },
  "iniciado_em": "2026-05-11T04:58:00",
  "finalizado_em": null
}
```

**Status possíveis:**
| Status | Significado |
|--------|-------------|
| `pendente` | Scan criado, não iniciado |
| `queued` | Enfileirado para execução |
| `em_progresso` | Rodando agora |
| `concluido` | Finalizado com sucesso |
| `falhou` | Ocorreu um erro |
| `cancelado` | Cancelado pelo usuário |

---

### `GET /api/v1/scans/{scan_id}/progress`

Retorna apenas o objeto de progresso (sem metadados do scan).

```json
{
  "scan_id": 42,
  "status": "em_progresso",
  "vulns": 0,
  "percent": 43.5,
  "phase": "running",
  "message": "Service detection... 43.5%",
  "updated_at": "2026-05-11T05:01:23"
}
```

---

### `GET /api/v1/scans/{scan_id}/events`

Stream de eventos SSE (Server-Sent Events) com progresso em tempo real.

**Media type:** `text/event-stream`

**Formato de evento:**
```
data: {"scan_id": 42, "status": "em_progresso", "percent": 78.0, ...}

data: {"scan_id": 42, "status": "concluido", "percent": 100, ...}
```

O stream fecha automaticamente quando o status for `concluido`, `falhou` ou `cancelado`.

---

### `GET /api/v1/scans/{scan_id}/vulnerabilities`

Lista todas as vulnerabilidades encontradas pelo scan.

**Resposta:**
```json
[
  {
    "id": 1,
    "nome": "MySQL exposto na internet",
    "severidade": "HIGH",
    "descricao": "A porta 3306 (MySQL) está acessível diretamente da internet...",
    "evidencia": "3306/tcp open  mysql MySQL 8.0.31",
    "url_afetada": null,
    "created_at": "2026-05-11T05:02:00"
  }
]
```

---

## Discovery — `/api/v1/discovery`

### `POST /api/v1/discovery/subfinder`

Enumera subdomínios de um domínio usando Subfinder. Execução **síncrona** (aguarda resultado).

**Request body:**
```json
{
  "domain": "exemplo.com.br"
}
```

**Resposta:**
```json
{
  "domain": "exemplo.com.br",
  "subdomains": [
    "api.exemplo.com.br",
    "mail.exemplo.com.br",
    "www.exemplo.com.br"
  ],
  "count": 3
}
```

**Timeout:** 3 minutos. Domínios grandes podem retornar lista vazia com `message: "Busca interrompida por tempo limite"`.

---

### `POST /api/v1/discovery/start`

Inicia um discovery scan assíncrono. Retorna `job_id` para polling.

**Request body:**
```json
{
  "domain": "exemplo.com.br",
  "targets": ["api.exemplo.com.br", "mail.exemplo.com.br"]
}
```

- `targets` é opcional. Se omitido, escaneia apenas o domínio raiz.
- Máximo de 50 targets por chamada.

**Resposta:**
```json
{
  "job_id": "a3f9b2c1",
  "domain": "exemplo.com.br",
  "status": "scanning",
  "targets_count": 2
}
```

---

### `GET /api/v1/discovery/{job_id}/status`

Polling de progresso e resultados do discovery.

**Resposta durante scan:**
```json
{
  "job_id": "a3f9b2c1",
  "domain": "exemplo.com.br",
  "status": "scanning",
  "progress": 43.2,
  "message": "Port discovery... 43.2%",
  "results": [],
  "logs": [
    "Vulnix Engine v0.1 scan report for api.exemplo.com.br",
    "Discovered open port 443/tcp on 104.21.8.1"
  ]
}
```

**Resposta quando concluído:**
```json
{
  "job_id": "a3f9b2c1",
  "status": "completed",
  "progress": 100,
  "message": "Found 5 open ports",
  "results": [
    {
      "host": "api.exemplo.com.br",
      "ip": "104.21.8.1",
      "port": "443",
      "protocol": "tcp",
      "service": "ssl/http",
      "service_detail": "nginx 1.24.0",
      "host_info": {
        "country": "BR",
        "city": "São Paulo",
        "asn": "AS13335",
        "org": "Cloudflare, Inc.",
        "hostname": "",
        "os_name": ""
      }
    }
  ]
}
```

---

### `DELETE /api/v1/discovery/{job_id}/cancel`

Cancela um discovery scan em andamento.

**Resposta:**
```json
{
  "status": "cancelled",
  "job_id": "a3f9b2c1"
}
```

---

## Configuração (Settings)

As configurações do backend ficam em `Backend/app/core/config.py` e são carregadas do `.env`:

```python
# Backend/.env
API_PORT=8001
DB_NAME=vulnix.db
NMAP_DIR=Tools_bin/nmap
NMAP_EXECUTABLE=Tools_bin/nmap/nmap.exe
SUBFINDER_EXECUTABLE=Tools_bin/subfinder/subfinder.exe
```

---

## Testando a API

A documentação interativa Swagger UI fica disponível em dev em:

```
http://127.0.0.1:8001/docs
```

Para testes via PowerShell:

```powershell
# Health check
Invoke-RestMethod http://127.0.0.1:8001/health

# Iniciar scan
Invoke-RestMethod -Method POST `
  "http://127.0.0.1:8001/api/v1/scans/1/run"

# Discovery subfinder
$body = @{ domain = "exemplo.com.br" } | ConvertTo-Json
Invoke-RestMethod -Method POST `
  -Uri "http://127.0.0.1:8001/api/v1/discovery/subfinder" `
  -Body $body -ContentType "application/json"
```
