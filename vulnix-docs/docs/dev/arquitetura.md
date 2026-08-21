---
id: arquitetura
title: Arquitetura do Projeto
sidebar_label: "🏗️ Arquitetura"
sidebar_position: 2
slug: /dev/arquitetura
---

# Arquitetura do Vulnix

<span class="badge-dev">Para Desenvolvedores</span>

O Vulnix tem 3 camadas que se comunicam via HTTP. Cada camada tem responsabilidade única.

---

## Diagrama Completo

```
╔══════════════════════════════════════════════════════════╗
║                VULNIX DESKTOP                            ║
║            NativePHP/Electron v2.2.0                     ║
║                                                          ║
║  ┌─ NativeAppServiceProvider.php ──────────────────────┐ ║
║  │  onBoot() → inicia vulnix-api.exe via ChildProcess  │ ║
║  │  Window::open() → abre janela Electron               │ ║
║  └─────────────────────────────────────────────────────┘ ║
╚══════════════════════╦═══════════════════════════════════╝
                       ║  renderiza (webview)
╔══════════════════════╩═══════════════════════════════════╗
║              LARAVEL APP (PHP 8.4 / Octane)              ║
║                                                          ║
║  resources/views/      → Blade templates                 ║
║  app/Livewire/         → Componentes reativos            ║
║  routes/web.php        → Endpoints web                   ║
║  resources/js/app.js   → Chart.js, Livewire              ║
║  public/build/         → Assets compilados pelo Vite     ║
╚══════════════════════╦═══════════════════════════════════╝
                       ║  HTTP REST → 127.0.0.1:8001
╔══════════════════════╩═══════════════════════════════════╗
║           FASTAPI BACKEND (Python 3.12)                  ║
║                                                          ║
║  /api/v1/scans/*       → CRUD + execução de scans        ║
║  /api/v1/discovery/*   → Subfinder + Nmap + IP intel     ║
║  /health               → Health check                    ║
║                                                          ║
║  services/nmap_service.py    → Wrappers do Nmap          ║
║  services/burp_service.py    → Integração Burp           ║
║  services/ip_intel_service.py → Geoloc + ASN             ║
║  services/progress_store.py  → Estado em memória         ║
╚══════════════════════════════════════════════════════════╝
```

---

## Fluxo de um Scan (Nmap)

```
Usuário clica "Escanear"
        │
        ▼
Laravel (Livewire)
  POST /api/v1/scans/{id}/run  →  FastAPI
        │
        ▼
FastAPI recebe request
  → valida Scan no banco SQLite
  → enfileira background task
  → retorna 202 Accepted imediatamente
        │
        ▼
Background Task (thread separada)
  → set_scan_progress(id, 0, "queued")
  → run_nmap_scan_job(scan_id)
        │
        ▼
nmap_service.py
  → subprocess.Popen([nmap, ...])
  → lê stdout linha por linha
  → atualiza progress_store em memória
  → parseia XML de saída
  → salva Vulnerabilidade no SQLite
  → atualiza Scan.status = "concluido"
        │
        ▼
Laravel (polling via wire:poll.5s)
  GET /api/v1/scans/{id}/status
        │
        ▼
Frontend atualiza progresso
  → Chart.js re-renderiza
  → Livewire faz DOM diffing
```

---

## Fluxo de Discovery

```
Usuário digita domínio
        │
        ▼
POST /api/v1/discovery/subfinder
  → subprocess.run([subfinder, -d, domain])
  → retorna lista de subdomínios
        │
        ▼
Usuário seleciona subdomínios
        │
        ▼
POST /api/v1/discovery/start
  → cria job_id único (UUID[:8])
  → inicia Thread daemon
  → retorna job_id imediatamente
        │
        ▼
Thread background
  → Nmap scan em todos os targets
  → Parseia XML resultado
  → enrich_ip() para cada IP único
  → job["status"] = "completed"
        │
        ▼
Polling GET /api/v1/discovery/{job_id}/status
  → retorna progresso + resultados parciais
```

---

## Comunicação Entre Camadas

| Origem | Destino | Protocolo | Porta |
|--------|---------|-----------|-------|
| NativePHP | Laravel | Webview interno | interno |
| Laravel | FastAPI | HTTP REST | 8001 |
| FastAPI | Nmap | subprocess | N/A |
| FastAPI | Subfinder | subprocess | N/A |
| FastAPI | IP Intel | HTTP externo | 443 |
| FastAPI | SQLite | arquivo | N/A |

---

## Banco de Dados

O backend usa SQLite (arquivo `Backend/vulnix.db`). Sem servidor de banco necessário.

**Modelos principais:**

```python
# Scan — representa uma execução de scan
Scan:
  id, target_id, tipo_scan, status
  total_vulnerabilidades, iniciado_em, finalizado_em

# Vulnerabilidade — cada vuln encontrada
Vulnerabilidade:
  id, scan_id, nome, severidade
  descricao, evidencia, url_afetada, created_at

# Target — alvo configurado
Target:
  id, nome, host, criado_em
```

---

## Estrutura de Pastas (Resumo)

```
Nv/
├── Backend/                 ← FastAPI + Python
│   ├── app/
│   │   ├── api/v1/          ← Rotas da API
│   │   ├── core/            ← Config, banco, utilitários
│   │   ├── models/          ← Modelos SQLAlchemy
│   │   ├── schemas/         ← Schemas Pydantic
│   │   └── services/        ← Nmap, Burp, IP Intel
│   └── Tools_bin/           ← Nmap, Subfinder binários
│
├── frontend/               ← Frontend Laravel
│   ├── app/                 ← Controllers, Livewire, Providers
│   ├── resources/           ← Views, CSS, JS
│   ├── routes/              ← web.php, console.php
│   └── config/              ← nativephp.php e outros
│
├── scripts/lib/             ← Implementações atuais
├── scripts/windows/         ← Compatibilidade antiga
├── packaging/windows/       ← Instalador e rotinas legadas
├── .build/                  ← Ferramentas portáteis baixadas
├── dist/                    ← Backend compilado (vulnix-api.exe)
└── vulnix.bat               ← Menu principal
```
