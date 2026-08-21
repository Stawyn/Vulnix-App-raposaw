---
id: setup-ambiente
title: Setup do Ambiente de Dev
sidebar_label: "⚙️ Setup do Ambiente"
sidebar_position: 3
slug: /dev/setup-ambiente
---

# Setup do Ambiente de Desenvolvimento

<span class="badge-dev">Para Desenvolvedores</span>

Tudo que você precisa para começar a desenvolver o Vulnix em menos de 10 minutos.

---

## Pré-requisitos

**Obrigatório:**
- Windows 10 ou 11 (64-bit)
- Git

**Opcionais (para scans completos):**
- Npcap (para testes de scan SYN)

**Não é necessário instalar no sistema:**
- Python — baixado automaticamente
- PHP — baixado automaticamente
- Node.js — baixado automaticamente
- Composer — baixado automaticamente

---

## Primeiro Setup

### 1. Clone o repositório

```batch
git clone <url-do-repositorio> C:\Vulnix-Dev
cd C:\Vulnix-Dev
```

:::danger Cuidado com o Caminho
Use um caminho **sem espaços e sem acentos**. `C:\Vulnix-Dev\` funciona.  
`C:\Users\João\Desktop\nv\` vai causar problemas.
:::

### 2. Execute o menu principal

```batch
.\vulnix.bat
```

Você verá:

```
╔══════════════════════════════════════════════╗
║            VULNIX DEV MENU                  ║
╠══════════════════════════════════════════════╣
║  1. Baixar/preparar ferramentas portáteis    ║
║  2. Verificar ambiente                       ║
║  3. Rodar em dev (desktop + backend)         ║
║  4. Gerar build portátil                     ║
║  5. Limpar caches pesados                    ║
║  6. Criar cache offline de ferramentas       ║
╚══════════════════════════════════════════════╝
```

### 3. Escolha a opção 1 — Baixar ferramentas

Isso vai baixar e extrair:
- PHP 8.4.21 → `.build/tools/php/`
- Composer 2.9.7 → `.build/tools/composer/`
- Node 24.15.0 → `.build/tools/node/`
- Python 3.12.10 → `.build/tools/python/`

**Com internet:** Download automático (pode levar alguns minutos).

**Sem internet:** Se a pasta `tools/offline/` existir, usa os instaladores de lá.

### 4. Verifique o ambiente (opção 2)

```batch
.\vulnix.bat   →  opção 2
```

Saída esperada:
```
[OK] PHP 8.4.21
[OK] Composer 2.9.7
[OK] Node v24.15.0
[OK] Python 3.12.10
[OK] Nmap disponível
[OK] Backend compilado: dist/backend/vulnix-api/vulnix-api.exe
[OK] Vite manifest: public/build/manifest.json
```

---

## Rodando em Desenvolvimento

```batch
.\vulnix.bat   →  opção 3
```

O que acontece:
1. Instala dependências PHP (`composer install`)
2. Instala dependências Node (`npm install`)
3. Cria/atualiza o `.env` do Laravel
4. Prepara o NativePHP/Electron (se não preparado)
5. Inicia o backend Python em `http://127.0.0.1:8001`
6. Inicia o Laravel com Octane
7. Abre a janela desktop via Electron

**URLs disponíveis em dev:**
- Backend API: `http://127.0.0.1:8001`
- Backend docs (Swagger): `http://127.0.0.1:8001/docs`
- Laravel (interno): `http://127.0.0.1:8000`
- Vite HMR: `http://127.0.0.1:5173`

---

## Workflow de Desenvolvimento

```
1. .\vulnix.bat  →  opção 3   (inicia tudo)
        │
2. Edite arquivos em:
   ├── Backend/app/           → FastAPI (reload automático)
   ├── frontend/resources/views/ → Blade (refresh manual)
   └── frontend/resources/js|css/ → Vite HMR (live reload)
        │
3. Teste no app desktop aberto
        │
4. Quando pronto:
   .\vulnix.bat  →  opção 4   (gera build portátil)
```

---

## Editando o Backend Python

O FastAPI tem reload automático em dev. Salve o arquivo e a API recarrega sozinha.

```python
# Backend/app/api/v1/scan_routes.py
# Edite aqui → reload automático → teste no Swagger:
# http://127.0.0.1:8001/docs
```

**Para testar um endpoint manualmente:**

```powershell
# Exemplo: iniciar scan
Invoke-RestMethod -Method POST `
  -Uri "http://127.0.0.1:8001/api/v1/scans/1/run" `
  -ContentType "application/json"
```

---

## Editando o Frontend Laravel

**Views Blade** — edite e atualize o browser manualmente (ou use `wire:poll`).

**CSS/JS** — o Vite HMR recarrega automaticamente.

```bash
# Estrutura de views
frontend/resources/
├── views/
│   ├── layouts/app.blade.php     ← layout base
│   ├── livewire/                 ← componentes reativos
│   │   ├── dashboard.blade.php
│   │   └── discovery-index.blade.php
│   └── ...
├── css/
│   └── app.css                   ← estilos globais
└── js/
    └── app.js                    ← Chart.js, Alpine.js
```

---

## Pastas que NÃO Devem Ser Editadas Manualmente

```
.build/           → ferramentas baixadas pelos scripts
dist/             → backend compilado
Backend/venv/     → virtualenv Python
frontend/vendor/       → dependências PHP
frontend/node_modules/ → dependências JS
frontend/nativephp/electron/dist/ → build Electron
```

Se algo quebrar nessas pastas, **não edite**: rode o script de preparo novamente.

---

## Resetando o Banco de Desenvolvimento

```batch
cd Backend
..\..\.build\tools\python\python.exe reset_db.py
```

Isso apaga e recria o banco SQLite com a estrutura limpa.
